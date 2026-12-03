<?php

declare(strict_types=1);

namespace app\service\ai;

/**
 * 前台页面注入器：给「已登录管理员」访问的前台页面注入 AI 快搭助手悬浮图标。
 *
 * 由 addons/middleware.php（think8-addons 预留给 index 应用的 route 组中间件）调用，
 * 在响应体 </body> 前插入一段 loader：
 *   1. 写入 window.AIASSISTANT_BOOT（apiBase / surface=front / publicBase）；
 *   2. 动态加载 /static/admin/js/aiassistant/floating.js。
 *
 * 权限边界（逐条从严）：
 *   - 插件必须已安装且启用；
 *   - 配置 inject_front=1；
 *   - 访客必须是已登录的后台管理员（前后台共用 FHX_SESSID 会话）；
 *   - inject_front_group_id>0 时还需 group_id 匹配；
 *   - 只处理 text/html 响应，且响应体含 </body>。
 *
 * 任何异常都不得影响前台页面（调用方 addons/middleware.php 已兜底 try/catch）。
 */
final class FrontAssistantInjector
{
    /** 幂等标记（同一响应只注入一次） */
    public const MARKER = 'aiassistant-front-inject';

    /**
     * @param \think\Request  $request
     * @param \think\Response $response
     * @return \think\Response
     */
    public static function inject($request, $response)
    {
        if (!($response instanceof \think\Response)) {
            return $response;
        }

        $contentType = (string) $response->getHeader('content-type');
        if ($contentType !== '' && stripos($contentType, 'text/html') === false) {
            return $response;
        }

        // 先判登录：前台绝大多数请求是匿名访客，这一条就能挡掉，省掉后面的插件配置读取
        // （仅对已登录管理员注入，前台与后台共用同一个 session）
        $admin = session('admin');
        if (empty($admin['admin_id'])) {
            return $response;
        }

        // 插件必须已安装且启用
        $info = function_exists('get_addons_info') ? get_addons_info('aiassistant') : [];
        if (empty($info['status']) || empty($info['install'])) {
            return $response;
        }

        $config = static function (string $key, $default) {
            return function_exists('get_addons_config_value')
                ? get_addons_config_value('aiassistant', $key, $default)
                : $default;
        };

        if ((int) $config('inject_front', 1) !== 1) {
            return $response;
        }

        $allowGroup = (int) $config('inject_front_group_id', 0);
        if ($allowGroup > 0 && (int) ($admin['group_id'] ?? 0) !== $allowGroup) {
            return $response;
        }

        $html = $response->getContent();
        if (!is_string($html) || $html === '' || stripos($html, '</body>') === false) {
            return $response;
        }
        if (strpos($html, self::MARKER) !== false) {
            return $response;
        }

        // 后台接口根地址：配置优先，缺省用「当前域名 + /admin.php」
        $apiBase = trim((string) $config('admin_base_url', ''));
        if ($apiBase === '') {
            $host = (string) $request->host();
            if ($host === '') {
                return $response;   // 无 Host 的非常规请求：宁可不注入，也不产出坏地址
            }
            $apiBase = ((string) $request->scheme() ?: 'http') . '://' . $host . '/admin.php';
        }

        $boot = json_encode([
            'apiBase'    => $apiBase,
            'publicBase' => defined('__MY_PUBLIC__') ? __MY_PUBLIC__ : '',
            'surface'    => 'front',
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $snippet = '<!-- ' . self::MARKER . " -->\n"
            . '<script>(function(){window.AIASSISTANT_BOOT=' . $boot . ';'
            . 'if(window.__AI_ASSISTANT_FLOAT_LOADED__){return;}window.__AI_ASSISTANT_FLOAT_LOADED__=1;'
            . 'var d=document,s=d.createElement("script");'
            . 's.src=(window.AIASSISTANT_BOOT.publicBase||"")+"/static/admin/js/aiassistant/floating.js";'
            . 's.async=true;d.head.appendChild(s);})();</script>'
            . "\n</body>";

        return $response->content((string) preg_replace('/<\/body>/i', $snippet, $html, 1));
    }
}
