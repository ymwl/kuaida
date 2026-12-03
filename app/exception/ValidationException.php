<?php
declare(strict_types=1);

namespace app\exception;

/**
 * 数据验证异常
 * 用于处理用户输入验证失败、参数格式错误等
 */
class ValidationException extends \RuntimeException
{
    /**
     * 验证错误列表
     * @var array
     */
    protected array $errors;

    public function __construct(string $message = '数据验证失败', array $errors = [], int $code = 422, ?\Throwable $previous = null)
    {
        $this->errors = $errors;
        parent::__construct($message, $code, $previous);
    }

    /**
     * 获取验证错误列表
     * @return array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
