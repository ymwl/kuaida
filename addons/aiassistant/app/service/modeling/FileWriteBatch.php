<?php

declare(strict_types=1);

namespace app\service\modeling;

/**
 * 批量写文件的可回退执行器。
 *
 * 用途：生成后台页面这类「一次写多个文件」的动作，写盘前把会被覆盖的文件备份到
 * runtime/backup/changes/{时间戳}_{随机}/，并写一份 manifest.json；任一文件写失败，
 * 按清单逆向回退（还原覆盖的、删除本次新建的），保证不留下半套代码。
 *
 * 只做文件层面的事：不碰数据库、权限与账本。备份目录不带自动清理，由使用者按需处理。
 */
class FileWriteBatch
{
    /** 单次最多写的文件数（防异常入参把磁盘写满） */
    private const MAX_FILES = 60;

    /** 只允许写这三处，与 CodeEditService 的白名单保持一致 */
    private const ALLOW_ROOTS = ['app/', 'addons/', 'public/static/'];

    /** 项目根（正斜杠、无尾斜杠） */
    private string $root;

    /** 本次备份目录（绝对路径，正斜杠） */
    private string $dir = '';

    /** 同一个目录的项目相对路径（对外返回用，不把服务器路径露给用户） */
    private string $relDir = '';

    /** 已完成写盘的文件：path(相对) / existed / backup(相对备份目录) / sha256 */
    private array $done = [];

    public function __construct(?string $root = null)
    {
        $base = $root;
        if ($base === null) {
            $base = function_exists('root_path') ? (string) root_path() : (string) getcwd();
        }

        $this->root = rtrim(str_replace('\\', '/', $base), '/');
    }

    /**
     * 执行批量写。
     *
     * @param array<string,string> $files  绝对路径 => 文件内容
     * @param string               $action 动作名（写进 manifest，如 generate_crud）
     * @param string               $planId 两段式计划编号（可选）
     *
     * @return array{dir:string,overwrote:int,created:int,files:string[]}
     */
    public function run(array $files, string $action, string $planId = ''): array
    {
        if ($files === []) {
            throw new \RuntimeException('没有要写入的文件');
        }
        if (count($files) > self::MAX_FILES) {
            throw new \RuntimeException('一次最多写 ' . self::MAX_FILES . ' 个文件，本次 ' . count($files) . ' 个，请拆分后再执行');
        }

        // 顺手清理过期备份（每天最多一次，失败不影响本次写入）
        if (class_exists(ChangeLogStore::class)) {
            (new ChangeLogStore($this->root))->cleanIfDue();
        }

        $this->relDir = 'runtime/backup/changes/' . date('YmdHis') . '_' . bin2hex(random_bytes(3));
        $this->dir    = $this->root . '/' . $this->relDir;
        $this->done   = [];
        $overwrote    = 0;
        $created      = 0;
        $seq          = 0;

        foreach ($files as $abs => $content) {
            $rel = $this->relative((string) $abs);
            $this->assertAllowed($rel);
            $seq++;

            $target  = $this->root . '/' . $rel;
            $existed = is_file($target);
            $backup  = '';

            // 先备份再写：备份不成功就整批中止，此时磁盘一个字节都没改
            if ($existed) {
                $old = @file_get_contents($target);
                if ($old === false) {
                    $this->abort($action, $planId, $rel, '读取原文件失败，无法备份');
                }
                $backup = sprintf('%03d_%s.bak', $seq, str_replace('/', '_', $rel));
                if (!$this->ensureDir($this->dir . '/files')) {
                    $this->abort($action, $planId, $rel, '备份目录创建失败：' . $this->dir);
                }
                if (@file_put_contents($this->dir . '/files/' . $backup, $old) === false) {
                    $this->abort($action, $planId, $rel, '写入备份失败，已中止（未改任何文件）');
                }
                $overwrote++;
            } else {
                $created++;
            }

            if (!$this->atomicWrite($target, (string) $content)) {
                $this->abort($action, $planId, $rel, '写入文件失败');
            }

            $this->done[] = [
                'path'    => $rel,
                'existed' => $existed,
                'backup'  => $backup,
                'sha256'  => hash('sha256', (string) $content),
            ];
        }

        $this->writeManifest($action, $planId, 'ok', '', '');

        return [
            'dir'       => $this->relDir,
            'overwrote' => $overwrote,
            'created'   => $created,
            'files'     => array_column($this->done, 'path'),
        ];
    }

    /**
     * 写入失败时的统一出口：先落一份失败清单，再整批回退，最后抛异常。
     */
    private function abort(string $action, string $planId, string $current, string $reason): void
    {
        $this->writeManifest($action, $planId, 'failed', $current, $reason);

        $leftover = $this->rollback();
        $message  = "写入 {$current} 时失败：{$reason}";
        if ($leftover === []) {
            $message .= $this->done === []
                ? '；磁盘未发生任何改动。'
                : '；本次已写入的 ' . count($this->done) . ' 个文件已全部回退，磁盘保持执行前状态。';
        } else {
            $message .= '；以下文件回退未完成，需人工处理（备份在 ' . $this->relDir . '）：' . implode('、', $leftover);
        }
        $message .= ' 失败清单：' . $this->relDir . '/manifest.json';

        throw new \RuntimeException($message);
    }

    /**
     * 逆向回退：已存在文件用备份还原，本次新建的文件删除。
     *
     * @return string[] 回退失败的文件（相对路径）
     */
    private function rollback(): array
    {
        $failed = [];

        foreach (array_reverse($this->done) as $item) {
            $target = $this->root . '/' . $item['path'];

            if ($item['existed']) {
                $content = @file_get_contents($this->dir . '/files/' . $item['backup']);
                if ($content === false || !$this->atomicWrite($target, $content)) {
                    $failed[] = $item['path'];
                }
                continue;
            }

            if (is_file($target) && !@unlink($target)) {
                $failed[] = $item['path'];
            }
        }

        return $failed;
    }

    private function writeManifest(string $action, string $planId, string $status, string $failedFile, string $reason): void
    {
        if (!$this->ensureDir($this->dir)) {
            return;
        }

        $manifest = [
            'action'      => $action,
            'plan_id'     => $planId,
            'status'      => $status,
            'failed_file' => $failedFile,
            'reason'      => $reason,
            'time'        => date('Y-m-d H:i:s'),
            'dir'         => $this->relDir,
            'admin_id'    => (int) (function_exists('session') ? (session('admin.admin_id') ?? 0) : 0),
            'files'       => $this->done,
        ];

        @file_put_contents(
            $this->dir . '/manifest.json',
            json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * 绝对路径转项目相对路径（正斜杠）。
     */
    private function relative(string $abs): string
    {
        $abs = str_replace('\\', '/', $abs);
        if (str_starts_with($abs, $this->root . '/')) {
            return substr($abs, strlen($this->root) + 1);
        }

        return $abs;
    }

    /**
     * 只允许写 app/、addons/、public/static/，拒绝穿越与外部路径。
     */
    private function assertAllowed(string $rel): void
    {
        if ($rel === '' || strpos($rel, "\0") !== false || strpos($rel, '..') !== false) {
            throw new \RuntimeException('路径非法：' . $rel);
        }
        if (preg_match('#^[A-Za-z]:#', $rel) || str_starts_with($rel, '/')) {
            throw new \RuntimeException('只接受项目内的路径：' . $rel);
        }
        foreach (self::ALLOW_ROOTS as $root) {
            if (str_starts_with($rel, $root)) {
                return;
            }
        }

        throw new \RuntimeException('路径不在允许范围内（仅 app/、addons/、public/static/）：' . $rel);
    }

    /**
     * 原子写：同目录临时文件 + rename，避免半写入。
     */
    private function atomicWrite(string $abs, string $content): bool
    {
        $dir = dirname($abs);
        if (!$this->ensureDir($dir)) {
            return false;
        }

        $tmp = $abs . '.ai_tmp_' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $content) === false) {
            return false;
        }
        if (!@rename($tmp, $abs)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    private function ensureDir(string $dir): bool
    {
        if (is_dir($dir)) {
            return true;
        }

        return @mkdir($dir, 0775, true) || is_dir($dir);
    }
}
