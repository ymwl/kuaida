<?php

declare(strict_types=1);

namespace app\service\modeling;

class SchemaBuilder
{
    private const NAME_RULE = '/^[a-z][a-z0-9_]{0,63}$/';

    private const TYPES = [
        'varchar', 'char', 'tinyint', 'smallint', 'mediumint', 'int', 'bigint',
        'float', 'double', 'decimal', 'text', 'mediumtext', 'longtext',
        'date', 'datetime', 'timestamp', 'time', 'json',
    ];

    private const LENGTH_TYPES  = ['varchar', 'char', 'tinyint', 'smallint', 'mediumint', 'int', 'bigint'];
    private const NUMERIC_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'float', 'double', 'decimal'];

    public static function assertTable(string $table): void
    {
        if (!preg_match(self::NAME_RULE, $table)) {
            throw new \InvalidArgumentException("非法表名 {$table}：须以小写字母开头，仅含小写字母/数字/下划线");
        }
    }

    public static function buildCreateTable(string $table, array $columns, string $comment, string $prefix): string
    {
        self::assertTable($table);

        $defs       = [];
        $keys       = [];
        $hasPrimary = false;
        $hasId      = false;

        foreach ($columns as $col) {
            if (!is_array($col) || empty($col['name'])) {
                throw new \InvalidArgumentException('columns 每项必须包含 name 与 type');
            }
            $defs[] = self::buildColumn($col);
            if (($col['name'] ?? '') === 'id') {
                $hasId = true;
            }
            if (!empty($col['primary'])) {
                $hasPrimary = true;
                $keys[]     = "PRIMARY KEY (`{$col['name']}`)";
            }
            if (!empty($col['unique'])) {
                $keys[] = "UNIQUE KEY `uniq_{$col['name']}` (`{$col['name']}`)";
            }
            if (!empty($col['index'])) {
                $keys[] = "KEY `idx_{$col['name']}` (`{$col['name']}`)";
            }
        }

        if (!$hasPrimary) {
            if (!$hasId) {
                array_unshift($defs, '`id` int unsigned NOT NULL AUTO_INCREMENT');
            }
            array_unshift($keys, 'PRIMARY KEY (`id`)');
        }

        $body    = implode(', ', array_merge($defs, $keys));
        $comment = str_replace("'", "''", $comment);

        return "CREATE TABLE `{$prefix}{$table}` ({$body}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='{$comment}'";
    }

    /**字段名与表名同一条规则（小写字母开头，只管字母数字下划线）
     * @param string $field
     * @return void
     */
    public static function assertField(string $field): void
    {
        if (!preg_match(self::NAME_RULE, $field)) {
            throw new \InvalidArgumentException("非法字段名 {$field}：须以小写字母开头，仅含小写字母/数字/下划线");
        }
    }

    public static function buildAddColumns(string $table, array $columns, string $prefix): string
    {
        self::assertTable($table);

        $parts = [];
        foreach ($columns as $col) {
            if (!is_array($col) || empty($col['name'])) {
                throw new \InvalidArgumentException('columns 每项必须包含 name 与 type');
            }
            $parts[] = 'ADD COLUMN ' . self::buildColumn($col);
        }
        if ($parts === []) {
            throw new \InvalidArgumentException('未提供要新增的字段');
        }

        return "ALTER TABLE `{$prefix}{$table}` " . implode(', ', $parts);
    }

    public static function buildColumn(array $col): string
    {
        $name = (string)($col['name'] ?? '');
        self::assertField($name);

        $type = strtolower((string)($col['type'] ?? ''));
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("字段 {$name} 类型不支持：{$type}");
        }

        $sql = "`{$name}` {$type}" . self::typeSuffix($name, $type, $col)
            . (!empty($col['nullable']) ? ' NULL' : ' NOT NULL');

        if (!empty($col['auto_increment'])) {
            $sql .= ' AUTO_INCREMENT';
        }
        if (array_key_exists('default', $col) && $col['default'] !== null && $col['default'] !== '') {
            $sql .= ' DEFAULT ' . self::defaultValue($type, $col['default']);
        }
        $comment = trim((string)($col['comment'] ?? ''));
        // 关联声明写进注释：[join_table:表,foreign_key:显示列]。
        // 字段管理「表更新」认这个写法，php think curd 与 AI 快搭生成页面也认，注释是唯一的事实来源。
        $join = self::joinDeclaration($col);
        if ($join !== '') {
            $comment = trim($comment === '' ? $join : $comment . ' ' . $join);
        }
        if ($comment !== '') {
            $sql .= " COMMENT '" . str_replace("'", "''", $comment) . "'";
        }

        return $sql;
    }

    /**
     * 把列的 join_table / join_field 拼成注释里的联表声明。
     * 不填 join_table 就什么都不写（普通外键不会被胡乱关联）。
     */
    private static function joinDeclaration(array $col): string
    {
        $table = trim((string)($col['join_table'] ?? ''));
        if ($table === '') {
            return '';
        }
        if (($col['join_table'] ?? '') !== $table || !preg_match(self::NAME_RULE, $table)) {
            throw new \InvalidArgumentException("字段 " . (string)($col['name'] ?? '') . " 的 join_table 非法：{$table}（写表名，不带前缀，如 erp_supplier）");
        }

        $display = trim((string)($col['join_field'] ?? ($col['foreign_key'] ?? '')));
        if ($display === '') {
            $display = 'name';
        }
        if (!preg_match(self::NAME_RULE, $display)) {
            throw new \InvalidArgumentException("字段 " . (string)($col['name'] ?? '') . " 的 join_field 非法：{$display}（写被关联表里用来显示的列名，如 name）");
        }

        return "[join_table:{$table},foreign_key:{$display}]";
    }

    private static function typeSuffix(string $name, string $type, array $col): string
    {
        if (in_array($type, self::LENGTH_TYPES, true)) {
            $len = (int)($col['length'] ?? 11);
            if ($len < 1 || $len > 65535) {
                throw new \InvalidArgumentException("字段 {$name} 长度非法：{$len}");
            }
            return "({$len})";
        }
        if ($type === 'decimal') {
            $precision = (int)($col['precision'] ?? 10);
            $scale     = (int)($col['scale'] ?? 2);
            return "({$precision},{$scale})";
        }
        return '';
    }

    private static function defaultValue(string $type, mixed $value): string
    {
        if ($value === 'CURRENT_TIMESTAMP') {
            return 'CURRENT_TIMESTAMP';
        }
        if (in_array($type, self::NUMERIC_TYPES, true) && is_numeric($value)) {
            return (string)$value;
        }
        return "'" . str_replace("'", "''", (string)$value) . "'";
    }

    /**按 information_schema 里现存的列定义重建一个列（改注释 / 改名用），未提供的属性沿用原值。
     * MySQL 的 MODIFY / CHANGE 必须给完整列定义，只传注释会把类型、默认值、字符集全刷成默认值，
     * 所以这里把原定义的每一项都原样拼回去，只替换调用方明确要改的项。
     * @param string $name 新列名
     * @param array $row information_schema 的一行（type/charset/collation/nullable/default/extra/comment）
     * @param array $override 要改的部分（comment / nullable / default）
     * @return string
     */
    public static function buildColumnFromRow(string $name, array $row, array $override = []): string
    {
        self::assertField($name);

        $type = (string)($row['type'] ?? '');
        if ($type === '') {
            throw new \InvalidArgumentException("字段 {$name} 缺少类型，无法重建列定义");
        }

        $sql = "`{$name}` {$type}";
        if (!empty($row['charset'])) {
            $sql .= " CHARACTER SET {$row['charset']}";
            if (!empty($row['collation'])) {
                $sql .= " COLLATE {$row['collation']}";
            }
        }

        $nullable = array_key_exists('nullable', $override) ? !empty($override['nullable']) : !empty($row['nullable']);
        $sql     .= $nullable ? ' NULL' : ' NOT NULL';

        // 空字符串也是有效默认值（NOT NULL DEFAULT ''），只有 null 才代表「没有默认值」
        $default = array_key_exists('default', $override) ? $override['default'] : ($row['default'] ?? null);
        if ($default !== null) {
            $base = (string)preg_replace('/[^a-z].*$/i', '', strtolower($type));
            $sql .= ' DEFAULT ' . self::defaultValue($base, $default);
        }

        $extra = strtolower((string)($row['extra'] ?? ''));
        if (strpos($extra, 'on update') !== false) {
            $sql .= ' ON UPDATE CURRENT_TIMESTAMP';
        }
        if (strpos($extra, 'auto_increment') !== false) {
            $sql .= ' AUTO_INCREMENT';
        }

        $comment = array_key_exists('comment', $override) ? (string)$override['comment'] : (string)($row['comment'] ?? '');
        if ($comment !== '') {
            $sql .= " COMMENT '" . str_replace("'", "''", $comment) . "'";
        }

        return $sql;
    }
}
