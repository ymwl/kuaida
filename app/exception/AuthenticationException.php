<?php
declare(strict_types=1);

namespace app\exception;

/**
 * 认证异常
 * 用于处理用户未登录、Token过期、权限不足等
 */
class AuthenticationException extends \RuntimeException
{
    public function __construct(string $message = '认证失败，请重新登录', int $code = 401, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
