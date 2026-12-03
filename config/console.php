<?php
// +----------------------------------------------------------------------
// | 控制台配置
// +----------------------------------------------------------------------
return [
    'commands' => [
        'app\admin\command\Curd',
        'app\admin\command\AddonPack',
        'app\admin\command\Min',
        'app\common\command\DocCheck',
        'app\common\command\AuthCheck',
    ],
];
