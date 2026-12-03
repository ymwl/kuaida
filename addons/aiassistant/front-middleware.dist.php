<?php

/**
 * think8-addons 插件公共中间件（仅对 index 前台应用生效）
 *
 * 签名标记：aiassistant-front-middleware（卸载时以此判定文件归属，勿删本行）
 *
 * 框架在 index 应用启动时执行：middleware->import(include 本文件, 'route')，
 * 因此本文件必须 return 一个「中间件数组」，元素可以是类名或闭包。
 *
 * 当前用途：给已登录管理员访问的前台页面注入 AI 助手悬浮图标
 * （注入器见 app\service\ai\FrontAssistantInjector，它自带全部权限判定）。
 *
 * 安装时由 AI助手 插件的 Plugin::install() 从 front-middleware.dist.php 复制到
 * addons/middleware.php（已存在则不覆盖）；卸载时按签名标记回收。
 *
 * 安全约定：
 * - 本中间件包住所有前台请求，任何异常都必须吞掉并原样返回响应，绝不能让 AI 注入拖垮前台；
 * - 注入器类随 aiassistant 插件分发，插件卸载后 class_exists 为假 → 自动降级为 no-op；
 * - 不使用本功能时，删除本文件即可（框架以 is_file 判定，删除后完全无效）。
 */
return [
    function ($request, \Closure $next) {
        $response = $next($request);

        try {
            if (class_exists('\app\service\ai\FrontAssistantInjector')) {
                return \app\service\ai\FrontAssistantInjector::inject($request, $response);
            }
        } catch (\Throwable $e) {
            // 静默降级：注入失败不影响前台页面
        }

        return $response;
    },
];
