<?php
namespace app\admin\controller;
use think\facade\Lang;
use think\facade\View;
use think\facade\Db;
use think\facade\Cache;
use app\BaseController;
use app\admin\service\AuthService;
class Common extends BaseController
{

    protected $mod,$system,$module,$adminRules,$HrefId;
    protected $authService;

    public $admin=[];
    public $auto_record_log=1;

    /**
     * 公共动作白名单：不需要权限节点、所有登录用户都能用的框架自带接口（小写）
     *
     * 权威清单在 AuthService::PUBLIC_ACTIONS，这里只做引用。
     * 保留属性而不直接写常量，是为了子类仍可按需覆盖（当前没有子类覆盖）。
     *
     * @var array
     */
    protected $publicActions = AuthService::PUBLIC_ACTIONS;

    protected function initialize()
    {
        $this->admin=session('admin');

        // 自动登录：session中没有用户但cookie有remember_token时尝试免密登录
        if (empty($this->admin)) {
            $rememberToken = cookie('remember_token');
            if (!empty($rememberToken)) {
                $adminModel = new \app\admin\model\Admin();
                $user = $adminModel->loginByRememberToken($rememberToken);
                if ($user) {
                    // 自动登录同样先换会话 ID（与账号密码登录一致，防会话固定）
                    app('session')->regenerate(true);
                    session('admin', $user);
                    $this->admin = $user;
                    // 刷新token（每次自动登录后更换，防止重用）
                    $newRawToken = $adminModel->generateRememberToken((int)$user['admin_id']);
                    cookie('remember_token', $newRawToken, config('fhx.remember_token_ttl'));
                } else {
                    // token无效，清除cookie
                    cookie('remember_token', '');
                }
            }
        }

        //判断管理员是否登录
        if (empty($this->admin)) {
            session('referer',$this->request->url());
            if($this->request->isAjax()){
                $this->error(fy("Please log in"),myurl('login/index'),[],3,[],-200);
            }else{
                $this->redirect(myurl('login/index'));
            }

        }
        //session 里存的是登录那一刻的快照：账号被删或被停用后，旧登录态会一直有效到会话过期。
        //每个请求按主键回查一次账号是否还在、是否启用（单表主键查询，代价可忽略），
        //失效就清 session 与免密 cookie，按未登录处理；这里直查库而不走权限缓存，
        //是为了不依赖「删除/停用时有没有清缓存」这一个动作
        $adminAlive = Db::name('admin')
            ->where('admin_id', (int)($this->admin['admin_id'] ?? 0))
            ->field('admin_id,is_open')
            ->find();
        if (empty($adminAlive) || (int)$adminAlive['is_open'] !== 1) {
            session(null);
            cookie('remember_token', '');
            if($this->request->isAjax()){
                $this->error(fy("Please log in"),myurl('login/index'),[],3,[],-200);
            }
            $this->redirect(myurl('login/index'));
        }
        // 日志自动清理：按 config('app.auto_clear_logs') 删过期日志，每自然日只跑一次。
        // 放在登录身份确认之后，手动登录与「记住我」免密登录都会走到这里，登录页本身不触发
        $this->autoClearLogs();
        define('CONTROLLER',strtolower($this->request->controller()));
        define('ACTION',strtolower($this->request->action()));
        //权限管理：判定结论与操作日志要用的记账数据一次取齐（判定实现在 AuthService::resolve）
        $this->authService = AuthService::instance();
        $path = CONTROLLER.'/'.ACTION;
        //行内「快速修改」（状态开关、排序）本质就是编辑，不单独建节点：
        //没有单独登记 modify 时，按同一控制器的 edit 节点判定，组管理员不用为一个开关多点一次勾选
        $authCtx = $this->authService->resolve(
            (int)$this->admin['admin_id'],
            $path,
            ACTION == 'modify' ? CONTROLLER.'/edit' : null
        );
        //当前操作权限ID（只有「已登记 + 需要校验」的节点才有编号，操作日志记账用它）
        $this->HrefId = $authCtx['href_id'];
        //当前管理员拥有的节点编号（超管不需要）
        $this->adminRules = $authCtx['rules'];
        //权限判定：超管全放行；页面自带的公共接口直接放行；其余按服务层结论报错
        //（白名单比照时去掉下划线，与其他地方的控制器名归一化保持一致）
        if( !$authCtx['allowed'] && !in_array(str_replace('_', '', $path), $this->publicActions, true) ){
            if( 'no_node' === $authCtx['reason'] ){
                $this->error(fy("This operation has no permission node configured").' ('.$path.')');
            }
            $this->error(fy("You do not have this operation permission"));
        }

        $this->system = getsavecache('System');
        View::assign('system',$this->system);
        View::assign('admin',$this->admin);
//        var_dump($this->HrefId);
        if($this->auto_record_log && $this->HrefId && $this->request->isPost()){
            \app\common\model\AdminLog::record($this->admin,$path,$this->HrefId);
        }
        $this->viewInit();
    }
    /**
     * 清理过期操作日志与登录日志，每自然日只执行一次
     *
     * 两张表的 create_time 都没有索引，不设节流的话每次后台请求都会全表扫描，
     * 所以用「当天标记」拦住当天后续请求；标记先写后删，并发请求同时到达时也只有一个真正执行。
     * 清理失败不重试也不报错——日志清理不能影响后台正常访问。
     */
    private function autoClearLogs()
    {
        $days = (int)config('app.auto_clear_logs');
        if ($days <= 0) {
            return;
        }
        $mark = 'auto_clear_logs_'.date('Ymd');
        if (Cache::get($mark)) {
            return;
        }
        Cache::set($mark, 1, 86400);
        $deadline = time() - $days * 86400;
        try {
            Db::name('admin_log')->where('create_time', '<', $deadline)->delete();
            Db::name('login_log')->where('create_time', '<', $deadline)->delete();
        } catch (\Throwable $e) {
            // 当天不重试：反复扫大表的代价比晚一天清理更大
        }
    }
    //空操作
    public function _empty(){
        $this->error('空操作，返回上次访问页面中...');
    }

    /**
     * 初始化视图参数
     */
    private function viewInit(){
        list($thisModule, $thisController, $thisAction) = [app('http')->getName(), $this->request->controller(), $this->request->action()];
        list($thisControllerArr, $jsPath) = [explode('.', $thisController), null];
        foreach ($thisControllerArr as $vo) {
            empty($jsPath) ? $jsPath = parse_name($vo) : $jsPath .= '/' . parse_name($vo);
        }
        $thisControllerJsPath = "{$thisModule}/js/{$jsPath}.js";


        $data = [
            'ADMIN'      => $this->admin,
            'MODULE'      => $thisModule,
            'CONTROLLER'       => parse_name($thisController),
            'JSPATH'       => $jsPath,
            'ACTION'           => $thisAction,
            'thisRequest'          => parse_name("{$thisModule}/{$thisController}/{$thisAction}"),
            'CONTROLLER_JS_PATH' => "{$thisControllerJsPath}",
            'AUTOLOAD_JS'           => true,
            'IS_SUPER_ADMIN'         => false,
            'LANG'         => Lang::getLangSet(),
            'VERSION'              => env('APP_DEBUG') ? time() : config('version.version'),
            'SOFT_VERSION'              => config('version.version'),
            'SOFT_NAME'              => config('version.name'),
            'SOFT_ID'              => config('version.id'),
            'CSRF_TOKEN'              => csrf_token(),
            'ADMINPAGESIZE'              => $this->system['admin_pagesize'],
            'MY_PUBLIC'              => __MY_PUBLIC__,
            'MODULEURL'      => rtrim((string)url("/", [], false), '/'),
        ];
//加载当前控制器语言包
        if($this->request->get('callback')!='define'){
            $this->loadlang($jsPath);
        }

        \think\facade\View::assign('config',$data);
    }
    /**
     * 加载语言文件
     * @param string $name
     */
    protected function loadlang($name)
    {
//        $name = parse_name($name);
        $name = preg_match("/^([a-zA-Z0-9_\.\/]+)\$/i", $name) ? $name : 'index';
        $lang = Lang::getLangSet();
        $lang = preg_match("/^([a-zA-Z\-_]{2,10})\$/i", $lang) ? $lang : 'zh-cn';
//        D:\web\crm.laikephp.com\app\admin\/lang/en-us/index.php
//        var_dump('common');
//        var_dump($this->app->getAppPath() . 'lang/' . $lang . '/' . str_replace('.', '/', $name) . '.php');
        Lang::load($this->app->getAppPath() . 'lang/' . $lang . '/' . str_replace('.', '/', $name) . '.php');
    }

    /**
     * 渲染配置信息
     * @param mixed $name  键名或数组
     * @param mixed $value 值
     */
    protected function assignconfig($name, $value = '')
    {
        $this->app->view->config = array_merge($this->app->view->config ? $this->app->view->config : [], is_array($name) ? $name : [$name => $value]);
    }

}
