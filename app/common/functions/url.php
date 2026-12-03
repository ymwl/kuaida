<?php
/**
 * 生成URL地址（直接使用框架 url()，不做路径改写）
 * @param string $path 路由路径
 * @param array $vars URL变量
 * @param bool|string $suffix URL后缀
 * @param bool|string $domain 域名
 * @return string 生成的URL地址
 */
function myurl(string $path = '', array $vars = [], $suffix = true, $domain = false): string {
    return (string)url($path,$vars,$suffix,$domain);
}

/**
 * 返回附件的真实地址
 * @param string $path 附件相对路径
 * @return string 处理后的附件地址
 */
function attrUrl(string $path): string {
    if(strpos($path,'/')===0){
        $path=__MY_PUBLIC__.$path;
    }
    return $path;

}

use think\helper\Str;

/**
 * 拼接域名和资源路径，生成完整URL
 * @param string $domain 域名前缀，为空时自动获取当前域名
 * @param string $url 资源路径
 * @return string 完整的资源URL
 */
function real_resourse(string $domain, string $url): string {

    // 已经是绝对 URL，直接返回
    if(Str::startsWith($url, 'http://') || Str::startsWith($url, 'https://')){
        return $url;
    }
    //   增加如果后台没有设置$domain，就获取当前访问域名和协议
    $domain=empty($domain)?request()->domain():$domain;
    return rtrim($domain, '/').'/'.ltrim(attrUrl($url), '/');
}
