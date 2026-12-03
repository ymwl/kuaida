<?php

namespace app\admin\service;

use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use Exception;
use think\facade\Log;

/**
 * Addon file move / cleanup service.
 *
 * Provides safe file operations for plugin installation/uninstallation:
 * - move() moves files from the addon directory to the project root.
 * - moveBack() moves files from the project root back to the addon directory.
 */
class AddonFileManager
{

    /** 同一插件保留最近几份留底 */
    private const BACKUP_KEEP = 5;

    /**
     * Recursively move all files from $source to $target.
     *
     * Files are renamed (moved) from the source directory to the target directory.
     * If any target file already exists and $overwrite is false, the entire operation is
     * aborted and already-moved files are moved back. When $overwrite is true, existing
     * target files are first copied to runtime/backup/addon_{name}_{时间戳}/ and then
     * deleted (rename() cannot overwrite on Windows), so the old content is not lost.
     *
     * Empty directories remaining in the source after move are cleaned up.
     *
     * @param string $source Source directory (addon directory, e.g. addons/xxx/app).
     * @param string $target Target directory (project directory, e.g. app).
     * @param bool $overwrite Whether to overwrite existing target files instead of failing.
     * @param string $backupDir 留底目录名（相对 runtime/backup/）；空则由本方法按来源插件名生成
     * @return array Contains:
     *               - files: list of moved files with source/target absolute paths
     *               - map: associative array of relative_path => relative_path for file_map.json
     *               - backups: 被覆盖旧文件的留底映射（目标绝对路径 => 留底文件绝对路径）
     *               - backup_dir: 留底目录名（本次没有覆盖任何旧文件时为空串）
     * @throws Exception
     */
    public function move(string $source, string $target, bool $overwrite = false, string $backupDir = ''): array
    {
        $source = rtrim((string) realpath($source), '/\\');
        $target = rtrim($target, '/\\');

        if (!is_dir($source)) {
            return ['files' => [], 'map' => [], 'backups' => [], 'backup_dir' => ''];
        }

        $this->ensureDir($target);

        // First pass: check for conflicts (target files that already exist)
        $files = $this->scanFiles($source);
        $conflicts = [];
        foreach ($files as $relativePath) {
            $targetFile = $target . DIRECTORY_SEPARATOR . $relativePath;
            if (is_file($targetFile)) {
                $conflicts[] = $targetFile;
            }
        }
        if (!empty($conflicts) && !$overwrite) {
            throw new Exception('File conflict detected: ' . implode(', ', $conflicts));
        }

        // 覆盖前留底：旧文件一旦删掉就没有了，先复制一份到 runtime/backup
        $ownDir    = $backupDir === '';
        $backupDir = $ownDir ? $this->backupDirName($source) : $backupDir;
        $backupAbs = UpgradeBackup::backupRoot() . $backupDir . '/';

        // Second pass: move files
        $moved = [];
        $map = [];
        $backups = [];
        try {
            foreach ($files as $relativePath) {
                $sourceFile = $source . DIRECTORY_SEPARATOR . $relativePath;
                $targetFile = $target . DIRECTORY_SEPARATOR . $relativePath;

                $this->ensureDir(dirname($targetFile));

                // 覆盖模式：目标已存在时先留底再删除（Windows 下 rename() 无法覆盖已存在文件）
                if ($overwrite && is_file($targetFile)) {
                    $backupFile = $this->backupFile($targetFile, $backupAbs);
                    if ($backupFile === '') {
                        throw new Exception('备份即将被覆盖的旧文件失败（可能是磁盘空间不足）：' . $targetFile);
                    }
                    $backups[$targetFile] = $backupFile;
                    if (!unlink($targetFile)) {
                        throw new Exception("Failed to overwrite: {$targetFile}");
                    }
                }

                if (!rename($sourceFile, $targetFile)) {
                    throw new Exception("Failed to move: {$sourceFile}");
                }

                $moved[] = [
                    'source' => $sourceFile,
                    'target' => $targetFile,
                ];
                // file_map.json: key = relative to addon app/public, value = relative to project root
                $map[$relativePath] = $relativePath;
            }
        } catch (Exception $e) {
            // Rollback: 先把已移入的新文件搬回源目录，再把被覆盖的旧文件从留底写回原位
            foreach ($moved as $file) {
                if (is_file($file['target'])) {
                    $this->ensureDir(dirname($file['source']));
                    rename($file['target'], $file['source']);
                }
            }
            $this->restoreBackups($backups);
            throw $e;
        }

        // Clean up empty directories in source
        $this->cleanupEmptyDirs($source);

        if (!empty($backups) && $ownDir) {
            $this->writeBackupManifest($backupAbs, [[$source, $target]], $backups);
            UpgradeBackup::pruneByPrefix($this->backupPrefix($source), self::BACKUP_KEEP);
        }

        return [
            'files'      => $moved,
            'map'        => $map,
            'backups'    => $backups,
            'backup_dir' => empty($backups) ? '' : $backupDir,
        ];
    }

    /**
     * 原子地移动多个目录对（安装场景）。
     *
     * 将多个 source→target 目录对作为一个整体事务处理：任一段移动失败，
     * 回滚此前所有已成功移动的文件（move() 内部已回滚当前失败段自身），
     * 保证「要么全部移到项目目录，要么全部留在插件目录」，不会出现半迁移状态。
     *
     * @param array $plans 移动计划列表，每项包含：
     *               - source: 源目录绝对路径
     *               - target: 目标目录绝对路径
     *               - overwrite: 是否覆盖已存在目标文件（默认 false）
     *               - srcPrefix: file_map.json 中源路径前辍（可选）
     *               - dstPrefix: file_map.json 中目标路径前辍（可选）
     * @return array 包含:
     *               - files: 全部已移动文件（每条含 source/target 绝对路径）
     *               - map: file_map.json 所需映射（srcPrefix+相对路径 => dstPrefix+相对路径）
     *               - backups: 被覆盖旧文件的留底映射（目标绝对路径 => 留底文件绝对路径）
     *               - backup_dir: 本批留底目录名（没有任何覆盖时为空串）
     * @throws Exception 任一段失败时抛出（抛出前已完成整体回滚）
     */
    public function moveBatch(array $plans): array
    {
        $allMoved  = [];
        $map       = [];
        $backups   = [];
        $pairs     = [];
        $backupDir = '';

        try {
            foreach ($plans as $plan) {
                $source    = $plan['source'];
                $target    = $plan['target'];
                $overwrite = $plan['overwrite'] ?? false;
                $srcPrefix = $plan['srcPrefix'] ?? '';
                $dstPrefix = $plan['dstPrefix'] ?? '';

                // 同一批（app / public）共用一个留底目录，便于按次取回
                if ($backupDir === '') {
                    $backupDir = $this->backupDirName((string) $source);
                }

                $result = $this->move($source, $target, $overwrite, $backupDir);

                $allMoved = array_merge($allMoved, $result['files']);
                $backups  = array_merge($backups, $result['backups']);
                $pairs[]  = [$source, $target];

                foreach ($result['map'] as $rel => $_) {
                    $map[$srcPrefix . $rel] = $dstPrefix . $rel;
                }
            }
        } catch (\Throwable $e) {
            // 逆序回滚此前所有已成功移动的文件，恢复到初始状态
            foreach (array_reverse($allMoved) as $file) {
                if (is_file($file['target'])) {
                    $this->ensureDir(dirname($file['source']));
                    rename($file['target'], $file['source']);
                }
            }
            // 已成功的段里被覆盖的旧文件也要写回
            if (!empty($backups)) {
                $this->restoreBackups($backups);
            }
            throw $e;
        }

        if (!empty($backups)) {
            $this->writeBackupManifest(UpgradeBackup::backupRoot() . $backupDir . '/', $pairs, $backups);
            UpgradeBackup::pruneByPrefix($this->backupPrefix((string) $plans[0]['source']), self::BACKUP_KEEP);
        }

        return [
            'files'      => $allMoved,
            'map'        => $map,
            'backups'    => $backups,
            'backup_dir' => empty($backups) ? '' : $backupDir,
        ];
    }

    /**
     * 把留底的旧文件写回原位（回滚专用）
     *
     * 目标已被别的文件占住时不覆盖，计入 skipped 交人工判断——
     * 宁可少还原一份，也不能把刚写入的新内容悄悄冲掉。
     *
     * @param array $backups 目标绝对路径 => 留底文件绝对路径
     * @return array{restored:array,skipped:array}
     */
    public function restoreBackups(array $backups): array
    {
        $restored = [];
        $skipped  = [];

        foreach ($backups as $targetFile => $backupFile) {
            if (!is_file($backupFile)) {
                $skipped[] = $targetFile . '（留底文件缺失）';
                continue;
            }
            if (is_file($targetFile)) {
                $skipped[] = $targetFile . '（目标已有内容，未覆盖）';
                continue;
            }

            $this->ensureDir(dirname($targetFile));
            if (@copy($backupFile, $targetFile)) {
                $restored[] = $targetFile;
            } else {
                $skipped[] = $targetFile . '（写回失败）';
            }
        }

        return ['restored' => $restored, 'skipped' => $skipped];
    }

    /**
     * 生成留底目录名：addon_{插件名}_{YmdHis}
     */
    private function backupDirName(string $source): string
    {
        return $this->backupPrefix($source) . date('YmdHis');
    }

    /**
     * 留底目录名前缀：按插件名分组，便于按插件清理
     */
    private function backupPrefix(string $source): string
    {
        $name = 'unknown';
        $rel  = str_replace('\\', '/', $this->relativePath($source, root_path()));

        if (preg_match('#^addons/([^/]+)(/|$)#', $rel, $m)) {
            $cleaned = preg_replace('/[^A-Za-z0-9_\-]/', '', $m[1]);
            if ((string) $cleaned !== '') {
                $name = $cleaned;
            }
        }

        return 'addon_' . $name . '_';
    }

    /**
     * 复制单个旧文件到留底目录，返回留底文件绝对路径；失败返回空串
     */
    private function backupFile(string $targetFile, string $backupAbs): string
    {
        if ($backupAbs === '') {
            return '';
        }

        $rel = str_replace('\\', '/', $this->relativePath($targetFile, root_path()));
        $rel = trim($rel, '/');
        if ($rel === '' || strpos($rel, '..') !== false || preg_match('#^[A-Za-z]:#', $rel) || $rel[0] === '/') {
            return '';
        }

        $dest = $backupAbs . 'files/' . $rel;
        $this->ensureDir(dirname($dest));

        return @copy($targetFile, $dest) ? $dest : '';
    }

    /**
     * 写留底清单；写失败只记日志，不影响已复制的文件本身
     */
    private function writeBackupManifest(string $backupAbs, array $pairs, array $backups): void
    {
        $entries = [];
        foreach ($backups as $targetFile => $backupFile) {
            $path      = str_replace('\\', '/', $this->relativePath($targetFile, root_path()));
            $entries[] = [
                'path'   => $path,
                'sha256' => (string) @hash_file('sha256', $backupFile),
                'bytes'  => (int) @filesize($backupFile),
            ];
        }

        $plans = [];
        foreach ($pairs as $pair) {
            $plans[] = [
                'source' => str_replace('\\', '/', (string) $pair[0]),
                'target' => str_replace('\\', '/', (string) $pair[1]),
            ];
        }

        $manifest = [
            'time'   => date('Y-m-d H:i:s'),
            'action' => 'addon_file_move',
            'plans'  => $plans,
            'files'  => $entries,
        ];

        $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (@file_put_contents($backupAbs . 'manifest.json', $json) === false) {
            Log::warning('插件文件留底清单写入失败: ' . $backupAbs . 'manifest.json');
        }
    }

    /**
     * Move files from target back to source based on a file map (uninstall scenario).
     *
     * @param array $fileMap Associative array of relativePath => relativePath from file_map.json.
     * @param string $targetBase Absolute base path for target files (e.g. root_path()).
     * @param string $sourceBase Absolute base path for source files (e.g. addons/xxx/).
     * @return array List of moved-back files.
     * @throws Exception
     */
    public function moveBack(array $fileMap, string $targetBase, string $sourceBase): array
    {
        $targetBase = rtrim($targetBase, '/\\');
        $sourceBase = rtrim($sourceBase, '/\\');
        $moved = [];

        try {
            foreach ($fileMap as $relSource => $relTarget) {
                // 规范化相对路径中的混合分隔符（file_map.json 可能存在 / 和 \ 混用）
                $relSource = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relSource);
                $relTarget = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relTarget);

                $targetFile = $targetBase . DIRECTORY_SEPARATOR . $relTarget;
                $sourceFile = $sourceBase . DIRECTORY_SEPARATOR . $relSource;

                if (!is_file($targetFile)) {
                    continue;
                }

                $this->ensureDir(dirname($sourceFile));

                if (!rename($targetFile, $sourceFile)) {
                    throw new Exception("Failed to move back: {$targetFile}");
                }

                $moved[] = [
                    'source' => $sourceFile,
                    'target' => $targetFile,
                ];
            }
        } catch (\Throwable $e) {
            // 回滚：将已移回插件的文件再移回项目目录，保证「要么全部移回、要么全部保持原样」
            foreach (array_reverse($moved) as $file) {
                if (is_file($file['source'])) {
                    $this->ensureDir(dirname($file['target']));
                    rename($file['source'], $file['target']);
                }
            }
            throw $e;
        }

        // 清理因文件移回而变空的项目子目录，避免卸载后残留大量空文件夹
        $this->cleanupEmptiedDirs($moved, $targetBase);

        return $moved;
    }

    /**
     * 清理因文件被移走而变空的项目子目录（自下而上，遇非空目录即停）。
     *
     * 仅处理本次移回文件所在的目录链，且只在目录确认为空时才删除；
     * 项目根目录及与本次移回无关的目录绝不受影响。
     *
     * @param array $moved 本次移回的文件列表（每条含 target 绝对路径）
     * @param string $base 项目根目录绝对路径
     * @return void
     */
    private function cleanupEmptiedDirs(array $moved, string $base): void
    {
        $base = rtrim($base, '/\\');
        $dirsToCheck = [];

        foreach ($moved as $file) {
            $dir = dirname($file['target']);
            while ($dir !== $base && strpos($dir, $base . DIRECTORY_SEPARATOR) === 0) {
                $dirsToCheck[$dir] = true;
                $dir = dirname($dir);
            }
        }

        $dirs = array_keys($dirsToCheck);
        usort($dirs, function ($a, $b) {
            return strlen($b) <=> strlen($a);
        });

        foreach ($dirs as $dir) {
            $this->removeDirIfEmpty($dir);
        }
    }

    /**
     * Recursively scan a directory and return relative file paths.
     *
     * @param string $dir Directory to scan.
     * @return array Relative file paths.
     */
    private function scanFiles(string $dir): array
    {
        $files = [];
        $base = rtrim(realpath($dir), '/\\');

        if (!is_dir($base)) {
            return $files;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $files[] = $this->relativePath($item->getPathname(), $base);
            }
        }

        sort($files);
        return $files;
    }

    /**
     * Ensure a directory exists, creating it recursively if necessary.
     *
     * @param string $path Directory path.
     * @return void
     */
    private function ensureDir(string $path): void
    {
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }

    /**
     * Compute the relative path of $path against $base.
     *
     * @param string $path Full path.
     * @param string $base Base directory.
     * @return string Relative path.
     */
    private function relativePath(string $path, string $base): string
    {
        $path = rtrim($path, '/\\');
        $base = rtrim($base, '/\\');

        if (strpos($path, $base . DIRECTORY_SEPARATOR) === 0) {
            return substr($path, strlen($base) + 1);
        }

        return $path;
    }

    /**
     * Remove a directory only if it is empty.
     *
     * @param string $dir Directory path.
     * @return void
     */
    private function removeDirIfEmpty(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        $items = array_diff($items, ['.', '..']);

        if (empty($items)) {
            rmdir($dir);
        }
    }

    /**
     * Remove all empty directories under a given directory recursively (bottom-up).
     *
     * The base directory itself is never removed.
     *
     * @param string $dir Base directory path.
     * @return void
     */
    private function cleanupEmptyDirs(string $dir): void
    {
        $base = rtrim($dir, '/\\');
        if (!is_dir($base)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                $path = $item->getPathname();
                $items = scandir($path);
                $items = array_diff($items, ['.', '..']);
                if (empty($items)) {
                    rmdir($path);
                }
            }
        }
    }

}
