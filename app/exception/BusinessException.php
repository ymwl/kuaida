<?php
declare(strict_types=1);

namespace app\exception;

/**
 * 业务逻辑异常
 * 用于处理业务规则违反、数据状态不一致等业务层面的错误
 */
class BusinessException extends \RuntimeException
{
    /**
     * 错误数据
     * @var mixed
     */
    protected $data;

    public function __construct(string $message = '业务处理异常', int $code = 400, ?\Throwable $previous = null, $data = null)
    {
        $this->data = $data;
        parent::__construct($message, $code, $previous);
    }

    /**
     * 获取错误附带数据
     * @return mixed
     */
    public function getData()
    {
        return $this->data;
    }
}
