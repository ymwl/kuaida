<?php

namespace app\admin\controller\auth;

use app\common\controller\AdminController;
use app\common\service\CacheService;
use app\admin\model\AuthRule;
use think\App;
use think\facade\Db;
use think\facade\View;
use fhx\Leftnav;
use fhx\Tree;

/**
 * 菜单规则（表 ymwl_auth_rule → 模板 view/auth/rule/、脚本 admin/js/auth/rule.js）
 *
 * 2026-11-15 从 Auth 控制器整体搬过来，让控制器名与表名对上。
 * 搬家时补回 Leftnav / Tree 两个 use：原先 ruleAdd、ruleEdit 少了它们，
 * 打开「添加节点」「编辑节点」直接报 Class not found。
 */
class Rule extends AdminController
{
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new AuthRule();
    }

    /**
     * 只有超级管理员才能改权限节点配置
     *
     * 节点是全局配置、不属于任何组，没有「下级」可言；组管理员一旦能新增或修改节点，
     * 就能把节点登记成「不校验」或挂到自己菜单里，等于直接给自己提权。
     */
    private function requireSuperAdmin()
    {
        if ((int) $this->admin['group_id'] !== 1) {
            $this->error('权限节点只能由超级管理员操作');
        }
        return true;
    }

    /**
     * 菜单规则列表（树表数据走 POST）
     */
    public function index()
    {
        if ($this->request->isPost()) {
            $arr = \think\facade\Cache::get('authRuleList');
            if (!$arr) {
                $arr = Db::name('auth_rule')->where('status', '=', 1)->order('pid asc,sort asc')->select()->toArray();
                foreach ($arr as $k => $v) {
                    $arr[$k]['lay_is_open'] = false;
                }
                \think\facade\Cache::tag('auth')->set('authRuleList', $arr, 3600);
            }
            return json(['code' => 1, 'msg' => fy('Get successful') . '!', 'data' => $arr, 'is' => true]);
        }
        return View::fetch();
    }

    /**
     * 添加节点
     */
    public function add()
    {
        $this->requireSuperAdmin();
        if ($this->request->isPost()) {
            $data = $this->request->post();
            $data['create_time'] = time();
            AuthRule::create($data);
            CacheService::instance()->clearAuthCache();
            return json(['code' => 1, 'msg' => fy("Successfully added"), 'url' => myurl('index')]);
        }
        // 添加页的父级下拉用全量节点
        $arr = \think\facade\Cache::get('addAuthRuleList');
        if (!$arr) {
            $authRule = Db::name('auth_rule')->order('pid asc,sort asc')->select();
            $nav = new Leftnav();
            $arr = $nav->menu($authRule);
            \think\facade\Cache::tag('auth')->set('addAuthRuleList', $arr, 3600);
        }
        View::assign('admin_rule', $arr);
        return $this->fetch();
    }

    /**
     * 编辑节点
     */
    public function edit($id = 0)
    {
        // 父类 Curd trait 声明了 edit($id)，签名必须兼容；页面用 id 传参
        $this->requireSuperAdmin();
        $id = (int) $id;
        if (!$id) {
            $this->error(fy("Parameter error"));
        }
        if ($this->request->isPost()) {
            $post = $this->request->post();
            if (!empty($post['pid'])) {
                $authRuleData = Db::name('auth_rule')->where([['menustatus', '=', 1]])->order('pid asc,sort asc')->select()->toArray();
                // 父节点不能是它自身的子节点或自己本身
                if (in_array($post['pid'], Tree::getChildrenIds($authRuleData, $id, true))) {
                    $this->error('父级不能是当前菜单的子级和自身');
                }
            }
            if (AuthRule::update($post)) {
                CacheService::instance()->clearAuthCache();
                return json(['code' => 1, 'msg' => fy("Save successfully"), 'url' => myurl('index')]);
            }
            return json(['code' => 0, 'msg' => fy("Save failed")]);
        }
        // 编辑页只要 menustatus=1 的节点，与 add 的全量下拉分开存，避免两边抢同一个键
        $arr = \think\facade\Cache::get('editAuthRuleList');
        if (!$arr) {
            $authRule = Db::name('auth_rule')->where([['menustatus', '=', 1]])->order('pid asc,sort asc')->select();
            $nav = new Leftnav();
            $arr = $nav->menu($authRule);
            \think\facade\Cache::tag('auth')->set('editAuthRuleList', $arr, 3600);
        }
        View::assign('admin_rule', $arr);
        $rule = Db::name('auth_rule')->where('id', $id)->find();
        View::assign('rule', $rule);
        return View::fetch();
    }

    /**
     * 删除节点
     */
    public function delete()
    {
        $this->requireSuperAdmin();
        $id = (int) input('post.id', 0);
        if (!$id) {
            return json(['code' => 0, 'msg' => fy("Parameter error")]);
        }
        AuthRule::destroy(['id' => $id]);
        CacheService::instance()->clearAuthCache();
        return json(['code' => 1, 'msg' => fy("Delete succeeded") . '!']);
    }

    /**
     * 排序（输入框失焦提交）
     */
    public function order()
    {
        $this->requireSuperAdmin();
        $data = $this->request->post();
        if (Db::name('auth_rule')->update($data) !== false) {
            CacheService::instance()->clearAuthCache();
            return json(['code' => 1, 'msg' => fy("Update succeeded"), 'url' => myurl('index')]);
        }
        return json(['code' => 0, 'msg' => fy("Update failed")]);
    }

    /**
     * 设置菜单显示或隐藏
     */
    public function state()
    {
        $this->requireSuperAdmin();
        $id = (int) input('post.id', 0);
        $menustatus = (int) input('post.menustatus', 0);
        if (Db::name('auth_rule')->where('id', $id)->update(['menustatus' => $menustatus]) !== false) {
            CacheService::instance()->clearAuthCache();
            return json(['code' => 1, 'msg' => fy("Setting succeeded")]);
        }
        return json(['code' => 0, 'msg' => fy("Setting failed")]);
    }

    /**
     * 设置是否校验权限
     */
    public function tz()
    {
        $this->requireSuperAdmin();
        $id = (int) input('post.id', 0);
        $authopen = (int) input('post.authopen', 0);
        if (Db::name('auth_rule')->where('id', $id)->update(['authopen' => $authopen]) !== false) {
            CacheService::instance()->clearAuthCache();
            return json(['code' => 1, 'msg' => fy("Setting succeeded")]);
        }
        return json(['code' => 0, 'msg' => fy("Setting failed")]);
    }

    /**
     * 清除父级已不存在的节点
     */
    public function clear()
    {
        $this->requireSuperAdmin();
        // 查询所有父级不存在的子节点 ID
        $ids = Db::name('auth_rule')
            ->alias('a')
            ->leftJoin('auth_rule b', 'a.pid = b.id')
            ->where('a.pid', '>', 0)
            ->whereNull('b.id')
            ->column('a.id');
        if (!empty($ids)) {
            Db::name('auth_rule')->delete($ids);
        }
        CacheService::instance()->clearAuthCache();
        $this->success(fy("Clearing succeeded"));
    }
}
