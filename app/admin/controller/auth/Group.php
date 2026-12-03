<?php

namespace app\admin\controller\auth;

use app\common\controller\AdminController;
use app\common\service\CacheService;

use think\App;
use think\facade\View;
use fhx\Tree;

/**
 * @ControllerAnnotation(title="auth_group")
 */
class Group extends AdminController
{

    /**
     * 允许修改的字段
     * @var array
     */
    protected $allowModifyFields = [];
    protected $sort = [
        'id'   => 'ASC',
    ];

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new \app\admin\model\AuthGroup();
        
    }

    /**
     * 非超管只能操作自己管辖的**下级组**（不含本组）
     *
     * 本组不能动：能改本组就等于给自己提权，能删本组就把自己弄成孤儿账号。
     */
    private function checkGroupScope($groupId)
    {
        if ((int) $this->admin['group_id'] === 1) {
            return true;
        }
        $allowIds = array_map('intval', (new \app\admin\model\AuthGroup())->getChildrenGroupIds($this->admin, false));
        if (!in_array((int) $groupId, $allowIds, true)) {
            $this->error(fy('无操作当前数据权限') . '!');
        }
        return true;
    }

    /**
     * 非超管建组、改组时，父级只能选「自己所在组及其下级组」
     */
    private function checkScopePid($pid)
    {
        if ((int) $this->admin['group_id'] === 1) {
            return true;
        }
        $allowIds = array_map('intval', (new \app\admin\model\AuthGroup())->getChildrenGroupIds($this->admin, true));
        if (!in_array((int) $pid, $allowIds, true)) {
            $this->error('父级部门只能选本部门或下级部门');
        }
        return true;
    }

    /**
     * @NodeAnotation(title="列表")
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            if (input('selectFields')) {
                return $this->selectList();
            }
            list($page, $limit, $where,$sort) = $this->buildTableParames();
            //非超管只看得到自己所在组及其下级组，不能把整棵部门树都列出来
            if ((int) $this->admin['group_id'] !== 1) {
                $visibleIds = array_map('intval', (new \app\admin\model\AuthGroup())->getChildrenGroupIds($this->admin, true));
                $where[] = ['id', 'in', $visibleIds];
            }
            $count = $this->model
                ->where($where)
                ->count();
            $list=[];
            if($count){
                $list = $this->model->field('id,pid,title,create_time')
                    ->where($where)
                    ->order($sort)
                    ->select()->toArray();
                foreach ($list as $k=>$v){
                    $list[$k]['title']=fy($v['title']);
                }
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
     * @NodeAnotation(title="添加")
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $post = $this->request->post();

            $rule = [
                'title|用户组名'  => 'require|unique:AuthGroup',
            ];
            //非超管只能在自己所在组及其下级组下面建组
            $this->checkScopePid($post['pid'] ?? 0);
            $this->validater($post, $rule);
            try {
                $save = $this->model->save($post);
            } catch (\Exception $e) {
                $this->error(fy('Save failed').':'.$e->getMessage());
            }
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }
        return $this->fetch();
    }

    /**
     * @NodeAnotation(title="编辑")
     */
    public function edit($id)
    {
        $row = $this->model->find($id);
        empty($row) && $this->error(fy('The data does not exist'));
        //非超管只能编辑自己管辖的下级组，新父级也要在自己的分支内
        $this->checkGroupScope($id);
        if ($this->request->isPost()) {

            $post = $this->request->post();
            $this->checkScopePid($post['pid'] ?? $row->pid);
            $rule = [
                'title|用户组名'  => 'require|unique:AuthGroup',
            ];
            if(!empty($post['pid'])){
                $groupData = $this->model->where('status','=',1)->select()->toArray();
                // 父节点不能是它自身的子节点或自己本身
                if (in_array($post['pid'], Tree::getChildrenIds($groupData, $row->id, true))) {
                    $this->error('父级不能是它的子级和自身');
                }
            }

            $this->validater($post, $rule);
            try {
                $save = $row->save($post);
            } catch (\Exception $e) {
                $this->error(fy('Save failed'));
            }
            CacheService::instance()->clearAuthCache(null, (int) $row->id);
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }
        $this->assign('row', $row);
        return $this->fetch();
    }

    /**
     * @NodeAnotation(title="删除")
     */
    public function delete()
    {
        $id=$this->request->param('id');
        $this->checkPostRequest();
        $row = $this->model->whereIn('id', $id)->select();
        $row->isEmpty() && $this->error(fy('The data does not exist'));
        // id 可能是数组或逗号分隔字符串，逐个组判断
        $groupIds = is_array($id) ? $id : explode(',', (string) $id);
        //非超管只能删自己管辖的下级组（不含本组）；本组删了会把自己变成孤儿账号
        foreach ($groupIds as $groupId) {
            $this->checkGroupScope((int) $groupId);
        }
        try {
            foreach ($groupIds as $groupId) {
                $groupId = (int) $groupId;
                if ($groupId === 1) {
                    throw new \Exception('系统自带的用户组不能删除', 0);
                }
                $son_id=\think\facade\Db::name('auth_group')->where('pid','=',$groupId)->value('id');
                if($son_id){
                    throw new \Exception('当前角色存在下级角色！', 0);
                }
                //组里还有员工不能删：删掉后这些人 group_id 指向不存在的组，登录进来只能看白名单页
                $adminCount = \think\facade\Db::name('admin')->where('group_id','=',$groupId)->count();
                if ($adminCount > 0) {
                    throw new \Exception('该部门下还有 '.$adminCount.' 名管理员，请先调整他们的部门后再删除', 0);
                }
            }
            $save = $row->delete();
        } catch (\Exception $e) {
            $this->error('删除失败：'.$e->getMessage());
        }
        // 逐个组把该组管理员的权限缓存失效
        foreach ($groupIds as $groupId) {
            CacheService::instance()->clearAuthCache(null, (int) $groupId);
        }
        $save ? $this->success(fy('Delete succeeded')) : $this->error(fy('Delete failed'));
    }

    /**
     * 非超管给下级组授权时，勾选的节点不能超出自己拥有的
     *
     * 否则可以给下级组勾上自己没有的节点，再用下级账号登录，权限就绕到了自己身上。
     * 两类节点不算越权：菜单树的祖先节点（勾子节点会带出父节点，否则下级看不到菜单）、
     * authopen=0 的节点（本来就不校验）。
     */
    private function checkRulesScope($rules)
    {
        if ((int) $this->admin['group_id'] === 1) {
            return true;
        }
        $ids = [];
        foreach (explode(',', (string) $rules) as $v) {
            $v = (int) $v;
            if ($v > 0) {
                $ids[] = $v;
            }
        }
        if (empty($ids)) {
            return true;
        }
        $nodes = \think\facade\Db::name('auth_rule')->field('id,pid,title,authopen')->select()->toArray();
        $nodeById = [];
        foreach ($nodes as $node) {
            $nodeById[(int) $node['id']] = $node;
        }
        //允许集合：自己的节点 + 这些节点的全部祖先 + 不校验的节点
        $allow = [];
        foreach ($this->adminRules as $nodeId) {
            $nodeId = (int) $nodeId;
            $allow[$nodeId] = 1;
            $pid = (int) ($nodeById[$nodeId]['pid'] ?? 0);
            $guard = 0;
            while ($pid > 0 && isset($nodeById[$pid]) && $guard++ < 100) {
                $allow[$pid] = 1;
                $pid = (int) $nodeById[$pid]['pid'];
            }
        }
        foreach ($nodes as $node) {
            if ((int) $node['authopen'] === 0) {
                $allow[(int) $node['id']] = 1;
            }
        }
        $over = [];
        foreach ($ids as $nodeId) {
            if (!isset($allow[$nodeId])) {
                $over[] = $nodeById[$nodeId]['title'] ?? (string) $nodeId;
            }
        }
        if (!empty($over)) {
            $this->error('不能授予自己没有的权限：' . implode('、', array_slice($over, 0, 10)) . (count($over) > 10 ? ' 等' : '') . '（共' . count($over) . '项）');
        }
        return true;
    }

    /**
     * 给组配置权限：GET 渲染勾选树，POST 保存勾选
     * 提交地址就是当前方法（与 CURD 生成页同构，不再单独设 setaccess）
     */
    public function access()
    {
        if ($this->request->isPost()) {
            $rules = (string) input('post.rules');
            if (empty($rules)) {
                return json(['msg' => fy("Please select permissions"), 'code' => 0]);
            }
            $data = $this->request->post();
            $groupId = (int) ($data['id'] ?? 0);
            //非超管只能给下级组授权：改本组等于自我提权，改上级组等于越权
            $this->checkGroupScope($groupId);
            //勾选的节点也不能超出自己拥有的，否则可以借下级账号拿到自己没有的权限
            $this->checkRulesScope($rules);
            $where['id'] = $groupId;
            unset($data['id']);
            if (\app\admin\model\AuthGroup::update($data, $where)) {
                CacheService::instance()->clearAuthCache(null, $groupId);
                return json(['msg' => fy("Save successfully"), 'url' => myurl('auth.group/index'), 'code' => 1]);
            }
            return json(['msg' => fy("Save failed"), 'code' => 0]);
        }
        $groupId = (int) input('id', 0);
        //打开授权页也是读权限数据：非超管只能看自己管辖的下级组，与保存同口径
        $this->checkGroupScope($groupId);
        $admin_rule = \think\facade\Db::name('auth_rule')->field('id,pid,title')->order('sort asc')->select();
        $group = \think\facade\Db::name('auth_group')->field('id,title,rules')->where('id', $groupId)->find();
        $rules = $group['rules'] ?? '';
        //页面顶部标出当前是给哪个组配权限，避免多开窗口时配错组
        View::assign('group_title', empty($group['title']) ? '' : fy($group['title']));
        $arr = \fhx\Leftnav::auth($admin_rule, 0, $rules);
        $arr[] = [
            "id" => 0,
            "pid" => 0,
            "title" => fy("All"),
            "open" => true,
        ];
        View::assign('group_id', $groupId);
        View::assign('data', json_encode($arr, true));
        // 模板是片段，外壳走 layout/default.html；脚本在 admin/js/auth/group.js 的 access 方法
        return View::fetch();
    }

}