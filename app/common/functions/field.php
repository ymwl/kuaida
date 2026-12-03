<?php
/**
 * system_field 验证规则（rule）的统一解析与构造
 *
 * 约定：rule 采用 ThinkPHP 验证器语法——多条规则以 "|" 分隔，规则参数以 "," 分隔，
 *      例如 require|in:朋友介绍,网络搜索。历史数据中存在以 "," 分隔多个纯规则名的写法
 *      （如 require,number），解析时一并兼容。
 * 说明：把规则处理收敛到框架层，业务插件只调用这里，避免各自 str_replace 造成
 *      "in:" 等参数内逗号被误当作规则分隔符。
 */

/**
 * 解析 rule 为规则条目数组（每项形如 "name" 或 "name:params"）
 *
 * @param string $rule
 * @return array
 */
function field_rule_parse($rule): array
{
    $rules = [];
    foreach (explode('|', (string)$rule) as $segment) {
        $segment = trim($segment);
        if ($segment === '') {
            continue;
        }
        // 无参数的纯规则名之间可能以逗号分隔（兼容历史写法）；带参数的规则保留其逗号
        if (strpos($segment, ':') === false && strpos($segment, ',') !== false) {
            foreach (explode(',', $segment) as $name) {
                $name = trim($name);
                if ($name !== '') {
                    $rules[] = $name;
                }
            }
        } else {
            $rules[] = $segment;
        }
    }
    return array_values(array_unique($rules));
}

/**
 * 取规则条目对应的规则名（去掉 ":" 后的参数）
 *
 * @param string $item
 * @return string
 */
function field_rule_name($item): string
{
    $item = (string)$item;
    $pos  = strpos($item, ':');
    return $pos === false ? $item : substr($item, 0, $pos);
}

/**
 * 判断规则串是否包含指定规则（按规则名判断，忽略其参数）
 *
 * @param string $rule
 * @param string $name
 * @return bool
 */
function field_rule_has($rule, string $name): bool
{
    foreach (field_rule_parse($rule) as $item) {
        if (field_rule_name($item) === $name) {
            return true;
        }
    }
    return false;
}

/**
 * 增/删一条规则（按规则名增删，其它规则及其参数保持不变），返回规范化的 "|" 分隔规则串
 *
 * @param string $rule
 * @param string $name
 * @param bool   $enabled
 * @return string
 */
function field_rule_toggle($rule, string $name, bool $enabled): string
{
    $rules = [];
    foreach (field_rule_parse($rule) as $item) {
        if (field_rule_name($item) === $name) {
            continue;
        }
        $rules[] = $item;
    }
    if ($enabled) {
        $rules[] = $name;
    }
    return implode('|', $rules);
}

/**
 * 生成 ThinkPHP 验证器可直接使用的规则串（unique 规则补充数据表名）
 *
 * @param string $rule
 * @param string $table 数据表名（不含前缀）
 * @return string
 */
function field_rule_validate($rule, string $table = ''): string
{
    $rules = [];
    foreach (field_rule_parse($rule) as $item) {
        if ($table !== '' && field_rule_name($item) === 'unique') {
            $item = 'unique:' . $table;
        }
        $rules[] = $item;
    }
    return implode('|', $rules);
}

/**
 * 编辑保存时合并规则：以表单提交的规则为准，并保留原规则中不受表单管理的规则
 * （如 in:、between:、max: 等只能在设计器/代码里产生的参数化规则），避免保存时被清空
 *
 * @param string $original  数据库中原 rule
 * @param string $submitted 表单提交的 rule
 * @param array  $managed   表单可管理的规则名列表（通常取 config('regex') 的键）
 * @return string
 */
function field_rule_merge($original, $submitted, array $managed): string
{
    $managed = array_flip($managed);
    $rules   = field_rule_parse($submitted);
    $names   = array_map('field_rule_name', $rules);

    foreach (field_rule_parse($original) as $item) {
        $name = field_rule_name($item);
        if (!isset($managed[$name]) && !in_array($name, $names, true)) {
            $rules[] = $item;
            $names[] = $name;
        }
    }
    return implode('|', $rules);
}

/**
 * 表单可管理的验证规则选项（字段管理与表单设计器共用，保证两处规则集一致）
 *
 * @param string $rule 现有规则串，命中的规则带 selected 标记
 * @return array [['name' => 显示名, 'value' => 规则名], ...]
 */
function field_rule_options($rule = ''): array
{
    $options = [];
    foreach (config('regex') as $name => $label) {
        $item = ['name' => $label, 'value' => $name];
        if (field_rule_has($rule, $name)) {
            $item['selected'] = true;
        }
        $options[] = $item;
    }
    return $options;
}

/**
 * 归一化为“可管理规则名”的逗号串：只保留 config('regex') 白名单内的规则，丢弃参数并去重
 *
 * @param mixed $input 逗号/竖线分隔规则串或规则名数组
 * @return string
 */
function field_rule_names_csv($input): string
{
    if (is_array($input)) {
        $input = implode(',', array_map('strval', $input));
    }
    $managed = array_flip(array_keys(config('regex')));
    $names   = [];
    // 这里只取规则名，分隔符比 field_rule_parse 更宽松：兼容 “a,b”“a|b”“in:a,b” 等写法
    foreach (preg_split('/[|,]/', (string)$input) as $item) {
        $name = trim(explode(':', $item, 2)[0]);
        if (isset($managed[$name]) && !in_array($name, $names, true)) {
            $names[] = $name;
        }
    }
    return implode(',', $names);
}

/**
 * 设置自定义正则规则（regex:pattern）：移除旧 regex 段并追加新段，pattern 为空则仅移除
 *
 * 与字段管理“自定义正则”输入框配套：输入允许为 "/pattern/" 形式（首尾斜杠会被去除，
 * 存储统一为 regex:pattern）；通过 field_rule_parse 按段处理，含逗号的正则（如 {1,3}）不会被误拆。
 *
 * @param string $rule
 * @param string $pattern
 * @return string 规范化的 "|" 分隔规则串
 */
function field_rule_set_regex($rule, $pattern): string
{
    $rules = [];
    foreach (field_rule_parse($rule) as $item) {
        if (field_rule_name($item) === 'regex') {
            continue;
        }
        $rules[] = $item;
    }
    $pattern = trim((string)$pattern);
    if (strlen($pattern) > 2 && $pattern[0] === '/' && substr($pattern, -1) === '/') {
        $pattern = substr($pattern, 1, -1);
    }
    if ($pattern !== '') {
        $rules[] = 'regex:' . $pattern;
    }
    return implode('|', $rules);
}

/**
 * 取出 rule 中的自定义正则模式（regex:pattern 的参数部分），无则返回空串
 *
 * @param string $rule
 * @return string
 */
function field_rule_regex($rule): string
{
    foreach (field_rule_parse($rule) as $item) {
        if (field_rule_name($item) === 'regex') {
            return trim(substr($item, strlen('regex:')));
        }
    }
    return '';
}