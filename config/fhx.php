<?php

return [
    'api_domain'=>'https://cloud.laikephp.com',
    //接口地址
    'api_login_url'=>'/api/v2/token/build',

    // 记住密码Cookie有效期（秒）
    'remember_username_ttl' => 315360000, // 用户名记住时间, 默认10年
    'remember_token_ttl'    => 365 * 86400, // 免密登录token有效期, 默认30天

    // 跨站请求伪造防护（app/admin/middleware/CsrfCheck.php）
    'csrf' => [
        // observe=只记录不拦截（观察期）；strict=校验不通过即拒绝
        'mode'            => 'strict',
        // 令牌缺失时是否因「来源是本站」而放行。已关闭：同源不代表写请求是本站页面自己发的，
        // 后台写操作一律要求带令牌（jQuery 全局补头、WebUploader 与富文本上传已各自补）
        'origin_fallback' => false,
        // 是否写校验日志
        'log'             => true,
    ],

];


