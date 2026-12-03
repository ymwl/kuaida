<?php
namespace app\admin\controller;

use app\common\controller\AdminController;
use think\App;
use think\facade\Cache;
use think\facade\Lang;
use think\facade\View;
use think\facade\Db;

class Index extends AdminController
{
    public function __construct(App $app)
    {
        parent::__construct($app);

    }
    public function index(){
        $this->app->view->engine()->layout(false);
        return View::fetch();
    }
    /**
     * 后台欢迎页（出厂「后台固定页」指向 index/main）
     * 只做展示：不写库、不缓存；快捷入口按当前管理员权限过滤，避免点进去被拦成 403
     * 日志自动清理已移到 Common::initialize()（每自然日一次），不在这里做
     */
    public function main()
    {
        // 常用入口的候选节点，按这里的顺序展示，只显示库里存在且有权限的
        $wanted = [
            'admin/index'             => '员工管理',
            'auth.group/index'        => '部门权限',
            'system.config/index'     => '系统配置',
            'addon/addon/index'       => '插件管理',
            'system.uploadfile/index' => '上传管理',
            'login.log/index'         => '登录日志',
        ];

        $where = [['href', 'in', array_keys($wanted)]];
        // 非超管只显示本组已勾选的节点：口径与框架的权限判定一致（同一个缓存），避免点进去被拦成没权限
        $perm    = \app\common\service\CacheService::instance()->getAdminPermission((int)($this->admin['admin_id'] ?? 0));
        $groupId = (int)($perm['group_id'] ?? 0);
        if ($groupId > 1) {
            $ids     = array_filter(array_map('intval', explode(',', (string)($perm['rules'] ?? ''))));
            $where[] = ['id', 'in', $ids ?: [0]];
        }

        $rows = Db::name('auth_rule')->where($where)->field('title,href,icon')->select()->toArray();
        $map  = [];
        foreach ($rows as $row) {
            $map[$row['href']] = $row;
        }

        $entries = [];
        foreach ($wanted as $href => $title) {
            if (!isset($map[$href])) {
                continue;
            }
            $entries[] = [
                'title' => (string)($map[$href]['title'] ?: $title),
                'icon'  => (string)($map[$href]['icon'] ?: 'fa fa-circle-o'),
                'href'  => myurl($href),
            ];
        }

        // MySQL 版本查不到也不影响页面，失败就空着
        $mysql = '';
        try {
            $version = Db::query('select version() as v');
            $mysql   = (string)($version[0]['v'] ?? '');
        } catch (\Throwable $e) {
            $mysql = '';
        }

        View::assign('entries', $entries);
        View::assign('welcome', [
            // 客户把「网站名称」清空时不能让标题变成「欢迎使用」半截话
            'name'    => (string)(($this->system['name'] ?? '') ?: '符号象快搭框架'),
            'who'     => (string)(($this->admin['realname'] ?? '') ?: ($this->admin['username'] ?? '')),
            'version' => (string)config('version.version'),
            'build'   => (string)config('version.build'),
            'php'     => PHP_VERSION,
            'mysql'   => $mysql,
            'think'   => \think\facade\App::version(),
            'upload'  => ini_get('upload_max_filesize'),
            // 后台不消费的公告配置（系统配置里可编辑），拿来当欢迎页的公告条，客户装完可以换成自己的通知
            'notice'  => trim((string)($this->system['notice'] ?? '')),
        ]);

        return View::fetch();
    }


    public function clear(){
        Cache::clear();
        $this->success(lang('Clear cache successful'));

    }

    //退出登陆
    public function logout(){
        $adminId = session('admin.admin_id');
        if ($adminId) {
            (new \app\admin\model\Admin())->clearRememberToken((int)$adminId);
        }
        cookie('remember_token', '');
        // 销毁会话并换新 ID：旧 ID（可能被攻击者事先知道）作废，只把跳转来源写进新会话
        app('session')->destroy();
        session('referer',$_SERVER['HTTP_REFERER'] ?? '');
        $this->redirect(myurl('login/index'));
    }


    /**
     * 切换语言
     */
    public function language()
    {
        $lang = input('get.lang');
        if (!in_array($lang, config('lang.allow_lang_list'))) {
            $lang = 'zh-cn';
        }
        cookie(config('lang.cookie_var'), $lang);
        Cache::clear();
        $this->success(lang('The change succeeded'));

    }
}
