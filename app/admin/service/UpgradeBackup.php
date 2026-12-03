<?php

namespace app\admin\service;

use think\facade\Db;
use ZipArchive;

/**
 * 在线升级的文件留底与还原。
 *
 * 只做两件事：
 *   1. 解压前，把升级包里「项目里已经存在、即将被覆盖」的文件复制到 runtime/backup/upgrade_*，
 *      同时记下升级包新增了哪些文件（还原时删掉它们）；
 *   2. 升级 SQL 涉及的每张表留一份 SHOW CREATE TABLE 结构底稿（几 KB，不含数据）。
 *
 * 数据库不做整库备份：升级 SQL 只会动配置、菜单、权限类小表与新建表，
 * 整库 dump 在虚拟主机上必然会超时、占满磁盘，失败率比升级本身还高。
 */
class UpgradeBackup
{
    /** 保留最近几份备份 */
    public const KEEP = 5;

    /** 备份目录名前缀 */
    public const PREFIX = 'upgrade_';

    /**
     * 解压前留底。备份不成功直接抛异常，调用方必须中止升级。
     *
     * @param ZipArchive $zip      已打开的升级包
     * @param string     $rootPath 项目根（带或不带尾分隔符都行）
     * @param array      $meta     追加到清单里的信息（admin_id / from / to 等）
     *
     * @return array{dir:string,abs:string,overwritten:int,added:int,bytes:int}
     */
    public static function create(ZipArchive $zip, string $rootPath, array $meta = []): array
    {
        $rootPath = rtrim(str_replace('\\', '/', $rootPath), '/') . '/';
        $entries = self::entryList($zip);

        $dirName = self::PREFIX . date('YmdHis') . '_' . substr(md5(uniqid('', true)), 0, 6);
        $abs = self::baseDir() . $dirName . '/';
        if (!is_dir($abs . 'files') && !@mkdir($abs . 'files', 0777, true)) {
            throw new \Exception('无法创建升级备份目录，请检查 runtime 目录权限。升级已中止，什么都没改。');
        }

        $files = [];
        $added = [];
        $bytes = 0;

        foreach ($entries as $rel) {
            $src = $rootPath . $rel;
            $existed = is_file($src);

            if (!$existed) {
                // 本次新写入的文件，还原时要删掉
                $added[] = $rel;
                $files[] = ['path' => $rel, 'existed' => false];
                continue;
            }

            $size = (int) @filesize($src);
            $target = $abs . 'files/' . $rel;
            if (!self::copyTo($src, $target)) {
                throw new \Exception('备份旧文件失败（可能是磁盘空间不足）：' . $rel . '。升级已中止，什么都没改。');
            }

            $files[] = [
                'path'     => $rel,
                'existed'  => true,
                'bytes'    => $size,
                'sha256'   => (string) @hash_file('sha256', $src),
            ];
            $bytes += $size;
        }

        $manifest = array_merge($meta, [
            'time'   => date('Y-m-d H:i:s'),
            'dir'    => $dirName,
            'files'  => $files,
            'added'  => $added,
            'bytes'  => $bytes,
            'tables' => [],
        ]);
        self::writeManifest($abs, $manifest);

        self::prune();

        return [
            'dir'         => 'runtime/backup/' . $dirName,
            'abs'         => $abs,
            'overwritten' => count($files) - count($added),
            'added'       => count($added),
            'bytes'       => $bytes,
        ];
    }

    /**
     * 从升级 SQL 里抓出会被改动的表名（前缀与 Hs::sql 一样换成真实前缀）
     *
     * @return string[]
     */
    public static function tablesFromSql(string $sqlFile): array
    {
        $sql = (string) @file_get_contents($sqlFile);
        if ($sql === '') {
            return [];
        }

        $tables = [];

        $patterns = [
            '/(?:create|alter)\s+table(?:\s+if\s+(?:not\s+)?exists)?\s+`([^`]+)`/i',
            '/(?:insert\s+into|replace\s+into|update|delete\s+from|truncate(?:\s+table)?|drop\s+table(?:\s+if\s+exists)?)\s+`([^`]+)`/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $sql, $matches)) {
                $tables = array_merge($tables, $matches[1]);
            }
        }

        $prefix = '';
        if (function_exists('getDataBaseConfig')) {
            $prefix = (string) getDataBaseConfig('prefix');
        }

        $out = [];
        foreach (array_unique($tables) as $table) {
            $table = trim($table);
            if ($prefix !== '' && strpos($table, 'ymwl_') === 0) {
                $table = $prefix . substr($table, strlen('ymwl_'));
            }
            if (preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                $out[] = $table;
            }
        }

        return $out;
    }

    /**
     * 给升级 SQL 涉及的每张表留一份结构底稿（不含数据）
     *
     * @param string   $dirAbs 备份目录绝对路径
     * @param string[] $tables
     *
     * @return array
     */
    public static function dumpSchema(string $dirAbs, array $tables): array
    {
        $dirAbs = rtrim(str_replace('\\', '/', $dirAbs), '/') . '/';
        $schemaDir = $dirAbs . 'schema';
        if (!is_dir($schemaDir) && !@mkdir($schemaDir, 0777, true)) {
            throw new \Exception('无法创建表结构底稿目录');
        }

        $rows = [];
        foreach (array_unique($tables) as $table) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }

            $file = $schemaDir . '/' . $table . '.sql';
            try {
                $count = 0;
                $res = Db::connect('mysql')->query('SELECT COUNT(*) AS c FROM `' . $table . '`');
                if ($res) {
                    $row = reset($res);
                    $count = (int) ($row['c'] ?? 0);
                }

                $create = '';
                $res = Db::connect('mysql')->query('SHOW CREATE TABLE `' . $table . '`');
                if ($res) {
                    $row = reset($res);
                    $create = (string) ($row['Create Table'] ?? $row['Create View'] ?? '');
                    if ($create === '' && is_array($row)) {
                        $create = (string) array_values($row)[1];
                    }
                }

                $content = "-- 升级前结构底稿：{$table}\n"
                    . '-- 备份时间：' . date('Y-m-d H:i:s') . "\n"
                    . "-- 升级前数据行数：{$count}（只留结构，数据未备份）\n\n"
                    . $create . ";\n";
                @file_put_contents($file, $content);

                $rows[] = ['table' => $table, 'rows' => $count];
            } catch (\Throwable $e) {
                @file_put_contents($file, "-- {$table} 结构读取失败：" . $e->getMessage() . "\n");
                $rows[] = ['table' => $table, 'error' => $e->getMessage()];
            }
        }

        if ($rows) {
            $manifest = self::readManifest($dirAbs);
            $manifest['tables'] = $rows;
            self::writeManifest($dirAbs, $manifest);
        }

        return $rows;
    }

    /**
     * 还原一份备份。不传 $dirName 就还原最近一份。
     *
     * @return array{dir:string,restored:int,removed:int,skipped:array,stamp:string}
     */
    public static function restore(string $dirName, string $rootPath, int $adminId = 0): array
    {
        $rootPath = rtrim(str_replace('\\', '/', $rootPath), '/') . '/';

        if ($dirName === '') {
            $dirName = self::latestDirName();
            if ($dirName === '') {
                throw new \Exception('还没有可还原的升级备份（只记录本功能上线后的升级）');
            }
        }

        if (!preg_match('/^' . self::PREFIX . '\d{14}_[0-9a-f]{6}$/', $dirName)) {
            throw new \Exception('备份编号不正确');
        }

        $dirAbs = self::baseDir() . $dirName;
        if (!is_dir($dirAbs)) {
            throw new \Exception('找不到这份备份：' . $dirName);
        }
        $dirAbs = str_replace('\\', '/', $dirAbs) . '/';

        $manifest = self::readManifest($dirAbs);
        if (!isset($manifest['files']) || !is_array($manifest['files'])) {
            throw new \Exception('备份清单损坏，无法还原');
        }

        // 还原前的当前内容另存一份，还原本身也不能把东西弄丢
        $stampName = 'restore_' . date('YmdHis');
        $stampAbs = $dirAbs . $stampName . '/';

        $restored = 0;
        $removed = 0;
        $skipped = [];

        foreach ($manifest['files'] as $item) {
            $rel = isset($item['path']) ? (string) $item['path'] : '';
            if (!self::isSafe($rel)) {
                $skipped[] = $rel . '（路径异常）';
                continue;
            }
            if (empty($item['existed'])) {
                continue;
            }

            $backupFile = $dirAbs . 'files/' . $rel;
            if (!is_file($backupFile)) {
                $skipped[] = $rel . '（备份文件缺失）';
                continue;
            }

            $target = $rootPath . $rel;
            if (is_file($target) && !self::copyTo($target, $stampAbs . $rel)) {
                $skipped[] = $rel . '（当前文件另存失败，未覆盖）';
                continue;
            }
            if (!self::copyTo($backupFile, $target)) {
                $skipped[] = $rel . '（写回失败，检查目录权限）';
                continue;
            }
            $restored++;
        }

        // 升级时新增的文件，直接删掉才算回到升级前
        $added = isset($manifest['added']) && is_array($manifest['added']) ? $manifest['added'] : [];
        foreach ($added as $rel) {
            $rel = (string) $rel;
            if (!self::isSafe($rel)) {
                $skipped[] = $rel . '（路径异常）';
                continue;
            }
            $target = $rootPath . $rel;
            if (!is_file($target)) {
                continue;
            }
            self::copyTo($target, $stampAbs . $rel);
            if (@unlink($target)) {
                $removed++;
            } else {
                $skipped[] = $rel . '（删除失败，检查文件权限）';
            }
        }

        $manifest['restores'] = isset($manifest['restores']) && is_array($manifest['restores']) ? $manifest['restores'] : [];
        $manifest['restores'][] = [
            'time'     => date('Y-m-d H:i:s'),
            'admin_id' => $adminId,
            'restored' => $restored,
            'removed'  => $removed,
            'skipped'  => $skipped,
            'stamp'    => $stampName,
        ];
        self::writeManifest($dirAbs, $manifest);

        return [
            'dir'      => 'runtime/backup/' . $dirName,
            'restored' => $restored,
            'removed'  => $removed,
            'skipped'  => $skipped,
            'stamp'    => 'runtime/backup/' . $dirName . '/' . $stampName,
        ];
    }

    /**
     * 已有备份列表（新的在前），给接口与排障看
     */
    public static function listDirs(): array
    {
        $out = [];
        foreach (self::dirNames() as $name) {
            $manifest = self::readManifest(self::baseDir() . $name . '/');
            $files = isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : [];
            $out[] = [
                'dir'   => $name,
                'time'  => (string) ($manifest['time'] ?? ''),
                'from'  => (string) ($manifest['from'] ?? ''),
                'to'    => (string) ($manifest['to'] ?? ''),
                'files' => count($files),
                'bytes' => (int) ($manifest['bytes'] ?? 0),
                'size'  => self::humanBytes((int) ($manifest['bytes'] ?? 0)),
                'tables' => count(isset($manifest['tables']) && is_array($manifest['tables']) ? $manifest['tables'] : []),
            ];
        }

        return $out;
    }

    /**
     * 有没有可还原的升级备份。
     *
     * 后台「还原上次整包升级」按钮据此显隐：没有备份、或最近这份已经还原过，都不显示。
     * 只认最近一份——restore() 不传备份编号时也只退最近一份。
     */
    public static function hasRestorable(): bool
    {
        $dirName = self::latestDirName();
        if ($dirName === '') {
            return false;
        }

        $manifest = self::readManifest(self::baseDir() . $dirName . '/');
        $files    = isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : [];
        if ($files === []) {
            return false;
        }

        // 已经还原成功过的，再点只是把同样的内容再退一遍，按钮没意义
        $restores = isset($manifest['restores']) && is_array($manifest['restores']) ? $manifest['restores'] : [];
        $last     = end($restores);
        if (is_array($last) && ((int) ($last['restored'] ?? 0) + (int) ($last['removed'] ?? 0)) > 0) {
            return false;
        }

        return true;
    }

    public static function humanBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * 备份根目录 runtime/backup/（绝对路径，不存在则建）
     *
     * 插件安装/升级要覆盖宿主文件时也落在同一个根下（addon_{name}_{时间戳}/），
     * 两处共用一个入口，避免各写各的路径。
     */
    public static function backupRoot(): string
    {
        $dir = rtrim(str_replace('\\', '/', app()->getRuntimePath()), '/') . '/backup/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        return $dir;
    }

    /**
     * 按目录名前缀保留最近 $keep 份，其余递归删除
     */
    public static function pruneByPrefix(string $prefix, int $keep): void
    {
        if ($prefix === '') {
            return;
        }

        $base  = self::backupRoot();
        $names = [];
        foreach ((array) @scandir($base) as $name) {
            if (!is_string($name) || $name === '.' || $name === '..') {
                continue;
            }
            if (strpos($name, $prefix) === 0 && is_dir($base . $name)) {
                $names[] = $name;
            }
        }

        if (count($names) <= $keep) {
            return;
        }

        rsort($names);
        foreach (array_slice($names, $keep) as $name) {
            self::deleteTree($base . $name);
        }
    }

    /**
     * 递归删除目录，失败不抛（清理失败不影响主流程）
     */
    public static function deleteTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        try {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }
        } catch (\Throwable $e) {
            // 清理失败不影响本次升级
        }

        @rmdir($dir);
    }

    protected static function baseDir(): string
    {
        return self::backupRoot();
    }

    /**
     * 升级包里的文件条目（去掉目录项，统一正斜杠）
     *
     * @return string[]
     */
    protected static function entryList(ZipArchive $zip): array
    {
        $entries = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || substr($name, -1) === '/') {
                continue;
            }

            $rel = ltrim(str_replace('\\', '/', $name), '/');
            while (strpos($rel, './') === 0) {
                $rel = substr($rel, 2);
            }

            if ($rel === '') {
                continue;
            }
            if (!self::isSafe($rel)) {
                throw new \Exception('升级包里有异常路径：' . $name);
            }

            $entries[] = $rel;
        }

        if (!$entries) {
            throw new \Exception('升级包里没有文件，已中止');
        }

        return $entries;
    }

    /**
     * 相对路径安全性：不许 .. 段、绝对路径、盘符、空字节
     */
    protected static function isSafe(string $rel): bool
    {
        if ($rel === '' || strpos($rel, "\0") !== false) {
            return false;
        }
        if ($rel[0] === '/' || preg_match('#^[A-Za-z]:#', $rel)) {
            return false;
        }

        return !preg_match('#(^|/)\.\.(/|$)#', $rel);
    }

    /**
     * 建目录再复制，返回是否成功
     */
    protected static function copyTo(string $src, string $dest): bool
    {
        $dest = str_replace('\\', '/', $dest);
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
            return false;
        }

        return @copy($src, $dest);
    }

    protected static function writeManifest(string $dirAbs, array $manifest): void
    {
        $dirAbs = rtrim(str_replace('\\', '/', $dirAbs), '/') . '/';
        $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (@file_put_contents($dirAbs . 'manifest.json', $json) === false) {
            throw new \Exception('写入备份清单失败，请检查 runtime 目录权限');
        }
    }

    protected static function readManifest(string $dirAbs): array
    {
        $file = rtrim(str_replace('\\', '/', $dirAbs), '/') . '/manifest.json';
        if (!is_file($file)) {
            return [];
        }

        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    /**
     * 备份目录名，新的在前
     *
     * @return string[]
     */
    protected static function dirNames(): array
    {
        $base = self::baseDir();
        $names = [];

        foreach ((array) @scandir($base) as $name) {
            if (!is_string($name)) {
                continue;
            }
            if (preg_match('/^' . self::PREFIX . '\d{14}_[0-9a-f]{6}$/', $name) && is_dir($base . $name)) {
                $names[] = $name;
            }
        }

        rsort($names);

        return $names;
    }

    protected static function latestDirName(): string
    {
        $names = self::dirNames();

        return $names ? $names[0] : '';
    }

    /**
     * 只留最近 KEEP 份，删旧的
     */
    protected static function prune(): void
    {
        $names = self::dirNames();
        if (count($names) <= self::KEEP) {
            return;
        }

        $base = self::baseDir();
        foreach (array_slice($names, self::KEEP) as $name) {
            self::deleteTree($base . $name);
        }
    }
}
