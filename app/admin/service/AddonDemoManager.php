<?php

declare(strict_types=1);

namespace app\admin\service;

use Exception;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use think\facade\Cache;
use think\facade\Db;
use think\facade\Log;

/**
 * 插件演示数据管理服务
 *
 * 插件目录约定（全部可选）：
 * - demo.sql        演示数据 SQL（建表、插数据、system_field 配置）
 * - demo_down.sql   清除演示数据的 SQL（只清非演示表里的演示记录）
 * - demo/public/    演示静态资源，导入时按相对路径复制到项目 public/
 * - demo_map.json   导入台账（由本服务生成，插件作者不要手改）
 *
 * 执行 demo.sql 前会：
 * 1. 把 `ymwl_` 替换为项目实际表前缀；
 * 2. 写入 MySQL 变量 @admin_id（当前管理员 ID）、@now（当前时间戳）；
 * 3. 校验表名前缀、目标表是否已存在、INSERT 列是否与现有表结构一致。
 */
class AddonDemoManager
{
    /**
     * 演示数据 SQL 文件名
     */
    public const DEMO_SQL = 'demo.sql';

    /**
     * 清除演示数据 SQL 文件名
     */
    public const DEMO_DOWN_SQL = 'demo_down.sql';

    /**
     * 演示静态资源目录名（其下 public/ 对应项目 public/）
     */
    public const DEMO_DIR = 'demo';

    /**
     * 演示数据导入台账文件名
     */
    public const MAP_FILE = 'demo_map.json';

    /**
     * 插件是否提供演示数据
     *
     * @param string $addonsPath 插件目录绝对路径
     * @return bool
     */
    public function hasDemo(string $addonsPath): bool
    {
        $base = $this->normalizePath($addonsPath);
        return is_file($base . self::DEMO_SQL) || is_dir($base . self::DEMO_DIR);
    }

    /**
     * 演示数据是否已导入
     *
     * @param string $addonsPath 插件目录绝对路径
     * @return bool
     */
    public function isImported(string $addonsPath): bool
    {
        return is_file($this->mapFile($addonsPath));
    }

    /**
     * 导入演示数据
     *
     * @param string $name 插件标识名
     * @param string $addonsPath 插件目录绝对路径
     * @param int $adminId 当前管理员 ID（写入 create_admin_id）
     * @return array 导入结果（tables/files/skipped_files/failed_files）
     * @throws Exception
     */
    public function import(string $name, string $addonsPath, int $adminId): array
    {
        $base = $this->normalizePath($addonsPath);
        if (!$this->hasDemo($base)) {
            throw new Exception('该插件未提供演示数据');
        }
        if ($this->isImported($base)) {
            throw new Exception('演示数据已导入，如需重新导入请先清除演示数据');
        }

        $prefix        = getDataBaseConfig('prefix');
        $createdTables = [];
        $map           = [
            'version'       => 1,
            'addon'         => $name,
            'imported_at'   => date('Y-m-d H:i:s'),
            'admin_id'      => $adminId,
            'tables'        => [],
            'row_counts'    => [],
            'field_counts'  => [],
            'files'         => [],
            'skipped_files' => [],
        ];

        try {
            $demoSqlFile = $base . self::DEMO_SQL;
            if (is_file($demoSqlFile)) {
                $sql           = (string)file_get_contents($demoSqlFile);
                $createdTables = $this->parseCreatedTables($sql);
                $this->assertTableNaming($name, $createdTables);
                $this->assertTablesNotExist($prefix, $createdTables);
                $this->assertDropTargets($name, $sql, $createdTables);
                $this->assertInsertColumns($prefix, $sql, $createdTables);

                $this->executeSql($sql, $prefix, $adminId);

                foreach ($createdTables as $table) {
                    if (!$this->tableExists($prefix . $table)) {
                        throw new Exception('演示数据表创建失败：' . $table);
                    }
                    // 记录导入时的行数与字段数，供「清除演示」前做新增数据保护
                    $map['row_counts'][$table]   = (int)Db::name($table)->count();
                    $map['field_counts'][$table] = (int)Db::name('system_field')->where('table', $table)->count();
                }
                $map['tables'] = $createdTables;
            }

            // 复制演示静态资源（目标已存在则跳过，不覆盖用户文件）
            $assetResult          = $this->copyDemoAssets($base, root_path() . 'public' . DIRECTORY_SEPARATOR);
            $map['files']         = $assetResult['files'];
            $map['skipped_files'] = $assetResult['skipped'];

            // 台账写入成功才视为演示数据导入完成
            $this->writeMapFile($this->mapFile($base), $map);
            $this->clearCache($name);

            return [
                'tables'        => $createdTables,
                'files'         => array_keys($assetResult['files']),
                'skipped_files' => $assetResult['skipped'],
                'failed_files'  => $assetResult['failed'],
            ];
        } catch (Throwable $e) {
            // 导入失败补偿：清理已复制文件、已插入记录、已创建的表与字段配置
            $this->compensate($name, $base, $prefix, $createdTables, $adminId, $map['files']);
            throw $e;
        }
    }

    /**
     * 清除演示数据
     *
     * @param string $name 插件标识名
     * @param string $addonsPath 插件目录绝对路径
     * @param bool $executeDownSql 是否执行 demo_down.sql（清除演示数据时 true；卸载时 false）
     * @return array 清理结果（tables/removed_files/complete）
     */
    public function cleanup(string $name, string $addonsPath, bool $executeDownSql = false): array
    {
        $base    = $this->normalizePath($addonsPath);
        $mapFile = $this->mapFile($base);
        $map     = [];
        if (is_file($mapFile)) {
            $decoded = json_decode((string)file_get_contents($mapFile), true);
            if (is_array($decoded)) {
                $map = $decoded;
            }
        }

        $prefix = getDataBaseConfig('prefix');
        $tables = [];
        foreach ((array)($map['tables'] ?? []) as $table) {
            if (is_string($table) && $this->isValidTableName($name, $table)) {
                $tables[] = $table;
            }
        }

        // 清除演示前的数据保护：演示表在导入后新增了记录/字段时拒绝清除，
        // 避免把用户后来录入的真实数据连同演示表一起删除。
        if ($executeDownSql) {
            $recordedRows   = is_array($map['row_counts'] ?? null) ? $map['row_counts'] : [];
            $recordedFields = is_array($map['field_counts'] ?? null) ? $map['field_counts'] : [];
            foreach ($tables as $table) {
                if (!$this->tableExists($prefix . $table)) {
                    continue;
                }
                if (array_key_exists($table, $recordedRows)) {
                    $currentRows  = (int)Db::name($table)->count();
                    $importedRows = (int)$recordedRows[$table];
                    if ($currentRows > $importedRows) {
                        throw new Exception("演示表 {$table} 存在新增数据（当前 {$currentRows} 条，导入时 {$importedRows} 条），已停止清除；请先备份或迁移新增数据后再试");
                    }
                }
                if (array_key_exists($table, $recordedFields)) {
                    $currentFields  = (int)Db::name('system_field')->where('table', $table)->count();
                    $importedFields = (int)$recordedFields[$table];
                    if ($currentFields > $importedFields) {
                        throw new Exception("演示表 {$table} 存在新增字段（当前 {$currentFields} 个，导入时 {$importedFields} 个），已停止清除；请先确认字段配置");
                    }
                }
            }
        }

        // 清除演示数据时先执行 demo_down.sql，删除非演示表里的演示记录；
        // 卸载场景交给插件自己的 uninstall.sql，这里跳过。
        $downOk = true;
        if ($executeDownSql && is_file($base . self::DEMO_DOWN_SQL)) {
            try {
                $this->executeSql(
                    (string)file_get_contents($base . self::DEMO_DOWN_SQL),
                    $prefix,
                    (int)($map['admin_id'] ?? 0)
                );
            } catch (Throwable $e) {
                $downOk = false;
                Log::warning('演示数据 demo_down.sql 执行失败: ' . $name . ' ' . $e->getMessage());
            }
        }

        // 删除演示表；任一张删除失败则保留台账，便于后台再次点击「清除演示」
        $allDropped = true;
        foreach ($tables as $table) {
            try {
                Db::execute('DROP TABLE IF EXISTS `' . $prefix . $table . '`');
            } catch (Throwable $e) {
                $allDropped = false;
                Log::warning('演示数据表删除失败: ' . $table . ' ' . $e->getMessage());
            }
        }

        // 删除字段配置与表模型记录
        if (!empty($tables)) {
            try {
                Db::name('system_field')->whereIn('table', $tables)->delete();
            } catch (Throwable $e) {
                Log::warning('演示数据 system_field 清理失败: ' . $name . ' ' . $e->getMessage());
            }
            try {
                Db::name('system_model')->whereIn('table', $tables)->delete();
            } catch (Throwable $e) {
                // system_model 表不存在时忽略
            }
        }

        // 只删除导入时实际复制、且当前哈希未变化的演示文件
        $removed = $this->removeDemoAssets((array)($map['files'] ?? []));

        $complete = $allDropped && $downOk;
        if ($complete && is_file($mapFile)) {
            @unlink($mapFile);
        }

        $this->clearCache($name);

        return [
            'tables'        => $tables,
            'removed_files' => $removed,
            'complete'      => $complete,
        ];
    }

    /**
     * 规范化目录路径（统一补齐尾部目录分隔符）
     *
     * @param string $path
     * @return string
     */
    private function normalizePath(string $path): string
    {
        return rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
    }

    /**
     * 台账文件路径
     *
     * @param string $addonsPath
     * @return string
     */
    private function mapFile(string $addonsPath): string
    {
        return $this->normalizePath($addonsPath) . self::MAP_FILE;
    }

    /**
     * 解析 SQL 中 CREATE TABLE 的表名（不含前缀）
     *
     * @param string $sql
     * @return array
     */
    private function parseCreatedTables(string $sql): array
    {
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`ymwl_([a-zA-Z0-9_]+)`/i', $sql, $matches);
        return array_values(array_unique($matches[1]));
    }

    /**
     * 校验演示表命名规范
     *
     * @param string $name
     * @param array $tables
     * @return void
     * @throws Exception
     */
    private function assertTableNaming(string $name, array $tables): void
    {
        foreach ($tables as $table) {
            if (!$this->isValidTableName($name, $table)) {
                throw new Exception("演示数据表 {$table} 不符合命名规范，表名必须以 addon_{$name}_ 开头");
            }
        }
    }

    /**
     * 表名是否属于该插件
     *
     * @param string $name
     * @param string $table
     * @return bool
     */
    private function isValidTableName(string $name, string $table): bool
    {
        return $table === 'addon_' . $name || strpos($table, 'addon_' . $name . '_') === 0;
    }

    /**
     * 校验演示表是否已存在
     *
     * @param string $prefix
     * @param array $tables
     * @return void
     * @throws Exception
     */
    private function assertTablesNotExist(string $prefix, array $tables): void
    {
        foreach ($tables as $table) {
            if ($this->tableExists($prefix . $table)) {
                throw new Exception('演示数据表已存在：' . $table . '，请先清除演示数据或手动处理后再导入');
            }
        }
    }

    /**
     * 校验 DROP TABLE 目标仅限演示表
     *
     * @param string $name
     * @param string $sql
     * @param array $createdTables
     * @return void
     * @throws Exception
     */
    private function assertDropTargets(string $name, string $sql, array $createdTables): void
    {
        preg_match_all('/DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`ymwl_([a-zA-Z0-9_]+)`/i', $sql, $matches);
        foreach (array_unique($matches[1]) as $table) {
            if (!$this->isValidTableName($name, $table) && !in_array($table, $createdTables, true)) {
                throw new Exception('演示 SQL 试图删除非演示表：' . $table . '，已拒绝执行');
            }
        }
    }

    /**
     * 校验 INSERT 列与现有系统表结构一致
     *
     * 本次 demo.sql 自己创建的表跳过（列定义以 CREATE TABLE 为准）；
     * 对已存在的表逐列与 SHOW COLUMNS 比对，提前给出可读错误，
     * 避免不同框架版本字段差异导致只报 Unknown column。
     *
     * @param string $prefix
     * @param string $sql
     * @param array $createdTables
     * @return void
     * @throws Exception
     */
    private function assertInsertColumns(string $prefix, string $sql, array $createdTables): void
    {
        preg_match_all(
            '/INSERT\s+INTO\s+`ymwl_([a-zA-Z0-9_]+)`\s*\(([^)]*)\)\s*VALUES/is',
            $sql,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $match) {
            $table = $match[1];
            if (in_array($table, $createdTables, true)) {
                continue;
            }

            $fullTable = $prefix . $table;
            if (!$this->tableExists($fullTable)) {
                throw new Exception('演示 SQL 目标表不存在：' . $table . '，请确认插件已正确安装');
            }

            $existing = $this->getTableColumns($fullTable);
            $columns  = [];
            foreach (explode(',', $match[2]) as $column) {
                $column = trim(str_replace('`', '', trim($column)));
                if ($column !== '') {
                    $columns[] = $column;
                }
            }

            $missing = array_values(array_diff($columns, $existing));
            if (!empty($missing)) {
                throw new Exception('演示 SQL 与当前系统表结构不兼容：' . $table . ' 缺少列 ' . implode(', ', $missing));
            }
        }
    }

    /**
     * 表是否存在
     *
     * @param string $fullTable 含前缀的表名
     * @return bool
     */
    private function tableExists(string $fullTable): bool
    {
        $database = getDataBaseConfig('database');
        $rows     = Db::query(
            'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? LIMIT 1',
            [$database, $fullTable]
        );
        return !empty($rows);
    }

    /**
     * 读取表字段名
     *
     * @param string $fullTable 含前缀的表名
     * @return array
     */
    private function getTableColumns(string $fullTable): array
    {
        $columns = [];
        foreach (Db::query('SHOW COLUMNS FROM `' . $fullTable . '`') as $row) {
            $columns[] = (string)$row['Field'];
        }
        return $columns;
    }

    /**
     * 执行演示 SQL（前缀替换 + @admin_id/@now 变量）
     *
     * @param string $sql
     * @param string $prefix
     * @param int $adminId
     * @return void
     * @throws Exception
     */
    private function executeSql(string $sql, string $prefix, int $adminId): void
    {
        // 注释与空行直接删除；换行统一替换为空格，避免 `...table`\nWHERE` 被拼成
        // `...table`WHERE` 这类无空格 SQL，导致 DELETE/WHERE 解析失败。
        $sql = preg_replace(['/^--.*$/m', '/^\s*$/m'], '', $sql);
        $sql = preg_replace('/\n+/', ' ', (string)$sql);
        $sql = trim((string)$sql);
        if ($sql === '') {
            return;
        }

        $sql = str_replace('`ymwl_', '`' . $prefix, $sql);
        $sql = 'SET @admin_id = ' . (int)$adminId . '; SET @now = ' . time() . ';' . "\n" . $sql;

        // connect() 会建立/复用底层 PDO；直接 getPdo() 在全新 CLI 连接上可能返回 false
        $pdo = Db::connect('mysql')->connect();
        $pdo->exec($sql);
    }

    /**
     * 复制演示静态资源到项目 public
     *
     * @param string $addonsPath 插件目录
     * @param string $publicPath 项目 public 目录
     * @return array files/skipped/failed
     */
    private function copyDemoAssets(string $addonsPath, string $publicPath): array
    {
        $result = ['files' => [], 'skipped' => [], 'failed' => []];
        $source = $this->normalizePath($addonsPath) . self::DEMO_DIR . DIRECTORY_SEPARATOR . 'public';
        if (!is_dir($source)) {
            return $result;
        }

        $publicPath = rtrim($publicPath, '/\\') . DIRECTORY_SEPARATOR;
        $iterator   = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }

            $sourceFile = $item->getPathname();
            $relative   = str_replace('\\', '/', substr($sourceFile, strlen($source) + 1));
            $targetFile = $publicPath . str_replace('/', DIRECTORY_SEPARATOR, $relative);

            if (is_file($targetFile)) {
                $result['skipped'][] = $relative;
                continue;
            }

            $targetDir = dirname($targetFile);
            if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                $result['failed'][] = $relative;
                continue;
            }

            if (!@copy($sourceFile, $targetFile)) {
                $result['failed'][] = $relative;
                continue;
            }

            $result['files'][$relative] = [
                'target' => 'public/' . $relative,
                'sha256' => hash_file('sha256', $targetFile),
            ];
        }

        return $result;
    }

    /**
     * 删除导入时实际复制的演示文件（哈希未变化才删除）
     *
     * @param array $files demo_map.json 的 files 字段
     * @return int 删除数量
     */
    private function removeDemoAssets(array $files): int
    {
        $removed = 0;
        foreach ($files as $info) {
            $targetRel = is_array($info) ? (string)($info['target'] ?? '') : '';
            $sha       = is_array($info) ? (string)($info['sha256'] ?? '') : '';
            if ($targetRel === '') {
                continue;
            }

            $target = root_path() . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($targetRel, '/\\'));
            if (!is_file($target)) {
                continue;
            }
            if ($sha !== '' && hash_file('sha256', $target) !== $sha) {
                Log::warning('演示文件已被修改，跳过删除: ' . $target);
                continue;
            }
            if (@unlink($target)) {
                $removed++;
            }
        }
        return $removed;
    }

    /**
     * 导入失败补偿
     *
     * @param string $name
     * @param string $addonsPath
     * @param string $prefix
     * @param array $createdTables
     * @param int $adminId
     * @param array $copiedFiles
     * @return void
     */
    private function compensate(
        string $name,
        string $addonsPath,
        string $prefix,
        array $createdTables,
        int $adminId,
        array $copiedFiles
    ): void {
        // 清理已复制但尚未写入台账的文件
        $this->removeDemoAssets($copiedFiles);

        // 执行 demo_down.sql 清理已插入的非演示表记录
        $downSql = $addonsPath . self::DEMO_DOWN_SQL;
        if (is_file($downSql)) {
            try {
                $this->executeSql((string)file_get_contents($downSql), $prefix, $adminId);
            } catch (Throwable $e) {
                Log::warning('演示数据回滚 demo_down.sql 执行失败: ' . $name . ' ' . $e->getMessage());
            }
        }

        foreach ($createdTables as $table) {
            try {
                Db::execute('DROP TABLE IF EXISTS `' . $prefix . $table . '`');
            } catch (Throwable $e) {
                Log::warning('演示数据回滚删表失败: ' . $table . ' ' . $e->getMessage());
            }
        }

        if (!empty($createdTables)) {
            try {
                Db::name('system_field')->whereIn('table', $createdTables)->delete();
            } catch (Throwable $e) {
                // 忽略
            }
            try {
                Db::name('system_model')->whereIn('table', $createdTables)->delete();
            } catch (Throwable $e) {
                // 忽略
            }
        }
    }

    /**
     * 原子写入台账文件
     *
     * @param string $file
     * @param array $data
     * @return void
     * @throws Exception
     */
    private function writeMapFile(string $file, array $data): void
    {
        $tmpFile = $file . '.tmp';
        $bytes   = file_put_contents(
            $tmpFile,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
        );

        if ($bytes === false) {
            @unlink($tmpFile);
            throw new Exception('演示数据台账写入失败: ' . $file);
        }
        if (!rename($tmpFile, $file)) {
            @unlink($tmpFile);
            throw new Exception('演示数据台账提交失败: ' . $file);
        }
    }

    /**
     * 清除缓存
     *
     * @param string $name
     * @return void
     */
    private function clearCache(string $name): void
    {
        Cache::delete('addons_list');
    }
}
