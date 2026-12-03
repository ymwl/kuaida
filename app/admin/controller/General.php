<?php
namespace app\admin\controller;
use think\facade\View;
use think\facade\Db;
use app\admin\model\Admin;
use app\admin\model\AuthGroup;
use app\admin\model\AuthRule;
use think\facade\Request;
use think\Validate;

class General extends Common
{
    /**
     * 模板布局：与后台表单页统一外壳（layout/default.html）
     * @var string
     */
    protected $layout = 'layout/default';

    protected function initialize()
    {
        parent::initialize();
        $this->layout && $this->app->view->engine()->layout($this->layout);
    }

    //个人信息修改
    public function profile(){
        if($this->request->isPost()){
             $data['avatar']=$this->request->post('avatar','/static/admin/images/0.jpg','trim');
            $data['email']=$this->request->post('email','','trim');
            $data['phone']=$this->request->post('phone','','trim');
            $data['wechat']=$this->request->post('wechat','','trim');
            $newpwd=$this->request->post('newpwd','','trim');
            if ($newpwd){
                $newpwd2=$this->request->post('newpwd2','','trim');
                if ($newpwd!=$newpwd2){
                    $this->error('两次密码输入不一致');
                }
//                密码验证是否正确
                $oldpwd=$this->request->post('oldpwd','','trim');

                if (empty($oldpwd)){
                    $this->error('修改密码时当前密码必须填写');
                }
                $user=Db::name('admin')->field('pwd')->where('username',$this->admin['username'])->find();
                // 只认 bcrypt 哈希，不再兼容旧版 MD5+salt 密码
                if (!password_verify($oldpwd, $user['pwd'])){
                    $this->error('当前密码错误');
                }


                $data['pwd']=password_hash($newpwd, PASSWORD_BCRYPT);
            }
            Db::name('admin')->where('admin_id', '=',$this->admin['admin_id'])->update($data);
            $admin=Db::name('admin')->withoutField('pwd,ip')->where('admin_id', '=',$this->admin['admin_id'])->find();
            if ($newpwd){
//                修改密码则退出登录（同时作废跨站令牌，下次登录重新生成）
                session('admin',null);
                session('csrf_token',null);
            }else{
                session('admin',$admin);
            }

            $this->success(fy("Modification succeeded"));

        }else{

            $admin=Db::name('admin')->withoutField('pwd,ip')->where('admin_id', '=',$this->admin['admin_id'])->find();
            View::assign('info_raw', $admin);
            View::assign('info', json_encode( $admin,true));
            View::assign('title',lang('edit').lang('admin'));
            return view();
        }
    }

}