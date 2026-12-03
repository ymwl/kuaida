<?php
// +----------------------------------------------------------------------
// |符号象框架系统
// +----------------------------------------------------------------------
// | Copyright (c) 2011~2099 http://fhy.laikephp.com All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( https://opensource.org/licenses/mit-license.php )
// +----------------------------------------------------------------------
// | Author: QQ3623820285
// +----------------------------------------------------------------------
// [ 应用入口文件 ]
namespace think;
// [ 前端入口文件 ]
define('IS_ROOT_ACCESS', true);


if (!is_file(__DIR__ .'/config/install.lock')) {
    header("location:/install.php");
    exit;
}
// 引入公共入口文件
require './vendor/autoload.php';

// 执行HTTP应用并响应
$http = (new App())->http;
$response = $http->name('index')->run();
$response->send();
$http->end($response);

