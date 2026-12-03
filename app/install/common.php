<?php

    /**
     * 获取网站根目录
     * @return string 网站根目录
     */
    function web_get_root()
    {
        $root = request()->root();
        $root = str_replace("//", '/', $root);
        $root = str_replace('/index.php', '', $root);
        if (defined('APP_NAMESPACE') && APP_NAMESPACE == 'api') {
            $root = preg_replace('/\/api(.php)$/', '', $root);
        }

        $root = rtrim($root, '/');

        return $root;
    }

function fhy_testwrite($d)
{
    $tfile = "_test.txt";
    $fp = @fopen($d . "/" . $tfile, "w");
    if (!$fp) {
        return false;
    }
    fclose($fp);
    $rs = @unlink($d . "/" . $tfile);
    if ($rs) {
        return true;
    }
    return false;
}

function fhy_dir_create($path, $mode = 0777)
{
    if (is_dir($path))
        return true;
    $ftp_enable = 0;
    $path = fhy_dir_path($path);
    $temp = explode('/', $path);
    $cur_dir = '';
    $max = count($temp) - 1;
    for ($i = 0; $i < $max; $i++) {
        $cur_dir .= $temp[$i] . '/';
        if (@is_dir($cur_dir))
            continue;
        @mkdir($cur_dir, 0777, true);
        @chmod($cur_dir, 0777);
    }
    return is_dir($path);
}

function fhy_dir_path($path)
{
    $path = str_replace('\\', '/', $path);
    if (substr($path, -1) != '/')
        $path = $path . '/';
    return $path;
}

function fhy_execute_sql($db, $sql)
{
    $sql = trim($sql);
    preg_match('/CREATE TABLE .+ `([^ ]*)`/', $sql, $matches);
    if ($matches) {
        $table_name = $matches[1];
        $msg = "创建数据表{$table_name}";
        try {
            $db->execute($sql);
            return [
                'error' => 0,
                'message' => $msg . ' 成功！'
            ];
        } catch (\Exception $e) {
            return [
                'error' => 1,
                'message' => $msg . ' 失败！',
                'exception' => $e->getTraceAsString()
            ];
        }

    } else {
        try {
            $db->execute($sql);
            return [
                'error' => 0,
                'message' => 'SQL执行成功!'
            ];
        } catch (\Exception $e) {
            return [
                'error' => 1,
                'message' => 'SQL执行失败！',
                'exception' => $e->getTraceAsString()
            ];
        }
    }
}

/**
 * 显示提示信息
 * @param string $msg 提示信息
 */
function fhy_show_msg($msg, $class = '')
{
    echo "<script type=\"text/javascript\">showmsg(\"{$msg}\", \"{$class}\")</script>";
    flush();
    ob_flush();
}

/**
 * 判断网站是否安装
 * @return bool
 */
function web_is_installed()
{
    static $cmfIsInstalled;
    if (empty($cmfIsInstalled)) {
        $cmfIsInstalled = file_exists(app()->getRootPath() . 'config/' . 'install.lock');
    }
    return $cmfIsInstalled;
}



function fhy_create_db_config($config)
{
    if (is_array($config)) {
        //读取配置内容
        $conf = file_get_contents(__DIR__ . '/data/database.php');

        //替换配置项
        foreach ($config as $key => $value) {
            $conf = str_replace("#{$key}#", $value, $conf);
        }

        $confDir = app()->getRootPath() . 'config/';


        try {

            if (!file_exists($confDir)) {
                mkdir($confDir, 0777, true);
            }
            $result=file_put_contents($confDir . 'database.php', $conf);
            if ($result === false) {
                return false;
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($confDir . 'database.php', true);
            }
           fhy_update_env_value('COOKIE_CRYPT_KEY', rand_string(18));
        } catch (\Exception $e) {

            return false;

        }

        return true;

    }
}

/**
 * 更新或追加根目录 .env 文件中的某个配置项
 * 用于安装时为当前部署生成独立的密钥（如 APP_KEY）
 * @param string $key   环境变量名（如 APP_KEY）
 * @param string $value 值
 * @return bool 是否写入成功
 */
function fhy_update_env_value($key, $value)
{
    $envFile = app()->getRootPath() . '.env';
    try {
        $content = file_exists($envFile) ? file_get_contents($envFile) : '';
        if ($content === false) {
            $content = '';
        }
        $line = $key . ' = ' . $value;
        // 已存在同名配置项则替换整行，否则追加到末尾
        if (preg_match('/^\s*' . preg_quote($key, '/') . '\s*=.*$/m', $content)) {
            $content = preg_replace('/^\s*' . preg_quote($key, '/') . '\s*=.*$/m', $line, $content);
        } else {
            $content = rtrim($content, "\r\n");
            $content = ($content === '' ? '' : $content . PHP_EOL) . $line . PHP_EOL;
        }
        $result = file_put_contents($envFile, $content);
        return $result !== false;
    } catch (\Exception $e) {
        return false;
    }
}

/**
 * 出厂数据里的表清单（不含表前缀）
 *
 * 「覆盖安装检测」与「装完核对」共用这一份清单：以后往 app/install/data/web.sql
 * 里增删表，必须同步这里，否则新表不会被检测，也不会被核对（装完少表却显示成功）。
 *
 * @return array
 */
function install_expected_tables()
{
    return [
        'addon',
        'admin',
        'admin_log',
        'auth_group',
        'auth_role',
        'auth_rule',
        'category',
        'config',
        'login_log',
        'region',
        'system_config',
        'system_config_group',
        'system_field',
        'system_model',
        'system_uploadfile',
        'system_zone_uploadfile',
    ];
}

/**
 * 安装进度文件路径
 *
 * 只记录「装到哪一步 + 目标数据库与前缀」，绝不写数据库密码：
 * runtime 目录一旦被服务器放过目录访问，这个文件是能被下载的。
 *
 * @return string
 */
function install_state_file()
{
    return app()->getRuntimePath() . 'install_state.json';
}

/**
 * 读取安装进度
 * 文件不存在、内容损坏或字段不合预期时一律当作「没有进度」，不让坏文件影响安装
 *
 * @return array
 */
function install_state_read()
{
    $file = install_state_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return [];
    }
    $stage = isset($data['stage']) && is_string($data['stage']) ? $data['stage'] : '';
    if (!in_array($stage, ['running', 'db_done', 'app_done'], true)) {
        return [];
    }
    $db = [];
    if (isset($data['db']) && is_array($data['db'])) {
        foreach (['hostname', 'hostport', 'username', 'database', 'prefix', 'charset'] as $key) {
            if (isset($data['db'][$key]) && is_scalar($data['db'][$key])) {
                $db[$key] = (string)$data['db'][$key];
            }
        }
    }
    return [
        'stage' => $stage,
        'db'    => $db,
    ];
}

/**
 * 写入安装进度（带文件锁，避免两个标签页同时装把进度写乱）
 *
 * @param array $state
 * @return bool
 */
function install_state_write($state)
{
    $file = install_state_file();
    $state['stage']      = isset($state['stage']) ? (string)$state['stage'] : '';
    $state['updated_at'] = time();
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $lock = @fopen($file . '.lock', 'c');
    if ($lock) {
        @flock($lock, LOCK_EX);
    }
    $tmp = $file . '.' . getmypid() . '.tmp';
    $ok  = @file_put_contents($tmp, $json) !== false;
    if ($ok) {
        $ok = @rename($tmp, $file);
    }
    if (!$ok) {
        @unlink($tmp);
    }
    if ($lock) {
        @flock($lock, LOCK_UN);
        @fclose($lock);
    }
    return $ok;
}

/**
 * 清掉安装进度（安装锁生成后调用）
 */
function install_state_clear()
{
    @unlink(install_state_file());
}

/**
 * 查目标库里已经存在的本系统表（按 install_expected_tables() 清单 + 前缀）
 *
 * @param \think\db\ConnectionInterface $conn 已连上目标库的数据库连接
 * @param string $dbName 数据库名
 * @param string $prefix 表前缀
 * @return array 实际存在的完整表名
 */
function install_tables_present($conn, $dbName, $prefix = '')
{
    $names = [];
    foreach (install_expected_tables() as $table) {
        $names[] = $prefix . $table;
    }
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    $rows = $conn->query(
        "SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_name IN ({$placeholders})",
        array_merge([$dbName], $names)
    );
    $present = [];
    foreach ($rows as $row) {
        if (!is_array($row) || !$row) {
            continue;
        }
        $values    = array_values($row);
        $present[] = (string)$values[0];
    }
    return $present;
}

/**
 * 取当前访问地址的域名部分（形如 https://www.example.com），取不到返回空串
 *
 * @param \think\Request $request
 * @return string
 */
function install_detect_host($request)
{
    $scheme = strtolower((string)$request->scheme());
    if ($scheme !== 'https') {
        $scheme = 'http';
    }
    $host = trim((string)$request->host());
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) {
        return '';
    }
    return $scheme . '://' . $host;
}

/**
 * 网址归一化：只接受 scheme://host[:port]，其余一律返回空串
 * 规则与后台「站点地址」保存时一致（不带路径、不带结尾斜杠）
 *
 * @param mixed $value
 * @return string
 */
function install_normalize_host($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }
    $value = rtrim($value, '/');
    if (!preg_match('#^https?://#i', $value)) {
        $value = 'http://' . $value;
    }
    if (!preg_match('#^https?://[A-Za-z0-9]([A-Za-z0-9._\-]*[A-Za-z0-9])?(:[0-9]{1,5})?$#i', $value)) {
        return '';
    }
    return $value;
}

/**
 * 站点根是否直接指向项目根
 *
 * 指向项目根时，.env、runtime 日志、app/config/vendor 都在网址可达范围内；
 * 判断依据是「正在执行的入口文件在哪个目录」：install.php 在项目根就是暴露，
 * 在 public/ 下就不是（不依赖域名、子目录部署也能正确判断）。
 *
 * @param string $rootPath 项目根（app()->getRootPath()）
 * @return bool|null true=暴露，false=安全，null=判不出来
 */
function fhy_site_root_exposed($rootPath)
{
    $appRoot = realpath($rootPath);
    if ($appRoot === false) {
        return null;
    }
    $appRoot = rtrim(str_replace('\\', '/', $appRoot), '/');

    $script = isset($_SERVER['SCRIPT_FILENAME']) ? (string)$_SERVER['SCRIPT_FILENAME'] : '';
    if ($script !== '') {
        $dir = realpath(dirname($script));
        if ($dir !== false) {
            return rtrim(str_replace('\\', '/', $dir), '/') === $appRoot;
        }
    }

    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string)$_SERVER['DOCUMENT_ROOT']) : false;
    if ($docRoot !== false) {
        return rtrim(str_replace('\\', '/', $docRoot), '/') === $appRoot;
    }

    return null;
}

/**
 * 识别 Web 服务器类型（决定 .htaccess 是否生效）
 *
 * @return string apache / nginx / iis / ''（未识别）
 */
function fhy_server_kind()
{
    $software = strtolower(trim(isset($_SERVER['SERVER_SOFTWARE']) ? (string)$_SERVER['SERVER_SOFTWARE'] : ''));
    if ($software === '') {
        return '';
    }
    if (strpos($software, 'litespeed') !== false || strpos($software, 'apache') !== false) {
        return 'apache';
    }
    if (strpos($software, 'nginx') !== false || strpos($software, 'openresty') !== false) {
        return 'nginx';
    }
    if (strpos($software, 'iis') !== false || strpos($software, 'microsoft') !== false) {
        return 'iis';
    }
    return '';
}

/**
 * 要写进 .htaccess 的拒绝规则（带标记，可整体删除）
 *
 * 两个不变量：① 规则必须排在转发到 index.php 那条 rewrite 之前，所以是插到文件开头；
 * ② public/ 下的静态资源不能被拦，所以只按顶层目录名与后缀拒绝。
 * 用 404 而不是 403，避免告诉扫描器“这里确实有东西”。
 *
 * @return string
 */
function fhy_htaccess_rules()
{
    return "# BEGIN fhx-deny-sensitive\n"
        . "# 站点根直接指向项目根时，下面这些文件与目录不该被网址访问；本段由安装向导自动写入，装错了可整段删除\n"
        . "<IfModule mod_rewrite.c>\n"
        . "  RewriteEngine On\n"
        . "  RewriteRule ^(?:app|addons|config|docs|extend|licenses|route|vendor|runtime)(?:/|\$) - [NC,R=404,L]\n"
        . "  RewriteRule ^(?:composer\\.(?:json|lock)|think|build\\.php|nginx\\.conf|htaccess-(?:apache|nginx|iis))\$ - [NC,R=404,L]\n"
        . "  RewriteRule ^(?:.*/)?\\.(?:env|git|svn|idea|qoder|vscode|htaccess) - [NC,R=404,L]\n"
        . "  RewriteRule \\.(?:md|log|sql|sh|ps1|lock|bak)\$ - [NC,R=404,L]\n"
        . "</IfModule>\n"
        . "# END fhx-deny-sensitive\n";
}

/**
 * Nginx / 未识别服务器用的可粘贴片段（.htaccess 在这些环境不生效）
 *
 * @return string
 */
function fhy_nginx_rules()
{
    return "# 放进站点配置的 server { } 里，放在转发到 index.php 的 location 之前\n"
        . "location ~ ^/(app|addons|config|docs|extend|licenses|route|vendor|runtime)(/|\$) { return 404; }\n"
        . "location ~ ^/(composer\\.(json|lock)|think|build\\.php|nginx\\.conf|htaccess-(apache|nginx|iis))\$ { return 404; }\n"
        . "location ~ /\\.(env|git|svn|idea|qoder|vscode|htaccess) { return 404; }\n"
        . "location ~* \\.(md|log|sql|sh|ps1|lock|bak)\$ { return 404; }\n";
}

/**
 * 把拒绝规则插到 .htaccess 开头（已有标记则不重复写）
 *
 * @param string $file  .htaccess 完整路径
 * @param string $rules 规则正文
 * @return string added / exists / failed
 */
function fhy_htaccess_apply($file, $rules)
{
    $old = is_file($file) ? (string)@file_get_contents($file) : '';
    if (strpos($old, 'BEGIN fhx-deny-sensitive') !== false) {
        return 'exists';
    }
    // 只插到开头，原有内容（伪静态转发）原样留在后面
    $new = $rules . ($old === '' ? '' : "\n" . $old);
    if (@file_put_contents($file, $new, LOCK_EX) === false) {
        return 'failed';
    }
    // 部分主机写入静默失败，写完复读一次确认
    $check = (string)@file_get_contents($file);
    return strpos($check, 'BEGIN fhx-deny-sensitive') !== false ? 'added' : 'failed';
}

/**
 * 按当前访问地址拼出站点根 URL（用于自访问探测 .env 能不能被下载）
 *
 * 返回形如 https://www.example.com/shop（子目录部署也正确），取不到返回空串
 *
 * @return string
 */
function fhy_site_base_url()
{
    $host   = isset($_SERVER['HTTP_HOST']) ? trim((string)$_SERVER['HTTP_HOST']) : '';
    $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    if ($host === '' || !preg_match('/^[A-Za-z0-9.\-]+(:[0-9]{1,5})?$/', $host)) {
        return '';
    }
    $script   = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']) : '';
    $basePath = $script === '' ? '' : rtrim(dirname($script), '/');

    return $scheme . '://' . $host . $basePath;
}

/**
 * 实测「站点根下的 .env 能不能被直接下载」
 *
 * 这是唯一可靠的判据：规则写没写、生效没生效、主机是 Apache 还是 Nginx 都不重要，
 * 能下载（200）就是问题，返回 404/403 就是已经拦住。
 *
 * @param string $url 完整网址
 * @return bool|null true=已拦，false=能下载，null=探测不了（无 curl、超时、域名解析不到等）
 */
function fhy_sensitive_denied($url)
{
    if ($url === '' || !function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url . '/.env');
    if ($ch === false) {
        return null;
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 3,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_USERAGENT      => 'fhx-install-check',
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    unset($body);

    if ($code === 0) {
        return null;
    }
    return $code >= 400;
}

/**
 * 站点根暴露面：检测 + Apache 自动加固，返回安装向导要展示的一行
 *
 * 任何情况都不算「必须满足」：共享虚拟主机改不了网站根，拦住等于不让人装。
 *
 * @param string $rootPath 项目根
 * @return array{ok:bool,current:string,tip:string,block:string,server:string}
 */
function fhy_site_root_guard($rootPath)
{
    $kind    = fhy_server_kind();
    $exposed = fhy_site_root_exposed($rootPath);

    if ($exposed === null) {
        return [
            'ok'      => true,
            'current' => '无法检测',
            'tip'     => '',
            'block'   => '',
            'server'  => $kind,
        ];
    }

    if ($exposed === false) {
        return [
            'ok'      => true,
            'current' => '指向 public/，源码与配置不在网址范围内',
            'tip'     => '',
            'block'   => '',
            'server'  => $kind,
        ];
    }

    // 以下都是「站点根 = 项目根」：.env、runtime 日志、源码可能被直接下载
    $file  = rtrim($rootPath, '\\/') . DIRECTORY_SEPARATOR . '.htaccess';
    $base  = fhy_site_base_url();

    // 客户之前已经加固过（或服务商已拦）时，不要再往 .htaccess 里重复写
    if (fhy_sensitive_denied($base) === true) {
        return [
            'ok'      => true,
            'current' => '项目根（实测 .env 已拦）',
            'tip'     => '',
            'block'   => '',
            'server'  => $kind,
        ];
    }

    if ($kind === 'apache') {
        $state = fhy_htaccess_apply($file, fhy_htaccess_rules());
        if ($state === 'added' || $state === 'exists') {
            // 写完再看一眼 .env：拦住了才判绿；看不出来（探测不了/被缓存）也算通过，不能挡安装
            if (fhy_sensitive_denied($base) === false) {
                return [
                    'ok'      => false,
                    'current' => '项目根（规则已写入，.env 仍可下载）',
                    'tip'     => '已往根目录 .htaccess 插了拒绝规则，但马上访问 .env 仍是 200（可能是缓存或 AllowOverride 未开）。不影响本次安装，装完请一定手工确认；仍可下载时需让服务商开启 AllowOverride 或改网站根到 public/',
                    'block'   => fhy_htaccess_rules(),
                    'server'  => $kind,
                ];
            }
            return [
                'ok'      => true,
                'current' => '项目根（已自动加访问限制）',
                'tip'     => '',
                'block'   => '',
                'server'  => $kind,
            ];
        }
        return [
            'ok'      => false,
            'current' => '项目根（.env 与日志可被下载）',
            'tip'     => '根目录 .htaccess 写不进去，.env 与日志能被任何人从网址下载：给根目录写权限后点「重新检测」，或把下面的规则手工加进 .htaccess 最前面。不影响本次安装，装完请一定处理',
            'block'   => fhy_htaccess_rules(),
            'server'  => $kind,
        ];
    }

    if ($kind === 'nginx') {
        return [
            'ok'      => false,
            'current' => '项目根（Nginx 不认 .htaccess，.env 能被下载）',
            'tip'     => '当前是 Nginx，不改的话 .env（含数据库密码）、日志、源码都能被人从网址直接下载。能改网站根就改到 public/；改不了（共享虚拟主机）就把下面的规则加进站点配置保存后点「重新检测」（重新检测会实测 .env 能否下载）。不影响本次安装，装完请一定处理',
            'block'   => fhy_nginx_rules(),
            'server'  => $kind,
        ];
    }

    return [
        'ok'      => false,
        'current' => '项目根（无法自动加固，.env 能被下载）',
        'tip'     => '没识别出服务器类型（IIS 等其他服务器），不改的话 .env、日志、源码都能被人从网址直接下载。能改网站根就改到 public/；改不了请联系服务商，在站点配置里禁止网址访问 app、config、runtime、vendor 与 .env。不影响本次安装，装完请一定处理',
        'block'   => fhy_nginx_rules(),
        'server'  => $kind,
    ];
}
