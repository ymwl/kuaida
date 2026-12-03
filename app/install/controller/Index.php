<?php

namespace app\install\controller;

use app\BaseController;
use think\facade\Cache;
use think\facade\Db;
use think\facade\Log;
use think\facade\View;

require_once __DIR__ . '/../common.php';

class Index extends BaseController
{
    /**
     * 附件上传上限的提醒阈值（字节，2M）：低于它只提醒不拦
     */
    const MIN_UPLOAD_SIZE = 2097152;

    protected function initialize()
    {
        if (web_is_installed()) {
            $this->error('网站已经安装', '/');
        }

        if (!is_writable(app()->getRootPath(). 'config')) {
            abort(500, '目录' . realpath(app()->getRootPath(). 'config') . '无法写入！');
        }

    }

    /**
     * 页面级入口的阶段守卫
     *
     * 数据库已经导入完成（db_done）、或只差安装锁（app_done）时，不让人再回到前面的步骤重来：
     * 前面的步骤会重新执行出厂 SQL，而那份 SQL 里每张表都带 DROP TABLE。
     * 只在本控制器「页面」动作里调用，安装过程中的 AJAX 接口不经过这里。
     *
     * step3 是「重新提交一次安装信息完成收尾」的唯一入口，必须能进，所以它传 true。
     *
     * @param bool $allowDbDone 处于 db_done 时是否放行（只给 step3 用，否则会和它的跳转目标死循环）
     */
    protected function guardInstallStage($allowDbDone = false)
    {
        $state = install_state_read();
        $stage = isset($state['stage']) ? $state['stage'] : '';
        if ($stage === 'app_done') {
            $this->redirect('/install.php?s=index/step5');
        }
        if ($stage === 'db_done' && !$allowDbDone) {
            $this->error('数据库已经导入完成，请重新提交一次安装信息完成收尾', '/install.php?s=index/step3');
        }
    }

    protected function _initializeView()
    {
        config('template.view_path', dirname(__DIR__) . '/view/');
    }

    // 安装首页
    public function index()
    {
        $this->guardInstallStage();
        return View::fetch(":index");
    }

    public function step2()
    {
        $this->guardInstallStage();

        $checks = [];

        // PHP 版本：二维码 / 文件存储 / Excel 几个依赖包都要 8.2，低于 8.2 在加载 vendor 时就被 composer 的平台检查拦下
        $checks[] = $this->envCheck('PHP 版本', '≥ 8.2.0', PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>='), 'block', '框架依赖要求 PHP 8.2.0 以上，版本低了装完打开会白屏，请联系服务商升级 PHP 版本');

        $checks[] = $this->envCheck('PDO', '开启', class_exists('pdo') ? '已开启' : '未开启', class_exists('pdo'), 'block', '数据库访问基础类没有加载，请开启 PDO 扩展');

        $checks[] = $this->envCheck('PDO_MySQL', '开启', extension_loaded('pdo_mysql') ? '已开启' : '未开启', extension_loaded('pdo_mysql'), 'block', '没有它就连不上 MySQL，请在 php.ini 中开启 pdo_mysql 扩展');

        $checks[] = $this->envCheck('Curl', '开启', extension_loaded('curl') ? '已开启' : '未开启', extension_loaded('curl'), 'block', '在线授权与在线升级都依赖它，请开启 curl 扩展');

        $gdInfo = function_exists('gd_info') ? gd_info() : [];
        $gdOk   = extension_loaded('gd') && !empty($gdInfo['FreeType Support']);
        $checks[] = $this->envCheck(
            'GD（含 FreeType）',
            '开启',
            !extension_loaded('gd') ? '未开启' : (empty($gdInfo['FreeType Support']) ? '已开启，FreeType 未开启' : '已开启'),
            $gdOk,
            'block',
            '验证码、二维码、水印都要用它；FreeType 未开启时中文文字无法绘制'
        );

        $checks[] = $this->envCheck('MBstring', '开启', extension_loaded('mbstring') ? '已开启' : '未开启', extension_loaded('mbstring'), 'block', '中文截取与长度校验依赖它，请开启 mbstring 扩展');

        $checks[] = $this->envCheck('fileinfo', '开启', extension_loaded('fileinfo') ? '已开启' : '未开启', extension_loaded('fileinfo'), 'block', '上传文件的真实类型靠它判断，请开启 fileinfo 扩展');

        $checks[] = $this->envCheck('Session', '开启', function_exists('session_start') ? '支持' : '不支持', function_exists('session_start'), 'block', '后台登录状态靠它保存，请开启 session 支持');

        $checks[] = $this->envCheck('fsockopen', '开启', function_exists('fsockopen') ? '已开启' : '未开启', function_exists('fsockopen'), 'block', '在线授权与邮件发送要用它，请取消 php.ini 里 disable_functions 对它的禁用');

        // Zip 只影响以后的在线升级，不影响本次安装，所以只提醒不拦
        $checks[] = $this->envCheck(
            'Zip 扩展',
            '开启（用于在线升级）',
            class_exists('ZipArchive') ? '已开启' : '未开启',
            class_exists('ZipArchive'),
            'warn',
            '缺少它以后无法使用「在线升级」（升级包是压缩包），不影响本站正常使用'
        );

        // OpenSSL 只影响在线授权的验签强度，不影响本次安装，所以只提醒不拦
        $checks[] = $this->envCheck(
            'OpenSSL 扩展',
            '开启（用于授权验签）',
            function_exists('openssl_verify') ? '已开启' : '未开启',
            function_exists('openssl_verify'),
            'warn',
            '缺少它时在线授权只能按不验签的方式处理，建议开启 openssl 扩展'
        );

        // 安装过程要往 .env 写 APP_KEY、COOKIE_CRYPT_KEY 与站点地址，写不进去就只能整站共用出厂密钥
        $rootPath    = app()->getRootPath();
        $envFile     = $rootPath . '.env';
        $envWritable = is_file($envFile) ? is_writable($envFile) : is_writable($rootPath);
        $checks[] = $this->envCheck('.env 可写', '可写', $envWritable ? '可写' : '不可写', $envWritable, 'block', '安装时要向根目录 .env 写入站点密钥与站点地址，请给它写权限');

        // 站点根暴露面：站点根直接指向项目根时，.env / runtime 日志 / 源码都能被网址直接下载。
        // 只提示不拦（level=warn）：共享虚拟主机改不了网站根，拦住等于不让人装。
        // Apache 系能自动往根 .htaccess 插拒绝规则；Nginx 不认 .htaccess，只能给可粘贴片段。
        // 这一项没通过不是“以后某个功能用不了”，而是安全风险，所以要单独归类，不能混在功能类里统计
        $rootGuard = fhy_site_root_guard($rootPath);
        $checks[]  = $this->envCheck('站点根目录', '指向 public/', $rootGuard['current'], $rootGuard['ok'], 'warn', $rootGuard['tip'], 'security');

        if (ini_get('file_uploads')) {
            $uploadMax   = (string)ini_get('upload_max_filesize');
            $uploadBytes = $this->iniSizeToBytes($uploadMax);
            $checks[] = $this->envCheck('附件上传上限', '≥ 2M', $uploadMax !== '' ? $uploadMax : '未设置', $uploadBytes >= self::MIN_UPLOAD_SIZE, 'warn', '当前上限不足 2M，上传稍大的图片或附件会失败，可在 php.ini 调整 upload_max_filesize');
        } else {
            $checks[] = $this->envCheck('附件上传', '开启', '禁止上传', false, 'block', 'php.ini 里 file_uploads 处于关闭状态，后台所有上传功能都不可用');
        }

        // 目录权限：装不上、装完报错，很大一部分出在这里
        $folders = [
            $rootPath . 'public' . DIRECTORY_SEPARATOR . 'upload',
            $rootPath . 'config',
            $rootPath . 'runtime',
        ];
        $newFolders = [];
        foreach ($folders as $dir) {
            fhy_dir_create($dir . DIRECTORY_SEPARATOR);
            $testDir  = rtrim(str_replace('\\', '/', $dir), '/') . '/';
            $writable = fhy_testwrite($testDir);
            $readable = is_readable($testDir);
            $newFolders[$testDir] = ['w' => $writable, 'r' => $readable];
            if (!$writable || !$readable) {
                $checks[] = $this->envCheck(
                    '目录权限：' . $testDir,
                    '可读可写',
                    (!$writable ? '不可写 ' : '') . (!$readable ? '不可读' : ''),
                    false,
                    'block',
                    '请给该目录读、写权限（Linux 下一般归属 Web 运行用户）'
                );
            }
        }

        $blockCount   = 0;
        $warnCount    = 0;
        $warnFeature  = 0;
        $warnSecurity = [];
        foreach ($checks as $item) {
            if ($item['ok']) {
                continue;
            }
            if ($item['level'] === 'block') {
                $blockCount++;
            } else {
                $warnCount++;
                if ($item['impact'] === 'security') {
                    $warnSecurity[] = $item['name'];
                } else {
                    $warnFeature++;
                }
            }
        }

        // 底部总结语不能把安全项一并说成“影响以后的功能”，两类后果分开写
        $warnHint = '';
        if ($warnCount > 0) {
            $warnHint = '有 ' . $warnCount . ' 项「建议满足」未通过，不影响本次安装。';
            if ($warnSecurity) {
                $warnHint .= '其中「' . implode('、', $warnSecurity) . '」不是功能问题，是安全风险：.env、日志、源码可能被人从网址直接下载，装完请尽快按上面的黄字处理。';
            }
            if ($warnFeature > 0) {
                $warnHint .= ($warnSecurity ? '其余 ' . $warnFeature . ' 项' : '这些项目都') . '只影响以后的个别功能，网站现在能正常用，缺什么见上面的黄字。';
            }
        }

        View::assign('checks', $checks);
        View::assign('folders', $newFolders);
        View::assign('site_root_block', $rootGuard['block']);
        View::assign('block_count', $blockCount);
        View::assign('warn_count', $warnCount);
        View::assign('warn_hint', $warnHint);
        View::assign('phpversion', PHP_VERSION);
        View::assign('os', PHP_OS);
        return View::fetch(":step2");
    }

    public function step3()
    {
        // db_done 时也要能进来：这里是「重新提交一次完成收尾」的唯一路径
        $this->guardInstallStage(true);

        // 上次没装完时，把数据库信息回填到表单，少让人重抄一遍（密码不回填）
        $state  = install_state_read();
        $resume = (isset($state['stage']) && in_array($state['stage'], ['running', 'db_done'], true) && !empty($state['db'])) ? $state['db'] : [];
        View::assign('resume_host', isset($resume['hostname']) ? $resume['hostname'] : '127.0.0.1');
        View::assign('resume_port', isset($resume['hostport']) ? $resume['hostport'] : '3306');
        View::assign('resume_user', isset($resume['username']) ? $resume['username'] : 'root');
        View::assign('resume_db', isset($resume['database']) ? $resume['database'] : '');
        View::assign('resume_prefix', isset($resume['prefix']) ? $resume['prefix'] : 'ymwl_');

        $notice = '';
        if (!empty($resume)) {
            $notice = isset($state['stage']) && $state['stage'] === 'db_done'
                ? '数据库已导入完成，只差写入配置与管理员。已回填上次的数据库信息，补全密码后提交即可继续（不会重新导入、不会删表）'
                : '检测到本机上次安装未完成（数据库 ' . $resume['database'] . '），已把上次填过的信息回填，补全密码后提交即可接着装';
        }
        View::assign('resume_notice', $notice);
        return View::fetch(":step3");
    }

    /**
     * 提交安装信息（AJAX 接口）：校验 → 写库配置 → 建库 → 判断能不能动已有表
     *
     * 表单改走 AJAX 提交：出错时只把提示回给页面，不会把用户已经填好的内容冲掉。
     */
    public function step4()
    {
        if (!$this->request->isPost()) {
            $this->redirect('/install.php?s=index/step3');
        }

        $dbConfig = [
            'type'     => 'mysql',
            'hostname' => $this->request->param('dbhost', '', 'trim'),
            'username' => $this->request->param('dbuser', '', 'trim'),
            'password' => $this->request->param('dbpw', '', 'trim'),
            'hostport' => $this->request->param('dbport', '', 'trim'),
            'charset'  => $this->request->param('dbcharset', 'utf8mb4'),
        ];
        $dbName = $this->request->param('dbname', '', 'trim');
        $prefix = $this->request->param('dbprefix', '', 'trim');

        // 库名与表前缀会被拼进 SQL，格式不对一律拒绝
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName)) {
            $this->error('数据库名只能使用字母、数字和下划线，长度 1~64 位');
        }
        if (!preg_match('/^[A-Za-z0-9_]{0,20}$/', $prefix)) {
            $this->error('表前缀只能使用字母、数字和下划线，长度不超过 20 位');
        }
        if (!in_array($dbConfig['charset'], ['utf8mb4', 'utf8'], true)) {
            $this->error('数据库编码只能是 utf8mb4 或 utf8');
        }
        if (!preg_match('/^[A-Za-z0-9._\-]{1,100}$/', $dbConfig['hostname'])) {
            $this->error('数据库服务器地址格式不正确');
        }
        if (!preg_match('/^\d{1,5}$/', $dbConfig['hostport'])) {
            $this->error('数据库端口只能是数字');
        }

        $userLogin = (string)$this->request->param('manager', '', 'trim');
        $userPass  = (string)$this->request->param('manager_pwd', '');
        $userEmail = (string)$this->request->param('manager_email', '', 'trim');

        if (!preg_match('/^[A-Za-z0-9_.@\-]{3,32}$/', $userLogin)) {
            $this->error('管理员帐号只能使用字母、数字和 _ . @ - ，长度 3~32 位');
        }
        empty($userPass) && $this->error("密码不可以为空");
        strlen($userPass) < 6 && $this->error("密码长度最少6位");
        strlen($userPass) > 32 && $this->error("密码长度最多32位");
        if (!filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
            $this->error('请填写正确的电子邮箱地址');
        }

        // 覆盖安装：勾选 + 再输入一次库名，两者都对上才允许动已有表
        $force       = (int)$this->request->param('force', 0) === 1;
        $forceDbName = (string)$this->request->param('force_dbname', '', 'trim');
        if ($force && $forceDbName !== $dbName) {
            $this->error('确认重装时输入的数据库名与上面填的不一致，已取消安装');
        }

        session(null);
        $dbConfig['database'] = $dbName;
        $dbConfig['prefix']   = $prefix;
        $this->updateDbConfig($dbConfig);

        try {
            $db = Db::connect('install_db');
            $db->execute("CREATE DATABASE IF NOT EXISTS `{$dbName}` DEFAULT CHARACTER SET {$dbConfig['charset']}");
            $present = install_tables_present($db, $dbName, $prefix);
        } catch (\Exception $e) {
            Log::error('[install] 连接或创建数据库失败：' . $e->getMessage());
            $this->error('数据库连接或创建失败：' . $this->briefError($e));
        }

        if ($present) {
            $state       = install_state_read();
            $sameAttempt = isset($state['db']['database'], $state['db']['prefix'])
                && $state['db']['database'] === $dbName
                && (string)$state['db']['prefix'] === $prefix;

            if (!$sameAttempt && !$force) {
                $sample = implode('、', array_slice($present, 0, 3));
                $this->error(
                    '该数据库下已存在本系统的数据表（' . $sample . ' 等 ' . count($present) . ' 张），为保护已有数据已停止安装。'
                    . '请更换数据库名或表前缀；确实要清空重装，请勾选下方的确认项并再次输入数据库名',
                    '',
                    ['exists' => $present]
                );
            }
        }

        session('install.db_config', $dbConfig);
        // 勾了覆盖安装就一定重跑一遍 SQL：库里表已经齐的时候不能当「装完了」跳过，
        // 否则「确认清空重装」什么也没清
        session('install.force_reinstall', ($present && $force) ? 1 : 0);
        // 管理密码当场转成哈希存 session，后续步骤不再接触明文
        session('install.admin_info', [
            'username' => $userLogin,
            'pwd_hash' => password_hash($userPass, PASSWORD_BCRYPT),
            'email'    => $userEmail,
        ]);

        install_state_write([
            'stage' => 'running',
            'db'    => [
                'hostname' => $dbConfig['hostname'],
                'hostport' => $dbConfig['hostport'],
                'username' => $dbConfig['username'],
                'database' => $dbName,
                'prefix'   => $prefix,
                'charset'  => $dbConfig['charset'],
            ],
        ]);

        $this->success('信息校验通过', '', ['next' => '/install.php?s=index/step4run']);
    }

    /**
     * 进度页：执行安装并显示每一步结果（真正干活在 install / setDbConfig / setSite 三个接口里）
     */
    public function step4run()
    {
        $dbConfig = session('install.db_config');
        if (empty($dbConfig)) {
            $this->error('安装信息已失效，请重新填写数据库与管理员信息', '/install.php?s=index/step3');
        }
        return View::fetch(":step4");
    }

    /**
     * 导入出厂 SQL（一次性执行）
     *
     * 为什么不分批：整份 SQL 只有 68 KB / 49 条语句，一次执行就是毫秒级；
     * 切开执行反而要自己写切句器（引号里的分号容易切歪），
     * 而且 SET FOREIGN_KEY_CHECKS 这类会话级设置在分批之间会失效。
     * 「装一半」的兜底靠三件事：装前拦（已有表）、装后核（18 张表齐不齐）、失败可重来。
     */
    public function install()
    {
        $dbConfig = session('install.db_config');
        if (empty($dbConfig)) {
            $this->error('安装信息已失效，请重新填写数据库与管理员信息', '/install.php?s=index/step3');
        }

        $this->updateDbConfig($dbConfig);
        $expected = install_expected_tables();
        $prefix   = isset($dbConfig['prefix']) ? $dbConfig['prefix'] : '';
        $force    = (int)session('install.force_reinstall') === 1;

        try {
            $db      = Db::connect('install_db');
            $present = install_tables_present($db, $dbConfig['database'], $prefix);

            // 表已经齐了说明上次其实跑完了（超时、重复提交、浏览器断开都会走到这里），不再重复执行；
            // 但用户勾过「确认清空重装」的必须重跑
            if ($force || count($present) < count($expected)) {
                $sql = file_get_contents(dirname(__DIR__) . '/data/web.sql');
                $sql = str_replace(" `ymwl_", " `{$prefix}", $sql);
                if ($dbConfig['charset'] != 'utf8mb4') {
                    // 全局替换编码，兼容 CHARSET=utf8mb4、COLLATE=utf8mb4_unicode_ci 等无空格写法
                    $sql = str_replace("utf8mb4", $dbConfig['charset'], $sql);
                }
                $db->getPdo()->exec($sql);
                $present = install_tables_present($db, $dbConfig['database'], $prefix);
            }
        } catch (\Exception $e) {
            Log::error('[install] 导入出厂数据库失败：' . $e->getMessage());
            $this->error(
                '数据库导入失败：' . $this->briefError($e)
                . '。修好上面的问题后可以重新提交安装信息，重跑时本次已建的表会被重建',
                '',
                ['stage' => 'running']
            );
        }

        $missing = [];
        foreach ($expected as $table) {
            if (!in_array($prefix . $table, $present, true)) {
                $missing[] = $prefix . $table;
            }
        }
        if ($missing) {
            Log::error('[install] 出厂数据库导入不完整，缺少：' . implode(',', $missing));
            $this->error('数据库导入不完整，缺少 ' . count($missing) . ' 张表：' . implode('、', array_slice($missing, 0, 5)) . '。请检查数据库权限与字符集后重试');
        }

        $state          = install_state_read();
        $state['stage'] = 'db_done';
        install_state_write($state);
        session('install.force_reinstall', null);
        Cache::clear();

        $this->success('数据库导入完成', '', ['tables' => count($present)]);
    }

    public function setDbConfig()
    {
        $dbConfig = session('install.db_config');
        if (empty($dbConfig)) {
            $this->error('安装信息已失效，请重新填写数据库与管理员信息');
        }

        if (!fhy_create_db_config($dbConfig)) {
            $this->error('数据库配置文件写入失败，请检查 config 目录与根目录 .env 的写权限');
        }

        $this->success("数据配置文件写入成功!");
    }

    public function setSite()
    {
        $dbConfig = session('install.db_config');
        $admin    = session('install.admin_info');

        if (empty($dbConfig) || empty($admin) || empty($admin['pwd_hash'])) {
            $this->error('安装信息已失效，请重新填写数据库与管理员信息');
        }

        $this->updateDbConfig($dbConfig);

        // 站点地址按当前访问的域名自动填写，避免装完还挂着出厂域名
        $host = install_normalize_host(install_detect_host($this->request));

        try {
            $db      = Db::connect('install_db');
            $present = install_tables_present($db, $dbConfig['database'], $dbConfig['prefix']);
        } catch (\Exception $e) {
            Log::error('[install] 读取数据表信息失败：' . $e->getMessage());
            $this->error('网站创建失败：' . $this->briefError($e));
        }

        if (count($present) < count(install_expected_tables())) {
            $this->error('数据表不完整，请先完成数据库导入');
        }

        try {
            $db->name('admin')->where(['admin_id' => 1])->update([
                'username'    => $admin['username'],
                'pwd'         => $admin['pwd_hash'],
                'group_id'    => 1,
                'email'       => $admin['email'],
                'ip'          => getRealIp(),
                'create_time' => time(),
                'is_open'     => 1,
            ]);

            // 生成安装唯一标识(UUID v4)：出厂 SQL 里这一项是空的，每个站点装完各自有一份
            $bytes     = random_bytes(16);
            $bytes[6]  = chr(ord($bytes[6]) & 0x0f | 0x40);
            $bytes[8]  = chr(ord($bytes[8]) & 0x3f | 0x80);
            $installId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            $db->name('system_config')->where('field', '=', 'install_id')->update(['value' => $installId, 'update_time' => time()]);

            if ($host !== '') {
                $db->name('system_config')->whereIn('field', ['app_host', 'domain'])->update(['value' => $host, 'update_time' => time()]);
            }
        } catch (\Exception $e) {
            Log::error('[install] 写入管理员或站点配置失败：' . $e->getMessage());
            $this->error('网站创建失败：' . $this->briefError($e));
        }

        // 站点地址与签名密钥必须落到 .env 才算生效（.env 是唯一读取源）
        try {
            if ($host !== '') {
                env_save('APP_HOST', $host);
            }
            // 为当前部署生成独立的 JWT 签名密钥(APP_KEY)，避免所有站点共用相同密钥
            // HS256 要求密钥至少 32 字节，这里生成 64 位十六进制(256 位)
            env_save('APP_KEY', bin2hex(random_bytes(32)));
        } catch (\RuntimeException $e) {
            $this->error('站点密钥或站点地址写入 .env 失败：' . $e->getMessage());
        }

        $state          = install_state_read();
        $state['stage'] = 'app_done';
        install_state_write($state);
        Cache::clear();

        $this->success("网站创建完成!", '', ['host' => $host]);
    }

    protected function _deleteDir($R)
    {
        $handle = opendir($R);
        while (($item = readdir($handle)) !== false) {
            if ($item != '.' and $item != '..') {
                if (is_dir($R . '/' . $item)) {
                    $this->_deleteDir($R . '/' . $item);
                } else {
                    unlink($R . '/' . $item);
                }
            }
        }
        closedir($handle);
        return rmdir($R);
    }

    public function step5()
    {
        $state = install_state_read();
        $stage = isset($state['stage']) ? $state['stage'] : '';

        if ($stage === 'db_done') {
            $this->error('安装还没有收尾完成（数据库已导入，但配置或管理员未写入），请重新提交一次安装信息', '/install.php?s=index/step3');
        }
        if ($stage !== 'app_done') {
            $this->error('安装尚未完成，请按向导继续', '/install.php?s=index/step3');
        }

        $lock = app()->getRootPath() . 'config/install.lock';
        if (!@touch($lock)) {
            $this->error('安装锁写入失败：请给 config 目录写权限，或手工新建一个空的 config/install.lock 文件');
        }

        // 锁生成后进度文件就没用了，留着反而会让下次重装误判
        install_state_clear();

        $warn = [];
        if (!class_exists('ZipArchive')) {
            $warn[] = '当前服务器没有开启 Zip 扩展，以后无法使用「在线升级」，建议联系服务商开启';
        }
        if (!function_exists('openssl_verify')) {
            $warn[] = '当前服务器没有开启 OpenSSL 扩展，在线授权只能按不验签处理，建议联系服务商开启';
        }
        // 站点地址以刚写进 .env 的值为准；万一读不到就按当前访问域名显示，别让人看到空白
        $siteHost = (string)config('app.app_host');
        if ($siteHost === '') {
            $siteHost = install_normalize_host(install_detect_host($this->request));
        }

        View::assign('env_warn', $warn);
        View::assign('site_host', $siteHost);
        return View::fetch(":step5");
    }

    public function testDbPwd()
    {
        if (!$this->request->isPost()) {
            $this->error('非法请求方式！');
        }

        $dbConfig = [
            'type'     => 'mysql',
            'hostname' => $this->request->param('hostname', '', 'trim'),
            'username' => $this->request->param('username', '', 'trim'),
            'password' => $this->request->param('password', '', 'trim'),
            'hostport' => $this->request->param('hostport', '', 'trim'),
            'charset'  => 'utf8mb4',
        ];

        $supportInnoDb = false;
        $version       = '';

        try {
            $this->updateDbConfig($dbConfig);
            $conn    = Db::connect('install_db');
            $engines = $conn->query("SHOW ENGINES;");
            $row     = $conn->query("SELECT VERSION() AS v");
            $version = isset($row[0]['v']) ? (string)$row[0]['v'] : '';
            foreach ($engines as $engine) {
                if ($engine['Engine'] == 'InnoDB' && $engine['Support'] != 'NO') {
                    $supportInnoDb = true;
                    break;
                }
            }
        } catch (\Exception $e) {
            Log::error('[install] 数据库账号密码校验失败：' . $e->getMessage());
            $this->error('数据库账号或密码不正确');
        }

        if (!$supportInnoDb) {
            $this->error('数据库账号密码验证通过，但不支持 InnoDb 引擎，请更换 MySQL 版本或服务商');
        }

        // utf8mb4 从 MySQL 5.5.3 开始支持，选了它却版本不够会在建表阶段报错
        if ($this->request->param('charset') === 'utf8mb4' && $version !== '' && version_compare($version, '5.5.3', '<')) {
            $this->error('当前 MySQL 版本 ' . $version . ' 不支持 utf8mb4，请把数据库编码改成 utf8');
        }

        $this->success('验证成功！', '', ['version' => $version]);
    }

    /**
     * 检查目标库里是否已有本系统的表（只读，不建库也不删表）
     * 以前查的是一张出厂 SQL 里根本不存在的 {前缀}admin_menu，等于没查。
     */
    public function testDataExist()
    {
        if (!$this->request->isPost()) {
            $this->error('非法请求方式！');
        }

        $database = $this->request->param('database', '', 'trim');
        $prefix   = $this->request->param('dbprefix', '', 'trim');
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $database)) {
            $this->error('数据库名格式不正确');
        }

        $dbConfig = [
            'type'     => 'mysql',
            'hostname' => $this->request->param('hostname', '', 'trim'),
            'username' => $this->request->param('username', '', 'trim'),
            'password' => $this->request->param('password', '', 'trim'),
            'hostport' => $this->request->param('hostport', '', 'trim'),
            'charset'  => 'utf8mb4',
            'database' => $database,
            'prefix'   => $prefix,
        ];

        try {
            $this->updateDbConfig($dbConfig);
            $present = install_tables_present(Db::connect('install_db'), $database, $prefix);
        } catch (\Exception $e) {
            // 连不上就是连不上，不能像以前那样当「验证成功」放过去
            Log::error('[install] 检查数据库是否已存在数据失败：' . $e->getMessage());
            $this->error('数据库连接失败：' . $this->briefError($e, 120));
        }

        if (!$present) {
            $this->success('该数据库可用');
        }

        $state       = install_state_read();
        $sameAttempt = isset($state['db']['database'], $state['db']['prefix'])
            && $state['db']['database'] === $database
            && (string)$state['db']['prefix'] === $prefix;

        $this->success('检测到已有数据表', '', [
            'exists'       => $present,
            'same_attempt' => $sameAttempt,
        ]);
    }

    /**
     * 组装一条环境检测结果
     *
     * @param string $name    检测项名称
     * @param string $need    要求
     * @param mixed  $current 当前状态
     * @param bool   $ok      是否通过
     * @param string $level   block=必须满足，warn=建议满足
     * @param string $tip     未通过时给客户看的处理建议
     * @param string $impact  warn 项未通过的后果类型：feature=以后某个功能不能用，security=安全风险（数据可能被下载走）
     * @return array
     */
    protected function envCheck($name, $need, $current, $ok, $level, $tip = '', $impact = 'feature')
    {
        return [
            'name'    => $name,
            'need'    => $need,
            'current' => (string)$current,
            'ok'      => (bool)$ok,
            'level'   => $level,
            'tip'     => $ok ? '' : $tip,
            'impact'  => $impact,
        ];
    }

    /**
     * 把 php.ini 里 2M / 512K / 1G 这类写法换算成字节
     *
     * @param string $value
     * @return int
     */
    protected function iniSizeToBytes($value)
    {
        $value = trim((string)$value);
        if ($value === '') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        if (!in_array($unit, ['k', 'm', 'g'], true)) {
            return (int)$value;
        }
        $num = (float)$value;
        if ($unit === 'g') {
            $num = $num * 1024 * 1024 * 1024;
        } elseif ($unit === 'm') {
            $num = $num * 1024 * 1024;
        } else {
            $num = $num * 1024;
        }
        return (int)$num;
    }

    /**
     * 把异常信息收成一句能直接给客户看的话（完整原文已写日志）
     *
     * @param \Exception $e
     * @param int $limit 最多保留多少个字
     * @return string
     */
    protected function briefError(\Exception $e, $limit = 200)
    {
        $msg = trim((string)preg_replace('/\s+/u', ' ', $e->getMessage()));
        if (mb_strlen($msg) > $limit) {
            $msg = mb_substr($msg, 0, $limit) . '…';
        }
        return $msg;
    }

    public function testRewrite()
    {
        $this->success('success');
    }

    private function updateDbConfig($dbConfig)
    {
        $oldDbConfig                              = config('database');
        $oldDbConfig['connections']['install_db'] = $dbConfig;
        config($oldDbConfig, 'database');
    }

}

