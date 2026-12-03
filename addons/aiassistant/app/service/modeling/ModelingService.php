<?php

declare(strict_types=1);

namespace app\service\modeling;

use app\admin\command\Curd\BuildCurd;
use think\facade\Db;

class ModelingService
{
    public function planCreateTable(array $args): array
    {
        $table   = $this->table($args);
        $columns = $this->columns($args);
        $prefix  = $this->prefix();
        $full    = $prefix . $table;
        $ddl     = SchemaBuilder::buildCreateTable($table, $columns, (string)($args['comment'] ?? ''), $prefix);

        return $this->plan('create_table', [
            'table' => $table,
            'full'  => $full,
            'ddl'   => $ddl,
        ], [
            'table'    => $full,
            'ddl'      => $ddl,
            'warnings' => $this->tableExists($full) ? ["表 {$full} 已存在，apply 将拒绝执行"] : [],
        ]);
    }

    public function applyCreateTable(string $planId): array
    {
        $plan = $this->peek($planId, 'create_table');
        if ($this->tableExists($plan['full'])) {
            throw new \RuntimeException("表 {$plan['full']} 已存在，拒绝重复创建");
        }
        $this->consume($planId);
        Db::execute($plan['ddl']);

        return ['applied' => true, 'action' => 'create_table', 'plan_id' => $planId, 'table' => $plan['full'], 'ddl' => $plan['ddl']];
    }

    public function planAlterTable(array $args): array
    {
        $table  = $this->table($args);
        $prefix = $this->prefix();
        $full   = $prefix . $table;
        if (!$this->tableExists($full)) {
            throw new \RuntimeException("表 {$full} 不存在，无法变更结构");
        }

        $rows     = $this->columnRows($full);
        $before   = array_keys($rows);   // 改前列清单：DDL 失败时用来判断有没有停在「改了一半」
        $clauses  = [];
        $warnings = [];

        // 加列：原有能力，不动
        foreach ((array)($args['columns'] ?? []) as $col) {
            if (!is_array($col) || empty($col['name'])) {
                throw new \InvalidArgumentException('columns 每项必须包含 name 与 type');
            }
            $clauses[] = 'ADD COLUMN ' . SchemaBuilder::buildColumn($col);
        }

        // 改列：只支持改注释 / 是否允许为空 / 默认值；类型和长度不在本工具职责内（改错会刷掉数据）
        foreach ((array)($args['modify'] ?? []) as $one) {
            $field = trim((string)($one['name'] ?? ''));
            if ($field === '') {
                throw new \InvalidArgumentException('modify 每项必须包含 name（要改哪一列）');
            }
            if (!isset($rows[$field])) {
                throw new \InvalidArgumentException("表 {$full} 没有字段 {$field}");
            }

            $override = [];
            foreach (['comment', 'nullable', 'default'] as $key) {
                if (array_key_exists($key, $one)) {
                    $override[$key] = $one[$key];
                }
            }
            if ($override === []) {
                throw new \InvalidArgumentException("modify 里的 {$field} 没说要改什么（comment / nullable / default 至少一项）");
            }

            $clauses[] = 'MODIFY COLUMN ' . SchemaBuilder::buildColumnFromRow($field, $rows[$field], $override);
            if (isset($override['comment']) && strpos((string)$override['comment'], '{') !== false) {
                $warnings[] = "{$field} 的注释带了控件标记，只重新生成页面才会生效；已生成的表单与列表不会自动变";
            }
        }

        // 改名：用 CHANGE COLUMN 并保留原定义，不依赖 MySQL 8 的 RENAME COLUMN
        foreach ((array)($args['rename'] ?? []) as $one) {
            $from = trim((string)($one['from'] ?? ''));
            $to   = trim((string)($one['to'] ?? ''));
            if ($from === '' || $to === '') {
                throw new \InvalidArgumentException('rename 每项必须包含 from 与 to');
            }
            SchemaBuilder::assertField($to);
            if (!isset($rows[$from])) {
                throw new \InvalidArgumentException("表 {$full} 没有字段 {$from}");
            }
            if (isset($rows[$to])) {
                throw new \InvalidArgumentException("字段 {$to} 已存在，不能改名成它");
            }

            $clauses[]  = "CHANGE COLUMN `{$from}` " . SchemaBuilder::buildColumnFromRow($to, $rows[$from]);
            $rows[$to]  = $rows[$from];
            unset($rows[$from]);
            $warnings[] = "{$from} 改名成 {$to} 后，后台表单 / 列表 / 搜索若已按旧字段名生成，需重新生成或手工同步；已有数据随列一起迁移";
        }

        if ($clauses === []) {
            throw new \InvalidArgumentException('至少提供一项：columns（加列）/ modify（改注释等）/ rename（改字段名）');
        }

        $ddl = "ALTER TABLE `{$full}` " . implode(', ', $clauses);

        return $this->plan('alter_table', [
            'table'          => $table,
            'full'           => $full,
            'ddl'            => $ddl,
            'columns_before' => $before,
        ], [
            'table'    => $full,
            'ddl'      => $ddl,
            'backup'   => "apply 前将自动备份 {$full} 的表结构到 runtime/backup/",
            'warnings' => $warnings,
        ]);
    }

    /**读一张表的现存列定义，供改列 / 改名原样拼回类型、默认值、字符集
     * @param string $full 带前缀的完整表名
     * @return array<string, array>
     */
    private function columnRows(string $full): array
    {
        $rows = Db::query(
            'select COLUMN_NAME c, COLUMN_TYPE ct, CHARACTER_SET_NAME cs, COLLATION_NAME co, '
            . 'IS_NULLABLE nl, COLUMN_DEFAULT df, EXTRA ex, COLUMN_COMMENT cm '
            . 'from information_schema.COLUMNS where TABLE_SCHEMA = database() and TABLE_NAME = :table',
            ['table' => $full]
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string)$row['c']] = [
                'type'      => (string)$row['ct'],
                'charset'   => (string)($row['cs'] ?? ''),
                'collation' => (string)($row['co'] ?? ''),
                'nullable'  => strtoupper((string)$row['nl']) === 'YES',
                'default'   => $row['df'],
                'extra'     => (string)($row['ex'] ?? ''),
                'comment'   => (string)($row['cm'] ?? ''),
            ];
        }

        return $map;
    }

    public function applyAlterTable(string $planId): array
    {
        $plan   = $this->take($planId, 'alter_table');
        $backup = $this->backupStructure($plan['table']);

        try {
            Db::execute($plan['ddl']);
        } catch (\Throwable $e) {
            // MySQL 5.7 的 DDL 不是原子操作，失败后表可能停在「只改了一部分」的状态。
            // 这里不自动 DROP 重建（备份只有结构、没有数据，重建会清空整张表），只如实报差异。
            throw new \RuntimeException(
                '变更表结构失败：' . $e->getMessage() . "\n"
                . $this->alterFailureState((string) $plan['full'], (array) ($plan['columns_before'] ?? []), $backup),
                0,
                $e
            );
        }

        return ['applied' => true, 'action' => 'alter_table', 'plan_id' => $planId, 'table' => $plan['full'], 'ddl' => $plan['ddl'], 'backup' => $backup];
    }

    public function planGenerateCrud(array $args): array
    {
        $table  = $this->table($args);
        $plugin = $this->pluginName($args);
        $files  = $this->crudFiles($table, $args, $plugin);

        $preview = [
            'table'     => $this->prefix() . $table,
            'mode'      => $plugin === '' ? 'app' : 'plugin',
            'files'     => array_keys($files),
            'conflicts' => array_values(array_filter(array_keys($files), 'is_file')),
        ];
        $checks = $this->visualChecks($table, $files);
        if ($checks !== []) {
            $preview['checks']      = $checks;
            $preview['checks_note'] = '这些是生成结果与表结构对不上的地方（不拦写入）：交付前必须按 fix 改完注释或字段名并重新生成，直到本列表为空；暂时处理不了的，如实告知用户。';
        }
        if ($plugin !== '') {
            $preview['plugin'] = $plugin;
            $preview['hint']   = "已按插件模式生成到 addons/{$plugin}/；到后台「插件管理」安装后菜单与建表才生效，卸载可回收全部文件。";
            $rewrite = $this->frontPages($args, $plugin);
            if ($rewrite !== []) {
                $preview['rewrite']      = $rewrite;
                $preview['rewrite_note'] = "本插件带前台页面，会额外生成设置页（config.php + config.html）。"
                    . "安装后到「插件管理 → {$plugin} → 设置」确认这些伪静态规则并保存一次（或启用一次插件）才会生效；"
                    . "前台页面文件放 addons/{$plugin}/controller/ 与 addons/{$plugin}/view/，不要放 app/index/。";
            }
        }

        return $this->plan('generate_crud', [
            'table'  => $table,
            'args'   => $args,
            'plugin' => $plugin,
        ], $preview);
    }

    public function applyGenerateCrud(string $planId): array
    {
        $plan   = $this->peek($planId, 'generate_crud');
        $plugin = (string)($plan['plugin'] ?? '');
        $files  = $this->crudFiles($plan['table'], $plan['args'] ?? [], $plugin);

        if (empty($plan['args']['force'])) {
            $existing = array_values(array_filter(array_keys($files), 'is_file'));
            if ($existing) {
                throw new \RuntimeException('以下文件已存在，如需覆盖请设置 force=true：' . implode('、', $existing));
            }
        }
        // 预检通过才消费：文件冲突这类拒绝条件不消耗计划，用户加 force 后还能拿同一份预览再点确认
        $this->consume($planId);

        // 写盘前把会被覆盖的文件备份下来；任一步写失败就整批回退，不留半套代码
        $batch = (new FileWriteBatch())->run($files, 'generate_crud', $planId);

        $result = [
            'applied' => true,
            'action'  => 'generate_crud',
            'plan_id' => $planId,
            'table'   => $this->prefix() . $plan['table'],
            'files'   => array_keys($files),
            'backup'  => $batch['dir'],
        ];
        if ($batch['overwrote'] > 0) {
            $result['overwrite_note'] = "本次覆盖了 {$batch['overwrote']} 个已存在文件，改前内容已备份（目录：{$batch['dir']}）；"
                . '交付后不满意，可让管理员到后台「AI快搭助手 → 变更记录」找到这一批点「还原」，回到这次写之前的样子。';
        }
        $checks = $this->visualChecks($plan['table'], $files);
        if ($checks !== []) {
            $result['checks']      = $checks;
            $result['checks_note'] = '以上是生成结果与表结构对不上的地方，必须逐条按 fix 修完再向用户交付：'
                . '改注释或改名用 modeling_alter_table，改完重新执行本工具，直到 checks 为空；'
                . '暂时处理不了的，如实列出剩余条目，不要宣称已完成。';
        }
        if ($plugin !== '') {
            $result['mode']         = 'plugin';
            $result['plugin']       = $plugin;
            $result['install_hint'] = "请在后台「插件管理」中安装插件 {$plugin}";
            $rewrite = $this->frontPages($plan['args'] ?? [], $plugin);
            if ($rewrite !== []) {
                $result['rewrite']      = $rewrite;
                $result['rewrite_hint'] = "装好插件后到后台「插件管理 → {$plugin} → 设置」确认伪静态并保存一次（或启用一次插件），"
                    . '短地址才会注册；规则未命中时自动回退 /addons/ 长地址。'
                    . "前台页面文件放 addons/{$plugin}/controller/ 与 addons/{$plugin}/view/。";
            }
        }

        return $result;
    }

    public function planRegisterMenu(array $args): array
    {
        $href  = trim((string)($args['href'] ?? ''));
        $title = trim((string)($args['title'] ?? ''));
        if ($href === '' || $title === '') {
            throw new \InvalidArgumentException('href 与 title 必填');
        }

        return $this->plan('register_menu', [
            'href'   => $href,
            'title'  => $title,
            'icon'   => (string)($args['icon'] ?? ''),
            'pid'    => (int)($args['pid'] ?? 0),
            'plugin' => (string)($args['plugin'] ?? ''),
        ], [
            'href'  => $href,
            'menus' => $this->menuRows($href, $title),
            'exists' => (bool)Db::name('auth_rule')->where('href', $href)->find(),
        ]);
    }

    public function applyRegisterMenu(string $planId): array
    {
        $plan = $this->peek($planId, 'register_menu');
        if (Db::name('auth_rule')->where('href', $plan['href'])->find()) {
            throw new \RuntimeException("菜单 {$plan['href']} 已存在");
        }
        $this->consume($planId);

        $common = [
            'type'        => 1,
            'status'      => 1,
            'authopen'    => 1,
            'icon'        => $plan['icon'],
            'plugin'      => $plan['plugin'],
            'target'      => '_self',
            'create_time' => time(),
        ];

        Db::startTrans();
        try {
            $pid = Db::name('auth_rule')->insertGetId(array_merge($common, [
                'href'       => $plan['href'],
                'title'      => $plan['title'],
                'pid'        => $plan['pid'],
                'menustatus' => 1,
            ]));
            foreach (['add' => '添加', 'edit' => '编辑', 'delete' => '删除'] as $segment => $label) {
                Db::name('auth_rule')->insert(array_merge($common, [
                    'href'       => "{$plan['href']}/{$segment}",
                    'title'      => $label,
                    'pid'        => $pid,
                    'menustatus' => 0,
                ]));
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }

        return ['applied' => true, 'action' => 'register_menu', 'plan_id' => $planId, 'pid' => $pid, 'href' => $plan['href']];
    }

    public function applyPlan(string $planId): array
    {
        $plan = PlanStore::peek($planId);
        if ($plan === null) {
            throw new \RuntimeException('plan_id 无效、已过期或已执行，请重新生成');
        }

        return match ($plan['action'] ?? '') {
            'create_table'  => $this->applyCreateTable($planId),
            'alter_table'   => $this->applyAlterTable($planId),
            'generate_crud' => $this->applyGenerateCrud($planId),
            'register_menu' => $this->applyRegisterMenu($planId),
            default         => throw new \RuntimeException('未知的 plan 类型'),
        };
    }

    private function plan(string $action, array $payload, array $preview): array
    {
        $this->assertDevMode();
        $planId = PlanStore::put(['action' => $action] + $payload);

        return array_merge([
            'applied' => false,
            'action'  => $action,
            'plan_id' => $planId,
            'next'    => '将预览展示给用户确认后，携带 plan_id 并以 apply=true 再次调用本工具',
        ], $preview);
    }

    private function take(string $planId, string $action): array
    {
        $this->assertDevMode();
        $plan = PlanStore::take($planId);
        if ($plan === null) {
            throw new \RuntimeException('plan_id 无效、已过期或已执行，请重新 plan');
        }
        if (($plan['action'] ?? '') !== $action) {
            throw new \RuntimeException("plan 类型不匹配，期望 {$action}");
        }
        return $plan;
    }

    /**
     * 只读取计划并校验类型（不消费）。
     *
     * 能提前判定的拒绝条件（表已存在、文件冲突、菜单已存在）都放在 peek 阶段，
     * 这样拒绝后计划仍然有效，用户改完条件再点确认即可，不必重新生成预览。
     */
    private function peek(string $planId, string $action): array
    {
        $this->assertDevMode();
        $plan = PlanStore::peek($planId);
        if ($plan === null) {
            throw new \RuntimeException('plan_id 无效、已过期或已执行，请重新 plan');
        }
        if (($plan['action'] ?? '') !== $action) {
            throw new \RuntimeException("plan 类型不匹配，期望 {$action}");
        }
        return $plan;
    }

    /**
     * 全部预检通过后正式消费计划（一次性，防同一计划被执行两次）。
     */
    private function consume(string $planId): void
    {
        if (PlanStore::take($planId) === null) {
            throw new \RuntimeException('plan 在执行前已被其他请求消费，请重新 plan');
        }
    }

    /**
     * 建模类写操作（建表 / 改表 / 生成 CRUD / 注册菜单）只在开发模式开放
     *
     * 第三道闸门：工具清单已在 McpToolRegistry 过滤过，这里再拦一次，
     * 防止配置缓存固化了旧清单、或有人直接调服务。
     */
    private function assertDevMode(): void
    {
        if (!is_dev_mode()) {
            throw new \RuntimeException('建模写操作仅在开发模式开放（.env 的 APP_DEV=1），当前站点已关闭');
        }
    }

    private function menuRows(string $href, string $title): array
    {
        return [
            ['href' => $href, 'title' => $title, 'menustatus' => 1],
            ['href' => "{$href}/add", 'title' => '添加', 'menustatus' => 0],
            ['href' => "{$href}/edit", 'title' => '编辑', 'menustatus' => 0],
            ['href' => "{$href}/delete", 'title' => '删除', 'menustatus' => 0],
        ];
    }

    /**
     * 生成 CRUD 文件清单（相对/绝对路径 => 内容）。plugin 非空时落 addons/{plugin}/ 并附插件骨架。
     *
     * @return array<string,string>
     */
    private function crudFiles(string $table, array $args, string $plugin): array
    {
        $args = $this->normalizeFilenames($args);
        if ($plugin !== '') {
            $args = $this->pluginArgs($args, $plugin, $table);
        }

        $files = $this->buildCurd($table, $args)->getFileList();
        if ($plugin === '') {
            return $files;
        }

        $builder = new PluginBuilder(
            $plugin,
            (string)($args['plugin_title'] ?? ucfirst($plugin)),
            (string)($args['plugin_description'] ?? ($args['comment'] ?? '')),
            (string)($args['plugin_icon'] ?? 'fa fa-cubes'),
        );

        return $builder->build($table, $files, $this->frontPages($args, $plugin));
    }

    /**
     * 校验前台页面清单并归一化成伪静态规则。
     *
     * 入参两种写法都收（AI 两种习惯都有）：
     *   {"/trace": "index/query"}
     *   [{"path": "/trace", "controller": "index", "action": "query"}]
     * 输出统一为「对外地址 => 插件/控制器/操作」三段式（框架按 / 只取三段注册）。
     * 只有真要做前台页面时才传；空数组 = 纯后台插件，不生成设置页。
     *
     * @return array<string,string>
     */
    private function frontPages(array $args, string $plugin): array
    {
        $raw = $args['front_pages'] ?? [];
        if (!is_array($raw) || $raw === []) {
            return [];
        }
        if (count($raw) > 30) {
            throw new \InvalidArgumentException('front_pages 最多 30 条');
        }

        $rules = [];
        foreach ($raw as $path => $target) {
            if (is_array($target)) {
                $path   = (string)($target['path'] ?? $path);
                $target = trim((string)($target['controller'] ?? ''), '/') . '/' . trim((string)($target['action'] ?? ''), '/');
            }
            $path = trim((string)$path);
            if ($path === '' || strpos($path, '/') !== 0 || preg_match('/\s/', $path) || strlen($path) > 120) {
                throw new \InvalidArgumentException(
                    "front_pages 的对外地址须以 / 开头、不含空格（当前「{$path}」），如 /trace 或 /trace/<code>"
                );
            }

            $segments = array_values(array_filter(explode('/', trim((string)$target, '/')), static function ($s) {
                return $s !== '';
            }));
            // 允许直接写三段（插件/控制器/操作），但首段必须是本插件，避免把地址注册到别的插件下
            if (count($segments) === 3) {
                if ($segments[0] !== $plugin) {
                    throw new \InvalidArgumentException("front_pages 的值写成三段时首段必须是插件名 {$plugin}（当前「{$target}」）");
                }
                array_shift($segments);
            }
            if (count($segments) !== 2) {
                throw new \InvalidArgumentException("front_pages 的值须为「控制器/操作」（如 index/query），当前「{$target}」");
            }
            foreach ($segments as $segment) {
                if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', (string)$segment)) {
                    throw new \InvalidArgumentException("front_pages 的控制器与操作只能用字母开头的字母、数字、下划线（当前「{$target}」）");
                }
            }

            $rules[$path] = $plugin . '/' . strtolower((string)$segments[0]) . '/' . $segments[1];
        }

        return $rules;
    }

    /**
     * 校验并返回插件名（空字符串表示非插件模式）。
     */
    private function pluginName(array $args): string
    {
        $plugin = strtolower(trim((string)($args['plugin'] ?? '')));
        if ($plugin === '') {
            return '';
        }
        if (!preg_match('/^[a-z][a-z0-9]*$/', $plugin)) {
            throw new \InvalidArgumentException('plugin 需为小写字母开头、仅含小写字母/数字（与插件目录同名），如 crm');
        }

        $table = $this->table($args);
        if ($table !== 'addon_' . $plugin && strpos($table, 'addon_' . $plugin . '_') !== 0) {
            throw new \InvalidArgumentException("插件模式下数据表须命名 addon_{$plugin} 或以 addon_{$plugin}_ 开头（当前 {$table}）");
        }

        return $plugin;
    }

    /**
     * 归一化并校验控制器 / 模型文件名。
     *
     * 项目里「控制器」有两套写法：菜单 href、权限节点与前端 JS 用点号（crm.customer/index），
     * 生成器要的却是文件路径（crm/Customer）。点号一旦写进这个参数就成了文件名的一部分
     * （crm.Customer.php），视图目录、JS 路径、命名空间随之全变形，装上去必然找不到类。
     * 所以这里统一把点号（及反斜杠）转成分层，再逐段校验：宁可当场报错，也不生成坏路径。
     */
    private function normalizeFilenames(array $args): array
    {
        foreach (['controller', 'model'] as $key) {
            $raw = trim((string)($args[$key] ?? ''));
            if ($raw === '') {
                continue;
            }

            $name     = trim(preg_replace('#[/\\\\]+#', '/', str_replace('.', '/', $raw)), '/');
            $segments = $name === '' ? [] : explode('/', $name);
            if ($segments === []) {
                throw new \InvalidArgumentException("{$key} 参数不能只由「.」或「/」组成，当前值：{$raw}");
            }

            foreach ($segments as $segment) {
                if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $segment)) {
                    throw new \InvalidArgumentException(
                        "{$key} 参数请用 / 分层（如 crm/Customer），每段只用字母、数字、下划线；"
                        . "点号只用于菜单 href（如 crm.customer/index），当前值：{$raw}"
                    );
                }
            }

            $args[$key] = $name;
        }

        return $args;
    }

    /**
     * 生成页面的「渲染体检」：拿刚生成的文件内容与表结构对一遍，把肉眼才看得出的退化提前报出来。
     * 生成器有几处硬编码默认（字段名叫 status 就当开关、日期列按列类型配控件），
     * 光看返回的文件清单发现不了，页面打开才知道控件不对；这里只读判断，不改任何东西。
     */
    private function visualChecks(string $table, array $files): array
    {
        try {
            $columns = Db::query("SHOW FULL COLUMNS FROM `{$this->prefix()}{$table}`");
        } catch (\Throwable $e) {
            return [];
        }

        $addHtml = '';
        $jsLines = [];
        foreach ($files as $path => $content) {
            $rel = str_replace('\\', '/', (string)$path);
            if (substr($rel, -9) === '/add.html') {
                $addHtml = (string)$content;
            } elseif (substr($rel, -3) === '.js') {
                $jsLines = array_merge($jsLines, explode("\n", (string)$content));
            }
        }

        // 生成器把整张表的列写在同一行 JS 里，后面按「列」而不是按行判断
        $jsText = implode("\n", $jsLines);

        $checks = [];
        foreach ($columns as $col) {
            $field = (string)($col['Field'] ?? '');
            if ($field === '' || in_array($field, ['id', 'create_time', 'update_time', 'delete_time'], true)) {
                continue;
            }

            $comment = trim((string)($col['Comment'] ?? ''));
            $type    = strtolower((string)($col['Type'] ?? ''));
            $options = $this->enumOptions($comment);
            // 表单里这一列到底是什么控件：按整段 <input …> 标签判断，不能只看 type="text"。
            // 日期控件是 <input type="text" data-date="…">，弹窗选表格是 <input type="text" data-toggle="tableSelect">，
            // 只认 type 会把它们都当成普通输入框。
            $tag = '';
            if (preg_match('/<input\b[^>]*\bname="' . preg_quote($field, '/') . '"[^>]*>/i', $addHtml, $tagMatch)) {
                $tag = $tagMatch[0];
            }
            $isTextInput   = $tag !== '' && (bool)preg_match('/\btype="text"/i', $tag);
            $isDateControl = strpos($tag, 'data-date') !== false;
            $isTableSelect = strpos($tag, 'data-toggle="tableSelect"') !== false;

            // 列表是不是把这一列当开关渲染。按「列对象」切段判断：
            // 模板把整张表的列写在同一行里，按行判断会把同行的每一列都误算成开关。
            if ($this->columnUsesSwitch($jsText, $field) && count($options) > 2) {
                $checks[] = $this->check(
                    $field,
                    'warn',
                    '列表把它当开关渲染，开关只有开 / 关两态，第 ' . count($options) . ' 种状态显示不出来；表单里这个字段也没有可用控件',
                    '字段名撞上了生成器写死的开关名单（status）：改名（如 follow_status）并写 {select}(...) 注释，或只保留两态'
                );
                continue;
            }

            if ($options !== [] && !preg_match('/\{[a-z]+\}/i', $comment) && $isTextInput) {
                $checks[] = $this->check(
                    $field,
                    'warn',
                    '注释看着是 ' . count($options) . ' 个固定选项，但没写控件标记：表单会生成文本框（整句注释当作占位提示），列表只显示数字',
                    '把注释改成「' . $this->enumSuggestion($field, $comment, $options) . '」后重新生成页面'
                );
                continue;
            }

            // 日期列按列类型就会配成日期控件（BuildCurd::dateDefineByType），这里仍是纯文本框，
            // 说明列类型不是日期，或被注释里的其它控件标记盖掉了
            if (preg_match('/^(date|datetime|timestamp|time)/', $type) && $isTextInput && !$isDateControl) {
                $label = $comment !== '' ? $comment : $field;
                $checks[] = $this->check(
                    $field,
                    'info',
                    '这是日期 / 时间字段，但表单里是纯文本输入框（生成器按列类型会自动配日期控件，落空通常是注释里的其它控件标记把它盖掉了）',
                    '检查注释里有没有冲突的标记：日期写「' . $label . '{date}」，只要日期不要时间写成「' . $label . '{date}(date)」；改完重新生成页面'
                );
            }

            // 外键字段还是纯文本框：多半是关联表还没有后台列表页，或字段名认不出关联哪张表
            if (substr($field, -3) === '_id' && $isTextInput && !$isTableSelect) {
                $checks[] = $this->check(
                    $field,
                    'warn',
                    '这是外键字段，但表单里是纯文本框，只能手输 ID，列表也只显示数字',
                    '先确认被关联的那张表已经有后台列表页（生成过页面）再重新生成本页；字段名看不出关联哪张表时，在列注释里写 [join_table:表名,foreign_key:显示列]'
                );
            }
        }

        return array_slice($checks, 0, 10);
    }

    /**
     * 生成的 JS 里这一列是否用了开关模板（templet: ea.table["switch"]）。
     * 模板把整张表的列写在同一行，按行判断会把同行所有列都误算成开关，
     * 所以从本列定义处截到下一列定义处再判断。
     */
    private function columnUsesSwitch(string $js, string $field): bool
    {
        $needle = "{field: '" . $field . "'";
        $start  = strpos($js, $needle);
        if ($start === false) {
            return false;
        }
        $next    = strpos($js, "{field: '", $start + strlen($needle));
        $segment = $next === false ? substr($js, $start) : substr($js, $start, $next - $start);

        return strpos($segment, 'ea.table["switch"]') !== false;
    }

    private function check(string $field, string $level, string $message, string $fix): array
    {
        return ['field' => $field, 'level' => $level, 'message' => $message, 'fix' => $fix];
    }

    /**
     * 从注释里猜「值 + 文字」列表，只用于体检提示，不参与生成。
     * 认「1电话 2微信 3上门」「0:没跟,1:在跟」「1：电话」这些写法，先去掉 {标记} 与 [登记开关]。
     */
    private function enumOptions(string $comment): array
    {
        $plain = (string)preg_replace(['/\{[^}]*\}/', '/\[[^\]]*\]/'], '', $comment);
        if (!preg_match_all('/(\d+)\s*[:：.、]?\s*([\x{4e00}-\x{9fa5}A-Za-z]+)/u', $plain, $m, PREG_SET_ORDER)) {
            return [];
        }

        $options = [];
        foreach ($m as $one) {
            $options[(string)$one[1]] = $one[2];
        }

        return count($options) >= 2 ? $options : [];
    }

    private function enumSuggestion(string $field, string $comment, array $options): string
    {
        $plain = (string)preg_replace(['/\{[^}]*\}/', '/\[[^\]]*\]/'], '', $comment);
        $name  = trim((string)preg_split('/\d/', $plain)[0]);
        $name  = trim($name, " \t\n\r\0\x0B:：,，;；");
        if ($name === '') {
            $name = $field;
        }

        $pairs = [];
        foreach ($options as $value => $label) {
            $pairs[] = $value . ':' . $label;
        }

        // 两个选项就是开关，三个以上才是下拉
        $type = count($options) === 2 ? 'switch' : 'select';

        return $name . '{' . $type . '}(' . implode(',', $pairs) . ')';
    }

    /**
     * 插件模式下把控制器/模型收敛到插件命名空间内，避免 addon_ 前缀污染类名、跨插件同名冲突。
     */
    private function pluginArgs(array $args, string $plugin, string $table): array
    {
        $rest = $table;
        if (strpos($table, 'addon_' . $plugin . '_') === 0) {
            $rest = substr($table, strlen('addon_' . $plugin . '_'));
        } elseif ($table === 'addon_' . $plugin) {
            $rest = $plugin;
        }
        $studly = ucfirst(\tools\Hs::lineToHump($rest));

        foreach (['controller', 'model'] as $key) {
            $name = ltrim(trim((string)($args[$key] ?? '')), '/');
            if ($name === '') {
                $args[$key] = $plugin . '/' . $studly;
            } elseif (strpos($name, $plugin . '/') !== 0) {
                $args[$key] = $plugin . '/' . $name;
            }
        }

        return $args;
    }

    private function buildCurd(string $table, array $args): BuildCurd
    {
        $level = error_reporting();
        error_reporting($level & ~E_DEPRECATED);
        try {
            $build = (new BuildCurd())->setTable($table)->setForce(!empty($args['force']));

            if (!empty($args['controller'])) {
                $build->setControllerFilename((string)$args['controller']);
            }
            if (!empty($args['model'])) {
                $build->setModelFilename((string)$args['model']);
            }

            foreach ([
                'image_suffix'  => 'setImageFieldSuffix',
                'images_suffix' => 'setImagesFieldSuffix',
                'file_suffix'   => 'setFileFieldSuffix',
                'files_suffix'  => 'setFilesFieldSuffix',
                'date_suffix'   => 'setDateFieldSuffix',
                'switch_fields' => 'setSwitchFields',
            ] as $key => $method) {
                if (!empty($args[$key]) && is_array($args[$key])) {
                    $build->{$method}($args[$key]);
                }
            }

            return $build->render();
        } finally {
            error_reporting($level);
        }
    }

    private function table(array $args): string
    {
        $table  = strtolower(trim((string)($args['table'] ?? '')));
        $prefix = $this->prefix();
        // 模型偶尔会把前缀一起带上（工具说明里出现具体前缀时更容易发生），先剥掉，避免拼成 ymwl_ymwl_xxx
        if ($prefix !== '' && strpos($table, $prefix) === 0) {
            $table = substr($table, strlen($prefix));
        }
        if ($table === '') {
            throw new \InvalidArgumentException('table 必填（不含表前缀，如 crm_customer）');
        }
        SchemaBuilder::assertTable($table);

        return $table;
    }

    private function columns(array $args): array
    {
        $columns = $args['columns'] ?? [];
        if (!is_array($columns) || $columns === []) {
            throw new \InvalidArgumentException('columns 必填，且为字段定义数组');
        }

        return $columns;
    }

    private function prefix(): string
    {
        return (string)config('database.connections.mysql.prefix');
    }

    private function tableExists(string $full): bool
    {
        return !empty(Db::query("SHOW TABLES LIKE '{$full}'"));
    }

    private function backupStructure(string $table): string
    {
        $full = $this->prefix() . $table;
        $rows = Db::query("SHOW CREATE TABLE `{$full}`");
        $ddl  = $rows[0]['Create Table'] ?? '';

        $dir = runtime_path() . 'backup';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . "{$full}_" . date('YmdHis') . '.sql';
        file_put_contents($file, "DROP TABLE IF EXISTS `{$full}`;\n{$ddl};\n");

        return $file;
    }

    /**
     * DDL 失败后如实描述表处于什么状态：与改前的列清单对比，判断是否停在「改了一半」。
     * 不自动恢复：结构备份不含数据，重建会清空整张表，恢复必须由人决定。
     */
    private function alterFailureState(string $full, array $before, string $backup): string
    {
        try {
            $now = array_keys($this->columnRows($full));
        } catch (\Throwable) {
            return "改前结构备份：{$backup}\n现在读不到 {$full} 的列信息（表可能已不可用），请立刻用该备份核对，不要重复执行同一条 DDL。";
        }

        if ($before === []) {
            return '当前列：' . (implode('、', $now) ?: '(读不到)')
                . "\n改前结构备份：{$backup}\n本次未取得改前列清单，无法判断是否停在半成品；请人工核对后再决定是否恢复。";
        }

        $added   = array_values(array_diff($now, $before));
        $removed = array_values(array_diff($before, $now));

        if ($added === [] && $removed === []) {
            $head = '表结构仍是改前状态（本次没有产生任何改动）。';
        } else {
            $head = '表已处于「改了一部分」的状态'
                . ($added !== [] ? '，多出列：' . implode('、', $added) : '')
                . ($removed !== [] ? '，少了列：' . implode('、', $removed) : '') . '。';
        }

        return $head . "\n改前结构备份：{$backup}\n"
            . '下一步：先按上面的实际状态核对，再由人决定是否用备份恢复（备份只含结构不含数据，恢复会清空该表数据）；不要直接重复执行同一条 DDL。';
    }
}
