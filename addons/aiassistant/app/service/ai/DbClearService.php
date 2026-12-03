<?php

declare(strict_types=1);

namespace app\service\ai;

use app\service\modeling\PlanStore;
use app\service\modeling\SchemaBuilder;
use think\facade\Db;

/**
 * 数据清空服务（两段式：plan 出影响范围预览 → 人工确认 → apply 备份后清空）
 *
 * 安全边界：
 *   - 表名须符合框架命名规则，且禁止清空框架关键表（管理员/权限/配置/插件注册），避免自锁
 *   - 支持单表；清空前强制把整表数据导出为 SQL 到 runtime/backup/db/，导出失败即中止
 *   - 行数上限护栏，超限拒绝（避免一次性导出拖垮内存）
 *   - apply 前重查表存在性，且发起人与确认人须一致
 *   - TRUNCATE 快但不可回滚；DELETE 返回真实影响行数。默认 DELETE。
 *
 * plan 由 PlanStore（Cache，30 分钟 TTL，一次性消费）签发，apply 只认 plan_id。
 */
class DbClearService
{
    /** 禁止清空的框架关键表（不含表前缀）——清空会导致后台自锁或框架失效 */
    private const DENY_TABLES = [
        'admin', 'admin_group', 'auth_group', 'auth_rule', 'auth_group_access',
        'config', 'addon', 'addons',
    ];

    /** 单次可备份/清空的最大行数 */
    private const MAX_BACKUP_ROWS = 100000;

    /** 备份分页批大小 */
    private const CHUNK = 1000;

    /**
     * 第一阶段：生成影响范围预览（不删数据）。
     */
    public function plan(array $args): array
    {
        $this->assertEnabled();
        [$table, $full] = $this->resolveTable((string) ($args['table'] ?? ''));

        if (!$this->tableExists($full)) {
            throw new \RuntimeException("表 {$full} 不存在");
        }

        $rows = (int) Db::name($table)->count();
        if ($rows > self::MAX_BACKUP_ROWS) {
            throw new \RuntimeException("表 {$full} 约 {$rows} 行，超过可备份上限 " . self::MAX_BACKUP_ROWS . "，请改用 mysqldump 等外部工具");
        }

        $mode = strtolower(trim((string) ($args['mode'] ?? 'delete'))) === 'truncate' ? 'truncate' : 'delete';

        $planId = PlanStore::put([
            'action'   => 'db_clear_table',
            'table'    => $table,
            'full'     => $full,
            'rows'     => $rows,
            'mode'     => $mode,
            'admin_id' => (int) (session('admin.admin_id') ?? 0),
        ]);

        return [
            'applied'  => false,
            'action'   => 'db_clear_table',
            'plan_id'  => $planId,
            'table'    => $full,
            'rows'     => $rows,
            'mode'     => $mode,
            'backup'   => 'apply 前将把该表全部数据导出到 runtime/backup/db/',
            'warnings' => $rows === 0 ? ['该表当前为空，执行后无变化'] : [],
            'next'     => '将影响范围展示给用户确认后，携带 plan_id 并以 apply=true 再次调用本工具',
        ];
    }

    /**
     * 第二阶段：备份 → 清空。
     */
    public function apply(string $planId): array
    {
        $this->assertEnabled();

        /** @var array|null $plan */
        $plan = PlanStore::peek($planId);   // 先只读；校验全部通过后才消费
        if ($plan === null) {
            throw new \RuntimeException('plan_id 无效、已过期或已执行，请重新 plan');
        }
        if (($plan['action'] ?? '') !== 'db_clear_table') {
            throw new \RuntimeException('plan 类型不匹配，期望 db_clear_table');
        }

        // 发起人与确认人须一致（浏览器会话场景；CLI/MCP 无会话时跳过）
        $planAdmin    = (int) ($plan['admin_id'] ?? 0);
        $sessionAdmin = (int) (session('admin.admin_id') ?? 0);
        if ($planAdmin > 0 && $sessionAdmin > 0 && $planAdmin !== $sessionAdmin) {
            throw new \RuntimeException('该清空操作由其他管理员发起，不能由当前账号确认执行');
        }

        // 防御性二次校验表名（plan 存的是含前缀全名，resolveTable 会剥前缀重新校验）
        [$table, $full] = $this->resolveTable((string) ($plan['full'] ?? ''));
        if (!$this->tableExists($full)) {
            throw new \RuntimeException("表 {$full} 不存在，已中止");
        }

        // 预检全部通过才消费计划：发起人不符 / 表不存在这类拒绝条件不消耗计划
        if (PlanStore::take($planId) === null) {
            throw new \RuntimeException('plan 在执行前已被其他请求消费，请重新 plan');
        }

        // 备份（必须成功，否则不删）
        $backup = $this->backup($table);

        $mode = (string) ($plan['mode'] ?? 'delete');
        if ($mode === 'truncate') {
            Db::execute("TRUNCATE TABLE `{$full}`");
            $deleted = (int) ($plan['rows'] ?? 0);
        } else {
            $deleted = (int) Db::execute("DELETE FROM `{$full}`");
        }

        return [
            'applied' => true,
            'action'  => 'db_clear_table',
            'plan_id' => $planId,
            'table'   => $full,
            'mode'    => $mode,
            'deleted' => $deleted,
            'backup'  => $backup,
        ];
    }

    /**
     * 归一化并校验表名：接受带/不带前缀，返回 [不含前缀, 含前缀]。
     *
     * @return array{0:string,1:string}
     */
    private function resolveTable(string $raw): array
    {
        $raw    = strtolower(trim($raw));
        $prefix = $this->prefix();
        if ($prefix !== '' && strpos($raw, $prefix) === 0) {
            $raw = substr($raw, strlen($prefix));
        }
        if ($raw === '') {
            throw new \InvalidArgumentException('table 必填（不含表前缀，如 login_log）');
        }
        SchemaBuilder::assertTable($raw);
        if (in_array($raw, self::DENY_TABLES, true)) {
            throw new \RuntimeException("表 {$prefix}{$raw} 属于框架关键表，禁止清空");
        }

        return [$raw, $prefix . $raw];
    }

    private function assertEnabled(): void
    {
        if (!is_dev_mode()) {
            throw new \RuntimeException('清空数据表仅在开发模式开放（.env 的 APP_DEV=1），当前站点已关闭');
        }
        if ((int) $this->config('allow_db_clear', 1) !== 1) {
            throw new \RuntimeException('插件配置已关闭「AI 清空数据」能力（allow_db_clear=0）');
        }
    }

    private function config(string $key, mixed $default): mixed
    {
        if (!function_exists('get_addons_config_value')) {
            return $default;
        }
        $value = get_addons_config_value('aiassistant', $key, $default);

        return ($value === null || $value === '') ? $default : $value;
    }

    private function prefix(): string
    {
        return (string) config('database.connections.mysql.prefix');
    }

    private function tableExists(string $full): bool
    {
        return !empty(Db::query("SHOW TABLES LIKE '{$full}'"));
    }

    /**
     * 把整表数据导出为 SQL（结构 + 数据），返回相对项目根的备份路径。
     */
    private function backup(string $table): string
    {
        $prefix = $this->prefix();
        $full   = $prefix . $table;

        $dir = runtime_path() . 'backup' . DIRECTORY_SEPARATOR . 'db';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('备份目录创建失败：' . $dir);
        }

        $file = $dir . DIRECTORY_SEPARATOR . $full . '_' . date('YmdHis') . '.sql';
        $fh   = @fopen($file, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('备份文件创建失败：' . $file);
        }

        try {
            fwrite($fh, "-- 数据清空备份\n-- table : {$full}\n-- time  : " . date('Y-m-d H:i:s') . "\n\n");

            $create = Db::query("SHOW CREATE TABLE `{$full}`");
            $ddl    = (string) ($create[0]['Create Table'] ?? '');
            fwrite($fh, "DROP TABLE IF EXISTS `{$full}`;\n{$ddl};\n\n");

            $offset = 0;
            $total  = 0;
            while (true) {
                $rows = Db::name($table)->limit($offset, self::CHUNK)->select()->toArray();
                if ($rows === []) {
                    break;
                }
                foreach ($rows as $row) {
                    $cols = implode(',', array_map(static fn($c) => "`{$c}`", array_keys($row)));
                    $vals = implode(',', array_map(fn($v) => $this->literal($v), array_values($row)));
                    fwrite($fh, "INSERT INTO `{$full}` ({$cols}) VALUES ({$vals});\n");
                    $total++;
                }
                $offset += self::CHUNK;
                if ($offset > self::MAX_BACKUP_ROWS) {
                    break;
                }
            }

            fwrite($fh, "\n-- rows backed up: {$total}\n");
        } catch (\Throwable $e) {
            fclose($fh);
            @unlink($file);
            throw new \RuntimeException('备份失败，已中止清空：' . $e->getMessage());
        }

        fclose($fh);

        return 'runtime/backup/db/' . basename($file);
    }

    /**
     * 把 PHP 值转成 MySQL 字面量（用于生成 INSERT 备份）。
     */
    private function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'" . str_replace(
            ["\\", "\0", "\n", "\r", "'", "\x1a"],
            ["\\\\", "\\0", "\\n", "\\r", "\\'", "\\Z"],
            (string) $value
        ) . "'";
    }
}
