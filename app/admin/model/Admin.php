<?php
namespace app\admin\model;
use think\Model;

use think\facade\Db;
class Admin extends Model
{
    protected $pk = 'admin_id';
    public function login($data,$code){
        if($code){
            if(!isset($data['vercode']) || !$this->check($data['vercode'])){
                return ['code' => 0, 'msg' => 'Login verification code error'];
            }
        }
        $user=Db::name('admin')->field('`admin_id`,`username`,`realname`,`pwd`,`group_id`,`avatar`,`isphone`,`is_open`,`role_id`,phone,email,wechat')->where('username',$data['username'])->find();
        if($user) {
            if($user['is_open']<1){
                return ['code' => 0, 'msg' => 'The currently logged-on user is disabled and logon is prohibited'];
            }
            // 只认 bcrypt 哈希，不再兼容旧版 MD5+salt 密码
            $passwordValid = password_verify($data['password'], $user['pwd']);
            if ($passwordValid && $user['is_open']==1){
                unset($user['pwd']);
                unset($user['is_open']);
                // 登录成功先换一个会话 ID 再写登录态：
                // 攻击者事先塞给浏览器的旧 ID 登录后不能直接变成管理员会话（会话固定）
                app('session')->regenerate(true);
                session('admin',$user);
                return ['code' => 1, 'msg' => 'Login succeeded']; //信息正确
            }else{
                return ['code' => 0, 'msg' => 'Login user name or password error, login failed']; //密码错误
            }
        }else{
            return ['code' => 0, 'msg' => 'Login user name or password error, login failed']; //用户不存在
        }
    }
    public function getInfo($admin_id){
        $info = Db::name('admin')->withoutField('pwd')->find($admin_id);
        return $info;
    }
    public function check($code){
        return captcha_check($code);
    }
    //    获取下级所有用户信息
    public function getChildrenAdminName($admin,$withself = false){
//取出所有用户组
        $authGroup = \think\facade\Db::name('auth_group')->field('id,pid,title')->order('pid asc,id asc')->select()->toArray();
//        回去当前组的所有下级
        $childrenGroupIds=\fhx\Tree::getChildrenIds($authGroup, $admin['group_id'], false);

        $adminList=[];
        if($withself)$adminList[]=$admin['username'];
        if(!$childrenGroupIds) return $adminList;
        $adminInfos=\think\facade\Db::name('admin')->where('group_id','in',$childrenGroupIds)->column('username');
        return  array_merge($adminInfos,$adminList);
    }

    //    获取下级所有Id信息
    public function getChildrenAdminIds($admin,$withself = false,$groupself = false){
//取出所有用户组
        $authGroup = \think\facade\Db::name('auth_group')->field('id,pid,title')->order('pid asc,id asc')->select()->toArray();
//        回去当前组的所有下级
        $childrenGroupIds=\fhx\Tree::getChildrenIds($authGroup, $admin['group_id'], $groupself);
        $adminList=[];
        if($withself)$adminList[]=$admin['admin_id'];
        if(!$childrenGroupIds) return $adminList;
        $adminInfos=\think\facade\Db::name('admin')->where('group_id','in',$childrenGroupIds)->column('admin_id');
        return  array_merge($adminInfos,$adminList);
    }
//    返回当前用户角色查看权限对应用户名
    public function getViewAdminName($admin,$withself = false){
        $adminIds=$this->getViewAdminIds($admin,$withself);
        if($adminIds!=='ALL' && !empty($adminIds)){
            $adminIds =self::where('admin_id' , 'in', $adminIds)->column('username');
        }
        return $adminIds;
    }
    //    根据条件获取条件所有Id信息
    public function getViewAdminIds($admin,$withself = false){
// (0:本人,1:下属, 2:本部门, 3:仅下属部门,4:本部门及下属部门,5:全部)
        //展示下属的和自己的
        $type = \think\facade\Db::name('auth_role')->where('id','=',$admin['role_id'])->cache('admin_auth_role_id'.$admin['role_id'])->value('type');
        if($type=='5'){
            return 'ALL';
        }
        $admin_ids = [];
        switch ($type) {
            case '0'://本人
                break;
            case 'sub_departments'://所有下级部门
                $admin_ids = $this->getChildrenAdminIds($admin);
                break;
            case 'self_sub_departments'://本部门和所有下级部门
                $admin_ids = $this->getChildrenAdminIds($admin,false,true);

                break;
            case '1'://下属
                $admin_ids = self::where([
                    'parent_id' => $admin['admin_id'],
                ])->column('admin_id');
                break;
            case '2'://本部门
                $admin_ids = self::where([
                    'group_id' => ['=', $admin['group_id']],
                    'admin_id' => ['<>', $admin['admin_id']]
                ])->column('admin_id');
                break;
            case '3'://仅下属部门
//                找到所有下属的部门
                $xiashu_group_ids = self::where([
                    'parent_id' => $admin['admin_id'],
                ])->column('group_id');
//                找到所有下属部门的人
                if($xiashu_group_ids){
//                    找到所有下属部门的人
                    $admin_ids = self::where([
                        ['group_id' ,'in', $xiashu_group_ids],
                        ['admin_id' ,'<>', $admin['admin_id']]
                    ])->column('admin_id');
                }
                break;
            case '4'://本部门及下属部门
                //                找到所有下属的部门包括本部门
                $xiashu_or_group_ids = self::where(
                    'parent_id' ,'=',$admin['admin_id']
                )->whereOr('group_id','=',$admin['group_id'])->column('group_id');
//                找到所有下属部门的人
                if($xiashu_or_group_ids){
//                    找到所有下属部门的人
                    $admin_ids = self::where([['group_id' ,'in', $xiashu_or_group_ids], ['admin_id','<>',$admin['admin_id']]])->column('admin_id');
                }
                break;
            case '5'://全部
                return 'ALL';
                break;

        }
        if($withself){
            $admin_ids=array_merge($admin_ids,[$admin['admin_id']]);
        }
        return $admin_ids;
    }


    public function authGroup()
    {
        return $this->belongsTo('app\admin\model\AuthGroup', 'group_id', 'id');
    }
    public function authRole()
    {
        return $this->belongsTo('app\admin\model\AuthRole', 'role_id', 'id');
    }

    /**
     * 生成"记住我"登录令牌
     * 将hash存入数据库，原始token返回给调用方存入Cookie
     * @param int $adminId 管理员ID
     * @return string 原始token（用于存入Cookie）
     */
    public function generateRememberToken(int $adminId): string
    {
        $rawToken = bin2hex(random_bytes(32)); // 64字符随机串
        $tokenHash = hash('sha256', $rawToken);
        Db::name('admin')->where('admin_id', $adminId)->update([
            'remember_token' => $tokenHash,
        ]);
        return $rawToken;
    }

    /**
     * 通过"记住我"Token查找用户（仅验证，不写session不刷新token）
     * @param string $rawToken Cookie中的原始token
     * @return array|null 成功返回用户信息数组，失败返回null
     */
    public function loginByRememberToken(string $rawToken): ?array
    {
        if (empty($rawToken) || strlen($rawToken) !== 64) {
            return null;
        }
        $tokenHash = hash('sha256', $rawToken);
        $user = Db::name('admin')
            ->field('`admin_id`,`username`,`realname`,`group_id`,`avatar`,`isphone`,`is_open`,`role_id`,phone,email,wechat')
            ->where('remember_token', $tokenHash)
            ->where('is_open', 1)
            ->find();
        return $user ?: null;
    }

    /**
     * 清除"记住我"Token
     * @param int $adminId 管理员ID
     */
    public function clearRememberToken(int $adminId): void
    {
        Db::name('admin')->where('admin_id', $adminId)->update([
            'remember_token' => '',
        ]);
    }

}

