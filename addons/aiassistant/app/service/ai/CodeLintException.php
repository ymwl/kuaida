<?php

declare(strict_types=1);

namespace app\service\ai;

/**
 * 改代码落盘后语法校验失败（文件已自动还原、未落盘）。
 *
 * 携带出错行上下文交给模型按行重写；同一文件最多自动重试 MAX_RETRIES 次，
 * 由 AiAgent 计数与拦截（对外 MCP 调用由客户端自行控制次数）。
 */
class CodeLintException extends \RuntimeException
{
    /** 同一文件允许的自动重试次数 */
    public const MAX_RETRIES = 2;

    public function __construct(
        string $message,
        private string $target = '',
        private string $lint = '',
        private string $excerpt = ''
    ) {
        parent::__construct($message);
    }

    /** 项目相对路径 */
    public function file(): string
    {
        return $this->target;
    }

    /** 语法检查工具原始输出 */
    public function lint(): string
    {
        return $this->lint;
    }

    /** 出错行附近片段（带行号） */
    public function excerpt(): string
    {
        return $this->excerpt;
    }
}
