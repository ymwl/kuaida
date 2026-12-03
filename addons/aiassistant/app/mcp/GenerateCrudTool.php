<?php

declare(strict_types=1);

namespace app\mcp;

use app\service\modeling\ModelingService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

class GenerateCrudTool implements ToolInterface
{
    public function __construct(private App $app) {}

    public function getName(): string
    {
        return 'modeling_generate_crud';
    }

    public function getDescription(): string
    {
        return '符号象建模：为已存在的数据表生成后台 CRUD（控制器/模型/视图/JS）。默认按「插件模式」生成：传入 plugin 后产物写入 addons/{plugin}/，并附 info.json、Plugin.php、menu.php、install.sql、uninstall.sql 骨架，可直接在后台「插件管理」一键安装/卸载（推荐）。不传 plugin 则按普通应用模式写入 app/ 与 public/。先 plan 返回将生成的文件清单，确认后 apply 写入；目标文件已存在时会拒绝覆盖，除非 force=true。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'table'            => ['type' => 'string', 'description' => '已存在的表名（不含前缀）。插件模式下须为 addon_{plugin} 或 addon_{plugin}_*'],
                'plugin'           => ['type' => 'string', 'description' => '插件标识（小写字母开头、仅小写字母/数字，与目录同名，如 crm）。传入即插件模式（推荐），产物落 addons/{plugin}/；此时不要再调用 modeling_register_menu，菜单由插件 menu.php 随安装写入'],
                'plugin_title'     => ['type' => 'string', 'description' => '插件中文名（用于 info.json 与后台菜单标题），如 客户管理'],
                'plugin_description' => ['type' => 'string', 'description' => '插件描述'],
                'plugin_icon'      => ['type' => 'string', 'description' => '菜单图标，默认 fa fa-cubes'],
                'front_pages'      => [
                    'type'        => 'object',
                    'description' => '前台页面清单（可选）。键 = 对外访问地址，值 = 「控制器/操作」或「插件/控制器/操作」。'
                        . '例：{"/trace":"index/query", "/trace/<code>":"index/check"}。'
                        . '只在确实要给插件做前台页面（查询页、报名页、扫码页、H5）时才传：传了才会额外生成 config.php + config.html，'
                        . '装好后可在后台「插件设置」里改伪静态，并预填这些规则；不传 = 纯后台插件，不生成设置页。'
                        . '前台页面文件必须放 addons/{plugin}/controller/ 与 addons/{plugin}/view/，不要放 app/index/。',
                    'additionalProperties' => ['type' => 'string'],
                ],
                'controller'    => ['type' => 'string', 'description' => '控制器文件名，多级用 / 分层（如 crm/Contract）；不要用点号，点号是菜单 href 的写法（如 crm.customer/index）。插件模式下留空即可，自动取 {plugin}/{表名}'],
                'model'         => ['type' => 'string', 'description' => '模型文件名，多级用 / 分层（如 crm/Contract）；不要用点号。插件模式下留空即可，自动取 {plugin}/{表名}'],
                'image_suffix'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '图片字段前缀'],
                'images_suffix' => ['type' => 'array', 'items' => ['type' => 'string']],
                'file_suffix'   => ['type' => 'array', 'items' => ['type' => 'string']],
                'files_suffix'  => ['type' => 'array', 'items' => ['type' => 'string']],
                'date_suffix'   => ['type' => 'array', 'items' => ['type' => 'string']],
                'switch_fields' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '开关类型字段名'],
                'force'         => ['type' => 'boolean', 'description' => 'true 时覆盖已存在文件'],
                'plan_id'       => ['type' => 'string'],
                'apply'         => ['type' => 'boolean'],
            ],
            'required'   => [],
        ];
    }

    public function execute(array $params): string
    {
        $service = new ModelingService();
        $result  = !empty($params['apply'])
            ? $service->applyGenerateCrud((string)($params['plan_id'] ?? ''))
            : $service->planGenerateCrud($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
