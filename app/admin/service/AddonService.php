<?php

namespace app\admin\service;


use app\common\service\AbstractService;
use app\common\service\CacheService;
use think\Exception;
use think\facade\Cache;
use think\facade\Event;
use app\admin\model\AuthRule;


class AddonService extends AbstractService
{

    protected $myaddon = 'myaddon';
    public function __construct()
    {
        parent::__construct();

    }
    //添加菜单
    public function addAddonMenu(array $menu,int $pid = 0,string $plugin=''){
        if(!$menu) return;
        if(!$plugin) return;
//        先清除原来的菜单
//        \think\facade\Db::name("auth_rule")->where("plugin",$plugin)->delete();
        foreach ($menu as $v){

            try {
                $hasChild = isset($v['sublist']) && $v['sublist'] ? true : false;
                $v['pid'] = $pid ;
                $v['href'] = trim($v['href'],'/');
                $v['plugin'] = $plugin;
                $v['create_time'] = time();
                // 幂等：同一插件下 href 只允许存在一条，不再把 pid 纳入判断。
                // 原判断为 pid+href+plugin 三者同时相等才算重复，于是父级调整过
                // （或早期手工往 auth_rule 插过菜单）之后再装/再启用，就会又插一份。
                $exist = $this->findMenuByHref($v['href'], $plugin);
                if ($exist) {
                    // 已存在则复用编号，并把归属与展示属性纠正为 menu.php 里的定义
                    $id = (int) $exist['id'];
                    \think\facade\Db::name('auth_rule')->where('id', $id)->update([
                        'pid'         => $pid,
                        'href'        => $v['href'],
                        'plugin'      => $plugin,
                        'title'       => $v['title'] ?? $exist['title'],
                        'icon'        => $v['icon'] ?? $exist['icon'],
                        'sort'        => $v['sort'] ?? $exist['sort'],
                        'menustatus'  => $v['menustatus'] ?? $exist['menustatus'],
                        'update_time' => time(),
                    ]);
                } else {
                    $id = safeInsert('auth_rule',$v);
                }
                // 父节点已存在时也必须继续往下递归，否则新增的子权限永远补不进去
                if ($hasChild && $id) {
                    $this->addAddonMenu($v['sublist'], $id,$plugin);
                }
            } catch (Exception $e) {
                throw new \Exception($e->getMessage());
            }
        }
    }

    /**
     * 按 href 在插件范围内查找既有菜单节点
     *
     * 匹配口径与 php think auth:check --sync 一致（忽略大小写与下划线差异）。
     *
     * @param string $href   菜单地址
     * @param string $plugin 插件标识
     * @return array|null 命中返回节点数组，未命中返回 null
     */
    protected function findMenuByHref(string $href, string $plugin)
    {
        $href = strtolower(trim($href, '/'));
        if ($href === '') {
            return null;
        }
        $raw = str_replace('_', '', $href);
        return \think\facade\Db::name('auth_rule')
            ->where('plugin', $plugin)
            ->whereRaw("REPLACE(LOWER(`href`), '_', '')=:href", ['href' => $raw])
            ->find();
    }

    public function updateMenu(array $menu,int $pid = 0,string $plugin=''){
        if(!$menu) return;
        if(!$plugin) return;
        foreach ($menu as $v){

            try {
                $hasChild = isset($v['sublist']) && $v['sublist'] ? true : false;
                // 与安装同口径：只按 href 认节点，标题改了、父级挪了都不再多插一条
                $v['href'] = trim($v['href'],'/');
                $exist = $this->findMenuByHref($v['href'], $plugin);
                if ($exist) {
                    $id = (int) $exist['id'];
                    \think\facade\Db::name('auth_rule')->where('id', $id)->update([
                        'pid'         => $pid,
                        'href'        => $v['href'],
                        'plugin'      => $plugin,
                        'title'       => $v['title'] ?? $exist['title'],
                        'icon'        => $v['icon'] ?? $exist['icon'],
                        'sort'        => $v['sort'] ?? $exist['sort'],
                        'menustatus'  => $v['menustatus'] ?? $exist['menustatus'],
                        'update_time' => time(),
                    ]);
                }else{
                    $v['pid'] = $pid ;
                    $v['plugin'] = $plugin;
                    $v['create_time'] = time();
                    $id=safeInsert('auth_rule',$v);
                }


                if ($hasChild && $id) {
                    $this->updateMenu($v['sublist'], $id,$plugin);
                }
            } catch (Exception $e) {
                throw new \Exception($e->getMessage());
            }
        }
    }

    //添加管理菜单
    public function addAddonManager(){
        $data = array(
            "title" => '已装插件',
            'href' => $this->myaddon,
            'menustatus' => 1,
            'type' => 1,//1菜单
            //状态，1是显示，0是不显示
            "status" => 1,
            "icon" => 'layui-icon layui-icon-app',
            //父ID
            "pid" => 0,
            //排序
            "sort" => 50,
        );
        $manager = AuthRule::where('href',$this->myaddon)->find();
        if(!$manager){
            $manager = AuthRule::create($data);
        }elseif($manager && $manager->menustatus==0){
            $manager->menustatus=1;
            $manager->status=1;
            $manager->save();
        }
        $this->delMenuCache();
        return $manager;
    }
    /**
     * 删除菜单配置缓存
     */
    public function delMenuCache(){

        Cache::delete('initMenuConfig' . session('admin.id'));
        Cache::delete('adminMenus_' . session('admin.id'));
        // 菜单是权限节点的投影，菜单变了权限缓存必须一起失效，否则新菜单最长一小时才出现
        CacheService::instance()->clearAuthCache();

    }
    /**
     * 安装插件
     * @param string $name
     * @param string $type
     * @return bool
     */
    public function installAddon(string $name,string $type=''){
        $class = get_addons_instance($name);
        if (empty($class)) {
            throw new Exception(lang('addons %s is not ready', [$name]));
        }
        $addon_info = get_addons_info($name);
        if(!empty($addon_info['depend'])){
            $depend = explode(',',$addon_info['depend']);
            foreach ($depend as $v) {
                $dependAddon  = get_addons_info($v);
                if(empty($dependAddon)){
                    throw new Exception('Please install the dependent plugin first: '.$addon_info['depend']);
                }
            }
        }
        //添加数据库
        try{
            if($type!='upgrade'){
                importsql($name);
            }else{
                $sqlFile = root_path().'addons/'.$name.'/'.'upgrade.sql';
                if(!file_exists($sqlFile)){
                    $sqlFile = root_path().'addons/'.$name.'/'.'update.sql';
                }
                if(file_exists($sqlFile)){
                    importsql($name,$sqlFile);
                }
            }
        } catch (Exception $e){
            throw new Exception($e->getMessage());
        }

        // 安装菜单
        $menu_config = get_addons_menu($name);
        if(!empty($menu_config)){
            list($menu,$pid) = $this->getMenu($menu_config);
            $this->addAddonMenu($menu,$pid,$name);
        }
        $this->delMenuCache();
        $model = new Addon();
        //安装插件
        $class->install();
        $addon_info['status'] = 1;
        $list = $this->isInstall($name);
        if($list){
            if($list->delete_time > 0){
                $model->restore(['id'=>$list->id]);
            }
            $res = $model->update(['status'=>1],['id'=>$list->id]);
        }else{
            $res =  $model->save($addon_info);
        }
        if (!$res) {
            throw new Exception(lang('addon install fail'));
        }
        Service::copyApp($name,$delete = true);
        try {
            Service::updateAddonsInfo($name);
            //刷新addon文件
            refreshaddons();
        }catch (Exception $e){
            throw new Exception($e->getMessage());
        }
        Event::trigger('AddonInstalled', ['name' => $name]);
        return true;
    }
    public function uninstallAddon(string $name){
        try {
            if (!$name) {
                throw new Exception(lang(' addon name can not be empty'));
            }
            //插件名匹配
            if (!preg_match("/^[a-zA-Z0-9]+$/", $name)) {
                throw new Exception(lang('addon name is not right'));
            }
            $model = new Addon();
            //获取插件信息
            $info =  $model->withTrashed()->where('name', $name)->find();
            if (empty($info)) {
                throw new Exception(lang('addon is not exist'));
            }
            if($info->status==1){
                throw new Exception(lang('Please disable addons %s first',[$name]));
            }
            if (!$info->force()->delete()) {
                throw new Exception(lang('addon uninstall fail'));
            }
            //卸载插件
            $class = get_addons_instance($name);
            $class->uninstall();
            // 删除菜单（直接使用 DB 操作，高效批量删除）
            \think\facade\Db::name('auth_rule')->where('plugin', $name)->delete();
            // 清理"已装插件"管理菜单（如无子菜单则移除）
            $manager = \app\admin\model\AuthRule::withTrashed()->where('href', $this->myaddon)->find();
            if ($manager) {
                $manager_child = \app\admin\model\AuthRule::withTrashed()->where('pid', $manager->id)->find();
                if (!$manager_child) {
                    $manager->force()->delete();
                }
            }
            $this->delMenuCache();
            //卸载sql;
            uninstallsql($name);
            // 清除路由映射
            $this->clearPluginRoutes($name);
            //还原文件
            Service::removeApp($name,$delete= true);
            Service::updateAddonsInfo($name,1,0);
            refreshaddons();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
        Event::trigger('AddonUninstalled', ['name' => $name]);
        return true;

    }
    /**
     * @NodeAnnotation (title="是否安装")
     * @param $name
     * @return array|false|\think\Model|null
     * @throws \think\dbException\DataNotFoundException
     * @throws \think\dbException\DbException
     * @throws \think\dbException\ModelNotFoundException
     */
    public function isInstall($name)
    {
        if (empty($name)) {
            return false;
        }
        $addons =  Addon::withTrashed()->where('name', $name)->find();
        return $addons;
    }
    /**
     * 获取菜单
     * @param mixed $config
     * @return array<array|int|mixed>
     */
    public function getMenu($config = [])
    {
        // 兼容直接传入菜单数组的情况（来自 get_addons_menu() 返回的 menu.php 内容）
        if (!empty($config) && !isset($config['menu'])) {
            if (isset($config[0]) && is_array($config[0])) {
                $config = ['menu' => $config, 'is_nav' => 1];
            }
        }

        $is_nav = $config['is_nav'] ?? 1;
        $menuArr = $config['menu'] ?? [];
        $menu = [];
        $pid = 0;
        if(!empty($menuArr[0]) && is_array($menuArr[0])){
            foreach ($menuArr as $value) {
                if($is_nav==-1){
                    $menu = array_merge($menu,$value['menulist'] ?? []);
                    $pid = 0;
                }elseif($is_nav==0){
                    $menu[] = $value;
                    $pid = $this->addAddonManager()->id;
                }else{
                    $menu[] = $value;
                    $pid = 0;
                }
            }
        }else{
            if(!empty($menuArr)){
                if($is_nav==-1){
                    $menu = array_merge($menu,$menuArr['menulist'] ?? []);
                    $pid = 0;
                }elseif($is_nav==0){
                    $menu[] = $menuArr;
                    $pid = $this->addAddonManager()->id;
                }else{
                    $menu[] = $menuArr;
                    $pid = 0;
                }
            }
        }
        return [$menu,$pid];
    }
    /**
     * 清除 config/addons.php 中指定插件的路由映射
     *
     * 只做转调：「清空本插件规则」即「先清后写 + 空规则」，实现收敛在 syncPluginRoutes() 一处。
     * 原先这里另有一份重复循环，归属判定用「值以 插件名/ 开头」，与 syncPluginRoutes()
     * 的「值第一段等于插件名」不一致——带前导斜杠、缺尾段或数组写法的本插件规则漏清
     * （插件停用后伪静态地址照样能访问），且数组值传进 strpos() 在 PHP 8 直接致命错误。
     *
     * @param string $name 插件名称
     */
    public function clearPluginRoutes(string $name)
    {
        $this->syncPluginRoutes($name, []);
    }

    /**
     * 把路由映射值统一转成「插件/控制器/操作」字符串
     *
     * 兼容框架支持的 {addon,controller,action} 数组写法，并容忍首尾 / 与 $
     *
     * @param mixed $value 路由映射值
     * @return string
     */
    protected function routeValueToString($value): string
    {
        if (is_array($value)) {
            $value = implode('/', array_filter([
                $value['addon'] ?? '',
                $value['controller'] ?? '',
                $value['action'] ?? '',
            ], 'strlen'));
        }
        return trim((string)$value, '/$');
    }

    /**
     * 取路由映射值归属的插件名（值的第一段）
     *
     * @param mixed $value 路由映射值
     * @return string 无法判定时返回空串
     */
    protected function routeValueOwner($value): string
    {
        $target = $this->routeValueToString($value);
        if ($target === '') {
            return '';
        }
        $segments = explode('/', $target);
        return trim($segments[0], '$');
    }

    /**
     * 伪静态地址冲突检测：待写入的 URL 是否已被其它插件占用
     *
     * config/addons.php 的 route 以 URL 为键，同一个 URL 只能映射一个目标，
     * 后写入者用 array_replace 静默覆盖先写入者，且被覆盖方在禁用/卸载时
     * 只能清掉自己的规则、无法恢复被覆盖的地址，对方地址就此失效。
     * 故此处在写入前检测冲突，由调用方拦截并提示「地址已存在」。
     *
     * 归属判定依据 route 现有值的首段插件名：指向本插件自身（含本插件其它操作）
     * 不算冲突；route 中目标为空（框架不会注册该键）也不算冲突。
     *
     * @param string $name    当前插件名
     * @param array  $rewrite 待写入的伪静态规则 ['URL' => '插件/控制器/操作']
     * @return array 冲突列表，每项含 rule/target/owner/owner_title/owner_text
     */
    public function getRouteConflicts(string $name, array $rewrite): array
    {
        $route = config('addons.route');
        if (!is_array($route) || empty($route) || empty($rewrite)) {
            return [];
        }

        $conflicts = [];
        foreach ($rewrite as $rule => $target) {
            $ruleKey = trim((string)$rule);
            $target  = $this->routeValueToString($target);
            if ($ruleKey === '' || $target === '' || !array_key_exists($ruleKey, $route)) {
                continue;
            }
            $owner = $this->routeValueOwner($route[$ruleKey]);
            if ($owner === '' || $owner === $name) {
                continue;
            }
            $ownerInfo  = get_addons_info($owner);
            $ownerTitle = (is_array($ownerInfo) && !empty($ownerInfo['title'])) ? trim((string)$ownerInfo['title']) : '';
            $conflicts[] = [
                'rule'        => $ruleKey,
                'target'      => $target,
                'owner'       => $owner,
                'owner_title' => $ownerTitle,
                // 显示用：有标题时带上插件标识，否则只显示标识
                'owner_text'  => ($ownerTitle !== '' && $ownerTitle !== $owner) ? $ownerTitle . '（' . $owner . '）' : $owner,
            ];
        }
        return $conflicts;
    }

    /**
     * 生成伪静态地址冲突的提示文案
     *
     * @param array  $conflicts getRouteConflicts() 的返回值
     * @param string $action    被拦截的动作，如「保存」「启用插件」
     * @return string 无冲突时返回空串
     */
    public function routeConflictMessage(array $conflicts, string $action = '保存'): string
    {
        if (empty($conflicts)) {
            return '';
        }
        $lines = [];
        foreach ($conflicts as $item) {
            $lines[] = sprintf('地址 %s 已存在，已被插件【%s】占用', $item['rule'], $item['owner_text']);
        }
        return '伪静态地址冲突，无法' . $action . '：' . implode('；', $lines)
            . '。请更换本插件的伪静态地址，或先修改上述插件的伪静态规则。';
    }

    /**
     * 写入路由映射前的断言：存在与其它插件的地址冲突时抛异常阻止写入
     *
     * @param string $name    当前插件名
     * @param array  $rewrite 待写入的伪静态规则
     * @param string $action  被拦截的动作，如「保存」「启用插件」
     * @return void
     * @throws \Exception 存在冲突时抛出，消息即面向用户的提示
     */
    public function assertRouteConflictFree(string $name, array $rewrite, string $action = '保存'): void
    {
        $conflicts = $this->getRouteConflicts($name, $rewrite);
        if (!empty($conflicts)) {
            throw new \Exception($this->routeConflictMessage($conflicts, $action));
        }
    }

    /**
     * 以插件当前配置为准，把伪静态规则同步进 config/addons.php 的 route
     *
     * 采用「先清后写」：先删掉 route 中归属本插件的旧规则，再写入本次规则。
     * 旧实现用 array_replace 只增不删，后台删掉的地址会一直生效，也无法再被本插件重新使用。
     * 归属按值首段插件名判定，不碰其它插件的规则。
     *
     * 禁用 / 卸载时「只清不写」也走这里（clearPluginRoutes 即其转调），
     * 不要再在调用方复制一份归属判定循环——两份判定早晚会漂移。
     *
     * @param string $name    插件名
     * @param array  $rewrite 伪静态规则 ['URL' => '插件/控制器/操作']；传空数组表示清空本插件规则
     * @return void
     */
    public function syncPluginRoutes(string $name, array $rewrite = []): void
    {
        $addonsConfig = config('addons');
        $originRoute  = (isset($addonsConfig['route']) && is_array($addonsConfig['route'])) ? $addonsConfig['route'] : [];
        $route        = $originRoute;

        // 1. 清掉归属本插件的旧规则
        foreach ($route as $key => $value) {
            if ($this->routeValueOwner($value) === $name) {
                unset($route[$key]);
            }
        }

        // 2. 写入本次规则：键为对外 URL，值统一成「插件/控制器/操作」字符串
        foreach ($rewrite as $key => $value) {
            $ruleKey = trim((string)$key);
            $target  = $this->routeValueToString($value);
            if ($ruleKey === '' || $target === '') {
                continue;
            }
            $route[$ruleKey] = $target;
        }

        // 顺序也参与路由匹配优先级，只有完全一致时才跳过写盘
        if ($route === $originRoute) {
            return;
        }

        $addonsConfig['route'] = $route;
        $this->writeAddonsConfig($addonsConfig);
    }

    /**
     * 把整份插件配置写回 config/addons.php（加锁，防并发写入互相覆盖）
     *
     * hooks 不落盘：它是「插件方法名 → 插件」的运行时投影，由框架在每个请求里用
     * Service::autoload() 按当前插件目录重建（register() 中 autoload 先于 loadEvent），
     * 文件里那一份只是上次写盘时的快照。一旦有插件从磁盘删除，快照不会跟着消失，
     * 于是残留成本地已不存在的插件名（历史上留下过 wechat/dchaxun/formcollect）。
     * 故写盘前统一在此丢弃，不依赖各调用方自觉。
     *
     * @param array $addonsConfig 完整的 addons 配置数组
     * @return void
     */
    protected function writeAddonsConfig(array $addonsConfig): void
    {
        unset($addonsConfig['hooks']);
        $configFile = config_path() . 'addons.php';
        $content    = "<?php \r\n return " . var_export($addonsConfig, true) . ';';
        $lockFile   = $configFile . '.lock';
        $fp = fopen($lockFile, 'w');
        if ($fp && flock($fp, LOCK_EX)) {
            file_put_contents($configFile, $content);
            flock($fp, LOCK_UN);
        }
        if ($fp) {
            fclose($fp);
        }
    }

    /**
     * 恢复 config/addons.php 中指定插件的路由映射
     * @param string $name 插件名称
     */
    public function restorePluginRoutes(string $name)
    {
        $config  = get_addons_config($name);
        $rewrite = (!empty($config['rewrite']['value']) && is_array($config['rewrite']['value']))
            ? $config['rewrite']['value'] : [];
        // 与其它插件的伪静态地址冲突时当场拦下：route 同键覆盖会让对方地址直接失效
        $this->assertRouteConflictFree($name, $rewrite, '启用插件');
        // 配置里已经删掉的规则要一并清掉，否则停用地址仍会命中
        $this->syncPluginRoutes($name, $rewrite);
    }

    /**
     * 设置插件所有菜单项的显示状态
     * @param string $plugin 插件名称
     * @param int $status 状态值：1显示，0隐藏
     */
    public function setMenuStatus(string $plugin, int $status)
    {
        \think\facade\Db::name('auth_rule')->where('plugin', $plugin)->update(['status' => $status]);
        $this->delMenuCache();
    }

    /**
     * 修改插件状态
     * @param string $name
     * @return void
     */
    public function modifyAddon(string $name){
        $info =  Addon::where('name',$name)->find();
        $addoninfo = get_addons_info($name);
        $addoninfo['status'] = $addoninfo['status']?0:1;
        try {
            $info->status =$addoninfo['status'];
            Service::updateAddonsInfo($name,$addoninfo['status']);
            // 处理菜单：启用时确保菜单存在并显示，禁用时隐藏菜单
            $class = get_addons_instance($name);
            $menu_config = get_addons_menu($name);
            if(!empty($menu_config)){
                list($menu,$pid) = $this->getMenu($menu_config);
                if( $addoninfo['status']){
                    // 启用：先确保菜单结构完整，再设置为显示状态
                    $this->addAddonMenu($menu,$pid,$name);
                    $this->setMenuStatus($name, 1);
                }else{
                    // 禁用：隐藏菜单，不删除数据
                    $this->setMenuStatus($name, 0);
                }
            }
            // 处理路由映射：启用时恢复，禁用时清除
            if ($addoninfo['status']) {
                $this->restorePluginRoutes($name);
            } else {
                $this->clearPluginRoutes($name);
            }
            refreshaddons();
            $info->save();
            if ($addoninfo['status'] == 1) {
                $class->enabled();
                Event::trigger('AddonEnabled', ['name' => $name]);
            } else {
                $class->disabled();
                Event::trigger('AddonDisabled', ['name' => $name]);
            }
        }catch (Exception $e){
            throw new Exception($e->getMessage());
        }
    }
}
