<?php
/**
 * 根据字段信息生成前端验证属性字符串
 * @param array $info 字段配置信息（含 minlength/maxlength/required/pattern/errormsg）
 * @return string HTML验证属性字符串
 */
function getvalidate($info): string {
    $validate_data=array();
    if($info['minlength']) $validate_data['minlength'] = ' minlength:'.$info['minlength'];
    if($info['maxlength']) $validate_data['maxlength'] = ' maxlength:'.$info['maxlength'];
    if($info['required']) $validate_data['required'] = ' required:true';
    if($info['pattern']) $validate_data['pattern'] = ' '.$info['pattern'].':true';
    $errormsg='';
    if($info['errormsg']){
        $errormsg = ' title="'.$info['errormsg'].'"';
    }
    $validate= implode(',',$validate_data);
    $validate= 'validate="'.$validate.'" ';
    $parseStr = $validate.$errormsg;
    return $parseStr;
}

/**
 * 检查数据表中指定字段值是否已存在
 * @param string $table 表名（不含前缀）
 * @param mixed $value 要检查的值
 * @param string $field 字段名
 * @return bool 存在返回true，不存在返回false
 */
function checkField(string $table, $value, string $field): bool {
    $count = \think\facade\Db::name($table)->where(array($field=>$value))->count();
    if($count>0){
        return true;
    }else{
        return false;
    }
}

/**
 * 验证输入的邮件地址是否合法
 * @param string $user_email 邮箱地址
 * @return bool 合法返回true
 */
function is_email(string $user_email): bool
{
    $chars = "/^([a-z0-9+_]|\\-|\\.)+@(([a-z0-9_]|\\-)+\\.)+[a-z]{2,6}\$/i";
    if (strpos($user_email, '@') !== false && strpos($user_email, '.') !== false) {
        if (preg_match($chars, $user_email)) {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}

/**
 * 验证输入的手机号码是否合法
 * @param string $mobile_phone 手机号码
 * @return bool 合法返回true
 */
function is_mobile_phone(string $mobile_phone): bool
{
    $chars = "/^13[0-9]{1}[0-9]{8}$|15[0-9]{1}[0-9]{8}$|18[0-9]{1}[0-9]{8}$|17[0-9]{1}[0-9]{8}$/";
    if (preg_match($chars, $mobile_phone)) {
        return true;
    }
    return false;
}

/**
 * 判断当前访问是否来自微信浏览器
 * @return bool 微信浏览器返回true
 */
function is_weixin(): bool {
    if (strpos($_SERVER['HTTP_USER_AGENT'], 'MicroMessenger') !== false) {
        return true;
    } return false;
}

/**
 * 判断当前访问是否来自QQ浏览器
 * @return bool QQ浏览器返回true
 */
function is_qq(): bool {
    if (strpos($_SERVER['HTTP_USER_AGENT'], 'QQ') !== false) {
        return true;
    } return false;
}
/**
 * 判断当前访问是否来自支付宝客户端
 * @return bool 支付宝客户端返回true
 */
function is_alipay(): bool {
    if (strpos($_SERVER['HTTP_USER_AGENT'], 'AlipayClient') !== false) {
        return true;
    } return false;
}

/**
 * 判断是否为合法的数据库标识符（表名/字段名）
 *
 * MySQL 标识符只允许字母、数字、下划线，且不超过 64 字符。
 * 所有会拼接进原生 SQL 的表名/字段名必须先经本函数校验，
 * 防止 SQL 注入（如 反引号/分号变形）或误引用系统表。
 *
 * @param mixed $identifier 待校验的标识符
 * @return bool 合法返回 true
 */
function is_db_identifier($identifier): bool
{
    return is_string($identifier) && 1 === preg_match('/^[A-Za-z0-9_]{1,64}$/', $identifier);
}

/**
 * 断言数据库标识符合法，否则抛出异常
 *
 * @param mixed  $identifier 待校验的标识符
 * @param string $type       类型描述（表名/字段名/表前缀），用于异常信息
 * @return string 原样返回，便于链式使用
 * @throws \Exception
 */
function assert_db_identifier($identifier, string $type = '标识符'): string
{
    if (!is_db_identifier($identifier)) {
        throw new \Exception($type . '不合法（仅允许字母、数字、下划线，最长64字符）');
    }
    return $identifier;
}

/**
 * 将用户提交的相对路径安全地解析到指定基准目录内，防止 ../ 路径穿越
 *
 * 仅接受相对于 $baseDir 的路径：会拒绝任何 .. 上跳片段，且当文件真实存在时
 * 再用 realpath 二次确认（防软链接逃逸）。合法返回拼接后的绝对路径，非法返回 null。
 * 适用于上传文件路径等由用户可控、需限制在固定目录内的场景。
 *
 * @param mixed  $relativePath 用户提交的相对路径（如 /upload/xxx.xlsx）
 * @param string $baseDir      允许访问的基准目录（绝对路径）
 * @return string|null 合法返回绝对路径，非法返回 null
 */
function resolve_safe_path($relativePath, string $baseDir): ?string
{
    if (!is_string($relativePath) || $relativePath === '') {
        return null;
    }
    // 拒绝空字节注入
    if (strpos($relativePath, "\0") !== false) {
        return null;
    }
    // 统一分隔符并按相对路径处理（去掉开头的斜杠）
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    $baseDir = rtrim(str_replace('\\', '/', $baseDir), '/');

    // 逐段解析，遇到 .. 立即拒绝（不依赖 realpath，因文件可能尚不存在）
    $stack = [];
    foreach (explode('/', $relativePath) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            return null;
        }
        $stack[] = $seg;
    }
    if (empty($stack)) {
        return null;
    }
    $fullPath = $baseDir . '/' . implode('/', $stack);

    // 文件真实存在时，用 realpath 二次确认未通过软链接等方式逃逸基准目录
    if (file_exists($fullPath)) {
        $realBase = realpath($baseDir);
        $realFull = realpath($fullPath);
        if ($realBase === false || $realFull === false) {
            return null;
        }
        $realBase = rtrim(str_replace('\\', '/', $realBase), '/');
        $realFull = str_replace('\\', '/', $realFull);
        if (strpos($realFull, $realBase . '/') !== 0) {
            return null;
        }
        return $realFull;
    }
    return $fullPath;
}

/**
 * 安全插入：自动过滤非表字段，返回最新 ID
 * @param string $table 表名（不含前缀）
 * @param array  $data  待插入数据
 * @return int 最新主键 ID
 * @throws \think\db\exception\DbException
 */
function safeInsert(string $table, array $data): int
{
    $prefix=getDataBaseConfig('prefix');
    $fields = \think\facade\Db::getTableFields($prefix.$table);     // 真实字段
    $clean  = array_intersect_key($data, array_flip($fields));
    $id=\think\facade\Db::name($table)->insertGetId($clean);
    return $id;
}
