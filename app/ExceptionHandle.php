<?php
namespace app;

use app\exception\AuthenticationException;
use app\exception\BusinessException;
use app\exception\ValidationException;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\Handle;
use think\exception\HttpException;
use think\exception\HttpResponseException;
use think\exception\ValidateException;
use think\Response;
use Throwable;

/**
 * 应用异常处理类
 */
class ExceptionHandle extends Handle
{
    /**
     * 不需要记录信息（日志）的异常类列表
     * @var array
     */
    protected $ignoreReport = [
        HttpException::class,
        HttpResponseException::class,
        ModelNotFoundException::class,
        DataNotFoundException::class,
        ValidateException::class,
        AuthenticationException::class,
    ];

    /**
     * 记录异常信息（包括日志或者其它方式记录）
     *
     * 线上（APP_DEBUG=false）框架默认只记 "[代码]消息" 两个字段，排查时看不出
     * 是哪个页面、请求了什么。这里补上请求现场：请求方法、完整地址、控制器/操作、
     * 异常文件行号、脱敏后的 GET/POST，便于事后定位。
     *
     * @access public
     * @param  Throwable $exception
     * @return void
     */
    public function report(Throwable $exception): void
    {
        if ($this->isIgnoreReport($exception)) {
            return;
        }

        try {
            $this->app->log->record($this->buildReportLog($exception), 'error');
        } catch (Throwable $e) {
            // 增强记录失败时退回框架默认行为，避免影响异常处理本身
            parent::report($exception);
        }
    }

    /**
     * 拼接带请求上下文的异常日志
     *
     * @param Throwable $exception
     * @return string
     */
    protected function buildReportLog(Throwable $exception): string
    {
        $request = $this->app->request;

        // 地址里可能带 token 等敏感参数，一并脱敏
        $url = preg_replace(
            '/([?&](?:token|__token__|access_token|password|pwd|secret|key)=)[^&#]*/i',
            '$1***',
            $request->url(true)
        );

        $log = sprintf(
            '[%s]%s | %s %s | %s/%s | ip=%s | %s:%d',
            $this->getCode($exception),
            $this->getMessage($exception),
            $request->method(),
            $url,
            $request->controller() ?: '-',
            $request->action() ?: '-',
            $request->ip(),
            $exception->getFile(),
            $exception->getLine()
        );

        $log .= ' | GET=' . $this->dumpRequestData($request->get());
        $log .= ' | POST=' . $this->dumpRequestData($request->post());

        // 与框架 log.record_trace 开关保持兼容，需要时打开即可追调用链
        if ($this->app->config->get('log.record_trace')) {
            $log .= PHP_EOL . $exception->getTraceAsString();
        }

        return $log;
    }

    /**
     * 请求参数转成一行文本：敏感字段脱敏、数组折叠、超长截断
     *
     * @param array $data
     * @return string
     */
    protected function dumpRequestData(array $data): string
    {
        $sensitive = [
            'password', 'pwd', 'passwd', 'old_password', 'new_password',
            'repassword', 'confirm_password', 'token', '__token__', 'secret', 'key',
        ];

        foreach ($data as $field => $value) {
            if (in_array(strtolower((string)$field), $sensitive, true)) {
                $data[$field] = '***';
            } elseif (is_array($value)) {
                $data[$field] = '[array]';
            }
        }

        $text = json_encode($data, 320);
        if ($text === false) {
            return '[无法序列化]';
        }

        // 富文本、图片等大字段会把日志撑爆，统一截断
        if (strlen($text) > 2000) {
            $text = function_exists('mb_substr')
                ? mb_substr($text, 0, 2000, 'UTF-8')
                : substr($text, 0, 2000);
            $text .= '...(已截断)';
        }

        return $text;
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @access public
     * @param \think\Request   $request
     * @param Throwable $e
     * @return Response
     */
    public function render($request, Throwable $e): Response
    {
        // 处理自定义业务异常
        if ($e instanceof BusinessException) {
            return json([
                'code' => $e->getCode(),
                'msg'  => $e->getMessage(),
                'data' => $e->getData(),
            ]);
        }

        if ($e instanceof ValidationException) {
            return json([
                'code' => $e->getCode(),
                'msg'  => $e->getMessage(),
                'data' => ['errors' => $e->getErrors()],
            ]);
        }

        if ($e instanceof AuthenticationException) {
            if ($request->isAjax()) {
                return json([
                    'code' => $e->getCode(),
                    'msg'  => $e->getMessage(),
                    'data' => [],
                ]);
            }
            return redirect((string)url('/admin/login/index'));
        }

        // 正常响应中断（redirect、带响应的 abort）不是错误，交回框架处理
        if ($e instanceof HttpResponseException) {
            return parent::render($request, $e);
        }

        // 设计版（APP_DEBUG 关）不把框架报错页回给访客：
        // 404 给「页面不存在」，其余给「服务器出了点小问题」，都不带堆栈、文件名与框架版本；
        // 接口与异步请求回 JSON，避免前端把整页 HTML 当数据解析。
        // 调试模式不做任何拦截，仍由框架输出详细错误。
        if (!$this->app->isDebug()) {
            return $this->renderFriendlyError($request, $e);
        }

        // 其他错误交给系统处理
        return parent::render($request, $e);
    }

    /**
     * 生成对访客友好的错误响应（仅在非调试模式下使用）
     *
     * 状态码保留异常本身的语义（404、500 等），页面内容不出现任何内部细节。
     *
     * @param \think\Request $request
     * @param Throwable $e
     * @return Response
     */
    protected function renderFriendlyError($request, Throwable $e): Response
    {
        $status = $e instanceof HttpException ? (int)$e->getStatusCode() : 500;
        // 框架内部偶尔抛出 3xx/1xx 之类的异常码，不能当页面状态码用
        if ($status < 400 || $status > 599) {
            $status = 500;
        }
        $isNotFound = 404 === $status;

        if ($this->wantsJsonResponse($request)) {
            return json([
                'code' => 0,
                'msg'  => $isNotFound ? '请求的页面不存在' : '服务器出了点小问题，请稍后重试',
                'data' => [],
            ], $status);
        }

        return Response::create($this->buildErrorPage($status, $isNotFound), 'html', $status);
    }

    /**
     * 判断请求方要的是否是 JSON
     *
     * 三种情况：异步请求（后台表格、弹窗）、接口应用、明确声明只收 JSON。
     *
     * @param \think\Request $request
     * @return bool
     */
    protected function wantsJsonResponse($request): bool
    {
        if ($request->isAjax() || $request->isJson()) {
            return true;
        }
        if (0 === strpos((string)$request->header('accept'), 'application/json')) {
            return true;
        }
        try {
            $appName = (string)$this->app->http->getName();
        } catch (Throwable $e) {
            $appName = '';
        }
        return 'api' === $appName;
    }

    /**
     * 拼错误页面 HTML
     *
     * 不经过模板引擎：异常发生时可能正是模板、数据库出问题，静态 HTML 才能保证页面出得来。
     * 站点名称读不到时回退为「系统」，不因为读不到配置让错误页再报错。
     *
     * @param int  $status     页面状态码
     * @param bool $isNotFound 是否 404
     * @return string
     */
    protected function buildErrorPage(int $status, bool $isNotFound): string
    {
        $siteName = '';
        try {
            $siteName = (string)setting('name', '');
        } catch (Throwable $e) {
            $siteName = '';
        }
        $siteName = $siteName !== '' ? htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') : '系统';

        if ($isNotFound) {
            $code  = '404';
            $title = '页面不存在';
            $desc  = '你要找的页面可能已经被删除，或者地址输错了。回到首页再找找看。';
            $retry = '';
        } else {
            $code  = (string)$status;
            $title = '服务器出了点小问题';
            $desc  = '刚才的操作没有完成。稍等片刻再试一次；如果一直这样，请联系系统管理员。';
            $retry = '<a class="btn btn-ghost" href="javascript:location.reload()">刷新重试</a>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex,nofollow" />
<title>{$code} · {$title}</title>
<style>
    * { -webkit-box-sizing: border-box; box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "Microsoft YaHei", "PingFang SC", Arial, sans-serif;
        background: #f6f8fb; color: #16233a; line-height: 1.8;
        min-height: 100vh; padding: 24px;
        display: -webkit-box; display: flex;
        -webkit-box-align: center; align-items: center;
        -webkit-box-pack: center; justify-content: center;
        -webkit-font-smoothing: antialiased;
    }
    .box {
        width: 100%; max-width: 520px; background: #fff;
        border: 1px solid #e8edf5; border-radius: 16px;
        padding: 44px 36px; text-align: center;
        box-shadow: 0 8px 30px rgba(16, 24, 40, .06);
    }
    .code { font-size: 56px; font-weight: 800; letter-spacing: 2px; color: #1d4ed8; line-height: 1.1; }
    h1 { margin: 14px 0 10px; font-size: 20px; }
    p { margin: 0 0 26px; font-size: 14.5px; color: #5a6b85; }
    .btn {
        display: inline-block; padding: 10px 26px; border-radius: 8px;
        background: #1d4ed8; color: #fff; font-size: 14px; text-decoration: none;
    }
    .btn:hover { background: #1740b6; }
    .btn + .btn { margin-left: 10px; }
    .btn-ghost { background: #eef4ff; color: #1d4ed8; }
    .btn-ghost:hover { background: #e0eaff; }
    .site { margin-top: 30px; padding-top: 18px; border-top: 1px solid #eef1f6; font-size: 12px; color: #a9b5c6; }
    @media (max-width: 480px) { .box { padding: 32px 22px; } .code { font-size: 44px; } }
</style>
</head>
<body>
<div class="box">
    <div class="code">{$code}</div>
    <h1>{$title}</h1>
    <p>{$desc}</p>
    <a class="btn" href="/">返回首页</a>{$retry}
    <div class="site">{$siteName}</div>
</div>
</body>
</html>
HTML;
    }
}
