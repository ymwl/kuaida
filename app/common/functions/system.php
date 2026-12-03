<?php
use think\facade\Lang;

/**
 * 获取模板文件列表
 * @param string $module 模块名称过滤前缀，空则返回全部
 * @return array 模板文件信息数组
 */
function template_file(string $module = ''): array {
    $viewPath = config('template.view_path');
    $viewSuffix = config('template.view_suffix');
    $viewPath = $viewPath ? $viewPath : 'view';
    $filepath = think\facade\Env::get('app_path').strtolower(config('default_module')).'/'.$viewPath.'/';
    $tempfiles = dir_list($filepath,$viewSuffix);
    $arr=[];
    foreach ($tempfiles as $key=>$file){
        $dirname = basename($file);
        if($module){
            if(strstr($dirname,$module.'_')) {
                $arr[$key]['value'] =  substr($dirname,0,strrpos($dirname, '.'));
                $arr[$key]['filename'] = $dirname;
                $arr[$key]['filepath'] = $file;
            }
        }else{
            $arr[$key]['value'] = substr($dirname,0,strrpos($dirname, '.'));
            $arr[$key]['filename'] = $dirname;
            $arr[$key]['filepath'] = $file;
        }
    }
    return  $arr;
}
/**
 * 递归获取目录下指定后缀的文件列表
 * @param string $path 目录路径
 * @param string $exts 文件后缀过滤
 * @param array $list 已有文件列表（递归用）
 * @return array 文件路径数组
 */
function dir_list(string $path, string $exts = '', array $list = []): array {
    $path = dir_path($path);
    $files = glob($path.'*');
    foreach($files as $v) {
        $fileext = fileext($v);
        if (!$exts || preg_match("/\.($exts)/i", $v)) {
            $list[] = $v;
            if (is_dir($v)) {
                $list = dir_list($v, $exts, $list);
            }
        }
    }
    return $list;
}
/**
 * 路径标准化，确保末尾带旜杠
 * @param string $path 目录路径
 * @return string 标准化后的路径
 */
function dir_path(string $path): string {
    $path = str_replace('\\', '/', $path);
    if(substr($path, -1) != '/') $path = $path.'/';
    return $path;
}
/**
 * 获取文件扩展名
 * @param string $filename 文件名或路径
 * @return string 小写的扩展名
 */
function fileext(string $filename): string {
    return strtolower(trim(substr(strrchr($filename, '.'), 1, 10)));
}

/**
 * 获取真实IP（自动处理代理/CDN场景）
 * 默认（未配置 TRUSTED_PROXIES）按代理头取值，客户站零配置就能拿到访客真实地址；
 * 显式配置了 TRUSTED_PROXIES 才收紧为「只认列表内的来源」，给想严格的站点用。
 * 取头顺序：EO-Connecting-IP → ALI-CDN-Real-IP → X-Forwarded-For 首个有效值 → X-Real-IP → 直连地址
 * @return string 统一写法后的地址（IPv6 小写缩写、::ffff:1.2.3.4 还原为点分）
 */
function getRealIp()
{
    static $ip = null;
    if (null !== $ip) {
        return $ip;
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    // 未配置 TRUSTED_PROXIES（默认）就按代理头取值：客户站多数在 CDN / 反向代理后面，
    // 零配置也必须拿到访客真实地址，否则全站 IP 会塌缩成代理节点地址（登录限流跟着误伤）。
    // 配了 TRUSTED_PROXIES 则只认列表内的来源；取值 trim 一遍，避开 "a, b" 这种写法比对不上。
    $trustedProxies = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))));
    $isTrusted = empty($trustedProxies) || in_array($ip, $trustedProxies, true);

    if ($isTrusted) {
        // 加速厂商写入的专用头，访客改写不了，优先采信
        $proxyIp = '';
        foreach (['HTTP_EO_CONNECTING_IP', 'HTTP_ALI_CDN_REAL_IP'] as $key) {
            $candidate = trim((string)($_SERVER[$key] ?? ''));
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                $proxyIp = $candidate;
                break;
            }
        }

        // 通用头：X-Forwarded-For 里第一个有效地址，没有这个头再看 X-Real-IP
        if ($proxyIp === '') {
            if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $arr = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                $arr = array_map('trim', $arr);
                // 去除未知地址
                $arr = array_filter($arr, function($v) { return $v !== 'unknown' && filter_var($v, FILTER_VALIDATE_IP); });
                if (!empty($arr)) {
                    $proxyIp = reset($arr);
                }
            } elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
                $candidate = trim($_SERVER['HTTP_X_REAL_IP']);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    $proxyIp = $candidate;
                }
            }
        }

        if ($proxyIp !== '') {
            $ip = $proxyIp;
        }
    }

    // 统一写法：同一个地址换种写法（IPv6 大小写、缩写、网卡区号）也要认得出
    $bin = @inet_pton($ip);
    if (false !== $bin) {
        $ip = inet_ntop($bin);
        // IPv6 套接字上收到 IPv4 连接时会写成 ::ffff:1.2.3.4，还原成点分便于比对
        if (0 === strpos($ip, '::ffff:') && false !== filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7);
        }
    }

    return $ip;
}

//判断图片的类型从而设置图片路径

/**
 * CURL请求
 * @param $url 请求url地址
 * @param $method 请求方法 get post
 * @param null $postfields post数据数组
 * @param array $headers 请求header信息
 * @param bool|false $debug  调试开启 默认false
 * @return mixed
 */
function httpRequest($url, $method, $postfields = null, $headers = [], $debug = false) {
    $method = strtoupper($method);
    $ci = curl_init();
    /* Curl settings */
    curl_setopt($ci, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1); // 避免HTTP/2导致SSL EOF错误
    curl_setopt($ci, CURLOPT_USERAGENT, "Mozilla/5.0 (Windows NT 6.2; WOW64; rv:34.0) Gecko/20100101 Firefox/34.0");
    curl_setopt($ci, CURLOPT_CONNECTTIMEOUT, 10); /* 在发起连接前等待的时间 */
    curl_setopt($ci, CURLOPT_TIMEOUT, 30); /* 设置cURL允许执行的最长秒数 */
    curl_setopt($ci, CURLOPT_RETURNTRANSFER, true);
    switch ($method) {
        case "POST":
            curl_setopt($ci, CURLOPT_POST, true);
            if (!empty($postfields)) {
                $tmpdatastr = is_array($postfields) ? http_build_query($postfields) : $postfields;
                curl_setopt($ci, CURLOPT_POSTFIELDS, $tmpdatastr);
            }
            break;
        default:
            curl_setopt($ci, CURLOPT_CUSTOMREQUEST, $method); /* //设置请求方式 */
            break;
    }
    $ssl = preg_match('/^https:\/\//i',$url) ? true : false;
    curl_setopt($ci, CURLOPT_URL, $url);
    if($ssl){
        // 云端响应里有升级包地址与授权结果，不校验证书等于把地址交给中间人改
        curl_setopt($ci, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ci, CURLOPT_SSL_VERIFYHOST, 2);
        $caFile = app()->getRootPath() . 'extend' . DIRECTORY_SEPARATOR . 'cacert.pem';
        if (is_file($caFile)) {
            curl_setopt($ci, CURLOPT_CAINFO, $caFile); // Windows 版PHP通常没有系统根证书
        }
        curl_setopt($ci, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2); // 强制TLS1.2，解决SSL_read unexpected eof
    }
    //curl_setopt($ci, CURLOPT_HEADER, true); /*启用时会将头文件的信息作为数据流输出*/
    curl_setopt($ci, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ci, CURLOPT_MAXREDIRS, 5);/*指定最多的HTTP重定向的数量*/
    curl_setopt($ci, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ci, CURLINFO_HEADER_OUT, true);
    /*curl_setopt($ci, CURLOPT_COOKIE, $Cookiestr); * *COOKIE带过去** */
    $response = curl_exec($ci);
    $requestinfo = curl_getinfo($ci);

    if ($response === false) {
        // 连接失败时给调用方一句能看懂的话（证书不对、断网等），而不是让调用方拿着 false 去 json_decode
        $response = json_encode([
            'code' => 0,
            'msg'  => '连接云端失败：' . curl_error($ci),
        ], JSON_UNESCAPED_UNICODE);
    }

    if ($debug) {
        $http_code = curl_getinfo($ci, CURLINFO_HTTP_CODE);
        \think\facade\Log::debug('httpRequest debug', [
            'post_data' => $postfields ?? '',
            'request_info' => $requestinfo ?? '',
            'response' => $response ?? '',
            'curl_error' => curl_error($ci),
            'http_code' => $http_code ?? '',
        ]);
    }
    curl_close($ci);
    return $response;
    //return array($http_code, $response,$requestinfo);
}

/**
 * 查询IP对应的地理位置信息
 * @param string $ip IP地址，空则查询当前访问IP
 * @return array|false 地理信息数组，失败返回false
 */
function getCity(string $ip = '') {

    $res = @file_get_contents('http://int.dpool.sina.com.cn/iplookup/iplookup.php?format=js&ip=' . $ip);
    if(empty($res)){ return false; }
    $jsonMatches = array();
    preg_match('#\{.+?\}#', $res, $jsonMatches);
    if(!isset($jsonMatches[0])){ return false; }
    $json = json_decode($jsonMatches[0], true);
    if(isset($json['ret']) && $json['ret'] == 1){
        $json['ip'] = $ip;
        unset($json['ret']);
    }else{
        return false;
    }
    return $json;
}
//判断图片的类型从而设置图片路径

/**
 * 获取用户信息
 * @param string|int $user_id_or_name 用户标识（ID/邮箱/手机/第三方ID/昵称）
 * @param int $type 查找类型：0=user_id 1=邮箱 2=手机 3=openid 4=unionid 5=昵称
 * @param string $oauth 第三方来源（type=3/4时有效）
 * @return array|null 用户信息数组，未找到返回null
 */
function get_user_info($user_id_or_name, int $type = 0, string $oauth = '') {
    $map = array();
    if($type == 0){
        $map[] = ['user_id','=',$user_id_or_name];
    }
    if($type == 1){
        $map[] = ['email','=',$user_id_or_name];
    }
    if($type == 2){
        $map[] = ['mobile','=',$user_id_or_name];
    }
    if($type == 3){
        $map[] = ['openid','=',$user_id_or_name];
        $map[] = ['oauth','=',$oauth];
    }
    if($type == 4){
        $map[] = ['unionid','=',$user_id_or_name];
        $map[] = ['oauth','=',$oauth];
    }
    if($type == 5){
        $map[] = ['nickname','=',$user_id_or_name];
    }
    $user = \think\facade\Db::name('users')->where($map)->find();
    return $user;
}

/**
 * 邮件发送
 * @param string|array $to 接收人邮箱地址（字符串或数组）
 * @param string $subject 邮件标题
 * @param string $content 邮件内容（HTML模板渲染后的内容）
 * @param bool $exceptions 是否抛出异常
 * @param int $record 是否记录发送日志（0=不记录 1=记录）
 * @param string $type 邮件类型标识
 * @return bool 发送结果
 * @throws \Exception 发送失败时抛出异常
 */
function send_email($to, string $subject = '', string $content = '', bool $exceptions = true, int $record = 0, string $type = '') {
    $mail = new \PHPMailer\PHPMailer\PHPMailer($exceptions);
    $admin=session('admin');
    try {

    $arr = \think\facade\Db::name('config')->where('inc_type','smtp')->select();
    $config = convert_arr_kv($arr,'name','value');

    $mail->CharSet  = 'UTF-8'; //设定邮件编码，默认ISO-8859-1，如果发中文此项必须设置，否则乱码
    $mail->isSMTP();
        //    $mail->SMTPDebug = 4;
    //调试输出格式
    //$mail->Debugoutput = 'html';
    //smtp服务器
    $mail->Host = $config['smtp_server'];
    //端口 - likely to be 25, 465 or 587
    $mail->Port = $config['smtp_port'];

    if($mail->Port == '465') {
        $mail->SMTPSecure = 'ssl';
    }// 使用安全协议
    //Whether to use SMTP authentication
    $mail->SMTPAuth = true;
    //发送邮箱
    $mail->Username = $config['smtp_user'];
    //密码
    $mail->Password = $config['smtp_pwd'];
    //Set who the message is to be sent from
    $mail->setFrom($config['smtp_user'],$config['email_id']);
    //回复地址
    //$mail->addReplyTo('replyto@example.com', 'First Last');
    //接收邮件方
    if(is_array($to)){
        foreach ($to as $v){
            $mail->addAddress($v);
        }
    }else{
        $mail->addAddress($to);
    }

    $mail->isHTML(true);// send as HTML
    //标题
    $mail->Subject = $subject;
    //HTML内容转换
    $mail->msgHTML($content);
        $res=$mail->send();

        if($record){

            if(is_alipay($to)){
                $email=implode(',',$to);
            }else{
                $email=$to;
            }
            $ins=[
                'email'=>$email,
                'type'=>$type,
                'create_admin_id'=>$admin['admin_id'],
                'create_username'=>$admin['username'],
                'title'=>$subject,
                'content'=>$content,
                'status'=>'success',
                'notes'=>$res=='1'?'':$res,
                'create_time'=>time(),
            ];
            \think\facade\Db::name('email_log')->insert($ins);
        }
        return $res;
    } catch (Exception $e) {
        if($record){
            if(is_alipay($to)){
                $email=implode(',',$to);
            }else{
                $email=$to;
            }
            $ins=[
                'email'=>$email,
                'type'=>$type,
                'create_admin_id'=>$admin['admin_id'],
                'create_username'=>$admin['username'],
                'title'=>$subject,
                'content'=>$content,
                'status'=>'fail',
                'notes'=>$mail->ErrorInfo,
                'create_time'=>time(),
            ];
            \think\facade\Db::name('email_log')->insert($ins);
        }
        throw new \Exception($mail->ErrorInfo, 101);
    }
}

/**
 * 获取服务器IP地址
 * @return string 服务器IP
 */
function get_server_ip(): string {
    if(isset($_SERVER)){
        if(array_key_exists("SERVER_ADDR",$_SERVER)){//改这里
            $server_ip=$_SERVER['SERVER_ADDR'];
        }else{
            $server_ip=$_SERVER['LOCAL_ADDR'];
        }
    }else{
        $server_ip = getenv('SERVER_ADDR');
    }
    return $server_ip;
}

if (!function_exists('rmdirs')) {

    /**
     * 删除文件夹
     * @param string $dirname  目录
     * @param bool   $withself 是否删除自身
     * @return boolean
     */
    function rmdirs($dirname, $withself = true)
    {
        if (!is_dir($dirname)) {
            return false;
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dirname, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            $todo($fileinfo->getRealPath());
        }
        if ($withself) {
            @rmdir($dirname);
        }
        return true;
    }
}

if (! function_exists('__')) {

    /**
     * 获取语言变量值
     *
     * @param  string  $name  语言变量名
     * @param  array  $vars  动态变量值
     * @param  string  $lang  语言
     *
     * @return mixed
     */
    function __($name, $vars = [], $lang = '')
    {
        if (is_numeric($name) || ! $name) {
            return $name;
        }
        if (! is_array($vars)) {
            $vars = func_get_args();
            array_shift($vars);
            $lang = '';
        }

        return Lang::get($name, $vars, $lang);
    }
}

/**
 * 获取数据库配置信息
 * @param string $name 配置项名称（如 prefix），空则返回全部配置
 * @return mixed 配置值或配置数组
 */
function getDataBaseConfig(string $name = '') {
    $default=config('database.default');
    if($name){
        return config('database.connections.'.$default.'.'.$name);
    }else{
        return config('database.connections.'.$default);
    }
}

/**
 * 多语言翻译快捷函数
 * @param string $str 语言变量名
 * @param array $vars 动态变量值
 * @return string 翻译后的字符串
 */
function fy(string $str, array $vars = []): string {
    return lang($str,$vars);
}

function resolve_template_path(string $templateName = ''): string
{
    $app = app();
    $engine = $app->view->engine();
    $request = $app->request;

    // 获取模板引擎配置
    $viewPath = $engine->getConfig('view_path');
    $viewSuffix = $engine->getConfig('view_suffix') ?: 'html';
    $viewDepr = $engine->getConfig('view_depr') ?: DIRECTORY_SEPARATOR;
    $autoRule = $engine->getConfig('auto_rule');
    $viewDirName = $engine->getConfig('view_dir_name') ?: 'view';

    // 按模块名计算的默认视图目录：框架 parseTemplate 在 view_path 命中不到文件时会用它
    $module = $app->http->getName();
    $moduleViewPath = $app->getBasePath() . $module . DIRECTORY_SEPARATOR . $viewDirName . DIRECTORY_SEPARATOR;

    // 若未设置 view_path，使用按模块计算的默认视图路径
    if (empty($viewPath)) {
        $viewPath = $moduleViewPath;
    }

    // 如果模板名带扩展名，直接拼接路径
    if (!empty($templateName) && pathinfo($templateName, PATHINFO_EXTENSION) !== '') {
        if (str_starts_with($templateName, '/') || str_starts_with($templateName, '\\') || preg_match('/^[A-Z]:/i', $templateName)) {
            return $templateName;
        }
        return $viewPath . $templateName;
    }

    // 按 ThinkPHP parseTemplate 规则解析控制器和操作名
    // 处理 crm.ContractReceivables → crm\contract_receivables（只对最后一段做 snake_case）
    $rawController = $request->controller();
    if (str_contains($rawController, '.')) {
        $pos = strrpos($rawController, '.');
        $controller = substr($rawController, 0, $pos) . '.' . \think\helper\Str::snake(substr($rawController, $pos + 1));
    } else {
        $controller = \think\helper\Str::snake($rawController);
    }
    $controller = str_replace('.', DIRECTORY_SEPARATOR, $controller);

    if (empty($templateName)) {
        if ($autoRule == 2) {
            $action = $request->action(true);
        } elseif ($autoRule == 3) {
            $action = $request->action();
        } else {
            $action = \think\helper\Str::snake($request->action());
        }
        $template = $controller . $viewDepr . $action;
    } elseif (str_contains($templateName, '/') || str_contains($templateName, '\\')) {
        // 模板名已包含目录分隔符
        $template = str_replace(['/', '\\'], $viewDepr, $templateName);
    } else {
        $template = $controller . $viewDepr . $templateName;
    }

    $suffix = '.' . ltrim($viewSuffix, '.');
    $template = ltrim($template, '/\\' . $viewDepr);
    $file   = $viewPath . $template . $suffix;

    // view_path 可能被插件污染：think\Addons 浅克隆共享视图引擎后调用 config()，
    // 会写到共享 Template 的 view_path，而框架 parseTemplate 真正定位模板用的是
    // 驱动自身的 config；两者不一致时按配置目录拼出的路径并不存在。
    // 此时回退到按模块计算的默认视图目录，返回真实存在的那个文件。
    if (!is_file($file) && $moduleViewPath !== $viewPath) {
        $fallback = $moduleViewPath . $template . $suffix;
        if (is_file($fallback)) {
            return $fallback;
        }
    }

    return $file;
}

/**
 * 当前站点是否处于开发模式
 *
 * 判定来源只有一处：.env 的 APP_DEV。生产站点置 0，本地开发置 1 才放开。
 * 直接读环境变量，不依赖常量定义时机（config/app.php 与 config/mcp.php 的
 * 加载顺序由文件名决定，配置加载阶段不能假设全局常量已定义）；取不到值或值
 * 不识别时一律按「关闭」处理，宁可挡住也不误放行。
 *
 * 界面开关显隐（字段管理的高级控件、模型管理「生成页面」按钮）与写操作放行
 * 都以它为准，不要在别处再读常量或环境变量，否则又会分裂出第二套判断。
 */
function is_dev_mode(): bool
{
    $value = env('APP_DEV', 0);
    if (is_bool($value)) {
        return $value;
    }
    $value = strtolower(trim((string) $value));

    return $value === '1' || $value === 'true' || $value === 'on';
}
