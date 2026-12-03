<?php

declare(strict_types=1);

namespace app\mcp;

use think\App;
use think\facade\Db;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 业务可用体检：生成出来的后台页面「业务上能不能直接用」
 *
 * 与 modeling_generate_crud 返回的 checks 分工不同：
 * - checks 查的是「字段与控件对不对」（列注释、控件类型、关联识别）；
 * - 本工具查的是「企业日常用起来够不够」——列表能不能搜、有没有详情页、
 *   状态有没有流转按钮、服务端有没有校验、金额数量有没有合计、
 *   关联列会不会只显示数字、归属列有没有按人过滤、时间字段能不能存进去导出来。
 *
 * 纯只读：只读表结构与生成出来的四个文件，不写任何东西。
 * AI 助手在交付前必须先调用一次；gaps 非空时不许宣布「已完成」。
 */
class BusinessReadyTool implements ToolInterface
{
    public function __construct(private App $app)
    {
    }

    public function getName(): string
    {
        return 'modeling_business_check';
    }

    public function getDescription(): string
    {
        return '业务可用体检（只读，不改任何文件）。检查一张已生成的后台模块离「企业日常能用」还差什么：列表搜索、详情页、状态流转按钮、服务端校验、金额数量合计、关联列显示名称、按钮权限、归属数据范围、时间字段的存取转换与导出兼容。返回 ready 与 gaps[]，每条 gap 带为什么缺、怎么补、涉及哪个文件。生成页面之后、宣布完成之前必须调用；gaps 非空就按 howto 逐条补，补完再查，直到 ready 为 true（确实做不到的要在交付说明里如实列出）。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'controller' => ['type' => 'string', 'description' => '控制器名，多级用 / 分层（如 crm/Contract、erp/ReturnOrder）；即 modeling_generate_crud 时传的 controller'],
                'table'      => ['type' => 'string', 'description' => '表名（不含前缀）。不传则从模型文件里的 $name 反查'],
            ],
            'required'   => ['controller'],
        ];
    }

    public function execute(array $params): string
    {
        $controller = trim(str_replace('\\', '/', (string) ($params['controller'] ?? '')));
        $controller = trim($controller, '/');
        if ($controller === '') {
            throw new ToolFailure('请传 controller，例如 crm/Contract');
        }

        $parts = explode('/', $controller);
        $class = (string) array_pop($parts);
        $module = implode('/', $parts);
        // 注意：不能用 \tools\Hs::humpToLine，它对首字母大写的类名会补出前导下划线（Contract -> _contract）
        $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$1', $class));
        // 菜单与权限节点用的点号地址（如 crm.contract）
        $dotUrl = implode('.', array_merge($parts, [$snake]));

        $files = [
            'controller' => 'app/admin/controller/' . $controller . '.php',
            'model'      => 'app/admin/model/' . $controller . '.php',
            'validate'   => 'app/admin/validate/' . $controller . '.php',
            'viewDir'    => 'app/admin/view/' . ($module !== '' ? $module . '/' : '') . $snake,
            'js'         => 'public/static/admin/js/' . ($module !== '' ? $module . '/' : '') . $snake . '.js',
        ];

        $controllerCode = $this->read($files['controller']);
        if ($controllerCode === null) {
            // 模型先去调 modeling_generate_crud 再回来，同参数就能成功：不登记为「同参重试无用」
            throw new ToolFailure("没找到控制器 {$files['controller']}，这个模块可能还没生成（先用 modeling_generate_crud 生成页面）", true);
        }

        $table = (string) ($params['table'] ?? '');
        $modelCode = $this->read($files['model']) ?? '';
        if ($table === '' && preg_match('/\$name\s*=\s*[\'"]([^\'"]+)[\'"]/', $modelCode, $m)) {
            $table = $m[1];
        }
        if ($table === '') {
            $why = $this->read($files['model']) === null
                ? "模型文件 {$files['model']} 不存在，这不是 CURD 生成的模块；请显式传 table"
                : '模型文件里没读到 $name，请显式传 table';

            throw new ToolFailure("无法确定表名：{$why}", true);
        }

        $columns = $this->columns($table);
        if ($columns === []) {
            throw new ToolFailure("读取表结构失败：{$table} 不存在或没有字段", true);
        }

        $jsCode   = $this->read($files['js']) ?? '';
        $indexView = $this->read($files['viewDir'] . '/index.html') ?? '';
        $hasView   = $this->read($files['viewDir'] . '/view.html') !== null;

        $fkColumns   = $this->foreignKeys($columns);
        $textColumns = $this->textColumns($columns);
        $sumColumns  = $this->sumColumns($columns);
        $statusColumn = $this->statusColumn($columns);
        $ownerColumn = $this->ownerColumn($columns);
        $requiredColumns = $this->requiredColumns($columns);

        $gaps = [];
        $ok   = [];

        // 1. 详情页：点一条能看全，不用进编辑（编辑有改坏风险）
        $hasViewMethod = (bool) preg_match('/public\s+function\s+view\s*\(/', $controllerCode);
        if ($hasViewMethod && $hasView) {
            $ok[] = '详情页（控制器 view + 视图 view.html）';
        } else {
            $gaps[] = [
                'key'    => 'view',
                'title'  => '缺详情页',
                'status' => 'missing',
                'detail' => '控制器' . ($hasViewMethod ? '有 view 方法，但缺查看页模板' : '没有 view 方法') . '；业务人员想看一条记录的完整内容只能点编辑，容易误改。',
                'howto'  => '控制器加 public function view($id)（$row = $this->model->find($id)，$row 为空就 $this->error(fy(\'The data does not exist\'))，有外键先 $this->relationRowText($row)，assign 后 fetch）；在 ' . $files['viewDir'] . '/view.html 放只读详情（复制 edit.html，把 form 去掉、只输出字段值）；' . $files['js'] . ' 的 init 里加 view_url: \'' . $dotUrl . '/view\'，操作列改成 operat: [\'edit\', [{text: \'查看\', url: init.view_url, method: \'open\', auth: \'view\', "class": \'layui-btn layui-btn-xs layui-btn-normal\'}], \'delete\']（自定义按钮必须包在数组里，ea.table.tool 按数组元素逐个渲染）。',
                'files'  => [$files['controller'], $files['viewDir'] . '/view.html', $files['js']],
            ];
        }

        // 2. 列表搜索：客户一多就得翻页找人
        $textSearch   = (int) preg_match_all('/search\s*:\s*true/', $jsCode);
        $selectSearch = (int) preg_match_all('/search\s*:\s*[\'\"]select[\'\"]/', $jsCode);
        if ($textSearch > 0) {
            $ok[] = '列表搜索（' . $textSearch . ' 个文本列可搜' . ($selectSearch > 0 ? '，另有 ' . $selectSearch . ' 个下拉筛选' : '') . '）';
        } else {
            $gaps[] = [
                'key'    => 'search',
                'title'  => '列表不能搜',
                'status' => 'missing',
                'detail' => '列表 ' . count($columns) . ' 个字段里，只有 ' . $selectSearch . ' 个下拉筛选，没有任何文本搜索；业务数据一多只能一页页翻。',
                'howto'  => '在 ' . $files['js'] . ' 里给关键文本列加 search: true（如单号、名称、联系人、电话），日期列加 search: \'range\'；枚举与开关列本来就会自动出下拉筛选。文本列开后端无需改：buildTableParames() 已经把搜索条件拼进 where。只有「输入客户名字搜单据」这类按关联对象名搜才要虚拟字段：列表列 field 用 {字段}_text 并 search: true，控制器 index() 里用 buildTableParames([\'{列字段}_text\']) 的第 5 个返回值拿被排除条件，先到关联表按名字模糊查出 id 列表，再 whereIn(\'{列字段}\', $ids)；查不到时 whereIn(\'{列字段}\', [0])，否则会变成返回全部。',
                'files'  => [$files['js'], $files['controller']],
            ];
        }

        // 3. 关联列：外键只看得到数字 ID
        if ($fkColumns !== []) {
            if (strpos($controllerCode, 'relationListText') !== false) {
                $ok[] = '关联列显示名称（' . implode('、', $fkColumns) . '）';
            } else {
                $gaps[] = [
                    'key'    => 'relation',
                    'title'  => '关联列会显示数字',
                    'status' => 'missing',
                    'detail' => '表里有外键列（' . implode('、', $fkColumns) . '），但控制器没有按 id 批量补名称的逻辑，列表上用户只能看到 1、2、3 这样的数字。若业务上确实不需要看名称（如内部编码），忽略本条并在交付说明里写明。',
                    'howto'  => '控制器 index() 里补 relationListText()：取当前页的外键值，whereIn 到关联表一次查出 id => 名称，逐行塞 {字段}_text；列表 ' . $files['js'] . ' 对应列加 templet: function(d){return d.' . $fkColumns[0] . '_text || d.' . $fkColumns[0] . ';}；编辑页回显同样要补。最简单是重新用 modeling_generate_crud 生成（会自动带上关联识别）。',
                    'files'  => [$files['controller'], $files['js']],
                ];
            }
        }

        // 4. 状态流转：不能让业务人员去改数字
        if ($statusColumn !== null) {
            $hasChange = (bool) preg_match('/function\s+change_?status\s*\(/i', $controllerCode);
            $hasOperat = strpos($jsCode, 'operat') !== false;
            if ($hasChange) {
                $ok[] = '状态流转动作';
            } else {
                $gaps[] = [
                    'key'    => 'status',
                    'title'  => '状态只能改数字，没有流转按钮',
                    'status' => 'missing',
                    'detail' => '表里有状态列（' . $statusColumn . '），但只有编辑表单能改，业务上「提交、确认、作废」应该是列表上的一个按钮。',
                    'howto'  => '控制器加 public function changeStatus()（先 checkPostRequest() 校验 POST，接收 id 与目标 status；按允许的流转表校验，不合法 $this->error(中文原因)，成功后 $this->success(中文提示)；方法上加 @NodeAnotation(title="状态流转") 让权限节点自动收录）；' . $files['js'] . ' 的 init 加 change_status_url，操作列 operat 里加自定义按钮（同样包在数组里）：[{text: \'提交\', url: init.change_status_url + \'?id={id}&status=2\', method: \'ajax\', auth: \'changeStatus\', "class": \'layui-btn layui-btn-xs\', hidden: function(d){return d.status != 1;}}]（method 不是 open/none/target 时都走 data-request：框架自动弹确认、按 POST 发请求、成功后刷新表格，不用自己写二次确认）；',
                    'files'  => [$files['controller'], $files['js']],
                ];
            }
        }

        // 5. 服务端校验：入口是 app/admin/validate 下的验证器，不是模型的 $rule
        $validateCode  = $this->read($files['validate']) ?? '';
        $validatorRule = $validateCode !== '' && (bool) preg_match('/\$rule\s*=\s*\[\s*[^\]\s]/', $validateCode);
        $validatorOn   = (bool) preg_match('/\$modelValidate\s*=\s*true/', $controllerCode);
        if ($validatorRule && $validatorOn) {
            $ok[] = '服务端校验规则';
        } elseif ($requiredColumns !== []) {
            if ($validateCode === '') {
                $why = '没有验证器文件（' . $files['validate'] . '）';
            } elseif (!$validatorRule) {
                $why = '验证器文件里 $rule 还是空的（生成时只建了空壳）';
            } else {
                $why = '验证器里写了规则，但控制器没打开校验开关（$modelValidate = true），规则根本不会执行';
            }
            $gaps[] = [
                'key'    => 'validate',
                'title'  => '没有生效的服务端校验',
                'status' => 'missing',
                'detail' => '有 ' . count($requiredColumns) . ' 个业务字段需要必填校验（' . implode('、', array_slice($requiredColumns, 0, 6)) . '），' . $why . '；填错只会被数据库拦下，提示是英文报错，业务人员看不懂。注：备注、说明、附件这类字段按业务惯例算选填，不计入必填。',
                'howto'  => '两步都要：① 控制器属性区加 protected $modelValidate = true; protected $modelSceneValidate = true;（后者让 add/edit 走各自场景）；② 在 ' . $files['validate'] . ' 填 $rule（必填 require、数字 float、长度 max、单号 unique）、$message（中文提示）、$scene（\'add\' => [...], \'edit\' => [...]）。注意：写在模型里的 $rule 不会被 Curd 基类调用，校验入口就是 app/admin/validate 下的验证器类。',
                'files'  => [$files['controller'], $files['validate']],
            ];
        }

        // 6. 金额/数量合计
        if ($sumColumns !== []) {
            if (stripos($jsCode, 'totalRow') !== false) {
                $ok[] = '金额数量合计';
            } else {
                $gaps[] = [
                    'key'    => 'total',
                    'title'  => '金额/数量没有合计',
                    'status' => 'missing',
                    'detail' => '表里有金额或数量列（' . implode('、', $sumColumns) . '），列表底部没有合计行；对账时得自己拿计算器加。若是浏览量、库存数这种不需要合计的列，忽略本条并在交付说明里写明。',
                    'howto'  => '在 ' . $files['js'] . ' 的 ea.table.render 里加 totalRow: true（layui 表格原生支持，数字列会自动求和）；需要合计文字说明时再配 totalRowText。',
                    'files'  => [$files['js']],
                ];
            }
        }

        // 7. 按钮权限
        if (strpos($indexView, 'data-auth-') !== false) {
            $ok[] = '按钮权限（新增/编辑/删除按权限显示）';
        } else {
            $gaps[] = [
                'key'    => 'auth',
                'title'  => '按钮没有权限控制',
                'status' => 'missing',
                'detail' => '列表页没有 data-auth-* 标记，所有人都能看到新增/编辑/删除按钮。',
                'howto'  => '在 ' . $files['viewDir'] . '/index.html 的表格上补 data-auth-add="{:auth(\'' . $dotUrl . '/add\')}" 等同款属性（edit/delete/view 一并补）。',
                'files'  => [$files['viewDir'] . '/index.html'],
            ];
        }

        // 8. 归属列按人过滤（口径与生成器一致：owner_admin_id 优先，其次 admin_id）
        if ($ownerColumn !== null) {
            $scoped = strpos($controllerCode, 'buildDataScopeWhere') !== false;
            if ($scoped) {
                $ok[] = '按归属人过滤数据';
            } else {
                $gaps[] = [
                    'key'    => 'scope',
                    'title'  => '没有按归属人过滤（如业务员只能看自己的客户）',
                    'status' => 'partial',
                    'detail' => '表里有归属列（' . $ownerColumn . '），但控制器没有按当前登录人过滤（没调用 buildDataScopeWhere）；如果业务上要求「各人只看自己的」，现在会互相看到。',
                    'howto'  => '生成器对带 owner_admin_id / admin_id 的表已经内置了数据范围（buildDataScopeWhere + 页签），手工改过的页面才需要补：控制器 index() 与 export() 在构建查询时调 $where = $this->buildDataScopeWhere($where)（方法不存在就从生成器产物里拷一份），add() 补默认负责人。业务上允许互相看的，这条可忽略，但要在交付说明里写清楚。',
                    'files'  => [$files['controller']],
                ];
            }
        }

        // 9. 时间字段：整数列存秒值，模型必须成对提供读/写转换；导出列也不能再按秒数格式化
        $intDates = $this->intDateColumns($columns);
        $needTransform = [];
        foreach ($intDates as $field) {
            $hump = $this->studly($field);
            if (!preg_match('/function\s+get' . $hump . 'Attr\s*\(/', $modelCode)
                || !preg_match('/function\s+set' . $hump . 'Attr\s*\(/', $modelCode)) {
                $needTransform[] = $field;
            }
        }
        $exportConflicts = [];
        foreach ($this->exportDateFields($controllerCode) as $field) {
            if (preg_match('/function\s+get' . $this->studly($field) . 'Attr\s*\(/', $modelCode)) {
                $exportConflicts[] = $field;
            }
        }
        if ($intDates !== []) {
            if ($needTransform === [] && $exportConflicts === []) {
                $ok[] = '时间字段存取转换（' . implode('、', $intDates) . '）';
            } else {
                $why = [];
                if ($needTransform !== []) {
                    $why[] = '模型里缺读/写转换方法：' . implode('、', $needTransform)
                        . '（表单提交的是 2026-11-29 21:50:16 这样的文字，库里存的却是秒数，严格模式会直接报 Incorrect integer value，保存必失败）';
                }
                if ($exportConflicts !== []) {
                    $why[] = '导出列把这些字段配成了 date 类型：' . implode('、', $exportConflicts)
                        . '（模型已把秒数转成日期文字，导出时再按秒数转换会招错，点导出就白屏）';
                }
                $gaps[] = [
                    'key'    => 'datetime',
                    'title'  => '时间字段存不进或导不出',
                    'status' => 'missing',
                    'detail' => implode('；', $why) . '。',
                    'howto'  => '① 模型里给每个整数型日期列补一对方法（与生成器同款，字段名转驼峰，如 approve_time 对应 ApproveTime）：get 方法返回 $value ? date(\'Y-m-d H:i:s\', (int) $value) : \'\'；set 方法在空值时返回 null，十位以上的数字直接转 int，否则 strtotime；② 控制器导出列对这类字段用 \'type\' => \'text\'（模型输出的已是日期文字），不要再写 \'date\'；③ 最省事：字段补完后重新用 modeling_generate_crud 生成一次模型，转换方法会自动带出来。',
                    'files'  => [$files['model'], $files['controller']],
                ];
            }
        }

        $missing = [];
        foreach ($gaps as $gap) {
            if ($gap['status'] === 'missing') {
                $missing[] = $gap['key'];
            }
        }

        return $this->json([
            'table'      => $table,
            'controller' => $controller,
            'ready'      => $missing === [],
            'passed'     => count($ok),
            'gapCount'   => count($gaps),
            'ok'         => $ok,
            'gaps'       => $gaps,
            'checked'    => [
                'columns'  => count($columns),
                'foreign'  => $fkColumns,
                'status'   => $statusColumn,
                'sums'     => $sumColumns,
                'required' => $requiredColumns,
                'intDates' => $intDates,
            ],
            'note'       => $missing === []
                ? '业务可用体检通过。交付说明里仍要写清楚：哪些限制是业务决定（如签订后不可改）、哪些数据量假设、到哪里使用。'
                : '业务可用体检未通过：先按 gaps 的 howto 逐条补，补完再调用本工具复查，直到 ready 为 true；确实做不到的条目要在交付说明里如实列出原因，不许直接说「已完成」。',
        ]);
    }

    /**
     * 读取项目相对路径的文件；不存在返回 null。
     */
    private function read(string $relative): ?string
    {
        $abs = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($relative, '/'));
        if (!is_file($abs)) {
            return null;
        }

        return (string) file_get_contents($abs);
    }

    /**
     * 表结构（SHOW FULL COLUMNS 的结果按字段名索引）。
     *
     * @return array<string, array<string, mixed>>
     */
    private function columns(string $table): array
    {
        $prefix = (string) config('database.connections.mysql.prefix');
        $full   = $prefix . ltrim($table, '_');
        try {
            $rows = Db::query('SHOW FULL COLUMNS FROM `' . str_replace('`', '', $full) . '`');
        } catch (\Throwable $e) {
            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['Field']] = $row;
        }

        return $result;
    }

    /**
     * 真正要做弹窗/补名称的外键列（排除 id、parent_id 与建表审计列）。
     *
     * @param array<string, array<string, mixed>> $columns
     * @return array<int, string>
     */
    private function foreignKeys(array $columns): array
    {
        $skip = ['id', 'parent_id', 'create_admin_id', 'update_admin_id'];
        $list = [];
        foreach ($columns as $name => $row) {
            if (in_array($name, $skip, true) || substr($name, -3) !== '_id') {
                continue;
            }
            $list[] = $name;
        }

        return $list;
    }

    /**
     * 值得做搜索的文本列（排除备注、时间、路径类）。
     *
     * @param array<string, array<string, mixed>> $columns
     * @return array<int, string>
     */
    private function textColumns(array $columns): array
    {
        $skip = ['id', 'remark', 'content', 'password', 'token'];
        $list = [];
        foreach ($columns as $name => $row) {
            $type = strtolower((string) ($row['Type'] ?? ''));
            if (strpos($type, 'varchar') !== 0 && strpos($type, 'char') !== 0) {
                continue;
            }
            if (in_array($name, $skip, true) || substr($name, -5) === '_time') {
                continue;
            }
            $list[] = $name;
        }

        return $list;
    }

    /**
     * 金额/数量列（合计用）。
     *
     * @param array<string, array<string, mixed>> $columns
     * @return array<int, string>
     */
    private function sumColumns(array $columns): array
    {
        $list = [];
        foreach ($columns as $name => $row) {
            $type = strtolower((string) ($row['Type'] ?? ''));
            $isMoney = strpos($type, 'decimal') === 0 || strpos($type, 'numeric') === 0;
            $isCount = preg_match('/quantity|qty|amount|price|total|count|num$/', $name) === 1;
            if ($isMoney || $isCount) {
                $list[] = $name;
            }
        }

        return $list;
    }

    /**
     * 状态列：字段名 status（或注释里带 {select} 的 tinyint）。
     *
     * @param array<string, array<string, mixed>> $columns
     */
    private function statusColumn(array $columns): ?string
    {
        if (isset($columns['status'])) {
            return 'status';
        }
        foreach ($columns as $name => $row) {
            $comment = (string) ($row['Comment'] ?? '');
            if (strpos($comment, '{select}') !== false && substr($name, -6) === '_state') {
                return $name;
            }
        }

        return null;
    }

    /**
     * 归属列（谁的客户/谁的客户经理）。
     *
     * @param array<string, array<string, mixed>> $columns
     */
    private function ownerColumn(array $columns): ?string
    {
        // 与生成器 BuildCurd::detectDataScope() 同一口径：owner_admin_id 优先，其次 admin_id
        foreach (['owner_admin_id', 'admin_id'] as $name) {
            if (isset($columns[$name])) {
                return $name;
            }
        }

        return null;
    }

    /**
     * 业务上应该做必填校验的列（服务端校验至少要把这些管起来）。
     *
     * 备注、说明、附件这类字段在库里也是 NOT NULL（生成器默认如此），但业务上天然选填。
     * 若把它们算进必填，助手会给「备注」加 require，员工填单时被迫写备注才算交差，
     * 这正是企业里用不起来的摩擦，所以这里按字段名直接排除。
     *
     * @param array<string, array<string, mixed>> $columns
     * @return array<int, string>
     */
    private function requiredColumns(array $columns): array
    {
        $skip = ['id', 'create_time', 'update_time', 'delete_time'];
        $optional = '/^(remark|remarks|note|notes|memo|comment|comments|description|desc|intro|summary|attachment|attachments|file|files|image|images)$/i';
        $list = [];
        foreach ($columns as $name => $row) {
            if (in_array($name, $skip, true) || preg_match($optional, (string) $name)) {
                continue;
            }
            if (strtoupper((string) ($row['Null'] ?? 'YES')) === 'NO' && ($row['Default'] ?? null) === null) {
                $list[] = $name;
            }
        }

        return $list;
    }

    /**
     * 整数型日期列：库里存秒数（bigint/int），表单提交日期文字，需要模型做双向转换。
     * 口径与生成器 BuildCurd::buildDateTransformModel() 一致，排除自动时间戳审计列。
     *
     * @param array<string, array<string, mixed>> $columns
     * @return array<int, string>
     */
    private function intDateColumns(array $columns): array
    {
        $skip = ['id', 'create_time', 'update_time', 'delete_time'];
        $list = [];
        foreach ($columns as $name => $row) {
            $type = strtolower((string) ($row['Type'] ?? ''));
            if (!preg_match('/^(tinyint|smallint|mediumint|int|bigint)\b/', $type)) {
                continue;
            }
            if (in_array($name, $skip, true)) {
                continue;
            }
            $comment = (string) ($row['Comment'] ?? '');
            $byName    = (bool) preg_match('/[_-](time|date)$/', $name);
            $byComment = (bool) preg_match('/\{(date|datetime|time|year|month)\}/', $comment);
            if ($byName || $byComment) {
                $list[] = $name;
            }
        }

        return $list;
    }

    /**
     * 控制器 buildExportColumns() 里按 date 类型导出的字段。
     *
     * @return array<int, string>
     */
    private function exportDateFields(string $controllerCode): array
    {
        if (!preg_match('/function\s+buildExportColumns\s*\([^)]*\)\s*\{.*?\n    \}/s', $controllerCode, $m)) {
            return [];
        }
        preg_match_all("/'field'\s*=>\s*'([a-zA-Z0-9_]+)'\s*,\s*'type'\s*=>\s*'date'/", $m[0], $mm);

        return array_values(array_unique($mm[1] ?? []));
    }

    /**
     * 字段名转驼峰（report_time => ReportTime），用于拼 get/set 方法名。
     */
    private function studly(string $field): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $field)));
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}