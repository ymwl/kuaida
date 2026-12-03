<?php

declare(strict_types=1);

namespace app\mcp;

/**
 * 工具业务失败：执行不下去了就抛它，不要再 return ['error' => ...]。
 *
 * 两条调用通道都把它当失败处理，但方式不同：
 *  - 外部 MCP 客户端：Server 捕获后回 result.isError = true，正文进模型上下文，
 *    模型能看到原因并自行改参数重试；
 *  - 站内 AI 助手：AiAgent 捕获后仍回 {"error": ...} 给模型（与原来的返回形态一致），
 *    并把它记进「同一调用反复失败」名单，避免模型拿同样参数反复烧 token。
 *
 * $retryable 只给「同参数重试有意义」的失败用：外部依赖的临时故障（网络错误、限流、
 * HTTP 5xx）、以及前置条件可被其它工具补齐的情况（先生成页面/建表，再回来调同一个工具）。
 * 这类失败不登记进站内助手的短路名单。
 */
class ToolFailure extends \RuntimeException
{
    public function __construct(string $message, private bool $retryable = false)
    {
        parent::__construct($message);
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
