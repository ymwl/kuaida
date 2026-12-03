<?php

declare(strict_types=1);

namespace app\service\modeling;

/**
 * 变更记录读写服务。
 *
 * 两个来源，统一成同一套批次结构，页面用同一个 id 定位：
 *   - 批量写盘：runtime/backup/changes/{时间戳}_{随机}/manifest.json（FileWriteBatch 写，一次多个文件），id = 目录名；
 *   - 改单个文件：runtime/backup/code/{时间戳}__{路径}.json + .bak（CodeEditService 写），id = "code:{文件名}"。
 *
 * 还原口径：
 *   - 覆盖过的文件 → 用备份覆盖回去；本次新建的文件 → 删除；
 *   - 先比对「写入后的 sha256」，不一致说明这一批之后又被人手改过：**默认跳过这些文件、
 *     只还原其余的**（保住人的改动），显式 force 才连它们一起退；
 *   - 还原前把当前内容另存一份（changes 存批次内 restore_{时间}/，code 存 code/restore_{时间}/），
 *     并写进清单的 restores，保证「还原」本身也能追查。
 */
class ChangeLogStore
{
    /** 批次目录名的合法格式：YmdHis_6位十六进制 */
    private const DIR_PATTERN = '/^\d{14}_[0-9a-f]{6}$/';

    /** 改单文件备份的文件名格式：YmdHis__{路径下划线化} */
    private const CODE_PATTERN = '/^\d{14}__.+$/';

    /** code 型记录的 id 前缀 */
    private const CODE_PREFIX = 'code:';

    /** 备份保留天数 */
    private const KEEP_DAYS = 30;

    /** 批量批次最多保留份数（防一天跑几百次把磁盘塞满） */
    private const KEEP_MAX = 200;

    /** 清理检查标记文件（每天最多清一次） */
    private const GC_MARK = '.last_gc';

    private string $root;
    private string $changes;

    /** 改单文件备份目录（CodeEditService 的落点） */
    private string $code;

    public function __construct(?string $root = null)
    {
        $base          = $root ?? (function_exists('root_path') ? (string) root_path() : (string) getcwd());
        $this->root    = rtrim(str_replace('\\', '/', $base), '/');
        $this->changes = $this->root . '/runtime/backup/changes';
        $this->code    = $this->root . '/runtime/backup/code';
    }

    /**
     * 列出全部批次，按时间倒序。
     *
     * @return array<int, array>
     */
    public function batches(): array
    {
        $list = [];

        // 来源一：批量写盘的批次
        foreach (glob($this->changes . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if (!preg_match(self::DIR_PATTERN, $name)) {
                continue;
            }
            $manifest = $this->readManifest($name);
            $list[]   = $manifest === null ? $this->brokenRow($name) : $this->summarize($name, $manifest);
        }

        // 来源二：改单个文件的备份（每个 .json 一条，.bak 必须也在）
        foreach (glob($this->code . '/*.json') ?: [] as $json) {
            $name = substr(basename($json), 0, -5);
            if (!preg_match(self::CODE_PATTERN, $name) || !is_file($this->code . '/' . $name . '.bak')) {
                continue;
            }
            $meta = json_decode((string) @file_get_contents($json), true);
            if (!is_array($meta) || empty($meta['path'])) {
                continue;
            }
            $list[] = $this->summarizeCode($name, $meta);
        }

        usort($list, static function (array $a, array $b): int {
            $cmp = strcmp((string) $b['time'], (string) $a['time']);

            return $cmp !== 0 ? $cmp : strcmp((string) $b['dir'], (string) $a['dir']);
        });

        return $list;
    }

    /**
     * 取单条记录（含清单）。id 规则：changes 用目录名，code 用 "code:{文件名}"。
     */
    public function find(string $id): ?array
    {
        if (strpos($id, self::CODE_PREFIX) === 0) {
            $name = substr($id, strlen(self::CODE_PREFIX));
            $json = $this->code . '/' . $name . '.json';
            if (!preg_match(self::CODE_PATTERN, $name) || !is_file($json)) {
                return null;
            }
            $meta = json_decode((string) @file_get_contents($json), true);

            return is_array($meta) && !empty($meta['path']) ? $this->codeManifest($name, $meta) : null;
        }

        if (!preg_match(self::DIR_PATTERN, $id)) {
            return null;
        }
        $manifest = $this->readManifest($id);
        if ($manifest === null) {
            return null;
        }

        return [
            'id'      => $id,
            'type'    => 'changes',
            'base'    => 'runtime/backup/changes/' . $id . '/files',
            'dir'     => $id,
            'time'    => (string) ($manifest['time'] ?? $this->timeFromDir($id)),
            'action'  => (string) ($manifest['action'] ?? ''),
            'status'  => (string) ($manifest['status'] ?? ''),
            'plan_id' => (string) ($manifest['plan_id'] ?? ''),
            'admin_id' => (int) ($manifest['admin_id'] ?? 0),
            'reason' => (string) ($manifest['reason'] ?? ''),
            'failed_file' => (string) ($manifest['failed_file'] ?? ''),
            'files'  => (array) ($manifest['files'] ?? []),
            'restores' => (array) ($manifest['restores'] ?? []),
        ];
    }

    /**
     * 文件清单 + 每个文件的现状（未变 / 被改过 / 已删除）。
     */
    public function detail(string $id): ?array
    {
        $batch = $this->find($id);
        if ($batch === null) {
            return null;
        }

        $rows = [];
        foreach ($batch['files'] as $f) {
            $path    = (string) ($f['path'] ?? '');
            $abs     = $this->root . '/' . $path;
            $exists  = is_file($abs);
            $nowHash = $exists ? (string) hash_file('sha256', $abs) : '';
            $same    = $exists && $nowHash === (string) ($f['sha256'] ?? '');

            // 备份内容的指纹：用它能认出「已经还原回改前状态」，不然还原后详情会一片红
            $backupHash = '';
            if (!empty($f['existed']) && (string) ($f['backup'] ?? '') !== '') {
                $bak = $this->root . '/' . $batch['base'] . '/' . basename((string) $f['backup']);
                if (is_file($bak)) {
                    $backupHash = (string) hash_file('sha256', $bak);
                }
            }

            if (!empty($f['existed'])) {
                $kind = '覆盖';
                if (!$exists) {
                    $state = '已不存在';
                    $level = 'gone';
                } elseif ($same) {
                    $state = '与生成时一致';
                    $level = 'same';
                } elseif ($backupHash !== '' && $nowHash === $backupHash) {
                    $state = '已还原为改前内容';
                    $level = 'reverted';
                } elseif ((string) ($f['sha256'] ?? '') === '') {
                    $state = '旧记录，判断不了是否被改过';
                    $level = 'changed';
                } else {
                    $state = '生成后又被改过';
                    $level = 'changed';
                }
            } else {
                $kind = '新建';
                if (!$exists) {
                    $state = '已删除（还原完成）';
                    $level = 'reverted';
                } elseif ($same) {
                    $state = '与生成时一致';
                    $level = 'same';
                } else {
                    $state = '本次新建后又被改过';
                    $level = 'changed';
                }
            }

            $rows[] = [
                'path'   => $path,
                'kind'   => $kind,
                'state'  => $state,
                'level'  => $level,
                'safe'   => $same,
                'backup' => (string) ($f['backup'] ?? '') !== ''
                    ? ($batch['type'] === 'code' ? 'code/' : 'files/') . (string) $f['backup']
                    : '',
                'bytes'  => (int) ($f['bytes'] ?? 0),
            ];
        }

        $batch['rows'] = $rows;

        return $batch;
    }

    /**
     * 整批还原：被改过的文件默认跳过，只还原其余的；force 才连它们一起退。
     *
     * @return array{restored:int,removed:int,skipped:string[],conflicts:string[],snapshot:string}
     */
    public function restore(string $id, bool $force, int $adminId): array
    {
        $batch = $this->find($id);
        if ($batch === null) {
            throw new \RuntimeException('找不到这批变更的清单，可能已被清理：' . $id);
        }
        if (($batch['status'] ?? '') !== 'ok') {
            throw new \RuntimeException('这批变更当时就没有完整写入（状态：' . ($batch['status'] ?: '未知') . '），没有可还原的内容');
        }
        if ($batch['files'] === []) {
            throw new \RuntimeException('这批变更没有记录任何文件');
        }

        // 先判冲突，不动磁盘；冲突的默认跳过，保住这一批之后人的改动
        $conflicts = [];
        $targets   = [];
        foreach ($batch['files'] as $f) {
            $path    = (string) ($f['path'] ?? '');
            $abs     = $this->root . '/' . $path;
            $exists  = is_file($abs);
            $nowHash = $exists ? (string) hash_file('sha256', $abs) : '';
            $known   = (string) ($f['sha256'] ?? '') !== '';   // 老记录没有写入后指纹，判断不了

            $why = '';
            if (!empty($f['existed'])) {
                if (!$exists) {
                    $why = '这一批之后被删掉了';
                } elseif (!$known) {
                    $why = '旧记录，判断不了是否被改过';
                } elseif ($nowHash !== (string) $f['sha256']) {
                    $why = '这一批之后又被改过';
                }
            } elseif ($exists) {
                if (!$known) {
                    $why = '旧记录，判断不了是否被改过';
                } elseif ($nowHash !== (string) $f['sha256']) {
                    $why = '这次新建后又被改过';
                }
            }

            if ($why !== '') {
                $conflicts[] = $path . '（' . $why . '）';
                if (!$force) {
                    continue;
                }
            }
            $targets[] = $f;
        }

        if ($targets === []) {
            throw new \RuntimeException(
                '这批文件之后都被动过，按默认规则一个也没还原（不动它们）：'
                . "\n" . implode("\n", $conflicts)
                . "\n确认要连这些改动一起退掉，请再点一次并选择「强制还原」。"
            );
        }

        // 还原前留底：把当前内容存到 restore_{时间}/ 下，并记进清单
        $stamp    = date('YmdHis');
        $snapDir  = $this->snapshotDir($batch, $stamp);
        $snapList = [];
        foreach ($targets as $f) {
            $path = (string) ($f['path'] ?? '');
            $abs  = $this->root . '/' . $path;
            if (!is_file($abs)) {
                continue;
            }
            if (!$this->ensureDir($snapDir)) {
                throw new \RuntimeException('还原前留底目录创建失败，已中止（未改任何文件）：' . $snapDir);
            }
            $snapName = $this->snapshotName($batch, $stamp, $path);
            if (@copy($abs, $snapDir . '/' . $snapName) === false) {
                throw new \RuntimeException('还原前留底失败，已中止（未改任何文件）：' . $path);
            }
            $snapList[] = ['path' => $path, 'file' => $snapName];
        }

        // 执行还原
        $restored = 0;
        $removed  = 0;
        $failures = [];
        foreach ($targets as $f) {
            $path = (string) ($f['path'] ?? '');
            $abs  = $this->root . '/' . $path;

            if (empty($f['existed'])) {
                if (!is_file($abs)) {
                    continue;   // 本来就不在，无需处理
                }
                if (!@unlink($abs)) {
                    $failures[] = $path;
                } else {
                    $removed++;
                }
                continue;
            }

            // 备份只取文件名，防止清单里的路径被改写
            $bakFile = $this->root . '/' . $batch['base'] . '/' . basename((string) ($f['backup'] ?? ''));
            $content = @file_get_contents($bakFile);
            if ($content === false || !$this->atomicWrite($abs, $content)) {
                $failures[] = $path;
                continue;
            }
            $restored++;
        }

        $this->appendRestore($batch, [
            'time'     => date('Y-m-d H:i:s'),
            'admin_id' => $adminId,
            'forced'   => $force ? 1 : 0,
            'restored' => $restored,
            'removed'  => $removed,
            'skipped'  => $force ? [] : $conflicts,
            'failed'   => $failures,
            'snapshot' => $snapList,
        ]);

        if ($failures !== []) {
            throw new \RuntimeException('还原未全部完成，以下文件需人工处理：' . implode('、', $failures));
        }

        return [
            'restored'  => $restored,
            'removed'   => $removed,
            'skipped'   => $force ? [] : $conflicts,
            'conflicts' => $conflicts,
            'snapshot'  => basename($snapDir),
        ];
    }

    private function snapshotDir(array $batch, string $stamp): string
    {
        if ($batch['type'] === 'code') {
            return $this->code . '/restore_' . $stamp;
        }

        return $this->changes . '/' . $batch['dir'] . '/restore_' . $stamp;
    }

    private function snapshotName(array $batch, string $stamp, string $path): string
    {
        $flat = str_replace(['/', '\\'], '_', $path);

        return $batch['type'] === 'code' ? substr($batch['id'], 5) . '__' . $flat : $flat;
    }

    /**
     * 把这次还原记进清单（changes 写 manifest.json，code 写同名 .json）。
     */
    private function appendRestore(array $batch, array $record): void
    {
        if ($batch['type'] === 'code') {
            $name = substr($batch['id'], 5);
            $file = $this->code . '/' . $name . '.json';
            $meta = json_decode((string) @file_get_contents($file), true);
            if (!is_array($meta)) {
                return;
            }
            $meta['restores'] = array_merge((array) ($meta['restores'] ?? []), [$record]);
            @file_put_contents($file, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return;
        }

        $manifest = $this->readManifest($batch['dir']) ?? [];
        $manifest['restores'] = array_merge((array) ($manifest['restores'] ?? []), [$record]);
        $this->writeManifest($batch['dir'], $manifest);
    }

    /**
     * 备份目录清理：超过保留天数的直接删，再按数量上限从最旧的开始删。
     *
     * @return array{deleted:int,kept:int}
     */
    public function cleanExpired(int $days = self::KEEP_DAYS, int $max = self::KEEP_MAX): array
    {
        $dirs = [];
        foreach (glob($this->changes . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if (!preg_match(self::DIR_PATTERN, $name)) {
                continue;
            }
            $dirs[$name] = $dir;
        }
        // 目录名以时间戳开头，字符串排序即时间排序（旧 → 新）
        ksort($dirs);

        $deadline = time() - max(1, $days) * 86400;
        $total    = count($dirs);
        $excess   = max(0, $total - max(1, $max));   // 按数量上限要多删几个（从最旧的删）
        $deleted  = 0;
        $kept     = 0;
        $index    = 0;

        foreach ($dirs as $name => $dir) {
            $index++;
            $ts     = $this->timestamp($name);
            $tooOld = $ts > 0 && $ts < $deadline;
            $over   = $index <= $excess;

            if (!$tooOld && !$over) {
                $kept++;
                continue;
            }
            if ($this->rmrf($dir)) {
                $deleted++;
            } else {
                $kept++;
            }
        }

        // 改单文件的备份：只按天数清（.bak 与 .json 成对删），不按份数——改代码本来就是零碎小事
        $codeDeleted = 0;
        foreach (glob($this->code . '/*.json') ?: [] as $json) {
            $name = substr(basename($json), 0, -5);
            if (!preg_match(self::CODE_PATTERN, $name)) {
                continue;
            }
            $ts = $this->timestamp($name);
            if ($ts <= 0 || $ts >= $deadline) {
                continue;
            }
            if (@unlink($json)) {
                @unlink($this->code . '/' . $name . '.bak');
                $codeDeleted++;
            }
        }

        // 只剩 .bak 没有 .json 的（元数据没写成）：页面上看不见、也还原不了，同样按天数清
        foreach (glob($this->code . '/*.bak') ?: [] as $bak) {
            $name = substr(basename($bak), 0, -4);
            if (!preg_match(self::CODE_PATTERN, $name) || is_file($this->code . '/' . $name . '.json')) {
                continue;
            }
            $ts = $this->timestamp($name);
            if ($ts > 0 && $ts < $deadline && @unlink($bak)) {
                $codeDeleted++;
            }
        }

        // 改单文件的还原留底目录（code/restore_{时间}）：同样是临时物，超过保留期一起清
        foreach (glob($this->code . '/restore_*', GLOB_ONLYDIR) ?: [] as $snap) {
            $ts = $this->timestamp(substr(basename($snap), 8));
            if ($ts > 0 && $ts < $deadline && $this->rmrf($snap)) {
                $codeDeleted++;
            }
        }

        return ['deleted' => $deleted, 'kept' => $kept, 'code_deleted' => $codeDeleted];
    }

    /**
     * 每天最多清一次（由 FileWriteBatch 写盘前顺手调用；失败静默，不影响主流程）。
     */
    public function cleanIfDue(): void
    {
        try {
            $this->ensureDir($this->changes);
            $mark = $this->changes . '/' . self::GC_MARK;
            $last = is_file($mark) ? (string) @file_get_contents($mark) : '';
            if ($last === date('Y-m-d')) {
                return;
            }
            $this->cleanExpired();
            @file_put_contents($mark, date('Y-m-d'));
        } catch (\Throwable) {
            // 清理是附加动作，失败不能挡住写盘
        }
    }

    private function brokenRow(string $dir): array
    {
        return [
            'dir'         => $dir,
            'label'       => $dir,
            'time'        => $this->timeFromDir($dir),
            'action'      => '(清单缺失)',
            'status'      => 'broken',
            'total'       => 0,
            'overwrote'   => 0,
            'created'     => 0,
            'admin_id'    => 0,
            'plan_id'     => '',
            'restores'    => 0,
            'failed_file' => '',
        ];
    }

    private function summarize(string $dir, array $manifest): array
    {
        $files     = (array) ($manifest['files'] ?? []);
        $overwrote = 0;
        foreach ($files as $f) {
            if (!empty($f['existed'])) {
                $overwrote++;
            }
        }

        return [
            'dir'         => $dir,
            'label'       => $dir,
            'time'        => (string) ($manifest['time'] ?? $this->timeFromDir($dir)),
            'action'      => (string) ($manifest['action'] ?? ''),
            'status'      => (string) ($manifest['status'] ?? ''),
            'total'       => count($files),
            'overwrote'   => $overwrote,
            'created'     => count($files) - $overwrote,
            'admin_id'    => (int) ($manifest['admin_id'] ?? 0),
            'plan_id'     => (string) ($manifest['plan_id'] ?? ''),
            'restores'    => count((array) ($manifest['restores'] ?? [])),
            'failed_file' => (string) ($manifest['failed_file'] ?? ''),
        ];
    }

    private function summarizeCode(string $name, array $meta): array
    {
        $existed = $this->codeExisted($meta);
        $path    = (string) ($meta['path'] ?? '');

        return [
            'dir'         => self::CODE_PREFIX . $name,
            'label'       => $path !== '' ? basename($path) : $name,
            'time'        => (string) ($meta['time'] ?? $this->timeFromDir($name)),
            'action'      => 'code_edit',
            'status'      => $this->codeStatus($meta),
            'total'       => 1,
            'overwrote'   => $existed ? 1 : 0,
            'created'     => $existed ? 0 : 1,
            'admin_id'    => (int) ($meta['admin_id'] ?? 0),
            'plan_id'     => (string) ($meta['plan_id'] ?? ''),
            'restores'    => count((array) ($meta['restores'] ?? [])),
            'failed_file' => '',
            'file'        => $path,
        ];
    }

    /**
     * 把一份 code 备份元数据转成与批次一致的结构（单文件）。
     */
    private function codeManifest(string $name, array $meta): array
    {
        return [
            'id'      => self::CODE_PREFIX . $name,
            'type'    => 'code',
            'base'    => 'runtime/backup/code',
            'dir'     => self::CODE_PREFIX . $name,
            'time'    => (string) ($meta['time'] ?? $this->timeFromDir($name)),
            'action'  => 'code_edit',
            'status'  => $this->codeStatus($meta),
            'plan_id' => (string) ($meta['plan_id'] ?? ''),
            'admin_id' => (int) ($meta['admin_id'] ?? 0),
            'reason' => '',
            'failed_file' => '',
            'files'   => [[
                'path'    => (string) $meta['path'],
                'existed' => $this->codeExisted($meta) ? 1 : 0,
                'backup'  => $name . '.bak',
                'sha256'  => (string) ($meta['sha256_after'] ?? ''),
                'bytes'   => (int) ($meta['bytes'] ?? 0),
            ]],
            'restores' => (array) ($meta['restores'] ?? []),
        ];
    }

    /**
     * 改前文件是否存在。2.1.4 之前的旧元数据没有这字段，按「备份有内容」当存在。
     */
    private function codeExisted(array $meta): bool
    {
        if (array_key_exists('existed', $meta)) {
            return (int) $meta['existed'] === 1;
        }

        return (int) ($meta['bytes'] ?? 0) > 0;
    }

    private function codeStatus(array $meta): string
    {
        return (string) ($meta['status'] ?? '') === 'failed_rolled_back' ? 'failed' : 'ok';
    }

    private function readManifest(string $dir): ?array
    {
        $file = $this->changes . '/' . $dir . '/manifest.json';
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    private function writeManifest(string $dir, array $manifest): void
    {
        @file_put_contents(
            $this->changes . '/' . $dir . '/manifest.json',
            json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    private function timeFromDir(string $dir): string
    {
        $ts = $this->timestamp($dir);

        return $ts > 0 ? date('Y-m-d H:i:s', $ts) : $dir;
    }

    private function timestamp(string $dir): int
    {
        $raw = substr($dir, 0, 14);
        if (!preg_match('/^\d{14}$/', $raw)) {
            return 0;
        }

        return (int) strtotime(substr($raw, 0, 4) . '-' . substr($raw, 4, 2) . '-' . substr($raw, 6, 2) . ' '
            . substr($raw, 8, 2) . ':' . substr($raw, 10, 2) . ':' . substr($raw, 12, 2));
    }

    private function atomicWrite(string $abs, string $content): bool
    {
        if (!$this->ensureDir(dirname($abs))) {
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

    private function rmrf(string $dir): bool
    {
        foreach ((array) scandir($dir) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            $p = $dir . '/' . $f;
            if (is_dir($p)) {
                $this->rmrf($p);
                continue;
            }
            @unlink($p);
        }

        return @rmdir($dir);
    }
}
