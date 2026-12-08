<?php

declare(strict_types=1);

namespace app\service\ai;

use app\service\modeling\PlanStore;

/**
 * 代码修改服务（两段式：plan 出 diff 预览 → 人工确认 → apply 落盘）
 *
 * 安全边界：
 *   - 一次只改一个文件；路径黑白名单 + 扩展名白名单 + 拒绝路径穿越（resolve_safe_path）
 *   - plan 阶段记录文件 sha256，apply 前重读磁盘比对（文件已被改动即拒绝，需重新 plan）
 *   - apply 前强制备份到 runtime/backup/code/（含 .json 元数据），写入用「临时文件 + rename」原子落盘
 *   - .php / .js 写后跑语法校验（php -l / node --check），失败自动从备份还原
 *   - 改到视图模板时，精准失效 runtime/{各应用}/temp 下引用该源文件的编译产物
 *   - 只读的 readFile() 供 read_file 工具使用，与写共用同一套路径边界，另加一条只读通道：
 *     docs/ 只允许读、写仍拒绝（技术手册只在 docs/ 维护一份，助手按行自取，不抄正文进技能）
 *   - 框架红线：app/ 与 route/ 下未被任何插件账本登记的文件视为框架自带代码，默认拒绝修改，
 *     只有插件设置项 allow_framework_edit=1 时放行（放行后仍走两段式并备份）
 *
 * plan 由 PlanStore（Cache，30 分钟 TTL，一次性消费）签发，apply 只认 plan_id。
 */
class CodeEditService
{
    /** 允许修改的目录前缀（相对项目根） */
    private const ALLOW_ROOTS = ['app/', 'addons/', 'route/', 'public/static/'];

    /**
     * 只读额外放行的目录前缀：只给 readFile() 用，写操作的路径校验不认这条。
     *
     * docs/ 下的技术手册（字段声明、列表与表单渲染、建表规范、插件开发）是项目口径的唯一出处，
     * 技能文件只做指路、不抄正文；不给这条通道的话，技能里「动手前读 docs/xxx」就是一条被工具直接拒掉的空指令。
     */
    private const READONLY_EXTRA_ROOTS = ['docs/'];

    /** 无条件拒绝的目录前缀 */
    private const DENY_PREFIX = [
        'vendor/', 'runtime/', 'config/', '.ai/', '.git/', '.idea/',
        '.codegraph/', '.codeartsdoer/', '.qoder/', '.tmp_verify/',
    ];

    /** 无条件拒绝的文件（入口与部署文件） */
    private const DENY_FILES = [
        'index.php', 'admin.php', 'api.php', 'install.php', 'think',
        'composer.json', 'composer.lock', 'nginx.conf', '.htaccess', '.env',
        'public/index.php', 'public/admin.php', 'public/api.php', 'public/install.php',
        'public/.htaccess', 'public/nginx.htaccess',
    ];

    /** 允许修改的扩展名 */
    private const ALLOW_EXT = ['php', 'html', 'htm', 'js', 'css', 'json', 'sql', 'md'];

    /**
     * 框架自带文件的判定范围：这些目录下未被任何插件账本（addons/{name}/file_map.json）
     * 登记的文件，一律视为框架自带代码。
     */
    private const FRAMEWORK_SCOPE = ['app/', 'route/'];

    /** 读写大小上限（字节） */
    private const MAX_READ  = 524288;   // 512KB
    private const MAX_WRITE = 262144;   // 256KB

    /** read_file 单次返回行数（默认 / 上限） */
    private const READ_MAX_LINES      = 400;
    private const READ_MAX_LINES_HARD = 800;

    /** diff 预览最多输出行数 */
    private const DIFF_MAX_LINES = 400;

    /** 一次可提交的文件数上限与整批新内容总量上限（批量改同一处业务时用） */
    private const MAX_BATCH_FILES = 8;
    private const MAX_BATCH_BYTES = 393216;   // 384KB

    /**
     * 只读：按行读取白名单内的文件（供 read_file 工具使用）
     *
     * 与 planCodeEdit 共用同一套路径边界与大小上限，读和写不会出现两套规则；
     * 唯一的差别是只读侧额外放行 docs/（项目技术手册），写侧不认这条。
     * 返回带行号的正文，便于模型直接引用 file:line；超出单次上限时给出 next_start_line 续读。
     *
     * @param array $args path / start_line / max_lines
     * @return array
     */
    public function readFile(array $args): array
    {
        $path = $this->assertAllowedPath((string) ($args['path'] ?? ''), true);
        $abs  = $this->absolute($path);
        if (!is_file($abs)) {
            throw new \RuntimeException("文件不存在：{$path}");
        }
        $size = (int) @filesize($abs);
        if ($size <= 0) {
            throw new \RuntimeException("文件为空或不可读：{$path}");
        }
        if ($size > self::MAX_READ) {
            throw new \RuntimeException('文件超过 ' . (int) (self::MAX_READ / 1024) . 'KB，超出读取范围；请改用 ui_locate 按特征串取片段');
        }

        $lines = @file($abs, FILE_IGNORE_NEW_LINES);
        if ($lines === false || $lines === []) {
            throw new \RuntimeException("读取失败：{$path}");
        }
        $total = count($lines);

        $start = max(1, (int) ($args['start_line'] ?? 1));
        if ($start > $total) {
            throw new \RuntimeException("start_line 超出文件行数（共 {$total} 行）");
        }
        $max = (int) ($args['max_lines'] ?? self::READ_MAX_LINES);
        $max = $max <= 0 ? self::READ_MAX_LINES : min($max, self::READ_MAX_LINES_HARD);
        $end = min($total, $start + $max - 1);

        $body = [];
        for ($i = $start; $i <= $end; $i++) {
            $body[] = sprintf('%5d→%s', $i, rtrim((string) ($lines[$i - 1] ?? ''), "\r"));
        }
        $truncated = $end < $total;

        return [
            'file'            => $path,
            'total_lines'     => $total,
            'start_line'      => $start,
            'end_line'        => $end,
            'truncated'       => $truncated,
            'next_start_line' => $truncated ? $end + 1 : null,
            'content'         => implode("\n", $body),
            'note'            => $truncated
                ? "本次返回第 {$start}~{$end} 行（共 {$total} 行），继续读请传 start_line=" . ($end + 1)
                : "已返回全部 {$total} 行",
        ];
    }

    /**
     * 第一阶段：生成变更预览（不落盘）。
     *
     * 单文件传 path/mode/old/new；同一处业务改动涉及多个文件时传 files（每项同结构），
     * 整批一起预览、一起确认、一起落盘——补业务缺口通常要同时动模型、控制器、视图、JS，
     * 一次一文件的节奏既慢又容易在中间被打断。
     */
    public function planCodeEdit(array $args): array
    {
        $this->assertWriteEnabled();

        $specs    = $this->normalizeSpecs($args);
        $prepared = [];
        $bytes    = 0;
        foreach ($specs as $spec) {
            $one      = $this->prepareOne($spec);
            $bytes   += strlen($one['new']);
            $prepared[] = $one;
        }
        if (count($prepared) > 1 && $bytes > self::MAX_BATCH_BYTES) {
            throw new \RuntimeException('整批新内容超过 ' . (int) (self::MAX_BATCH_BYTES / 1024) . 'KB 上限，请按改动分组分批提交');
        }

        // 计划里只存改动本身：文件原文与新内容都不进缓存（apply 时重新读盘并做 hash 校验）
        $planFiles = [];
        foreach ($prepared as $one) {
            $planFiles[] = [
                'path'   => $one['path'],
                'mode'   => $one['mode'],
                'old'    => $one['old'],
                'new'    => $one['new'],
                'hash'   => $one['hash'],
                'exists' => $one['exists'],
            ];
        }

        $planId = PlanStore::put([
            'action'   => 'code_edit',
            'files'    => $planFiles,
            'admin_id' => (int) (session('admin.admin_id') ?? 0),
        ]);

        $batch      = count($prepared) > 1;
        $details    = [];
        $diffLines  = [];
        $filesBrief = [];
        $added      = 0;
        $removed    = 0;
        $truncated  = false;

        foreach ($prepared as $one) {
            $diff = $this->diff($one['before'], $one['after'], $one['path']);
            if ($batch) {
                $diffLines[] = '### ' . $one['path'] . '（' . $one['mode'] . '）';
            }
            foreach ($diff['lines'] as $line) {
                $diffLines[] = $line;
            }
            $added     += $diff['stats']['added'];
            $removed   += $diff['stats']['removed'];
            $truncated  = $truncated || $diff['truncated'];
            $filesBrief[] = $one['path'] . '（+' . $diff['stats']['added'] . ' / -' . $diff['stats']['removed'] . '）';
            $details[] = [
                'file'      => $one['path'],
                'mode'      => $one['mode'],
                'exists'    => $one['exists'],
                'hash'      => $one['hash'] === '' ? '(新文件)' : 'sha256:' . substr($one['hash'], 0, 16) . '…',
                'mtime'     => $one['exists'] ? date('Y-m-d H:i:s', (int) filemtime($this->absolute($one['path']))) : '(新文件)',
                'stats'     => $diff['stats'],
                'truncated' => $diff['truncated'],
            ];
        }

        if (count($diffLines) > self::DIFF_MAX_LINES) {
            $diffLines   = array_slice($diffLines, 0, self::DIFF_MAX_LINES);
            $diffLines[] = '… 预览已截断（完整变更以 apply 后的文件为准）';
            $truncated   = true;
        }

        $first = $details[0];

        return [
            'applied'      => false,
            'action'       => 'code_edit',
            'plan_id'      => $planId,
            'file'         => $batch ? '共 ' . count($details) . ' 个文件' : $first['file'],
            'mode'         => $batch ? 'batch' : $first['mode'],
            'exists'       => $batch ? null : $first['exists'],
            'hash'         => $batch ? '' : $first['hash'],
            'mtime'        => $batch ? '' : $first['mtime'],
            'stats'        => ['added' => $added, 'removed' => $removed],
            'truncated'    => $truncated,
            'diff'         => $diffLines,
            'files'        => $filesBrief,
            'file_details' => $details,
            'backup'       => 'apply 时逐个文件备份到 runtime/backup/code/；任一文件语法校验不过，整批回退',
            'next'         => '将 diff 展示给用户确认后，携带 plan_id 并以 apply=true 再次调用本工具',
        ];
    }

    /**
     * 归一化输入：files 数组与单文件 path 两种写法在入口统一成同一结构。
     *
     * @return array<int,array<string,mixed>>
     */
    private function normalizeSpecs(array $args): array
    {
        $files = $args['files'] ?? null;
        if (!is_array($files) || $files === []) {
            return [[
                'path' => $args['path'] ?? '',
                'mode' => $args['mode'] ?? 'replace',
                'old'  => $args['old'] ?? '',
                'new'  => $args['new'] ?? '',
            ]];
        }
        if (trim((string) ($args['path'] ?? '')) !== '') {
            throw new \RuntimeException('files 与 path 不能同时提供：改一个文件用 path，改多个用 files');
        }
        if (count($files) > self::MAX_BATCH_FILES) {
            throw new \RuntimeException('一次最多改 ' . self::MAX_BATCH_FILES . ' 个文件，请按改动分组分批提交');
        }

        $specs = [];
        $seen  = [];
        foreach (array_values($files) as $idx => $one) {
            if (!is_array($one)) {
                throw new \RuntimeException('files[' . $idx . '] 必须是对象：{path, mode, old, new}');
            }
            $path = str_replace('\\', '/', trim((string) ($one['path'] ?? '')));
            if ($path !== '' && isset($seen[$path])) {
                throw new \RuntimeException("同一批里重复出现文件：{$path}，请合并成一次修改");
            }
            $seen[$path] = true;
            $specs[] = [
                'path' => $path,
                'mode' => $one['mode'] ?? 'replace',
                'old'  => $one['old'] ?? '',
                'new'  => $one['new'] ?? '',
            ];
        }

        return $specs;
    }

    /**
     * 单文件预检（不落盘）：路径、框架红线、存在性、old 唯一性、大小上限，并算出改后内容。
     *
     * @param array<string,mixed> $spec
     * @return array{path:string,mode:string,old:string,new:string,hash:string,exists:bool,before:string,after:string}
     */
    private function prepareOne(array $spec): array
    {
        $path = $this->assertAllowedPath((string) ($spec['path'] ?? ''));
        $this->assertNotFramework($path);
        $abs    = $this->absolute($path);
        $mode   = (($spec['mode'] ?? 'replace') === 'write') ? 'write' : 'replace';
        $old    = (string) ($spec['old'] ?? '');
        $new    = (string) ($spec['new'] ?? '');
        $exists = is_file($abs);

        if ($mode === 'replace' && !$exists) {
            throw new \RuntimeException("文件不存在，无法 replace：{$path}（新建文件请用 mode=write）");
        }
        // 已存在文件一律禁止整体覆盖：force 会绕过 hash 语义，把用户手改整份回滚
        if ($mode === 'write' && $exists) {
            throw new \RuntimeException("文件已存在，禁止整体覆盖（mode=write 仅用于新建文件）：{$path}，请用 replace 精确替换");
        }
        if ($new === '') {
            throw new \RuntimeException("new 不能为空：{$path}");
        }
        if (strlen($new) > self::MAX_WRITE) {
            throw new \RuntimeException("新内容超过 256KB 上限，请拆分修改：{$path}");
        }

        $before = $exists ? (string) file_get_contents($abs) : '';
        if ($exists && strlen($before) > self::MAX_READ) {
            throw new \RuntimeException("目标文件超过 512KB，超出代码修改工具的处理范围：{$path}");
        }

        if ($mode === 'replace') {
            if ($old === '') {
                throw new \RuntimeException("replace 模式必须提供 old（要被替换的原文片段）：{$path}");
            }
            if ($old === $new) {
                throw new \RuntimeException("old 与 new 完全相同，无需修改：{$path}");
            }
            $count = substr_count($before, $old);
            if ($count === 0) {
                throw new \RuntimeException("old 片段在文件中未找到（注意空白与换行需完全一致）：{$path}");
            }
            if ($count > 1) {
                throw new \RuntimeException("old 片段在文件中出现 {$count} 次，必须恰好唯一；请补充上下文让片段唯一：{$path}");
            }
            $after = str_replace($old, $new, $before);
        } else {
            $after = $new;
        }

        return [
            'path'   => $path,
            'mode'   => $mode,
            'old'    => $old,
            'new'    => $new,
            'hash'   => $exists ? (string) hash_file('sha256', $abs) : '',
            'exists' => $exists,
            'before' => $before,
            'after'  => $after,
        ];
    }

    /**
     * 改代码能力开关：非开发模式或插件关掉「AI 改代码」时，plan 与 apply 一律拒绝。
     */
    private function assertWriteEnabled(): void
    {
        if (!is_dev_mode()) {
            throw new \RuntimeException('改代码能力仅在开发模式开放（.env 的 APP_DEV=1），当前站点已关闭');
        }
        if ((int) $this->config('allow_code_edit', 1) !== 1) {
            throw new \RuntimeException('插件配置已关闭「AI 改代码」能力（allow_code_edit=0）');
        }
    }

    /**
     * 第二阶段：执行变更（预检 → 消费计划 → 逐个备份 → 逐个原子写与校验）。
     *
     * 批量策略是「整批成功或整批回退」：任一文件语法校验失败，本次已写过的文件全部还原
     * （新建的删除、原有的写回），不留半套改动。
     */
    public function applyCodeEdit(string $planId): array
    {
        $this->assertWriteEnabled();

        /** @var array|null $plan */
        $plan = PlanStore::peek($planId);   // 先只读；校验全部通过后才消费
        if ($plan === null) {
            throw new \RuntimeException('plan_id 无效、已过期或已执行，请重新 plan');
        }
        if (($plan['action'] ?? '') !== 'code_edit') {
            throw new \RuntimeException('plan 类型不匹配，期望 code_edit');
        }

        // 发起人与确认人须一致（浏览器会话场景；CLI/MCP 无会话时跳过）
        $planAdmin    = (int) ($plan['admin_id'] ?? 0);
        $sessionAdmin = (int) (session('admin.admin_id') ?? 0);
        if ($planAdmin > 0 && $sessionAdmin > 0 && $planAdmin !== $sessionAdmin) {
            throw new \RuntimeException('该变更由其他管理员发起，不能由当前账号确认执行');
        }

        $entries = $this->planEntries($plan);

        // 预检：路径、框架红线、hash 闸门、old 唯一命中，全部通过才消费计划
        $prepared = [];
        foreach ($entries as $entry) {
            $path = $this->assertAllowedPath((string) ($entry['path'] ?? ''));   // 防御性二次校验
            $this->assertNotFramework($path);                                    // plan 期间开关可能被关掉，apply 再判一次
            $abs  = $this->absolute($path);

            // 旧版本签发的 plan 可能带 write+exists，apply 侧再兜底拒绝
            if (($entry['mode'] ?? '') === 'write' && !empty($entry['exists'])) {
                throw new \RuntimeException('该 plan 试图整体覆盖已存在文件，策略已禁止；请重新 plan 并用 replace 精确替换');
            }

            // hash 闸门：plan 之后文件被改动过则拒绝（避免覆盖他人/用户的最新编辑）
            $hash = (string) ($entry['hash'] ?? '');
            if ($hash !== '') {
                // 已存在的文件：内容 hash 必须与 plan 时一致
                if (!is_file($abs) || (string) hash_file('sha256', $abs) !== $hash) {
                    throw new \RuntimeException("文件自 plan 后已被修改（内容校验不一致），已拒绝执行，请重新 plan：{$path}");
                }
            } elseif (is_file($abs)) {
                // plan 时是新建文件，apply 时已被创建 → 拒绝覆盖
                throw new \RuntimeException("目标文件在 plan 之后已被创建，已拒绝覆盖，请重新 plan：{$path}");
            }

            $before = is_file($abs) ? (string) file_get_contents($abs) : '';
            if (($entry['mode'] ?? 'replace') === 'replace') {
                $old = (string) ($entry['old'] ?? '');
                if (substr_count($before, $old) !== 1) {
                    throw new \RuntimeException("old 片段当前不再唯一命中，已拒绝执行，请重新 plan：{$path}");
                }
                $after = str_replace($old, (string) $entry['new'], $before);
            } else {
                $after = (string) $entry['new'];
            }

            $prepared[] = [
                'path'   => $path,
                'abs'    => $abs,
                'before' => $before,
                'after'  => $after,
                'exists' => is_file($abs),
            ];
        }

        // 预检全部通过才消费计划：hash 不一致 / old 不再唯一命中这类拒绝条件不消耗计划，
        // 用户修正文件后拿同一份预览再点确认即可
        if (PlanStore::take($planId) === null) {
            throw new \RuntimeException('plan 在执行前已被其他请求消费，请重新 plan');
        }

        // 备份必须全部成功才开始写：备份失败时磁盘尚未改动，直接中止
        $backups = [];
        foreach ($prepared as $i => $one) {
            $backups[$i] = $this->backup($one['path'], $one['before'], $planId);
        }

        $written = [];
        $results = [];
        foreach ($prepared as $i => $one) {
            // 原子写
            $this->atomicWrite($one['abs'], $one['after']);
            $written[$i] = true;

            // .php / .js 语法校验；skipped 会带原因后缀，按前缀判断，别当成校验失败
            $lint = 'skipped';
            $ext  = strtolower((string) pathinfo($one['path'], PATHINFO_EXTENSION));
            if ($ext === 'php') {
                $lint = $this->phpLint($one['abs']);
            } elseif ($ext === 'js') {
                $lint = $this->jsLint($one['abs']);
            }
            if ($lint !== 'ok' && strpos($lint, 'skipped') !== 0) {
                $excerpt = $this->errorExcerpt($one['after'], $lint);
                // 整批回退：本次已写过的文件全部还原，不留半套改动
                $this->rollbackWritten($prepared, $backups, $written);
                $message = '语法校验失败，本次改动的 ' . count($written) . ' 个文件已整批还原（磁盘保持修改前内容）。'
                    . "\n出错文件：" . $one['path']
                    . "\n出错位置：" . mb_substr($lint, 0, 500)
                    . ($excerpt !== '' ? "\n出错行附近（>> 为报错行）：\n" . $excerpt : '')
                    . "\n请按上面的行号与上下文修正 old/new，重新调用 code_edit 拿新预览（仍需用户确认后再 apply）。";
                throw new CodeLintException($message, $one['path'], $lint, $excerpt);
            }

            // 视图模板：精准失效编译缓存
            $cleared   = $this->purgeTemplateCache($one['path']);
            $hashAfter = (string) hash_file('sha256', $one['abs']);

            // 把「写入后的指纹」写进备份元数据：变更记录页靠它判断这批之后有没有人又改过
            $this->updateBackupMeta($backups[$i]['meta'], [
                'sha256_after' => $hashAfter,
                'status'       => 'ok',
            ]);

            $results[] = [
                'file'         => $one['path'],
                'backup'       => $backups[$i]['bak'],
                'lint'         => $lint,
                'cleared_temp' => $cleared,
                'hash_after'   => 'sha256:' . substr($hashAfter, 0, 16) . '…',
            ];
        }

        $count = count($results);
        $first = $results[0];

        return [
            'applied'      => true,
            'action'       => 'code_edit',
            'plan_id'      => $planId,
            'file'         => $count === 1 ? $first['file'] : '共 ' . $count . ' 个文件',
            'files'        => array_column($results, 'file'),
            'results'      => $results,
            'backup'       => $count === 1 ? $first['backup'] : '',
            'lint'         => $count === 1 ? $first['lint'] : 'ok（已逐个文件校验）',
            'cleared_temp' => $count === 1 ? $first['cleared_temp'] : [],
            'hash_after'   => $count === 1 ? $first['hash_after'] : '',
        ];
    }

    /**
     * 取计划里的文件条目：新计划是 files 数组，旧计划是平铺的 path/mode/old/new/hash/exists。
     *
     * @param array<string,mixed> $plan
     * @return array<int,array<string,mixed>>
     */
    private function planEntries(array $plan): array
    {
        if (!empty($plan['files']) && is_array($plan['files'])) {
            return array_values($plan['files']);
        }

        return [[
            'path'   => $plan['path'] ?? '',
            'mode'   => $plan['mode'] ?? 'replace',
            'old'    => $plan['old'] ?? '',
            'new'    => $plan['new'] ?? '',
            'hash'   => $plan['hash'] ?? '',
            'exists' => $plan['exists'] ?? false,
        ]];
    }

    /**
     * 批量落盘失败时的整批回退：倒序还原已写过的文件（新建的删除、原有的写回原文）。
     *
     * 回退本身失败只影响「磁盘没留干净」，不改变「本次已失败」的结论，所以不再向上抛。
     */
    private function rollbackWritten(array $prepared, array $backups, array $written): void
    {
        foreach (array_reverse(array_keys($written)) as $i) {
            $one = $prepared[$i];
            try {
                if (empty($one['exists'])) {
                    @unlink($one['abs']);
                } else {
                    $this->atomicWrite($one['abs'], $one['before']);
                }
                $this->updateBackupMeta($backups[$i]['meta'], ['status' => 'failed_rolled_back']);
            } catch (\Throwable) {
                // 回退失败时保留原状态，由用户从变更记录页手工还原
            }
        }
    }

    /**
     * 路径安全校验：拒绝穿越/黑名单，落在白名单目录与扩展名内。
     *
     * @param string $path     项目相对路径
     * @param bool   $readOnly 只读场景（read_file）：额外放行 docs/，写场景不传
     * @return string 归一化后的项目相对路径（/ 分隔）
     */
    private function assertAllowedPath(string $path, bool $readOnly = false): string
    {
        $path = trim(str_replace('\\', '/', $path));
        $path = ltrim($path, '/');
        if ($path === '') {
            throw new \RuntimeException('path 必填');
        }
        if (strpos($path, "\0") !== false || strpos($path, '..') !== false) {
            throw new \RuntimeException('路径非法：不允许 .. 或空字节');
        }
        if (preg_match('#^[A-Za-z]:#', $path)) {
            throw new \RuntimeException('路径非法：只接受项目相对路径');
        }
        foreach (self::DENY_PREFIX as $prefix) {
            if (stripos($path, $prefix) === 0) {
                throw new \RuntimeException("路径被拒绝（禁止修改 {$prefix}）：{$path}");
            }
        }
        if (in_array(strtolower($path), array_map('strtolower', self::DENY_FILES), true)) {
            throw new \RuntimeException("路径被拒绝（入口/部署文件不可修改）：{$path}");
        }
        $roots   = $readOnly ? array_merge(self::ALLOW_ROOTS, self::READONLY_EXTRA_ROOTS) : self::ALLOW_ROOTS;
        $allowed = false;
        foreach ($roots as $root) {
            if (stripos($path, $root) === 0) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            throw new \RuntimeException(
                '路径不在白名单内（' . ($readOnly ? '可读' : '可改') . '：' . implode('、', $roots) . '）：' . $path
            );
        }
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOW_EXT, true)) {
            throw new \RuntimeException("扩展名 .{$ext} 不在白名单内：" . implode('/', self::ALLOW_EXT));
        }
        // 复用全站路径穿越校验（含 realpath 二次确认）
        if (function_exists('resolve_safe_path') && resolve_safe_path($path, root_path()) === null) {
            throw new \RuntimeException('路径非法（未通过安全解析）：' . $path);
        }

        return $path;
    }

    /**
     * 框架红线判定：app/ 与 route/ 下凡未被任何插件账本登记的文件，都是框架自带代码。
     *
     * 依据：本项目插件产物的物理位置就在 app/ 与 public/static/ 下，账本是「哪些文件属于插件」
     * 的唯一权威源；反过来用补集判框架，插件装卸后自动跟随，不必再维护一份会漂移的框架文件清单。
     * 只判「磁盘上已经存在」的文件：还没落盘的文件不可能是框架自带代码，否则补详情页视图、
     * 补验证器这类正常的新建动作会被一律误判成改框架，助手只能建议使用者去开 allow_framework_edit。
     */
    private function assertNotFramework(string $path): void
    {
        if (!$this->isFrameworkFile($path)) {
            return;
        }
        if ((int) $this->config('allow_framework_edit', 0) === 1) {
            return;
        }
        throw new \RuntimeException(
            "这是框架自带文件，按项目红线不能直接修改：{$path}。"
            . '请把根因、具体文件与行号、完整改法写进回复，由使用者自己应用；'
            . '确需临时放开，把插件设置项「允许AI修改框架文件」打开（默认关闭）。'
        );
    }

    private function isFrameworkFile(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        $inScope = false;
        foreach (self::FRAMEWORK_SCOPE as $root) {
            if (stripos($path, $root) === 0) {
                $inScope = true;
                break;
            }
        }
        if (!$inScope) {
            return false;
        }

        // 还没落盘的文件不算框架文件：框架自带的代码一定已经存在。
        // 否则「补一个详情页视图」「补一个验证器」这种新建动作会全部被拦住（新文件永远不在账本里），
        // 助手就只能建议使用者去开 allow_framework_edit，那是拿红线换进度。
        if (!is_file($this->absolute($path))) {
            return false;
        }

        return !isset($this->pluginOwnedFiles()[$path]);
    }

    /**
     * 全部插件账本登记过的宿主文件（键为项目相对路径，/ 分隔）。
     * 账本缺失或损坏时返回空集合——此时 app/ 下全部按框架处理。
     */
    private function pluginOwnedFiles(): array
    {
        static $owned = null;
        if ($owned !== null) {
            return $owned;
        }
        $owned = [];
        foreach (glob(rtrim(root_path(), '/\\') . '/addons/*/file_map.json') ?: [] as $file) {
            $json = json_decode((string) @file_get_contents($file), true);
            if (!is_array($json)) {
                continue;
            }
            $files = (array) ($json['files'] ?? $json);
            foreach ($files as $key => $value) {
                $rel = is_string($value) ? $value : (is_string($key) ? $key : '');
                $rel = ltrim(str_replace('\\', '/', trim($rel)), '/');
                if ($rel !== '') {
                    $owned[$rel] = true;
                }
            }
        }

        return $owned;
    }

    private function absolute(string $path): string
    {
        return rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }

    private function config(string $key, mixed $default): mixed
    {
        if (!function_exists('get_addons_config_value')) {
            return $default;
        }
        $value = get_addons_config_value('aiassistant', $key, $default);

        return ($value === null || $value === '') ? $default : $value;
    }

    /**
     * 备份原文件到 runtime/backup/code/，并写同名 .json 元数据。
     *
     * @return array{bak:string,meta:string,name:string}
     */
    private function backup(string $path, string $content, string $planId): array
    {
        $dir = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'backup'
            . DIRECTORY_SEPARATOR . 'code';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('备份目录创建失败：' . $dir);
        }

        $stamp   = date('YmdHis');
        $name    = $stamp . '__' . str_replace(['/', '\\', ':'], '_', $path);
        $bakFile = $dir . DIRECTORY_SEPARATOR . $name . '.bak';
        if (file_put_contents($bakFile, $content) === false) {
            throw new \RuntimeException('备份写入失败，已中止（未修改任何文件）');
        }

        $metaFile = $dir . DIRECTORY_SEPARATOR . $name . '.json';
        $meta     = [
            'path'     => $path,
            'plan_id'  => $planId,
            'admin_id' => (int) (session('admin.admin_id') ?? 0),
            'time'     => date('Y-m-d H:i:s'),
            'sha256'   => hash('sha256', $content),
            'bytes'    => strlen($content),
            // existed=0 表示改前文件不存在（本次新建）：还原时删文件而不是写回空内容
            'existed'  => is_file($this->absolute($path)) ? 1 : 0,
            'status'   => 'pending',
        ];
        file_put_contents(
            $metaFile,
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        return [
            'bak'  => 'runtime/backup/code/' . $name . '.bak',
            'meta' => $metaFile,
            'name' => $name,
        ];
    }

    /**
     * 补写备份元数据（成功后的指纹 / 失败标记）。元数据只给变更记录页看，写失败不影响主流程。
     */
    private function updateBackupMeta(string $metaFile, array $patch): void
    {
        try {
            $meta = json_decode((string) @file_get_contents($metaFile), true);
            if (!is_array($meta)) {
                return;
            }
            @file_put_contents(
                $metaFile,
                json_encode(array_merge($meta, $patch), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            );
        } catch (\Throwable) {
            // 忽略：元数据不是安全前提，备份本体的写入失败已在 backup() 里中止
        }
    }

    /**
     * 原子写：同目录临时文件 + rename，避免半写入。
     */
    private function atomicWrite(string $abs, string $content): void
    {
        $dir = dirname($abs);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('目录创建失败：' . $dir);
        }
        $tmp = $abs . '.ai_tmp_' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content) === false) {
            @unlink($tmp);
            throw new \RuntimeException('写入临时文件失败：' . $tmp);
        }
        if (!rename($tmp, $abs)) {
            @unlink($tmp);
            throw new \RuntimeException('提交写入失败（rename）：' . $abs);
        }
    }

    /**
     * PHP 语法校验；exec 不可用时返回 skipped（由调用方如实告知用户）。
     */
    private function phpLint(string $abs): string
    {
        if (!function_exists('exec')) {
            return 'skipped (exec 不可用)';
        }
        if (stripos((string) ini_get('disable_functions'), 'exec') !== false) {
            return 'skipped (exec 被 disable_functions 禁用)';
        }
        $bin = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
        $out = [];
        $code = 0;
        @exec(escapeshellarg($bin) . ' -l ' . escapeshellarg($abs) . ' 2>&1', $out, $code);
        if ($code === 0) {
            return 'ok';
        }

        return implode(' | ', array_slice($out, 0, 5));
    }

    /**
     * JS 语法校验（node --check）；node 或 exec 不可用时返回 skipped（由调用方如实告知用户）。
     */
    private function jsLint(string $abs): string
    {
        if (!function_exists('exec')) {
            return 'skipped (exec 不可用)';
        }
        if (stripos((string) ini_get('disable_functions'), 'exec') !== false) {
            return 'skipped (exec 被 disable_functions 禁用)';
        }
        $probe     = [];
        $probeCode = 0;
        @exec('node --version 2>&1', $probe, $probeCode);
        if ($probeCode !== 0) {
            return 'skipped (未找到 node，未做语法检查)';
        }
        $out  = [];
        $code = 0;
        @exec('node --check ' . escapeshellarg($abs) . ' 2>&1', $out, $code);
        if ($code === 0) {
            return 'ok';
        }

        return implode(' | ', array_slice($out, 0, 5));
    }

    /**
     * 从语法检查输出里取出出错行号，返回带行号的上下文片段（前后各 3 行，可用 >> 定位）。
     */
    private function errorExcerpt(string $code, string $lint): string
    {
        $head = mb_substr($lint, 0, 300);
        $line = 0;
        if (preg_match('/\bon line (\d+)\b/i', $head, $m)) {
            $line = (int) $m[1];
        } elseif (preg_match('/:(\d+)(?::\d+)?\s*(?:\||$)/', $head, $m)) {
            $line = (int) $m[1];
        }
        if ($line <= 0) {
            return '';
        }
        $lines = preg_split('/\r\n|\r|\n/', $code) ?: [];
        $from  = max(1, $line - 3);
        $to    = min(count($lines), $line + 3);
        $out   = [];
        for ($i = $from; $i <= $to; $i++) {
            $out[] = ($i === $line ? '>> ' : '   ') . $i . '| ' . rtrim((string) ($lines[$i - 1] ?? ''));
        }

        return implode("\n", $out);
    }

    /**
     * 视图模板改动后，精准删除 runtime/{各应用}/temp 下引用了该源文件的编译产物。
     *
     * @return string[] 被删除的编译产物（相对路径）
     */
    private function purgeTemplateCache(string $path): array
    {
        $cleared = [];
        if (strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) !== 'html' || strpos($path, '/view/') === false) {
            return $cleared;
        }

        $needles = [
            str_replace('/', DIRECTORY_SEPARATOR, rtrim(root_path(), '/\\') . '/' . $path),
            str_replace('\\', '/', rtrim(root_path(), '/\\') . '/' . $path),
        ];

        $runtime = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR . 'runtime';
        $dirs    = [$runtime . DIRECTORY_SEPARATOR . 'temp'];
        foreach (glob($runtime . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $sub) {
            $dirs[] = $sub . DIRECTORY_SEPARATOR . 'temp';
        }

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
                if (count($cleared) >= 50) {
                    break 2;
                }
                $head = (string) @file_get_contents($file, false, null, 0, 4096);
                foreach ($needles as $needle) {
                    if ($needle !== '' && strpos($head, $needle) !== false) {
                        if (@unlink($file)) {
                            $cleared[] = str_replace(['\\', rtrim(root_path(), '/\\') . '/'], ['/', ''], $file);
                        }
                        break;
                    }
                }
            }
        }

        return $cleared;
    }

    /**
     * 行级 diff（单块：裁掉公共前后缀后输出 -/+ 块，含少量上下文行）。
     *
     * @return array{lines:string[], stats:array{added:int,removed:int}, truncated:bool}
     */
    private function diff(string $before, string $after, string $path): array
    {
        $oldLines = explode("\n", $before);
        $newLines = explode("\n", $after);

        // 公共前缀
        $start = 0;
        $maxStart = min(count($oldLines), count($newLines));
        while ($start < $maxStart && $oldLines[$start] === $newLines[$start]) {
            $start++;
        }
        // 公共后缀
        $endOld = count($oldLines) - 1;
        $endNew = count($newLines) - 1;
        while ($endOld >= $start && $endNew >= $start && $oldLines[$endOld] === $newLines[$endNew]) {
            $endOld--;
            $endNew--;
        }

        $removed = array_slice($oldLines, $start, $endOld - $start + 1);
        $added   = array_slice($newLines, $start, $endNew - $start + 1);

        $lines = [
            '--- a/' . $path,
            '+++ b/' . $path,
            sprintf('@@ -%d,%d +%d,%d @@', $start + 1, count($removed), $start + 1, count($added)),
        ];

        // 前 3 行上下文
        for ($i = max(0, $start - 3); $i < $start; $i++) {
            $lines[] = '  ' . ($oldLines[$i] ?? '');
        }
        foreach ($removed as $line) {
            $lines[] = '- ' . $line;
        }
        foreach ($added as $line) {
            $lines[] = '+ ' . $line;
        }
        // 后 3 行上下文
        $tailStart = $endOld + 1;
        for ($i = $tailStart; $i < min(count($oldLines), $tailStart + 3); $i++) {
            $lines[] = '  ' . $oldLines[$i];
        }

        $truncated = false;
        if (count($lines) > self::DIFF_MAX_LINES) {
            $lines     = array_slice($lines, 0, self::DIFF_MAX_LINES);
            $lines[]   = '… 预览已截断（完整变更以 apply 后的文件为准）';
            $truncated = true;
        }

        return [
            'lines'     => $lines,
            'stats'     => ['added' => count($added), 'removed' => count($removed)],
            'truncated' => $truncated,
        ];
    }
}
