<?php
//移除或绕过授权验证，保留追究法律责任的权利
namespace app\admin\controller;

use app\common\controller\AdminController;
use app\admin\service\AddonDemoManager;
use app\admin\service\AddonLifecycle;
use app\admin\service\AddonService;
use app\admin\service\LicenseService;
use app\admin\service\UpgradeBackup;

use think\App;
use think\exception\HttpResponseException;
use think\facade\Cache;
use think\facade\Config;
use think\facade\Lang;
use think\facade\View;


class Addon extends AdminController
{


    public function __construct(\think\App $app)
    {
        parent::__construct($app);

        $this->model = new \app\admin\model\Addon();
        
    }
    public function index()
    {
        if ($this->request->isAjax()) {

//            把$addons同步到数据库 中
//            每天同步一次互联网上插件数据


            $scope=$this->request->get('scope', 'local','trim');
            list($page, $limit, $where,$sort) = $this->buildTableParames();

            // 强制刷新本地插件目录扫描缓存并回写数据库：
            // addons_list 缓存无法感知 addons/ 目录的物理增删（如手动删除插件目录），
            // 导致已删除插件仍残留在列表中，此前只能手动清理缓存后才能正确显示
            Cache::delete('addons_list');
            // 同步本地插件最新状态（安装/卸载/升级后 info.json 已变更，需回写数据库）
            $addons=get_addons_list();
            $this->model->sync($addons);

            if($scope=='net'){
                // 切换“互联网”Tab或点击刷新按钮时前端传 force=1，跳过同步缓存立即向云端拉取最新插件数据
                $force=$this->request->get('force', 0,'intval')==1;
                $is_sync=$force?false:Cache::get('addons_sync');
                if(!$is_sync){
                    $license=$this->system['license_key'];
                    // 授权参数：密钥与离线授权文件二选一，全部不可用则终止同步
                    $auth = (new LicenseService())->buildCloudAuthParams($license);
                    if(!$auth['ok']){
                        $data = [
                            'code'  => -1,
                            'msg'   => $auth['msg'],
                        ];
                        return json($data);
                    }
                    $domain=$_SERVER['HTTP_HOST'];
                    $data=[
                        'domain'=>$domain,
                        'source'=>'fhx_addons',
                        'license'=>$license,'email'=>\think\facade\Db::name('admin')->cache('admin_email')->where('email','<>','')->order('admin_id','asc')->value('email')?:''
                        ,'php'=>PHP_VERSION
                    ];
                    $data = array_merge($data, $auth['params']);
//                    ($url, $method, $postfields = null, $headers = [], $debug = false)
                    $res=httpRequest('https://cloud.laikephp.com/index/fhx.addon/index','POST',$data,[],true);
                    $res_arr=json_decode($res,true);

                    if($res_arr){
                        if($res_arr['code']==1){
                            $this->model->net_sync($res_arr['data']);
                            // 近实时同步：缓存有效期缩短为5分钟（原为每天一次，新插件无法及时展示）
                            Cache::set('addons_sync',1,300);
                        }else{
                            $data = [
                                'code'  => 0,
                                'msg'   =>$res_arr['msg'],
                            ];
                            return json($data);
                        }
                    }else{
                        $data = [
                            'code'  => 1,
                            'msg'   => $res,
                        ];
                        return json($data);
                    }
                }
                $where[]=['net_version','<>',''];
            }else{
                $where[]=['version','<>',''];
            }

            $count = $this->model
                ->where($where)
                ->count();
            $list=[];
            if($count){
                $list = $this->model
                    ->where($where)
                    ->page($page, $limit)
                    ->order($sort)
                    ->select();
            }

            // 追加演示数据运行时字段：
            // has_demo      插件目录是否存在 demo.sql / demo/，控制「安装+演示」按钮
            // demo_imported 演示数据是否已导入，控制「清除演示」按钮
            $addonsPath = app()->getRootPath() . 'addons' . DIRECTORY_SEPARATOR;
            $rows = [];
            foreach ($list as $item) {
                $row  = is_array($item) ? $item : $item->toArray();
                $name = (string)($row['name'] ?? '');
                $safe = (bool)preg_match('/^[A-Za-z0-9_]+$/', $name);
                $dir  = $addonsPath . $name . DIRECTORY_SEPARATOR;
                $row['has_demo']      = $safe && (is_file($dir . 'demo.sql') || is_dir($dir . 'demo')) ? 1 : 0;
                $row['demo_imported'] = $safe && is_file($dir . 'demo_map.json') ? 1 : 0;
                $rows[] = $row;
            }

            $data = [
                'code'  => 1,
                'msg'   => '',
                'count' => $count,
                'data'  => $rows,
            ];
            return json($data);


        }

        // 没有可还原的升级备份就不渲染「还原上次整包升级」按钮（点了也只会报错）
        View::assign('can_restore_upgrade', UpgradeBackup::hasRestorable());

        return $this->fetch();
    }

    public function install($name)
    {
        if (empty($name)) {
            $this->error(lang('addon name can not be empty'));
        }
        if (!preg_match("/^[a-zA-Z0-9]+$/", $name)) {
            $this->error(lang('addon name is not right'));
        }

        $no   = input('no', '', 'trim');
        $demo = input('demo', 0, 'intval') === 1;

        try {
            $result = (new AddonLifecycle())->install($name, $no ?: null, $demo);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }

        $msg = '插件安装成功';
        if (!empty($result['backup'])) {
            $msg .= '；覆盖前的旧文件已留底 runtime/backup/' . $result['backup'] . '/（files/ 下按原路径存放）';
        }
        if ($demo && !empty($result['demo'])) {
            $demoResult = $result['demo'];
            if (!empty($demoResult['skipped'])) {
                $msg .= '（该插件未提供演示数据）';
            } elseif (empty($demoResult['ok'])) {
                $msg .= '，但演示数据导入失败：' . ($demoResult['msg'] ?? '未知错误');
            } else {
                $msg .= '，演示数据已导入';
            }
        }

        $this->success($msg, '', $result);
    }

    /**
     * 清除已导入的插件演示数据
     *
     * 仅清理演示数据：demo_down.sql 指定的演示记录、演示表、system_field/system_model、
     * 导入时实际复制的演示文件及 demo_map.json 台账；不影响插件本身的业务数据。
     */
    public function cleardemo()
    {
        $this->checkPostRequest();
        $name = input('name', '', 'trim');
        if (empty($name)) {
            $this->error(lang('addon name can not be empty'));
        }
        if (!preg_match("/^[a-zA-Z0-9]+$/", $name)) {
            $this->error(lang('addon name is not right'));
        }
        if (!auth('addon/install')) {
            $this->error('无权限操作');
        }

        $class = get_addons_instance($name);
        $info  = $class ? $class->getInfo() : [];
        // 与安装 / 升级同口径：install 才代表装过，停用中的插件同样可以清演示数据
        if (empty($info['install'])) {
            $this->error('插件未安装，无法清除演示数据');
        }

        $addonsPath = app()->getRootPath() . 'addons' . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR;
        $manager    = new AddonDemoManager();
        if (!$manager->isImported($addonsPath)) {
            $this->error('该插件未导入演示数据');
        }

        try {
            $result = $manager->cleanup($name, $addonsPath, true);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        if (empty($result['complete'])) {
            $this->success('演示数据已部分清理，请再次点击「清除演示」重试');
        }
        $this->success('演示数据已清除', '', $result);
    }

    public function uninstall($name)
    {
        if (empty($name)) {
            $this->error(lang('addon name can not be empty'));
        }
        if (!preg_match("/^[a-zA-Z0-9]+$/", $name)) {
            $this->error(lang('addon name is not right'));
        }

        try {
            (new AddonLifecycle())->uninstall($name);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }

        $this->success("插件卸载成功");
    }

    /**
     * 插件升级
     */
    public function upgrade()
    {
        $name = input('name', '', 'trim');
        $no = input('no', '', 'trim');

        if (empty($name)) {
            $this->error('请选择要升级的插件');
        }
        if (empty($no)) {
            $this->error('请求非法');
        }

        $class = get_addons_instance($name);
        $addonInfo = $class->getInfo();
        $build = empty($addonInfo['build']) ? '2025-08-11 22:43:03' : $addonInfo['build'];

        try {
            $result = (new AddonLifecycle())->upgrade($name, $no, $this->system['license_key'], $build);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }

        $msg = $result['count'] > 1 ? "升级到版本{$result['version']}成功" : '升级完成';
        if (!empty($result['backup'])) {
            $msg .= '；覆盖前的旧文件已留底 runtime/backup/' . $result['backup'] . '/（要退回时把 files/ 下的文件拷回原位即可）';
        }
        $this->success($msg, '', ['count' => $result['count'], 'version' => $result['version'], 'backup' => (string) ($result['backup'] ?? '')]);
    }

    public function config()
    {
        $name = $this->request->get("name");
        $id = $this->request->get("id");

        $config = get_addons_config($name);

        // default 兜底：value 为空时用 default 显示，保存时同样兜底，确保默认值真正落库
        $useDefault = static function (array &$item) {
            if (($item['value'] ?? '') === '' && !empty($item['default'])) {
                $item['value'] = $item['default'];
            }
        };
        foreach ($config as &$item) {
            $useDefault($item);
        }
        unset($item);

        if ($this->request->isAjax()) {
            $params = input('row/a',[],'trim');
            if ($params) {
                foreach ($config as $k=>&$v) {

                    if (isset($params[$k])) {
                        if ($v['type'] == 'array') {

                            $v['value'] = is_array($params[$k]) ? $params[$k] :json_decode($params[$k],true);
                        } else {
                            // text/number 等类型：直接采用提交值（原逻辑漏掉该分支，导致普通配置保存无效）
                            $v['value'] = $params[$k];
                        }
                        $useDefault($v);
                    }
                }
                // 伪静态地址冲突检测：route 中同一 URL 已被其它插件占用时拒绝保存，
                // 避免写入后静默覆盖对方插件的地址（对方禁用/卸载时也恢复不回来）
                $rewrite = (!empty($config['rewrite']['value']) && is_array($config['rewrite']['value']))
                    ? $config['rewrite']['value'] : [];
                $addonService = new AddonService();
                try {
                    $addonService->assertRouteConflictFree($name, $rewrite, '保存');
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
                set_addons_config($name,$config);
                // 以本次提交的规则为准「先清后写」：后台删掉的地址会真正从 route 里消失
                $addonService->syncPluginRoutes($name, $rewrite);
                Cache::set('addons_list',null);
                $this->success('设置成功');
            }
            $this->error(lang('addon can not be empty'));
        }
        if (!$name) {
            $this->error(lang('addon name can not be empty'));
        }
        if (!preg_match("/^[a-zA-Z0-9]+$/", $name)) {
            $this->error(lang('addon name is not right'));
        }

        //模板引擎初始化
        // 伪静态地址占用提示：本插件规则中已被其它插件占用的地址，保存/启用时会被拦截，进入设置页即给出说明
        $rewriteConflicts = (!empty($config['rewrite']['value']) && is_array($config['rewrite']['value']))
            ? (new AddonService())->getRouteConflicts($name, $config['rewrite']['value']) : [];
        $view = ['formData'=>$config, 'rewrite_conflicts'=>$rewriteConflicts];
        $configFile = app()->getRootPath() . 'addons' . DS . $name . DS . 'config.html';
        $viewFile = file_exists($configFile) ? $configFile : '';
        //重新加载引擎
        $this->app->view->engine()->layout($this->layout);
        return $this->fetch($viewFile,$view);
    }


    protected function clearCache()
    {
        $lang = Lang::getLangSet();
        $cache_key='initAdmin_' .$this->admin['admin_id'].$lang;
//        清除菜单缓存
        Cache:: delete($cache_key);
        Cache:: delete('addons_list');
    }

    public function modify()
    {
        // 1. 获取前端参数
        $id = input('id', 0, 'intval');
        $field = input('field', '', 'trim');
        $value = input('value', null);

        // 2. 参数校验
        if (empty($id)) {
            $this->error('参数错误');
        }
        if ($field !== 'status') {
            $this->error('不支持的字段');
        }
        if ($value === null || !in_array((int)$value, [0, 1], true)) {
            $this->error('状态值错误');
        }
        $value = (int)$value;

        // 3. 查询插件记录
        $addon = \app\admin\model\Addon::find($id);
        if (!$addon) {
            $this->error('插件不存在');
        }
        $name = $addon->name;

        // 4. 判断是否需要变更（如果当前状态已一致则直接返回成功）
        $addoninfo = get_addons_info($name);
        if ($addoninfo['status'] == $value) {
            $this->success('操作成功');
        }

        // 4.1 启用前置检查：必须已安装，且通过版本兼容性检查
        if ($value == 1) {
            if (empty($addoninfo['install'])) {
                $this->error('插件尚未安装，请先安装后再启用');
            }
            try {
                (new AddonLifecycle())->checkCompatibility($name, $addoninfo);
            } catch (\Exception $e) {
                $this->error($e->getMessage());
            }
            // 启用会把插件的伪静态规则写回 config/addons.php 的 route：
            // 与其它插件同地址时必须先提示并拦下，否则对方地址会被直接覆盖
            try {
                $addonConfig = get_addons_config($name);
                $rewrite = (!empty($addonConfig['rewrite']['value']) && is_array($addonConfig['rewrite']['value']))
                    ? $addonConfig['rewrite']['value'] : [];
                (new AddonService())->assertRouteConflictFree($name, $rewrite, '启用插件');
            } catch (\Exception $e) {
                $this->error($e->getMessage());
            }
        }

        try {
            \think\facade\Db::startTrans();

            // 5. 更新插件 info 状态
            $addoninfo['status'] = $value;
            set_addons_info($name, $addoninfo);

            // 6. 获取插件实例和菜单配置
            $class = get_addons_instance($name);
            $addonService = new \app\admin\service\AddonService();
            $menu_config = get_addons_menu($name);

            // 7. 处理菜单：启用时确保菜单存在并显示，禁用时隐藏菜单（不删除数据）
            if (!empty($menu_config)) {
                list($menu, $pid) = $addonService->getMenu($menu_config);
                if ($value) {
                    $addonService->addAddonMenu($menu, $pid, $name);
                    $addonService->setMenuStatus($name, 1);
                } else {
                    $addonService->setMenuStatus($name, 0);
                }
            }

            // 8. 处理路由映射
            if ($value) {
                $addonService->restorePluginRoutes($name);
            } else {
                $addonService->clearPluginRoutes($name);
            }

            // 10. 保存数据库状态
            $addon->status = $value;
            $addon->save();

            \think\facade\Db::commit();

            // 11. 调用插件回调方法并触发事件
            if ($value == 1) {
                $class->enabled();
                \think\facade\Event::trigger('AddonEnabled', ['name' => $name]);
            } else {
                $class->disabled();
                \think\facade\Event::trigger('AddonDisabled', ['name' => $name]);
            }

        } catch (HttpResponseException $e) {
            // success/error 响应直接放行，避免被当作异常回滚
            throw $e;
        } catch (\Exception $e) {
            \think\facade\Db::rollback();
            $this->error($e->getMessage());
        } catch (\Throwable $e) {
            \think\facade\Db::rollback();
            $this->error($e->getMessage());
        }

        // 12. 清除管理后台缓存
        $this->clearCache();
        $this->success('操作成功');
    }

    
}
