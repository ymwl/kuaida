<?php
/**
 * HTML安全过滤，只保留白名单标签和属性
 * @param string $html 待过滤的HTML字符串
 * @return string 过滤后的安全HTML
 */
function safe_html(string $html): string {
    $elements = [
        'html'      =>  [],
        'body'      =>  [],
        'a'         =>  ['target', 'href', 'title', 'class', 'style'],
        'abbr'      =>  ['title', 'class', 'style'],
        'address'   =>  ['class', 'style'],
        'area'      =>  ['shape', 'coords', 'href', 'alt'],
        'article'   =>  [],
        'aside'     =>  [],
        'audio'     =>  ['autoplay', 'controls', 'loop', 'preload', 'src', 'class', 'style'],
        'b'         =>  ['class', 'style'],
        'bdi'       =>  ['dir'],
        'bdo'       =>  ['dir'],
        'big'       =>  [],
        'blockquote'=>  ['cite', 'class', 'style'],
        'br'        =>  [],
        'caption'   =>  ['class', 'style'],
        'center'    =>  [],
        'cite'      =>  [],
        'code'      =>  ['class', 'style'],
        'col'       =>  ['align', 'valign', 'span', 'width', 'class', 'style'],
        'colgroup'  =>  ['align', 'valign', 'span', 'width', 'class', 'style'],
        'dd'        =>  ['class', 'style'],
        'del'       =>  ['datetime'],
        'details'   =>  ['open'],
        'div'       =>  ['class', 'style'],
        'dl'        =>  ['class', 'style'],
        'dt'        =>  ['class', 'style'],
        'em'        =>  ['class', 'style'],
        'font'      =>  ['color', 'size', 'face'],
        'footer'    =>  [],
        'h1'        =>  ['class', 'style'],
        'h2'        =>  ['class', 'style'],
        'h3'        =>  ['class', 'style'],
        'h4'        =>  ['class', 'style'],
        'h5'        =>  ['class', 'style'],
        'h6'        =>  ['class', 'style'],
        'header'    =>  [],
        'hr'        =>  [],
        'i'         =>  ['class', 'style'],
        'img'       =>  ['src', 'alt', 'title', 'width', 'height', 'id', 'class'],
        'ins'       =>  ['datetime'],
        'li'        =>  ['class', 'style'],
        'mark'      =>  [],
        'nav'       =>  [],
        'ol'        =>  ['class', 'style'],
        'p'         =>  ['class', 'style'],
        'pre'       =>  ['class', 'style'],
        's'         =>  [],
        'section'   =>  [],
        'small'     =>  [],
        'span'      =>  ['class', 'style'],
        'sub'       =>  ['class', 'style'],
        'sup'       =>  ['class', 'style'],
        'strong'    =>  ['class', 'style'],
        'table'     =>  ['width', 'border', 'align', 'valign', 'class', 'style'],
        'tbody'     =>  ['align', 'valign', 'class', 'style'],
        'td'        =>  ['width', 'rowspan', 'colspan', 'align', 'valign', 'class', 'style'],
        'tfoot'     =>  ['align', 'valign', 'class', 'style'],
        'th'        =>  ['width', 'rowspan', 'colspan', 'align', 'valign', 'class', 'style'],
        'thead'     =>  ['align', 'valign', 'class', 'style'],
        'tr'        =>  ['rowspan', 'align', 'valign', 'class', 'style'],
        'tt'        =>  [],
        'u'         =>  [],
        'ul'        =>  ['class', 'style'],
        'video'     =>  ['autoplay', 'controls', 'loop', 'preload', 'src', 'height', 'width', 'class', 'style'],
        'embed'     =>  ['src', 'height','align', 'width', 'class', 'style','type','pluginspage','wmode','play','loop','menu','allowscriptaccess','allowfullscreen'],
        'source'    =>  ['src', 'type']
    ];
    $html = strip_tags($html,'<'.implode('><', array_keys($elements)).'>');
    $xml = new \DOMDocument();
    libxml_use_internal_errors(true);
    if (!strlen($html)){
        return '';
    }
    if ($xml->loadHTML('<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html)){
        foreach ($xml->getElementsByTagName("*") as $element){
            if (!isset($elements[$element->tagName])){
                $element->parentNode->removeChild($element);
            }else{
                for ($k = $element->attributes->length - 1; $k >= 0; --$k) {
                    if (!in_array($element->attributes->item($k) -> nodeName, $elements[$element->tagName])){
                        $element->removeAttributeNode($element->attributes->item($k));
                    }elseif (in_array($element->attributes->item($k) -> nodeName, ['href','src','style','background','size'])) {
                        $_keywords = ['javascript:','javascript.:','vbscript:','vbscript.:',':expression'];
                        $find = false;
                        foreach ($_keywords as $a => $b) {
                            if (false !== strpos(strtolower($element->attributes->item($k)->nodeValue),$b)) {
                                $find = true;
                            }
                        }
                        if ($find) {
                            $element->removeAttributeNode($element->attributes->item($k));
                        }
                    }
                }
            }
        }
    }
    $html = substr($xml->saveHTML($xml->documentElement), 12, -14);
    $html = strip_tags($html,'<'.implode('><', array_keys($elements)).'>');
    return $html;
}

/**
 * 后台鉴权，检查当前管理员是否有访问权限
 *
 * 判定统一走 AuthService::can()，与后端拦截是同一套代码：超管全放行、
 * 没登记节点按 $strict 处理、authopen=0 放行、否则看组内是否勾选。
 * 缓存也统一由 CacheService 管（admin_perm_* 与 auth_rule_info_*），改权限后 clearAuthCache 一并失效。
 * 模板里的 data-auth-xxx="{:auth('控制器/方法')}" 靠它决定按钮显不显示，
 * 默认必须严格——否则会出现「按钮看得见、点了报无权限」。
 *
 * @param string $uri 权限路径
 * @param bool $strict 严格模式：节点压根没配置时返回无权限（默认开启）
 * @return int 1=有权限 0=无权限
 */
function auth(string $uri, bool $strict = true ): int {
    if(!$uri)return 1;
    //未登录或会话里没有管理员编号：直接无权限，不必再查缓存
    $admin=session('admin');
    $adminId = (int)($admin['admin_id'] ?? 0);
    if($adminId <= 0)return 0;
    return \app\admin\service\AuthService::instance()->can($adminId, $uri, $strict) ? 1 : 0;
}

/**
 * 返回某个方法对应有权限的用户组ID列表
 * @param string $action 权限路径
 * @return string 用户组ID列表（逗号分隔），空操作返回空字符串
 */
function actiongroup(string $action): string {
    if(empty($action))return '';
    $group_ids='';
    $rule_id=\think\facade\Db::name('auth_rule')->where('href',$action)->value('id');
    if($rule_id){
        $group_ids=\think\facade\Db::name('auth_group')->field('group_concat(`id`) as group_ids')->whereRaw('FIND_IN_SET(:rules,`rules`) OR id=1',['rules'=>$rule_id])->find();

//        管理员组永远有审核权限
        if(!empty($group_ids['group_ids'])){
            $group_ids=$group_ids['group_ids'];
        }else{
            $group_ids='1';
        }
    }
    return $group_ids;
}

/**
 * XSS安全清理，自动识别富文本并净化
 * @param string|array $html 待清理的字符串或数组
 * @return string|array 清理后的数据
 */
function xss_clean($html)
{
    /* 空值直接返回 */
    if ($html === '' || $html === []) {
        return $html;
    }

    static $antiXss = null;
    if ($antiXss === null) {
        /* 第三方净化库缺失时降级为内置过滤，避免所有保存接口直接 500（类不存在） */
        if (!class_exists('\\voku\\helper\\AntiXSS')) {
            $antiXss = false;
        } else {
            /* portable-utf8 的每请求自检已移出 composer bootstrap（见 extend/tools/lazy_voku.php），
               真正要净化前补一次，保证 UTF8 的环境探测结果与改造前一致 */
            if (class_exists('\\voku\\helper\\UTF8')) {
                \voku\helper\UTF8::checkForSupport();
            }
            $antiXss = new \voku\helper\AntiXSS();
            /* 放行常用富文本标签 */
            $antiXss->removeEvilHtmlTags([
                'p','br','strong','em','u','span','div',
                'h1','h2','h3','h4','h5','h6',
                'ul','ol','li','img','a','table','thead','tbody','tr','td','th'
            ]);
            $antiXss->removeEvilAttributes(['style','class']);
        }
    }

    /* 数组递归 */
    if (is_array($html)) {
        foreach ($html as $k => $v) {
            $html[$k] = xss_clean($v);
        }
        return $html;
    }

    /* 字符串场景 */
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    /* --- 嗅探：出现 <xxx> 或常用富文本标签才净化，否则跳过 --- */
    $isRich = preg_match('/<[a-zA-Z]+[>\s]/', $html)          // 任意成对标签
        || preg_match('/<(p|br|strong|em|u|h[1-6]|ul|ol|li|img|a|div|span|table)(\s|>)/i', $html);

    if (!$isRich) {
        return $html;
    }

    /* 缺库时走内置降级过滤，保证保存流程不中断 */
    return $antiXss === false ? xss_clean_fallback($html) : $antiXss->xss_clean($html);
}

if (!function_exists('xss_clean_fallback')) {
    /**
     * xss_clean 的内置降级实现（仅在 voku/anti-xss 未安装时使用）
     *
     * 只剥离高危结构：脚本/框架/表单等危险标签、on* 事件属性、javascript: 与
     * data:text/html 这类伪协议；富文本标签本身保留，与正常净化口径一致。
     *
     * @param string $html 待清理字符串
     * @return string 清理后的字符串
     */
    function xss_clean_fallback(string $html): string
    {
        /* 危险标签整段删除（连同内容） */
        $html = preg_replace(
            '#<(script|style|iframe|object|embed|noscript|textarea|title)\b[^>]*>.*?</\1>#is',
            '',
            $html
        );
        /* 孤立或自闭合的危险标签直接去掉 */
        $html = preg_replace(
            '#</?(script|style|iframe|object|embed|link|meta|base|form|input|button|svg|math)\b[^>]*>#is',
            '',
            $html
        );
        /* 行内事件属性（onclick、onerror 等） */
        $html = preg_replace(
            '#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#is',
            '',
            $html
        );
        /* javascript:/vbscript: 伪协议 */
        $html = preg_replace(
            '#(href|src|xlink:href|srcset)\s*=\s*(["\']?)\s*(javascript|vbscript)\s*:#is',
            '$1=$2#',
            $html
        );
        /* data:text/html 这类可执行内容 */
        $html = preg_replace(
            '#(href|src)\s*=\s*(["\']?)\s*data:(text/html|application/xhtml\+xml)#is',
            '$1=$2#',
            $html
        );

        return $html;
    }
}

if (!function_exists('checkCaptcha')) {
    /**
     * 基于 sid 的图片验证码校验（与 \app\api\controller\Yzm 的 key.cap.{sid} 缓存约定配套）
     *
     * 不依赖 Session/Cookie，验证码码值 hash 由生成端写入 Cache（key.cap.{sid}，TTL 300s），
     * 校验端仅凭显式传入的 sid 从缓存比对，天然支持跨域嵌入与无 Cookie 场景。
     *
     * @param string $sid  验证码会话标识（生成时随图片地址下发，提交时原样回传）
     * @param string $code 用户输入的验证码
     * @return bool 校验通过返回 true，并立即删除缓存（一次性）
     */
    function checkCaptcha($sid, string $code): bool
    {
        // sid 必须是生成端下发的 32 位 hex，杜绝被当作任意缓存 key 探测/滥用
        if (!is_string($sid) || !preg_match('/^[a-f0-9]{32}$/', $sid)) {
            return false;
        }
        $cacheName = 'key.cap.' . $sid;
        if (!\think\facade\Cache::has($cacheName)) {
            return false;
        }

        $key = \think\facade\Cache::get($cacheName);

        $code = mb_strtolower($code, 'UTF-8');

        $res = password_verify($code, $key);

        if ($res) {
            \think\facade\Cache::delete($cacheName);
        }

        return $res;
    }
}

if (!function_exists('csrf_token')) {
    /**
     * 跨站请求伪造令牌（会话级固定值）
     *
     * 与框架 token() 的区别：一个会话只生成一次、校验通过也不销毁，
     * 因此多标签页、分片上传、连续保存不会互相把令牌踩失效。
     * 调用前提：当前应用已启用 Session（后台 admin 应用满足）。
     *
     * @return string 32 位十六进制令牌
     */
    function csrf_token(): string
    {
        $token = session('csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(16));
            session('csrf_token', $token);
        }
        return $token;
    }
}
