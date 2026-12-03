<?php

namespace app\admin\controller;

use app\common\controller\AdminController;
use app\common\service\CacheService;
//控制器与模型同名，模型必须起别名，否则 Admin:: 会指到控制器本身
use app\admin\model\Admin as AdminModel;
use think\facade\Db;
use think\facade\View;
use think\App;


class Admin extends AdminController
{

    protected $selectpageFields = '`admin_id`,`username`,`realname`';

    public function __construct(App $app)
    {
        parent::__construct($app);

        $this->model = new \app\admin\model\Admin();
        
    }

    /**
     * 管理员列表
     * @NodeAnotation(title="员工管理")
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            if (input('selectFields')) {
                return $this->selectList();
            }
            list($page, $limit, $where) = $this->buildTableParames();

            //用户组1属于超级用户组不需要加范围
            if($this->admin['group_id']>1){
                $adminIds=(new AdminModel())->getViewAdminIds($this->admin,false);
                if(empty($adminIds)){
                    return json([
                        'code'  => 1,
                        'msg'   => '',
                        'count' => 0,
                        'data'  => [],
                    ]);
                }
                if($adminIds!=='ALL'){
                    $where[] = ['admin_id', 'in', $adminIds];
                }
            }

            $count = $this->model
                ->withJoin(['authGroup' => ['title'],'authRole' => ['name']],'LEFT')
                ->where($where)
                ->count();

            $list=[];
            if($count){
                $list = $this->model->withoutField('pwd,ip')
                    ->withJoin(['authGroup' => ['title'],'authRole' => ['name']],'LEFT')
                    ->where($where)
                    ->page($page, $limit)
                    ->order('admin_id DESC')
                    ->select()->toArray();
            }

            $data = [
                'code'  => 1,
                'msg'   => '',
                'count' => $count,
                'data'  => $list,
            ];
            return json($data);
        }

        return $this->fetch();
    }

    /**
     * 添加管理员
     * @NodeAnotation(title="添加")
     */
    public function add()
    {
        if($this->request->isAjax()){
            $data = $this->request->post();
            $max_admin_num=config('app.max_admin_num');
            if($max_admin_num && $max_admin_num>0){
                $adminCount=AdminModel::where('group_id','>',0)->count();
                if($adminCount>=$max_admin_num){
                    $this->error('管理员人数超过限制，请联系管理员提高限制');
                }
            }
            $admin_id = AdminModel::where(['username'=>$data['username']])->value('admin_id');
            if ($admin_id) {
                $this->error(fy("The user name already exists, please re-enter the user name"));
            }

            $data['pwd'] = input('post.pwd', '','trim');
            $data['create_time'] = time();
            $data['ip'] = getRealIp();

            if($this->admin['group_id']>1){
                $groupIds=(new \app\admin\model\AuthGroup())->getChildrenGroupIds($this->admin,false);
                if(!in_array($data['group_id'],$groupIds)){
                    $this->error(fy("Illegally unauthorized selection of user groups"));
                }
                $level=\think\facade\Db::name('auth_role')->where('id','=',$this->admin['role_id'])->value('level');
                $role_ids = \think\facade\Db::name('auth_role')->field('id,name')->where('level','<',$level)->column('id');
                if(!in_array($data['role_id'],$role_ids)){
                    $this->error('角色禁止越权赋值');
                }

                $adminIds=(new AdminModel())->getViewAdminIds($this->admin,true);
                if(empty($adminIds)){
                    if($data['parent_id']>0){
                        $this->error('直属上级禁止越权赋值!');
                    }

                }else {
                    if ($adminIds !== 'ALL' && !in_array($data['parent_id'],$adminIds)) {
                        $this->error('直属上级禁止越权赋值!');
                    }
                }

            }
            //验证
            try {
                validate('app\admin\validate\Admin')->check($data);
            } catch (\think\exception\ValidateException $e) {
                // 验证失败 输出错误信息
                $this->error($e->getError());
            }

            if (empty($data['pwd'])) {
                $this->error(fy("Password cannot be empty"));
            }
            $data['pwd']=password_hash($data['pwd'], PASSWORD_BCRYPT);
            //添加
            if (AdminModel::create($data)) {
                $this->success(fy("Successfully added"),myurl('index'));
            } else {
                $this->error(fy("Add failed"));

            }
        }else{
            return view();
        }
    }

    /**
     * 删除管理员
     * @NodeAnotation(title="删除")
     */
    public function delete()
    {
        $admin_id=input('get.admin_id');
        if($admin_id==1){
            return json(['code'=>0,'msg'=>fy("Super administrator accounts are prohibited from being deleted")]);
        }
        if($admin_id==$this->admin['admin_id']){
            return json(['code'=>0,'msg'=>fy("Forbid deleting itself")]);
        }
        $this->modifyPermissions($admin_id);
        AdminModel::where('admin_id','=',$admin_id)->delete();
        CacheService::instance()->clearAuthCache((int)$admin_id);
        return json(['code'=>1,'msg'=>fy("Delete succeeded").'!']);
    }

    /**
     * 修改管理员状态
     * @NodeAnotation(title="状态")
     */
    public function state()
    {
        $id=input('post.id');
        $is_open=input('post.is_open');
        if (empty($id)){
            $result['status'] = 0;
            $result['info'] = fy('Wrong request parameters');
            $result['url'] = myurl('index');
            return json($result);
        }
        $this->modifyPermissions($id);
        Db::name('admin')->where('admin_id','=',$id)->update(['is_open'=>$is_open]);
        CacheService::instance()->clearAuthCache((int)$id);
        $result['status'] = 1;
        $result['info'] = fy("Modification succeeded");
        $result['url'] = myurl('index');
        return json($result);
    }

    /**
     * 更新管理员信息
     * @NodeAnotation(title="修改")
     */
    public function edit($id = 0)
    {
        //父类 Curd trait 声明了 edit($id)，签名必须兼容；页面用 admin_id 传参，两个都兼容
        $admin_id=(int)$id;
        if($admin_id<=0){
            $admin_id=$this->request->param('admin_id',0,'int');
        }
        $this->modifyPermissions($admin_id);
        $admin = new AdminModel();
        $row = $admin->getInfo($admin_id);
        if($this->request->isPost()){
            $data = $this->request->post();
            $pwd=input('post.pwd');
            $map[] = ['admin_id','<>',$admin_id];
            $where['admin_id'] = $admin_id;
            if($row['admin_id']==$data['parent_id']){
                $this->error('直属上级不能设置成自己');

            }

            if($this->admin['group_id']>1){
                $adminIds=(new AdminModel())->getChildrenAdminIds($this->admin,true);

                if(!in_array($admin_id,$adminIds)){
                    $this->error('非法越权操作');
                }
                $groupIds=(new \app\admin\model\AuthGroup())->getChildrenGroupIds($this->admin,true);

                if(!in_array($data['group_id'],$groupIds)){
                    $this->error('部门岗位禁止越权赋值');
                }

                $level=\think\facade\Db::name('auth_role')->where('id','=',$this->admin['role_id'])->value('level');
                $role_ids = \think\facade\Db::name('auth_role')->field('id,name')->where('level','<',$level)->column('id');
                if(!in_array($data['role_id'],$role_ids)){
                    $this->error('角色禁止越权赋值');

                }
                $adminIds=(new AdminModel())->getViewAdminIds($this->admin,true);
                if(empty($adminIds)){
                    if($data['parent_id']>0){
                        $this->error('直属上级禁止越权赋值!');
                    }

                }else {
                    if ($adminIds !== 'ALL' && !in_array($data['parent_id'],$adminIds)) {
                        $this->error('直属上级禁止越权赋值!');
                    }
                }

            }

            if($data['username']){
                $map[] = ['username','=',$data['username']];
                $check_user = AdminModel::where($map)->find();
                if ($check_user) {
                    $this->error(fy("The user name already exists, please re-enter the user name"));
                }
            }
            if ($pwd){
                $data['pwd']=password_hash($pwd, PASSWORD_BCRYPT);
            }else{
                unset($data['pwd']);
            }
            try {
                if($admin_id==1){
                    unset($data['group_id']);
                }
                validate('app\admin\validate\Admin')->check($data);
            } catch (\think\exception\ValidateException $e) {
                // 验证失败 输出错误信息
                $this->error($e->getError());
            }
            AdminModel::update($data,$where);
            CacheService::instance()->clearAuthCache($admin_id);

            if( $admin_id == $this->admin['admin_id']){
                $admin=Db::name('admin')->withoutField('pwd,ip')->where('admin_id', '=',$this->admin['admin_id'])->find();
                session('admin',$admin);
            }
            $this->success(fy("Modification succeeded"),myurl('index'));
        }else{


            View::assign('row', $row);
            return view();
        }
    }
    
}