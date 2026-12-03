<?php
// +----------------------------------------------------------------------
// |符号象快搭
// +----------------------------------------------------------------------
// | Copyright (c) 2011~2099 http://fhy.laikephp.com All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( https://opensource.org/licenses/mit-license.php )
// +----------------------------------------------------------------------
// | Author: QQ3623820285
// +----------------------------------------------------------------------

define('IS_ROOT_ACCESS', true);


// 引入公共入口文件
require './vendor/autoload.php';

// 执行HTTP应用并响应
$http = (new \think\App())->http;
$response = $http->name('install')->run();
$response->send();
$http->end($response);