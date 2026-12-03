<?php
// 事件定义文件
return [
    'bind'      => [
    ],

    'listen'    => [
        'AppInit'          => [],
        'HttpRun'          => [],
        'HttpEnd'          => [],
        'LogLevel'         => [],
        'LogWrite'         => [],
        // 日志落盘前脱敏：日志目录在站点根被暴露时可被直接下载，不能出现明文密码与密钥
        'think\event\LogWrite' => [\app\service\LogMask::class],
        // 插件生命周期事件
        'AddonInstalled'   => [],
        'AddonUninstalled' => [],
        'AddonEnabled'     => [],
        'AddonDisabled'    => [],
    ],

    'subscribe' => [
    ],
];
