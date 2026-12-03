<?php
declare(strict_types=1);

namespace app\exception;

use app\ExceptionHandle;
use Throwable;

class FhxExceptionHandle extends ExceptionHandle
{

    /**
     * 收集调试模式异常数据
     * @access protected
     * @param Throwable $exception
     * @return array
     */
    protected function getDebugMsg(Throwable $exception): array
    {
        // 本方法只在调试模式下被调用（父类先按 isDebug() 分流到 getDebugMsg / getDeployMsg），
        // 所以这里不能再判断“非调试模式”：那样写出来的分支永远不会执行。
        // 生产环境对外的提示语由 app.show_error_msg / app.error_message 控制，见 config/app.php。
        $traces        = [];
        $nextException = $exception;

        do {
            $traces[] = [
                'name'    => $nextException::class,
                'file'    => $nextException->getFile(),
                'line'    => $nextException->getLine(),
                'code'    => $this->getCode($nextException),
                'message' => $this->getMessage($nextException),
                'trace'   => $nextException->getTrace(),
                'source'  => $this->getSourceCode($nextException),
            ];
        } while ($nextException = $nextException->getPrevious());

        return [
            'code'    => $this->getCode($exception),
            'msg' => $this->getMessage($exception),
            'traces'  => $traces,
            /*'datas'   => $this->getExtendData($exception),
            'tables'  => [
                'GET Data'            => $this->app->request->get(),
                'POST Data'           => $this->app->request->post(),
                'Files'               => $this->app->request->file(),
                'Cookies'             => $this->app->request->cookie(),
                'Session'             => $this->app->exists('session') ? $this->app->session->all() : [],
                'Server/Request Data' => $this->app->request->server(),
            ],*/
        ];
    }
}