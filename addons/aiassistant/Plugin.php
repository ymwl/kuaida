<?php
namespace addons\aiassistant;

use think\Addons;

/**
 * AI快搭助手 插件主类
 *
 * 定位：后台 AI 快速搭站助手（对话式）。建模与改代码是主要能力——通过工具完成
 * 建表 / 加字段 / 生成后台 CRUD / 注册菜单 / 改代码，写操作一律先 plan 预览、人工确认后执行。
 *
 * 它与"生成的产物"是两套生命周期——生成的业务表、addons/{其它插件}/ 目录、
 * 菜单等都属于各自独立的插件/表，本插件的卸载绝不能回收它们。
 */
class Plugin extends Addons
{
    /** 前台中间件的归属签名（卸载时以此判定 addons/middleware.php 是否为我方所写） */
    private const FRONT_MIDDLEWARE_SIGNATURE = 'aiassistant-front-middleware';

    /**
     * 插件安装方法
     *
     * 附带：把前台注入中间件投放到 addons/middleware.php（框架预留给 index 应用的
     * route 组中间件插口）。目标已存在时不动，避免覆盖用户自有实现。
     *
     * @return bool
     */
    public function install()
    {
        $target = $this->app->getRootPath() . 'addons' . DIRECTORY_SEPARATOR . 'middleware.php';
        $dist   = __DIR__ . DIRECTORY_SEPARATOR . 'front-middleware.dist.php';
        if (!is_file($target) && is_file($dist)) {
            @copy($dist, $target);
        }

        return true;
    }

    /**
     * 插件卸载方法
     *
     * 重要：这里只回收"AI 快搭助手本身"（面板控制器/服务/工具类由 file_map
     * 原路移回、菜单由插件体系按 plugin 标记删除）。严禁删除本助手以往生成
     * 出来的业务数据表、addons/ 下的插件目录或 auth_rule 菜单——那些产物属于
     * 其它插件/表的独立生命周期，卸载本助手不应影响它们（"卸载即保留"）。
     *
     * 附带：回收我方投放的 addons/middleware.php（仅当内容含归属签名；用户自写的
     * 中间件文件不动）。分发到项目里的 FrontAssistantInjector 由 file_map 原路移回，
     * 即使本文件残留，也会因 class_exists 为假而自动降级为 no-op。
     *
     * @return bool
     */
    public function uninstall()
    {
        $target = $this->app->getRootPath() . 'addons' . DIRECTORY_SEPARATOR . 'middleware.php';
        if (is_file($target)) {
            $content = (string) @file_get_contents($target);
            if (strpos($content, self::FRONT_MIDDLEWARE_SIGNATURE) !== false) {
                @unlink($target);
            }
        }

        return true;
    }

    /**
     * 插件启用方法
     * @return bool
     */
    public function enabled()
    {
        return true;
    }

    /**
     * 插件禁用方法
     * @return bool
     */
    public function disabled()
    {
        return true;
    }

    /**
     * 后台页尾钩子：输出悬浮面板的加载脚本
     *
     * 触发点是 app/admin/view/layout/default.html 里 {__CONTENT__} 之后的那行
     * {:hook('admin_page_end')}，所有继承后台基控制器的页面都会走到。宿主只在
     * 模板里留这一个口子，插件不再往模板文件里插代码，卸载后也不会残留空 <script>。
     *
     * 跳过没装/停用由框架兜底：Service::autoload() 只把 info.json 里 install 与
     * status 同时非空的插件方法登记成钩子，停用后这里根本不会被调到。
     *
     * @return string 有权限时返回加载脚本，否则返回空串
     */
    public function admin_page_end()
    {
        // 与后端拦截同一套判据：超管全放行，其余看所在管理组有没有勾 aiassistant.index/index
        if (auth('aiassistant.index/index') !== 1) {
            return '';
        }
        // 再叠加插件配置「允许使用的管理组」，避免图标点开只回一句「您无此操作权限」
        if (function_exists('get_addons_config_value')) {
            $allowGroup = get_addons_config_value('aiassistant', 'allow_group_id', 1);
            $allowGroup = ($allowGroup === null || $allowGroup === '') ? 1 : (int) $allowGroup;
            $admin      = session('admin');
            $group      = (int) (is_array($admin) ? ($admin['group_id'] ?? 0) : 0);
            if ($allowGroup > 0 && $group !== $allowGroup) {
                return '';
            }
        }

        return <<<'HTML'
<script>(function(){if(window.__AI_ASSISTANT_FLOAT_LOADED__){return;}window.__AI_ASSISTANT_FLOAT_LOADED__=1;var c=window.CONFIG||{};window.AIASSISTANT_BOOT={apiBase:c.MODULEURL||'',publicBase:c.MY_PUBLIC||'',surface:'admin',module:c.MODULE||'',controller:c.CONTROLLER||'',action:c.ACTION||'',jspath:c.JSPATH||''};var d=document,s=d.createElement('script');s.src=(window.AIASSISTANT_BOOT.publicBase||'')+'/static/admin/js/aiassistant/floating.js';s.async=true;d.head.appendChild(s);})();</script>
HTML;
    }
}
