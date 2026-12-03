<?php
declare(strict_types=1);

namespace app\mcp;

use app\service\ai\CodeEditService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 代码修改工具（两段式：plan 出 diff 预览 → 人工确认 → apply 落盘）
 *
 * 安全边界见 app\service\ai\CodeEditService：路径黑白名单、一次性 plan_id、
 * sha256 闸门、强制备份、原子写、php -l 失败自动还原、模板编译缓存精准失效。
 */
class CodeEditTool implements ToolInterface
{
    public function __construct(private App $app)
    {
    }

    public function getName(): string
    {
        return 'code_edit';
    }

    public function getDescription(): string
    {
        return '代码修改（两段式）。plan：返回 file、模式、行级 diff 预览、文件 sha256 与备份说明（applied=false + plan_id）；把预览展示给用户确认后，再以 apply=true 携带 plan_id 执行。apply 时自动备份到 runtime/backup/code/、原子落盘、.php 过 php -l / .js 过 node --check（失败自动回滚并带回出错行，同一文件最多自动重试 2 次）、视图模板自动清编译缓存。一个文件用 path/mode/old/new；同一处业务改动要动多个文件（如模型+控制器+视图+JS）时用 files 一次提交（最多 8 个），整批预检、整批备份、任一文件校验不过整批回退。路径白名单 app/、addons/、route/、public/static/，禁止 vendor/、config/、runtime/、.ai/ 与入口脚本；replace 模式的 old 片段必须在文件中唯一出现。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'path'    => ['type' => 'string', 'description' => '项目相对路径，如 app/admin/view/aiassistant/index/index.html'],
                'mode'    => ['type' => 'string', 'description' => 'replace（默认，替换唯一片段）或 write（整体写入，新建文件用）'],
                'old'     => ['type' => 'string', 'description' => 'replace 模式：要被替换的原文片段（必须在文件中恰好出现 1 次，含缩进与换行）'],
                'new'     => ['type' => 'string', 'description' => '替换后的新片段；mode=write 时为新文件完整内容'],
                'files'   => [
                    'type'        => 'array',
                    'description' => '多文件批量修改：每项 {path, mode?, old?, new?}，最多 8 个，与 path 不能同时提供。同一处业务改动涉及模型、控制器、视图、JS 时一次提交，整批成功或整批回退',
                    'items'       => ['type' => 'object'],
                ],
                'force'   => ['type' => 'boolean', 'description' => '已废弃：已存在文件一律禁止整体覆盖，本参数不再生效'],
                'plan_id' => ['type' => 'string', 'description' => 'plan 阶段返回的 plan_id'],
                'apply'   => ['type' => 'boolean', 'description' => 'true 表示执行；缺省为 plan 预览'],
            ],
            'required'   => [],
        ];
    }

    public function execute(array $params): string
    {
        $service = new CodeEditService();
        $result  = !empty($params['apply'])
            ? $service->applyCodeEdit((string) ($params['plan_id'] ?? ''))
            : $service->planCodeEdit($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
