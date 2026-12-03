<?php

namespace app\service\ai;

/**
 * 工具参数的展示摘要。
 *
 * 对话页与实时提示只需要知道「读了哪个文件、第几行、查了哪张表」；
 * 参数原文里常带整份文件内容或长 SQL（实测单条最长 2.5 万字符），一律不带走。
 * 历史回放（ChatStore）与流式事件（AiAgent）都用这一份规则，避免两处各写一套后慢慢不一致。
 */
class ToolArgs
{
    /**
     * 允许带回的定位字段 => 单个值的字符上限。
     *
     * 键名按各工具的真实 schema 核对过（app/mcp/*Tool.php 与 vendor 里的 think8-mcp）：
     * read_file 是 path + start_line + max_lines（没有 end_line），
     * ui_locate 是 page_url / controller / action / selector / text，
     * 数据表类用 table，检索类用 keyword / query，网页类用 url。
     */
    private const BRIEF_KEYS = [
        // 文件与行号
        'path'       => 200,
        'file'       => 200,
        'start_line' => 10,
        'end_line'   => 10,
        'max_lines'  => 10,
        // 页面元素定位
        'page_url'   => 120,
        'controller' => 60,
        'action'     => 20,
        'selector'   => 120,
        'text'       => 40,
        // 数据表与检索
        'table'      => 60,
        'pattern'    => 60,
        'column'     => 40,
        'keyword'    => 60,
        'query'      => 60,
        'sql'        => 80,
        'mode'       => 20,
        'lines'      => 10,
        'level'      => 20,
        // 网页与菜单
        'url'        => 120,
        'href'       => 120,
        'method'     => 10,
        'title'      => 40,
        'plugin'     => 60,
        'name'       => 60,
        // 计划编号：应用计划时要能看出改的是哪一份
        'plan_id'    => 40,
    ];

    /** 这些字段一超长就丢：正文不会出现在路径里，留着也没意义 */
    private const DROP_IF_LONG = ['path', 'file', 'url', 'page_url', 'href'];

    /** 批量文件里单个路径的字符上限（超过就不是路径了） */
    private const MAX_VALUE_CHARS = 200;

    /** 批量文件最多列几个路径 */
    private const MAX_FILES = 20;

    /**
     * @param array $args 已解码的工具参数
     * @return array 只含定位字段的短数组；取不到时返回空数组
     */
    public static function brief(array $args): array
    {
        $out = [];
        foreach (self::BRIEF_KEYS as $key => $limit) {
            if (!array_key_exists($key, $args)) {
                continue;
            }
            $value = $args[$key];
            if (!is_scalar($value) || is_bool($value)) {
                continue;
            }
            $value = (string) $value;
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value, 'UTF-8') > $limit) {
                if (in_array($key, self::DROP_IF_LONG, true)) {
                    continue;
                }
                // 文本类（选中元素的可见文本、SQL）截断保留前缀，比整条丢掉更说明问题
                $value = mb_substr($value, 0, $limit, 'UTF-8') . '…';
            }
            $out[$key] = $value;
        }

        // 批量改文件：只留路径清单，每个元素的正文可能有几万字
        if (!empty($args['files']) && is_array($args['files'])) {
            $paths = [];
            foreach (array_slice($args['files'], 0, self::MAX_FILES) as $one) {
                $path = is_array($one) ? (string) ($one['path'] ?? '') : '';
                if ($path !== '' && mb_strlen($path, 'UTF-8') <= self::MAX_VALUE_CHARS) {
                    $paths[] = $path;
                }
            }
            if ($paths !== []) {
                $out['files'] = $paths;
            }
        }

        return $out;
    }

    /**
     * 从原始参数 JSON 取摘要；解不开一律返回空数组，不影响主流程。
     */
    public static function briefFromJson(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        $args = json_decode($raw, true);

        return is_array($args) ? self::brief($args) : [];
    }
}