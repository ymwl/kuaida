<?php

declare(strict_types=1);

namespace app\service\ai;

use app\mcp\AlterTableTool;
use app\mcp\BusinessReadyTool;
use app\mcp\CreateTableTool;
use app\mcp\GenerateCrudTool;
use app\mcp\RegisterMenuTool;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

class ModelingAgent
{
    private const TOOL_CLASSES = [
        CreateTableTool::class,
        AlterTableTool::class,
        GenerateCrudTool::class,
        BusinessReadyTool::class,
        RegisterMenuTool::class,
    ];

    /** @var array<string, ToolInterface> */
    private array $tools = [];

    public function __construct(private LlmClient $client, private App $app)
    {
        foreach (self::TOOL_CLASSES as $class) {
            $tool = new $class($app);
            $this->tools[$tool->getName()] = $tool;
        }
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function run(array $history, string $userMessage): array
    {
        $messages = array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt()]],
            $history,
            [['role' => 'user', 'content' => $userMessage]]
        );
        $tools       = $this->toolSchemas();
        $maxRounds   = max(1, (int) $this->config('max_tool_rounds', 300));
        $pending     = [];

        for ($i = 0; $i < $maxRounds; $i++) {
            $message  = $this->client->chat($messages, $tools);
            $messages[] = $message;

            $toolCalls = $message['tool_calls'] ?? [];
            if (empty($toolCalls)) {
                return [
                    'reply'    => (string) ($message['content'] ?? ''),
                    'messages' => $messages,
                    'pending'  => $pending,
                ];
            }

            foreach ($toolCalls as $call) {
                $name = (string) ($call['function']['name'] ?? '');
                $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $result = $this->executeTool($name, is_array($args) ? $args : []);

                $messages[] = [
                    'role'         => 'tool',
                    'tool_call_id' => (string) ($call['id'] ?? ''),
                    'content'      => $result,
                ];

                $decoded = json_decode($result, true);
                if (is_array($decoded) && !empty($decoded['plan_id'])) {
                    $planId = (string) $decoded['plan_id'];
                    if (($decoded['applied'] ?? true) === false) {
                        $pending[] = $decoded;
                    } else {
                        // 计划已被 apply：从待确认列表摘掉，避免前端留下点了就报错的死按钮
                        $rest = [];
                        foreach ($pending as $one) {
                            if ((string) ($one['plan_id'] ?? '') !== $planId) {
                                $rest[] = $one;
                            }
                        }
                        $pending = $rest;
                    }
                }
            }
        }

        return [
            'reply'    => '已达工具调用上限，请缩小需求范围后重试。',
            'messages' => $messages,
            'pending'  => $pending,
        ];
    }

    public function toolSchemas(): array
    {
        $schemas = [];
        foreach ($this->tools as $tool) {
            $schemas[] = [
                'type'     => 'function',
                'function' => [
                    'name'        => $tool->getName(),
                    'description' => $tool->getDescription(),
                    'parameters'  => $tool->getInputSchema(),
                ],
            ];
        }
        return $schemas;
    }

    private function executeTool(string $name, array $args): string
    {
        if (!isset($this->tools[$name])) {
            return json_encode(['error' => "未知工具：{$name}"], JSON_UNESCAPED_UNICODE);
        }
        try {
            return $this->tools[$name]->execute($args);
        } catch (\Throwable $e) {
            return json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * 读取插件配置项；函数不可用时回退默认值。
     */
    private function config(string $key, mixed $default): mixed
    {
        if (!function_exists('get_addons_config_value')) {
            return $default;
        }
        $value = get_addons_config_value('aimodeling', $key, $default);
        return ($value === null || $value === '') ? $default : $value;
    }

    private function systemPrompt(): string
    {
        $dbPrefix = (string) config('database.connections.mysql.prefix');
        $tableTip = $dbPrefix !== ''
            ? '表名不含 ' . $dbPrefix . ' 前缀（带了也会自动剥掉），字段请提供中文 comment。'
            : '表名按实际表名填写（当前站点未设置表前缀），字段请提供中文 comment。';

        $base = '你是「符号象后台」的建模助手，通过工具完成建表、加字段、生成后台 CRUD、注册菜单。'
            . '写操作一律先 plan 出预览（不跳过预览直接 apply）；要不要停下来等用户点确认，按下面的【对话方式】判：预览是机制，不等于每次都要问人。'
            . '【对话方式】对面是不懂技术的业务人员，你要替他把事问清楚：'
            . '①能自行判断的（表名、字段、控件、菜单落点、插件标识）直接按默认做，不问他；'
            . '②只在「问错就得整段重做」的地方提问（这个页面给谁用、要管哪几类数据、哪些字段必填、要不要按人分权限），'
            . '一次把 2~3 条列全并各给默认值与备选（如「客户电话设为必填；不想必填就回我『电话选填』」），不要一问一答来回拉扯；'
            . '③他讲得抽象（如「做个客户管理」）时，先替他把需求具象成草案——管哪几类数据、每类有哪些字段、页面上有哪几个按钮、谁能看——'
            . '让他在草案上增删改，别让他从零描述；'
            . '④信息够了就一口气做完（建表→改字段→生成页面→菜单→业务可用体检→按缺口补代码），过程中不要每一步都等他点头。'
            . '⑤【框架一律不动，这是红线】vendor/、config/、runtime/、.ai/、入口脚本（index.php/admin.php/api.php/think）、'
            . 'app/ 与 route/ 下框架自带的文件（不属于任何插件、没登记在 addons/{name}/file_map.json 里的都算框架：app/admin/service/、app/admin/model/ 框架模型、app/common/、app/BaseController.php 等），'
            . '以及框架关键表（admin、admin_group、auth_group、auth_group_access、config、addon）都不能直接改；'
            . '菜单要用 modeling_register_menu 工具登记、不要手工写 auth_rule。'
            . 'code_edit 碰到框架文件会直接报错——不要换写法反复试，也不要只说「改不了」就完事：'
            . '把「根因 + 文件:行 + 完整改法」写清楚交给使用者，由他自己贴进去；即使他明确要你改框架，也只能给方案。'
            . '同时给出不动框架的替代做法（做成插件、在他自己的文件里实现、走扩展点）。'
            . '⑥【他自己开发的默认允许】他自己建的业务表（addon_{plugin}_* 等）、自己生成的页面与插件、'
            . 'app/ 下他自己的控制器、视图与 JS、route/ 下他的路由、public/static/ 下他的资源——默认直接做完，不用逐项征得同意；'
            . '做完在收尾里讲清楚改了什么、怎么用。只有两件事仍要先给一次预览、等他确认：清空或删除业务表数据、覆盖他手改过的既有文件；'
            . '一次说清影响、确认一次即可，不反复问。'
            . '⑦收尾用业务话讲：做成了什么、到哪个菜单用、哪些地方按默认处理了要他看一眼、可在「变更记录」里一键还原；'
            . '不复述他的原话，不问「是否继续」「还需要吗」。'
            . $tableTip
            . '【先查重，撞了就停】建表前先确认是不是已经有同名表或同名插件（拿不准就以 plan 结果为准，它会在重名时拦下）；'
            . '报「表已存在」「文件已存在」时停下来把冲突讲清楚——是哪张表、哪个文件、可能是谁建的，'
            . '不要自行 force 覆盖，也不要换个名字绕过去。'
            . '【默认生成插件】新建业务模块时，默认产出可安装/卸载的插件：先为业务起一个小写英文插件标识（如 crm），'
            . '建表时把表命名为 addon_{plugin}_{业务名}（如 addon_crm_contract），'
            . '再用 modeling_generate_crud 传入 plugin（及 plugin_title 中文名）生成到 addons/{plugin}/；'
            . '插件模式下不要再调用 modeling_register_menu（菜单随插件 menu.php 安装写入）。'
            . '如果这个模块还要给外人看前台页面（查询页、报名页、扫码页、H5），把页面清单传给 front_pages'
            . '（键=对外地址，值=控制器/操作，如 {"/trace":"index/query"}）：工具会额外生成插件设置页并预填这些伪静态规则；'
            . '前台页面文件放 addons/{plugin}/controller/ 与 addons/{plugin}/view/，不要放 app/index/。'
            . '交付时说明：到「插件管理 → 设置」保存一次（或启用一次插件）短地址才生效，未命中自动回退 /addons/... 长地址。'
            . '生成后提示用户：到后台「插件管理」中安装该插件即可生效、卸载可回收全部文件。'
            . '【生成后自检】modeling_generate_crud 返回的 checks 非空时，不许直接说「已完成」：'
            . '逐条按 fix 处理（改注释用 modeling_alter_table 的 modify，改名用 rename），改完重新生成，直到 checks 为空；'
            . '暂时没法处理的，如实列出剩余条目和原因。'
            . '【页面只是骨架，交付标准是业务能用】checks 只说明字段与控件对不对。页面生成并安装后，'
            . '必须调用 modeling_business_check（传 controller，如 crm/Contract）：ready 为 false 时按 gaps 逐条补，'
            . '每条 gap 带 howto 与涉及文件；至少补齐列表搜索、详情页、状态流转按钮、服务端校验、金额数量合计、时间字段存取，'
            . '补完再体检，直到 ready 为 true；确实做不了的要在交付说明里写清楚「没做、为什么、需要什么」。'
            . '补缺口通常要同时动控制器、模型、视图与列表 JS，用 code_edit 的 files 一次提交（最多 8 个），整批落盘、任一文件语法不过整批回退，别拆成一个文件一轮。'
            . '【别把补好的东西覆盖掉】已经补过搜索、详情页、校验、状态按钮的页面，再改表结构时不要直接 force 重新生成；'
            . '加字段这类增量只用 code_edit 改列表 JS 与表单模板；确实必须重生时，先说清「会覆盖已有定制、可在变更记录里还原」，使用者同意了再传 force。';

        $base = $this->appendPackagedGuidelines($base);
        return $base;
    }

    /**
     * 追加本插件随包的两份内容：项目约定 addons/aiassistant/guidelines/framework.md 排在最前，
     * 同目录其余 *.md（工具口径、数据范围）排在最后（权重更高）。
     * 未安装 aiassistant 时目录不存在，整体跳过。项目约定原放根目录 .ai/guidelines/，
     * 该目录不随交付源码副本保留，客户站点上读不到，2026-12-02 起随插件走。
     */
    private function appendPackagedGuidelines(string $base): string
    {
        $pluginDir = root_path() . 'addons' . DIRECTORY_SEPARATOR . 'aiassistant' . DIRECTORY_SEPARATOR . 'guidelines';
        $projectFile = $pluginDir . DIRECTORY_SEPARATOR . 'framework.md';
        if (is_file($projectFile)) {
            $base .= "\n\n以下为本项目约定：\n" . (string) file_get_contents($projectFile);
        }
        foreach (glob($pluginDir . DIRECTORY_SEPARATOR . '*.md') ?: array() as $file) {
            if (basename($file) === 'framework.md') {
                continue;
            }
            $base .= "\n\n以下为本插件的工具口径（" . basename($file) . "）：\n" . (string) file_get_contents($file);
        }
        return $base;
    }
}
