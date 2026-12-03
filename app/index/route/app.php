<?php
//QQ3623820285
use think\facade\Route;


// 插件前台地址由框架统一注册，本项目不使用旧版 /plugins 分发：
// 原生地址 /addons/{插件}/{控制器}/{操作}（vendor/ymwl/think8-addons/src/addons/Service.php::boot()，仅 index 应用）；
// 伪静态短地址来自 config/addons.php 的 route 表，生成端统一用 addon_url()。


