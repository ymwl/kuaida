<?php
declare (strict_types = 1);

namespace app\admin\middleware;

use Closure;
use think\facade\Log;
use think\Request;
use think\Response;

/**
 * 跨站请求伪造（CSRF）校验
 *
 * 解决的问题：管理员已登录时，外部网页借浏览器自动携带的登录凭证，
 * 在后台执行他本人没有点过的写操作（加管理员、改密码、删数据等）。
 *
 * 规则：
 *   1. 只校验「已登录 + 写请求（POST/PUT/DELETE/PATCH）」，读请求与未登录请求放行；
 *   2. 令牌取值顺序：请求头 X-CSRF-TOKEN → 表单 __token__ → 网址参数 token（富文本上传用）；
 *   3. 令牌是会话级固定值（csrf_token()），校验通过不销毁，多标签页与并发请求互不干扰；
 *   4. 令牌不符即视为非法请求；是否「来源是本站就放行」由 config('fhx.csrf.origin_fallback') 控制，默认关闭；
 *   5. 拦截力度由 config('fhx.csrf.mode') 控制：observe 只记录、strict 直接拒绝。
 */
class CsrfCheck
{
    /**
     * 不做校验的路径前缀（登录页自带表单令牌校验，见 Login::index()）
     *
     * @var array
     */
    protected $except = ['login'];

    /**
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->needCheck($request)) {
            return $next($request);
        }

        $token  = $this->tokenFrom($request);
        $expect = (string) $request->session('csrf_token', '');

        if ('' !== $token && '' !== $expect && hash_equals($expect, $token)) {
            return $next($request);
        }

        if (config('fhx.csrf.origin_fallback', false) && $this->isSameOrigin($request)) {
            $this->log($request, 'same-origin-fallback', $token);
            return $next($request);
        }

        $mode = (string) config('fhx.csrf.mode', 'observe');
        $this->log($request, 'strict' === $mode ? 'rejected' : 'observed', $token);

        if ('strict' === $mode) {
            return $this->deny($request);
        }

        return $next($request);
    }

    /**
     * 是否需要校验：写请求 + 已登录 + 不在豁免名单
     *
     * @param Request $request
     * @return bool
     */
    protected function needCheck(Request $request): bool
    {
        if (!in_array(strtoupper($request->method()), ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
            return false;
        }

        if ($this->isExcept($request)) {
            return false;
        }

        // 未登录请求由权限层处理，这里只拦「已登录状态下被外部网页借用」的写操作
        return !empty($request->session('admin'));
    }

    /**
     * 是否命中豁免路径（前缀匹配，按段比较）
     *
     * @param Request $request
     * @return bool
     */
    protected function isExcept(Request $request): bool
    {
        $path = strtolower(trim((string) $request->pathinfo(), '/'));
        foreach ($this->except as $prefix) {
            if ($path === $prefix || 0 === strpos($path, $prefix . '/')) {
                return true;
            }
        }
        return false;
    }

    /**
     * 从请求中取令牌：请求头 → 表单字段 → 网址参数
     *
     * @param Request $request
     * @return string
     */
    protected function tokenFrom(Request $request): string
    {
        $token = (string) $request->header('X-CSRF-TOKEN', '');
        if ('' === $token) {
            $token = (string) $request->post('__token__', '');
        }
        if ('' === $token) {
            $token = (string) $request->get('token', '');
        }
        return trim($token);
    }

    /**
     * 请求来源是否本站（Origin 优先，缺失时看 Referer）
     *
     * @param Request $request
     * @return bool
     */
    protected function isSameOrigin(Request $request): bool
    {
        $host = strtolower(preg_replace('/:\d+$/', '', (string) $request->host()));
        if ('' === $host) {
            return false;
        }

        $origin  = strtolower((string) $request->header('origin', ''));
        $referer = (string) $request->header('referer', '');
        $source  = '';

        if ('' !== $origin && 'null' !== $origin) {
            $source = (string) parse_url($origin, PHP_URL_HOST);
        } elseif ('' !== $referer) {
            $source = (string) parse_url($referer, PHP_URL_HOST);
        }

        return '' !== $source && strtolower($source) === $host;
    }

    /**
     * 拒绝响应：接口回 JSON，页面请求回纯文本
     *
     * @param Request $request
     * @return Response
     */
    protected function deny(Request $request): Response
    {
        $msg = '页面已过期，请刷新后重试';
        if ($request->isAjax() || $request->isJson() || '' !== (string) $request->header('X-Requested-With', '')) {
            return json(['code' => 0, 'msg' => $msg, 'data' => [], 'url' => '', 'wait' => 3], 419);
        }
        return Response::create($msg, 'html', 419);
    }

    /**
     * 记一条校验日志（便于观察期统计与事后追溯）
     *
     * @param Request $request
     * @param string  $result observed / rejected / same-origin-fallback
     * @param string  $token  实际收到的令牌（只记前 8 位）
     * @return void
     */
    protected function log(Request $request, string $result, string $token): void
    {
        if (!config('fhx.csrf.log', true)) {
            return;
        }

        Log::warning(sprintf(
            '[csrf] %s %s %s ip=%s token=%s origin=%s referer=%s',
            $result,
            strtoupper($request->method()),
            $request->url(),
            $request->ip(),
            '' === $token ? 'none' : substr($token, 0, 8) . '***',
            (string) $request->header('origin', '-'),
            (string) $request->header('referer', '-')
        ));
    }
}
