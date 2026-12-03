<?php

use think\facade\Db;



if (! function_exists('tp5ControllerToTp6Controller')) {
    /**
     * TP5二级目录转TP6二级目录.
     *
     * @param  string  $class
     *
     * @return string
     */
    function tp5ControllerToTp6Controller($class = '')
    {
        $_arr = explode('/', $class);
        $route = $class;
        if (count($_arr) >= 3) {
            $route = '';
            foreach ($_arr as $_k => $_v) {
                $route .= $_v;
                ($_k == 0) ? $route .= '.' : $route .= '/';
            }
            $route = rtrim($route, '/');
        } elseif (count($_arr) == 2) {
            $route = implode('.', $_arr).'/index';
        }

        return $route;
    }
}

if (! function_exists('build_heading')) {

    /**
     * 生成页面Heading.
     *
     * @param  string  $path  指定的path
     *
     * @return string
     */
    function build_heading($path = null, $container = true)
    {
        $title = $content = '';
        if (is_null($path)) {
            $action = request()->action();
            $controller = str_replace('.', '/', request()->controller());
            $path = strtolower($controller.($action && $action != 'index' ? '/'.$action : ''));
        }
        // 根据当前的URI自动匹配父节点的标题和备注
        $data = Db::name('auth_rule')->where('name', $path)->field('title,remark')->find();
        if ($data) {
            $title = __($data['title']);
            $content = __($data['remark']);
        }
        if (! $content) {
            return '';
        }
        $result = '<div class="panel-lead"><em>'.$title.'</em>'.$content.'</div>';
        if ($container) {
            $result = '<div class="panel-heading">'.$result.'</div>';
        }

        return $result;
    }
}

function build_select_list($table,$primary_key,$foreign_key){
    $res=Db::name($table)->field($primary_key.','.$foreign_key)->where('status','=',1)->order('sort ASC,id DESC')->column($foreign_key,$primary_key);
    return json_encode($res,320);
}

function build_option_input($table,$primary_key,$foreign_key,$value){
    $res=Db::name($table)->field($primary_key.','.$foreign_key)->where('status','=',1)->order('sort ASC,id DESC')->cache($table)->select();
    $str='';
    foreach ($res as $v){
        if($v[$primary_key]==$value){
            $selected='selected';
        }else{
            $selected='';
        }
        $str .= '<option value="'.$v[$primary_key].'" '.$selected.'>'.$v[$foreign_key].'</option>';
    }
    return $str;
}
//生成联动复选框
function build_checkbox_input($table,$primary_key,$foreign_key,$field,$value){
    $order='sort ASC,id DESC';
    $where=[['status','=',1]];
    if($table=='admin'){
        $order='admin_id ASC';
        $where=[['is_open','=',1]];
    }else{
        // 有 sort 字段的表按 sort 排序；没有的（如门店表）按 id 倒序，避免 SQL 报错
        $prefix=getDataBaseConfig('prefix');
        if(in_array('sort',Db::getTableFields($prefix.$table))){
            $order='sort ASC,id DESC';
        }else{
            $order='id DESC';
        }
    }
    $res=Db::name($table)->field($primary_key.','.$foreign_key)->where($where)->order($order)->select();
    // 多选值：编辑时是英文逗号分隔的字符串，新增时可能是数组或空串
    $values = is_array($value) ? $value : explode(',', (string)$value);
    $values = array_map('trim', $values);
    $str='';
    foreach ($res as $v){
        $checked = in_array((string)$v[$primary_key], $values, true) ? 'checked' : '';
        $str .= '<input lay-skin="primary" type="checkbox" name="'.$field.'[]" title="'.$v[$foreign_key].'" value="'.$v[$primary_key].'" '.$checked.'>';
    }
    return $str;
}

//实现删除指定目录下几天前的数据
function deleteFilesOlderThanDays($directory, $days = 1) {
    // 计算指定天数前的日期时间戳（秒）
    $cutoffTime = strtotime(date('Y-m-d 00:00:00') . ' -'.$days.' day');

    // 使用目录迭代器遍历文件夹
    $dirIterator = new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS);
    $filesToDelete = [];

    foreach (new RecursiveIteratorIterator($dirIterator) as $file) {
        // 检查文件是否为文件且创建时间在指定日期之前
        if ($file->isFile() && $file->getCTime() < $cutoffTime) {
            unlink( $file->getPathname());
        }
    }

}