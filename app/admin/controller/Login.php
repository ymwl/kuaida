<?php
namespace app\admin\controller;
use think\facade\Db;
use think\facade\Lang;
use think\facade\View;
use app\BaseController;
use app\admin\model\Admin;

class Login extends BaseController
{
    private $system;
    public $admin=[];
    public function initialize(){
        $this->admin=session('admin');
        if (!empty($this->admin)) {
            $this->redirect(myurl('index/index'));
        }

        $this->system = getsavecache('System');
        View::assign('system',$this->system);
    }

    public function index(){
        $thisController =  $this->request->controller();
        list($thisControllerArr, $jsPath) = [explode('.', $thisController), null];
        foreach ($thisControllerArr as $vo) {
            empty($jsPath) ? $jsPath = parse_name($vo) : $jsPath .= '/' . parse_name($vo);
        }
        $name = preg_match("/^([a-zA-Z0-9_\.\/]+)\$/i", $jsPath) ? $jsPath : 'index';
        $lang = Lang::getLangSet();
        $lang = preg_match("/^([a-zA-Z\-_]{2,10})\$/i", $lang) ? $lang : 'zh-cn';
        Lang::load($this->app->getAppPath() . 'lang/' . $lang . '/' . str_replace('.', '/', $name) . '.php');
        if($this->request->isPost()) {
            $check = $this->request->checkToken('__token__');
            if(false === $check) {
                $this->error('无效的token，请重试');
            }
            $data = $this->request->post('',[],'trim');
            if(empty($data['username']) || empty($data['password'])){
                $this->error( fy('Account number and password must be filled in'));
            }

            $ip = getRealIp();
            $todayStart = strtotime(date('Y-m-d'));

            // IP级别登录失败检查（同一IP当天最多15次失败）
            $ipFailures = Db::name('login_log')->where([
                ['ip', '=', $ip],
                ['info', 'not like', '%Login succeeded%'],
                ['create_time', '>=', $todayStart]
            ])->count();
            if ($ipFailures > 15) {
                $this->error('您的IP今天登录失败次数过多，请明天再试');
            }

            // 用户名级别登录失败检查（同用户当天最多6次失败）
            $loginfailure = Db::name('login_log')->where([
                ['username', '=', $data['username']],
                ['info', '=', 'Login user name or password error, login failed'],
                ['create_time', '>=', $todayStart]
            ])->count();
            if($loginfailure > 6){
                $this->error('您的账号今天登录失败'.$loginfailure.'次，请明天再试');
            }
            $adminModel = new Admin();
            $return = $adminModel->login($data,$this->system['code']);
            $ismoblie =$this->request->isMobile();
            $ip =getRealIp();
            $login_side=$ismoblie?2:1;
            $admin=session('admin');
            Db::name('login_log')->insert([
                'admin_id'=>isset($admin['admin_id'])?$admin['admin_id']:0,
                'username'=>isset($admin['username'])?$admin['username']:$data['username'],
                'ip'=>$ip,
                'login_side'=>$login_side,
                'info'=>$return['msg'],
                'create_time'=>time()
            ]);
            if($return['code']){
                if(empty($data['remember'])){
                    cookie('username','');
                    cookie('remember_token','');
                }else{
                    cookie('username',$data['username'],config('fhx.remember_username_ttl'));
                    // 安全token机制：生成随机token，hash存DB，原始值存Cookie
                    $rawToken = $adminModel->generateRememberToken($admin['admin_id']);
                    cookie('remember_token', $rawToken, config('fhx.remember_token_ttl'));
                }

                session('referer',null);
                $this->success(fy($return['msg']));

            }else{

                $this->error( fy($return['msg']));
            }

        }else{

            return View::fetch();
        }
    }
}
