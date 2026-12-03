<?php
/**
 * 保存数据到缓存
 * @param string $name 缓存类型名称: System/Module/Field/cm 或其他表名
 * @param string|int $id 可选ID参数（Field类型时为moduleid）
 * @return array|bool 成功返回true，System类型返回配置数组
 */
function savecache(string $name = '', $id = '') {
    if($name=='Field'){
        if($id){
            $Model = \think\facade\Db::name($name);
            $data = $Model->order('sort')->where('moduleid', '=', $id)->column('*', 'field');
            $name=$id.'_'.$name;
            $data = $data ? $data : null;
            \think\facade\Cache::tag('system')->set($name, $data);
        }else{
            $module = cache('Module');
            foreach ( $module as $key => $val ) {
                savecache($name,$key);
            }
        }
    }elseif($name=='System'){
        $list = \think\facade\Db::name('system_config')->where('status','=',1)->column('value','field');
        \think\facade\Cache::tag('system')->set($name, $list);

        return $list;
    }elseif($name=='Module'){
        $Model = \think\facade\Db::name( $name );
        $list = $Model->order('sort')->select ();
        $pkid = $Model->getPk ();
        $data = array ();
        $smalldata= array();
        foreach ( $list as $key => $val ) {
            $data [$val [$pkid]] = $val;
            $smalldata[$val['name']] =  $val [$pkid];
        }
        \think\facade\Cache::tag('system')->set($name, $data);
        \think\facade\Cache::tag('system')->set('Mod', $smalldata);
    }elseif($name == 'cm'){
        $list = \think\facade\Db::name('category')
            ->alias('c')
            ->join('module m','c.moduleid = m.id')
            ->order('c.sort')
            ->field('c.*,m.title as mtitle,m.name as mname')
            ->select();
        \think\facade\Cache::tag('system')->set($name, $list);
    }else{
        $Model = \think\facade\Db::name($name);
        $list = $Model->order('sort')->select ();
        $pkid = $Model->getPk();
        $data = array ();
        foreach ( $list as $key => $val ) {
            $data [$val [$pkid]] = $val;
        }
        \think\facade\Cache::tag('system')->set($name, $data);
    }
    return true;
}

/**
 * 获取缓存数据，不存在则自动生成
 * @param string $name 缓存类型名称
 * @return mixed 缓存数据
 */
function getsavecache(string $name){
    $data=cache($name);
    if($data){
        return $data;
    }else{
       return savecache($name);
    }
}

/**
 * 读取系统配置项（后台「系统配置」里的变量，对应 system_config.field）
 * 首次调用读缓存，未命中自动重建，同一请求内重复调用不再访问缓存
 * @param string $key 变量名
 * @param mixed $default 变量不存在或值为空字符串时返回的默认值
 * @return mixed 配置值
 */
function setting(string $key, $default = '') {
    static $list = null;
    if (null === $list) {
        $list = getsavecache('System');
        $list = is_array($list) ? $list : [];
    }
    if (!array_key_exists($key, $list)) {
        return $default;
    }
    $value = $list[$key];
    return ($value === '' || $value === null) ? $default : $value;
}

/**
 * 精确失效某张表的字段缓存（ThinkPHP 的 fields_cache）
 *
 * 后台改表结构后调用，只影响这一张表，不动其他表、也不清整池
 * （整池清会连带把权限与系统配置缓存一起清掉）：
 * - 表还在：回源查库，把最新结构覆盖到同一条缓存键上；
 * - 表已删：回源必然失败，退回为删掉残留的缓存键，免得日后重建同名表读到旧列结构。
 * 直接用 SQL 或外部工具改表时没有调用方，仍需到「系统设置 → 清除缓存」手动清一次。
 *
 * @param string $table      表名，带不带前缀都可以
 * @param string $connection 连接名，留空取 database.default
 * @return bool 是否处理成功（连接没开字段缓存、表名不合法都返回 false）
 */
function clear_table_fields_cache(string $table, string $connection = '') {
    $connection = $connection ?: (string)config('database.default');
    $conf = config('database.connections.' . $connection);
    if (!$conf || empty($conf['fields_cache']) || !is_db_identifier($table)) {
        return false;
    }
    $prefix = (string)($conf['prefix'] ?? '');
    $full   = ($prefix !== '' && strpos($table, $prefix) !== 0) ? $prefix . $table : $table;
    try {
        $conn = \think\facade\Db::connect($connection);
        if (!method_exists($conn, 'getSchemaInfo')) {
            return false;
        }
        // force=true：跳过缓存回源查库，再把最新结构写回原缓存键
        $conn->getSchemaInfo($full, true);
        return true;
    } catch (\Throwable $e) {
        // 表不存在（刚删掉）或回源查库出错：删掉残留键；缓存出问题不能影响已完成的表结构变更
        return forget_table_fields_cache($full, $conf);
    }
}

/**
 * 删掉某张表在 ThinkPHP 字段缓存里的键（表已删时使用）
 *
 * 键的拼法与 think-orm 一致：{主机}_{端口}|{库名}.{表名}，见
 * vendor/topthink/think-orm/src/db/PDOConnection.php 的 getSchemaCacheKey()。
 * 键不存在时删除是空操作，不会报错。
 *
 * @param string $fullTable 含前缀的完整表名
 * @param array  $conf      该连接的配置数组
 * @return bool
 */
function forget_table_fields_cache(string $fullTable, array $conf) {
    $host = $conf['hostname'] ?? '';
    $host = is_array($host) ? (string)reset($host) : (string)$host;
    $port = (string)($conf['hostport'] ?? '');
    $db   = (string)($conf['database'] ?? '');
    if ($db === '' || !is_db_identifier($fullTable)) {
        return false;
    }
    try {
        // store 与 Db 服务注入字段缓存时取的是同一个（database.cache_store，未配则为默认池）
        $store = config('database.cache_store');
        \think\facade\Cache::store($store ?: '')->delete($host . '_' . $port . '|' . $db . '.' . $fullTable);
        return true;
    } catch (\Throwable $e) {
        \think\facade\Log::warning('[fields_cache] 删键失败 ' . $fullTable . '：' . $e->getMessage());
        return false;
    }
}
