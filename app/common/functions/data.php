<?php
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * 构建统一请求返回数据格式
 * @param int $status 状态码
 * @param string $msg 提示消息
 * @param string|null $url 跳转URL
 * @param mixed $data 附加数据
 * @return array 格式化的返回数组
 */
function callback($status = 0, $msg = '', $url = null, $data = ''): array {
    $data = array(
        'msg'=>$msg,
        'url'=>$url,
        'data'=>$data,
        'status'=>$status
    );
    return $data;
}

/**
 * 将数组转换为可存储的字符串（使用JSON编码）
 * @param array|string $info 待转换的数组或字符串
 * @return string 转换后的JSON字符串
 */
function array2string($info) {
    if($info == '') return '';
    if(!is_array($info)){
        $string = stripslashes($info);
    } else {
        $string = array_map(function($val) {
            return is_string($val) ? stripslashes($val) : $val;
        }, $info);
    }
    return json_encode($string, JSON_UNESCAPED_UNICODE);
}
/**
 * 根据字段类型渲染表单控件
 * @param object $form 表单对象
 * @param array $info 字段配置信息
 * @param mixed $value 字段当前值
 * @return mixed 渲染后的表单HTML
 */
function getform($form, $info, $value = '') {
    $type = $info['type'];
    return  $form->$type($info,$value);
}
/**
 * 时间戳转换为日期字符串
 * @param int|null $time 时间戳
 * @param string $format 日期格式，默认 Y-m-d H:i:s
 * @return string 格式化后的日期字符串，空时间返回空字符串
 */
function toDate($time, string $format = 'Y-m-d H:i:s'): string {
    if (empty ( $time )) {
        return '';
    }
    $format = str_replace ( '#', ':', $format );
    return date($format, $time );
}
/**
 * 地区ID转换为名称
 * @param int|null $id 地区ID
 * @return string 地区名称，空ID返回空字符串
 */
function toCity($id): string {
    if (empty ( $id )) {
        return '';
    }
    $name = \think\facade\Db::name('region')->where(['id'=>$id])->value('name');
    return $name;
}

/**
 * @param $arr
 * @param $key_name
 * @return array
 * 将数据库中查出的列表以指定的 id 作为数组的键名
 */
function convert_arr_key($arr, $key_name)
{
    $arr2 = array();
    foreach($arr as $key => $val){
        $arr2[$val[$key_name]] = $val;
    }
    return $arr2;
}

/**
 * PHP格式化字节大小
 * @param  number $size      字节数
 * @param  string $delimiter 数字和单位分隔符
 * @return string            格式化后的带单位的大小
 */
function format_bytes($size, $delimiter = '') {
    $units = array('B', 'KB', 'MB', 'GB', 'TB', 'PB');
    for ($i = 0; $size >= 1024 && $i < 5; $i++) $size /= 1024;
    return round($size, 2) . $delimiter . $units[$i];
}

/**
 * @param $arr
 * @param $key_name
 * @return array
 * 将数据库中查出的列表以指定的 值作为数组的键名，并以另一个值作为键值
 */
function convert_arr_kv($arr,$key_name,$value){
    $arr2 = array();
    foreach($arr as $key => $val){
        $arr2[$val[$key_name]] = $val[$value];
    }
    return $arr2;
}

/**
 * 渲染单个附件（图片/普通文件）的字段值
 * @param mixed $value 附件相对路径
 * @param int $tpl 是否为模板渲染模式（0=原始地址 1=HTML标签）
 * @return mixed 渲染后的值，空值原样返回
 */
function render_field_attach($value, $tpl = 0) {
    if (empty($value)) {
        return $value;
    }
    if (!$tpl) {
        return $value;
    }
    $ext = strtolower(pathinfo($value, PATHINFO_EXTENSION));
    // 图片：模板模式输出 img 标签，否则输出完整资源地址
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
        return $tpl ? '<img src="'.attrUrl($value).'" data-image>' : real_resourse('', $value);
    }

    // 普通文件：优先匹配后缀图标，缺失时回退到通用文件图标
    $iconPrefix = __MY_PUBLIC__.'/static/admin/images/upload-icons/';
    if (file_exists(app()->getRootPath().'public/static/admin/images/upload-icons/'.$ext.'.png')) {
        $icons = $iconPrefix.$ext.'.png';
    } else {
        $icons = $iconPrefix.'file.png';
    }
    return '<a href="'.attrUrl($value).'" target="_blank" download><img src="'.$icons.'"></a>';
}

/**
 * 根据字段类型转换实际显示值
 * @param array $field 字段配置信息
 * @param mixed $value 原始值
 * @param int $tpl 是否为模板渲染模式（0=原始值 1=HTML渲染）
 * @return mixed 转换后的值
 */
function real_field_val($field, $value, $tpl = 0) {

    $value = trim($value);
    if ($field['formtype'] === 'datetime') {
        if ($value == '0') {
            $value = '';
        } elseif (is_numeric($value)) {
            $value = date('Y-m-d H:i:s', $value);
        }
    } elseif ($field['formtype'] === 'date') {
        if ($value == '0') {
            $value = '';
        } elseif (is_numeric($value)) {
            $value = date('Y-m-d', $value);
        }
    } elseif ($field['formtype'] === 'file' || $field['formtype'] === 'image') {
        $value = render_field_attach($value, $tpl);
    } elseif ($field['formtype'] === 'files' || $field['formtype'] === 'images') {
        if (!empty($value)) {
            $temp = '';
            foreach (explode('|', $value) as $v) {
                $v = trim($v);
                if ($v) {
                    $temp .= render_field_attach($v, $tpl)."\r\n";
                }
            }
            $value = $temp;
        }
    } elseif (($field['formtype'] === 'select' || $field['formtype'] === 'radio' || $field['formtype'] === 'switch') && is_numeric($value) && !empty(trim($field['option']))) {
        $selectList = [];
        foreach (explode(',', $field['option']) as $v) {
            $vv = explode(':', $v);
            $selectList[trim($vv[0])] = isset($vv[1]) ? trim($vv[1]) : trim($vv[0]);
        }
        if (isset($selectList[$value])) {
            $value = $selectList[$value];
        }
    } elseif ($field['formtype'] === 'lcheckbox') {
        // 联动多选：库里存的是英文逗号分隔的关联表主键（如归属门店 "2,3,4"），展示时翻译成关联表名称
        if (!empty($value) && !empty($field['join_table'])) {
            $value = relate_names_by_ids(
                $field['join_table'],
                $field['relationship_primary_key'] ?? 'id',
                $field['foreign_key'] ?? 'name',
                $value
            );
        }
    }
    return $value;
}

/**
 * 将关联表主键值（英文逗号分隔）转换成关联表名称
 * @param string $table 关联表名（不含表前缀）
 * @param string $pk 关联表主键字段，如 id
 * @param string $nameField 关联表名称字段，多个字段以逗号分隔时取第一个用于展示
 * @param mixed $value 主键值，多值以英文逗号分隔
 * @return string 名称，多值以英文逗号分隔；主键全部匹配不到时原样返回，避免展示成空白
 */
function relate_names_by_ids($table, $pk, $nameField, $value) {
    $ids = array_filter(array_map('trim', explode(',', (string)$value)), 'strlen');
    // 表名来自 system_field 配置，拼进查询前先做白名单校验
    if (empty($ids) || !preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) {
        return empty($ids) ? '' : $value;
    }
    $pk        = $pk ?: 'id';
    $nameField = explode(',', (string)($nameField ?: 'name'))[0];
    // 同一请求内同一张关联表只查一次，避免列表/导出逐行查询
    static $nameMap = [];
    $cacheKey = $table.'|'.$pk.'|'.$nameField;
    if (!isset($nameMap[$cacheKey])) {
        $nameMap[$cacheKey] = [];
    }
    $missing = array_diff($ids, array_keys($nameMap[$cacheKey]));
    if (!empty($missing)) {
        $rows = \think\facade\Db::name($table)
            ->whereIn($pk, $missing)
            ->column($nameField, $pk);
        $nameMap[$cacheKey] = $nameMap[$cacheKey] + $rows;
    }
    $names = [];
    foreach ($ids as $id) {
        if (isset($nameMap[$cacheKey][$id]) && $nameMap[$cacheKey][$id] !== '') {
            $names[] = $nameMap[$cacheKey][$id];
        }
    }
    return $names ? implode(',', $names) : $value;
}

/**
 * 将页面/表格里显示的字段值还原成数据库保存的值（real_field_val 的反向操作）
 * 主要用于 Excel 导入：导入模板里填的是人看到的文本，入库前需要换回时间戳、
 * 选项键值与关联表主键，否则日期、下拉、归属门店这类字段会存成中文文本。
 * @param array $field 字段配置信息
 * @param mixed $value 表格里填写的显示值
 * @return mixed 还原后的库内值；无法识别的原样返回，不猜
 */
function real_field_val_reverse($field, $value) {
    $value = is_string($value) ? trim($value) : $value;
    if ($value === '' || $value === null) {
        return $value;
    }
    $formtype = $field['formtype'] ?? '';
    if ($formtype === 'datetime' || $formtype === 'date') {
        // 已经是时间戳（纯数字）就原样保留
        if (is_numeric($value)) {
            return $value;
        }
        // 兼容表格里常见的 2026年11月3日 / 2026/11/03 写法
        $date = str_replace(['年', '月', '日'], ['-', '-', ''], (string)$value);
        $date = str_replace('/', '-', $date);
        $time = strtotime($date);
        return $time === false ? $value : $time;
    }
    if (in_array($formtype, ['select', 'radio', 'switch', 'checkbox'], true)) {
        $option = (string)($field['option'] ?? '');
        if ($option === '') {
            return $value;
        }
        // 选项格式为 键:显示文本，模板里填的是显示文本，这里翻回键
        $selectList = [];
        foreach (explode(',', $option) as $item) {
            $pair = explode(':', $item, 2);
            $key  = trim($pair[0]);
            $text = isset($pair[1]) && trim($pair[1]) !== '' ? trim($pair[1]) : $key;
            $selectList[$text] = $key;
            $selectList[$key]  = $key;   // 直接照抄键值的也认
        }
        return $selectList[$value] ?? $value;
    }
    if ($formtype === 'lcheckbox') {
        return lcheckbox_names_to_ids($field, $value);
    }
    return $value;
}

/**
 * 联动多选的显示值还原：关联表名称列表还原成主键值列表
 * @param array $field 字段配置信息
 * @param mixed $value 英文逗号、中文逗号或顿号分隔的名称
 * @return string 英文逗号分隔的主键值；匹配不到名称的原样保留，便于发现填写错误
 */
function lcheckbox_names_to_ids($field, $value) {
    $table = (string)($field['join_table'] ?? '');
    if ($table === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return $value;
    }
    $pk        = $field['relationship_primary_key'] ?: 'id';
    $nameField = explode(',', (string)($field['foreign_key'] ?: 'name'))[0];
    $parts     = array_filter(array_map('trim', preg_split('/[,，、]/u', (string)$value)), 'strlen');
    if (empty($parts)) {
        return '';
    }
    // 同一请求内同一张关联表只查一次，批量导入时不会逐行查库
    static $nameToId = [];
    $cacheKey = $table.'|'.$pk.'|'.$nameField;
    if (!isset($nameToId[$cacheKey])) {
        $rows = \think\facade\Db::name($table)->column($nameField, $pk);
        $map  = [];
        foreach ($rows as $id => $name) {
            // 重名时取第一条，避免后面的覆盖前面的导致已选门店被换成另一家
            if (is_string($name) && $name !== '' && !isset($map[$name])) {
                $map[$name] = (string)$id;
            }
        }
        $nameToId[$cacheKey] = $map;
    }
    $ids = [];
    foreach ($parts as $part) {
        if (isset($nameToId[$cacheKey][$part])) {
            $ids[] = $nameToId[$cacheKey][$part];
        } else {
            $ids[] = $part;   // 直接写了主键的也认，写错的名称原样保留
        }
    }
    $ids = array_values(array_unique($ids));
    return implode(',', $ids);
}

/**
 * 自定义日期格式化函数
 * @param string $f 日期格式
 * @param int|null $t 时间戳，为空返回空字符串
 * @return string 格式化后的日期
 */
function mydate(string $f, $t): string {
    if(!$t)return '';
    return date($f,$t);
}
