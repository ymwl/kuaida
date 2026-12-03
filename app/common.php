<?php
// 公共函数库 - 模块化加载
// 自动加载 common/functions 目录下的所有函数文件
foreach (glob(__DIR__ . '/common/functions/*.php') as $_fhx_func_file) {
    require_once $_fhx_func_file;
}

// 字符集初始化：原先由 vendor/voku/portable-utf8/bootstrap.php 在每个请求强制完成。
// 那个 bootstrap 会无条件载入 456.7 KB 的 UTF8.php，已由 extend/tools/lazy_voku.php
// 从 composer autoload 清单摘除；这里补回等效初始化，不依赖各台机器 php.ini 的取值。
ini_set('default_charset', 'UTF-8');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}
if (function_exists('mb_regex_encoding')) {
    mb_regex_encoding('UTF-8');
}
