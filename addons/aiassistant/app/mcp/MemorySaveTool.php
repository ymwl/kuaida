<?php
declare(strict_types=1);

namespace app\mcp;

use app\service\ai\MemoryStore;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 保存长期记忆（站内助手专用，不注册到 MCP 服务）
 *
 * 只在管理员明确说「记住…」时调用；写入的记录只属于当前管理员，
 * 下一轮对话开始时会按相关度挑几条拼进系统提示词作背景参考。
 */
class MemorySaveTool implements ToolInterface
{
    public function __construct(private int $adminId = 0)
    {
    }

    public function getName(): string
    {
        return 'memory_save';
    }

    public function getDescription(): string
    {
        return '保存一条跨会话长期记忆，只属于当前管理员本人。仅在用户明确要求「记住…」「以后都…」时调用，一次只存一条；'
            . '内容写成一句能独立读懂的话（如「开票必须带税号」「客户编号统一 8 位数字」）。'
            . '不要保存：一次性任务细节、临时数据、密码密钥等敏感信息、他人的信息、大段代码。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'content'  => [
                    'type'        => 'string',
                    'description' => '记忆内容，一句能独立读懂的话，不超过 500 字',
                ],
                'keywords' => [
                    'type'        => 'string',
                    'description' => '用于以后匹配的关键词，逗号分隔，最多 8 个（如「开票,税号」）',
                ],
            ],
            'required'   => ['content'],
        ];
    }

    public function execute(array $params): string
    {
        $result = (new MemoryStore())->save(
            $this->adminId,
            (string) ($params['content'] ?? ''),
            (string) ($params['keywords'] ?? ''),
            'tool'
        );

        return (string) json_encode($result, JSON_UNESCAPED_UNICODE);
    }
}
