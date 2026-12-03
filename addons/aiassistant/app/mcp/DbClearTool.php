<?php

declare(strict_types=1);

namespace app\mcp;

use app\service\ai\DbClearService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 数据清空工具（两段式写操作）
 *
 * 用于「清空某张表的全部数据」这类维护需求：先 plan 返回影响范围（表/行数/模式），
 * 用户确认后携带 plan_id 并以 apply=true 再次调用；apply 会强制先备份再执行。
 */
class DbClearTool implements ToolInterface
{
    public function __construct(private App $app)
    {
    }

    public function getName(): string
    {
        return 'db_clear_table';
    }

    public function getDescription(): string
    {
        $prefix = (string) config('database.connections.mysql.prefix');
        $tip    = $prefix === '' ? '表名按实际表名填写' : '表名不含前缀 ' . $prefix . '，带了也会自动剥掉';

        return '清空数据表（两段式写操作，高危）：删除指定表的全部记录，如「清空当前列表的登录日志」。'
            . '先 plan 返回影响范围（表名、行数、删除模式）供用户确认；'
            . '用户确认后再携带 plan_id 并以 apply=true 调用，此时会先把整表数据备份到 runtime/backup/db/ 再执行。'
            . '禁止清空框架关键表（管理员/权限/配置/插件注册）。' . $tip . '。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'table'   => ['type' => 'string', 'description' => '表名（不含前缀，如 login_log；带前缀也会自动剥掉）'],
                'mode'    => ['type' => 'string', 'description' => '清空方式：delete（默认，返回真实影响行数）或 truncate（更快、不可回滚）'],
                'plan_id' => ['type' => 'string', 'description' => 'apply 阶段必填，由 plan 阶段返回'],
                'apply'   => ['type' => 'boolean', 'description' => '是否执行；缺省或 false 表示仅 plan 预览'],
            ],
            'required'   => [],
        ];
    }

    public function execute(array $params): string
    {
        $service = new DbClearService();
        $result  = !empty($params['apply'])
            ? $service->apply((string) ($params['plan_id'] ?? ''))
            : $service->plan($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
