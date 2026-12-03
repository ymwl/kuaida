<?php

namespace app\admin\service;

use app\common\service\CacheService;
use think\facade\Db;
use tools\Hs;

/**
 * 「模型管理 → 生成页面」的落地实现
 *
 * 与命令行 curd 的区别：这里生成的 add/edit 是**薄壳**——视图里只有表单容器，
 * 字段控件由 app\service\FieldRenderService 在每次请求时按「字段管理」现渲染；
 * 列表列定义同样每次请求现算。所以生成之后：
 *   - 加字段、改字段名、换控件、调列表宽度 → 只改「字段管理」，页面不用重新生成；
 *   - 复杂业务（多表联查、自定义按钮、特殊保存）→ 直接手工改写生成的控制器，
 *     改写后的文件不会被后续生成覆盖（默认不覆盖已存在文件）。
 *
 * 文件放哪、叫什么，与命令行 `php think curd` 完全同一套规则（见 resolveNaming()），
 * 同一张表用哪条路产出都落在同一个位置，不会出现两套页面。
 */
class CrudPageService
{
    /**
     * 埋在每份产出文件里的归属标记
     *
     * 路径按命令行规则算，会落进 system/、auth/ 这些已有手写代码的目录，
     * 所以覆盖前必须认这句话：没有就当成手写文件，勾了「覆盖」也拒绝落盘。
     */
    const GENERATED_MARKER = '由「模型管理 → 生成页面」生成';

    /** 关联类控件：列表要靠 join 才能显示名称，薄壳页不自动处理，生成时给出提示 */
    const JOIN_FORMTYPES = [
        'lselect', 'lradio', 'aselect', 'aselectgroup', 'selectgroup',
        'lcheckbox', 'treecheckbox', 'popup_selection',
    ];

    /** 表单里没有意义的系统列，默认不勾「表单」 */
    const FORM_SKIP_FIELDS = ['id', 'create_time', 'update_time', 'delete_time'];

    /** 列表里没有意义的系统列，默认不勾「到表格」 */
    const LIST_SKIP_FIELDS = ['delete_time'];

    /**
     * 页面方案（只读）：给核对弹窗用
     *
     * @param string $table 表名，可含前缀
     * @return array
     */
    public function preview($table)
    {
        if (!is_dev_mode()) {
            throw new \Exception('「生成页面」仅在开发模式开放（.env 的 APP_DEV=1），当前站点已关闭');
        }
        $table   = $this->normalizeTable($table);
        $naming  = $this->resolveNaming($table);
        $targets = $this->targetFiles($naming);

        $modelRow = Db::name('system_model')->where('table', $table)->find();
        $title    = $modelRow && !empty($modelRow['name']) ? $modelRow['name'] : $this->tableComment($table);

        $fields = $this->fieldRows($table);
        $warnings = [];
        if (empty($fields)) {
            $warnings[] = '这张表还没有字段配置，请先到「字段管理」里点一次「更新字段」，或建表时保留字段注释里的标记。';
        }
        $fieldList = [];
        foreach ($fields as $row) {
            $formtype = trim((string) $row['formtype']);
            $isJoin   = in_array($formtype, self::JOIN_FORMTYPES, true);
            if ($isJoin) {
                $warnings[] = '字段「' . $row['field'] . '」是关联类控件（' . $formtype . '），列表需手工加关联查询，本次生成只把它放进表单。';
            }
            $fieldList[] = [
                'field'    => (string) $row['field'],
                'name'     => (string) ($row['xsname'] !== '' ? $row['xsname'] : $row['name']),
                'type'     => (string) $row['type'],
                'formtype' => $formtype,
                'is_key'   => (int) $row['is_key'] === 1,
                'is_join'  => $isJoin,
                'list'     => (int) $row['list'] === 1 && !in_array($row['field'], self::LIST_SKIP_FIELDS, true) && !$isJoin,
                'form'     => (int) $row['form'] === 1 && !in_array($row['field'], self::FORM_SKIP_FIELDS, true),
                'search'   => (int) $row['search'] === 1,
            ];
        }

        $files = [];
        $handwritten = [];
        foreach ($targets as $type => $path) {
            $rel = $this->shortPath($path);
            if (!is_file($path)) {
                $badge = ['text' => '新建', 'color' => 'layui-bg-green'];
            } elseif ($this->isGeneratedFile($path)) {
                $badge = ['text' => '生成过', 'color' => 'layui-bg-orange'];
            } else {
                // 撞上手写代码了：点确定也会被 assertTargetsWritable() 拦住，这里先说清楚
                $badge = ['text' => '手写文件', 'color' => 'layui-bg-red'];
                $handwritten[] = $rel;
            }
            $files[] = [
                'type'   => $type,
                'path'   => $rel,
                'exists' => is_file($path),
                'badge'  => $badge,
            ];
        }
        if (!empty($handwritten)) {
            $warnings[] = '下列文件已存在且是手写代码，本工具不会覆盖（点确定会被拦下）：' . implode('、', $handwritten)
                . '。要改这个页面请直接在原文件上改；确实要用快搭接管这张表，先手工处理掉那些文件。';
        }

        return [
            'table'           => $table,
            'title'           => $title,
            'href'            => $naming['href'],
            'controller_path' => $this->shortPath($targets['controller']),
            'fields'          => $fieldList,
            'files'           => $files,
            'warnings'        => array_values(array_unique($warnings)),
            'menus'           => $this->menuOptions(),
        ];
    }

    /**
     * 落盘：先按核对结果写字段配置，再写页面文件，最后登记菜单与权限节点
     *
     * @param string $table   表名，可含前缀
     * @param array  $options 核对弹窗提交的内容
     * @return array
     * @throws \Exception
     */
    public function generate($table, array $options)
    {
        if (!is_dev_mode()) {
            throw new \Exception('「生成页面」仅在开发模式开放（.env 的 APP_DEV=1），当前站点已关闭');
        }
        $table  = $this->normalizeTable($table);
        $naming = $this->resolveNaming($table);
        $href   = $naming['href'];

        if (empty($this->fieldRows($table))) {
            throw new \Exception('这张表还没有字段配置，请先到「字段管理」里点一次「更新字段」');
        }

        // 1. 冲突检查放在写库之前：勾了不覆盖就直接停，别先把字段开关改了
        $targets = $this->targetFiles($naming);
        $this->assertTargetsWritable($targets, !empty($options['overwrite']));

        // 2. 按核对结果落字段配置：列表/表单/搜索三开关
        $this->saveFieldOptions($table, isset($options['fields']) ? (array) $options['fields'] : []);

        // 3. 写页面文件
        $title    = $this->pageTitle($table);
        $contents = [
            'controller' => $this->controllerCode($naming, $title),
            'model'      => $this->modelCode($naming, $table),
            'index'      => $this->indexView($href),
            'form'       => $this->formView(),
            'edit'       => $this->formView(),
            'js'         => $this->jsCode($href),
        ];
        $written = [];
        foreach ($contents as $type => $code) {
            $path = $targets[$type];
            $this->makeDir(dirname($path));
            if (file_put_contents($path, $code) === false) {
                throw new \Exception('写入失败：' . $this->shortPath($path));
            }
            $written[] = $this->shortPath($path);
        }

        // 4. 登记菜单与权限节点（不登记的话，非超管打开页面会被「没有权限节点」拦住）
        $menuTitle = trim((string) ($options['menu_title'] ?? '')) ?: $title;
        $parentId  = (int) ($options['menu_parent'] ?? 0);
        $menuInfo  = $this->registerMenu($href, $menuTitle, $parentId);

        CacheService::instance()->clearAuthCache();

        return [
            'href'   => $href,
            'title'  => $title,
            'files'  => $written,
            'menu'   => $menuInfo,
            'url'    => str_replace('.', '/', $href) . '/index',
        ];
    }

    // =====================================================================
    // 字段与表信息
    // =====================================================================

    /**
     * 表名归一：剥掉库前缀，并校验是合法标识符
     *
     * @param string $table
     * @return string
     * @throws \Exception
     */
    protected function normalizeTable($table)
    {
        $table  = trim((string) $table);
        $prefix = function_exists('getDataBaseConfig') ? (string) getDataBaseConfig('prefix') : '';
        if ($prefix !== '' && strpos($table, $prefix) === 0) {
            $table = substr($table, strlen($prefix));
        }
        if ($table === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $table)) {
            throw new \Exception('表名不合法：' . $table);
        }
        return $table;
    }

    /**
     * 表注释（system_model.name 为空时兜底）
     *
     * @param string $table
     * @return string
     */
    protected function tableComment($table)
    {
        $prefix = (string) getDataBaseConfig('prefix');
        $row = Db::query(
            'select TABLE_COMMENT as name from information_schema.tables where table_schema=? and TABLE_NAME=?',
            [getDataBaseConfig('database'), $prefix . $table]
        );
        $name = $row ? (string) $row[0]['name'] : '';
        return $name !== '' ? $name : $table;
    }

    /**
     * 页面标题：优先表注释，其次是表名
     *
     * @param string $table
     * @return string
     */
    protected function pageTitle($table)
    {
        $modelRow = Db::name('system_model')->where('table', $table)->find();
        if ($modelRow && !empty($modelRow['name'])) {
            return (string) $modelRow['name'];
        }
        return $this->tableComment($table);
    }

    /**
     * 当前表全部字段配置，按「字段管理」里的显示顺序
     *
     * @param string $table
     * @return array
     */
    protected function fieldRows($table)
    {
        return Db::name('system_field')
            ->where('table', $table)
            ->order('sort ASC,id ASC')
            ->select()->toArray();
    }

    /**
     * 把核对弹窗里的三开关写回 system_field（只写这三个开关，不碰控件类型等其它配置）
     *
     * @param string $table
     * @param array  $fields 形如 ['name' => ['list' => 1, 'form' => 1, 'search' => 0], ...]
     */
    protected function saveFieldOptions($table, array $fields)
    {
        if (empty($fields)) {
            return;
        }
        $allow = Db::name('system_field')->where('table', $table)->column('field');
        foreach ($fields as $field => $opts) {
            if (!in_array($field, $allow, true)) {
                continue;
            }
            Db::name('system_field')->where('table', $table)->where('field', $field)->update([
                'list'        => !empty($opts['list']) ? 1 : 0,
                'form'        => !empty($opts['form']) ? 1 : 0,
                'search'      => !empty($opts['search']) ? 1 : 0,
                'update_time' => time(),
            ]);
        }
    }

    // =====================================================================
    // 文件路径与模板
    // =====================================================================

    /**
     * 按表名算出这一页该放哪、叫什么（与命令行 curd 同一套规则）
     *
     * 规则抄自 app/admin/command/Curd/BuildCurd.php（setTable 的默认控制器名 + buildViewJsUrl）：
     *   - 表名第一段当控制器目录，其余拼驼峰类名（system_zone_uploadfile → system/ZoneUploadfile）；
     *   - 只有一段就放控制器根目录（category → Category，地址不带点）；
     *   - 视图目录与 JS 文件名取地址里的那一段（system/zone_uploadfile）；
     *   - 模型平铺在 app/admin/model 下，类名是整张表转驼峰（SystemZoneUploadfile）。
     *
     * 只有一个例外：插件表 addon_{插件}_{业务} 按插件惯例落进插件自己的目录
     * （addon_source_goods → source/Goods，模型也进 model/source/），
     * 不然文件挂在公共名下进不了 addons/{name}/file_map.json，打包发版就会漏文件。
     *
     * @param string $table 已剥过库前缀的表名
     * @return array
     */
    protected function resolveNaming($table)
    {
        $parts    = explode('_', $table);
        $module   = '';
        $modelDir = '';
        if (count($parts) > 2 && $parts[0] === 'addon') {
            array_shift($parts);
            $module   = array_shift($parts);
            $modelDir = $module;
        } elseif (count($parts) > 1) {
            $module = array_shift($parts);
        }

        $class = '';
        foreach ($parts as $part) {
            $class .= ucfirst($part);
        }
        // 地址段、视图目录名、JS 文件名都走命令行的算法，保证两边算出来完全一致
        $segment = ltrim(Hs::humpToLine(lcfirst($class)), '_');

        return [
            'module'        => $module,
            'class'         => $class,
            'segment'       => $segment,
            'href'          => $module === '' ? $segment : $module . '.' . $segment,
            'view_dir'      => $module === '' ? $segment : $module . '/' . $segment,
            'model_class'   => $modelDir === '' ? ucfirst(Hs::lineToHump($table)) : $class,
            'model_dir'     => $modelDir,
            'controller_ns' => $module === '' ? '' : '\\' . $module,
            'model_ns'      => $modelDir === '' ? '' : '\\' . $modelDir,
        ];
    }

    /**
     * 产出文件的绝对路径（add/edit 共用同一套薄壳表单模板，故写两份）
     *
     * @param array $naming resolveNaming() 的结果
     * @return array
     */
    protected function targetFiles(array $naming)
    {
        $root = root_path();
        $dir  = function ($seg) {
            return $seg === '' ? '' : str_replace('/', DIRECTORY_SEPARATOR, $seg) . DIRECTORY_SEPARATOR;
        };
        $app = $root . 'app' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR;
        return [
            'controller' => $app . 'controller' . DIRECTORY_SEPARATOR . $dir($naming['module']) . $naming['class'] . '.php',
            'model'      => $app . 'model' . DIRECTORY_SEPARATOR . $dir($naming['model_dir']) . $naming['model_class'] . '.php',
            'index'      => $app . 'view' . DIRECTORY_SEPARATOR . $dir($naming['view_dir']) . 'index.html',
            'form'       => $app . 'view' . DIRECTORY_SEPARATOR . $dir($naming['view_dir']) . 'add.html',
            'edit'       => $app . 'view' . DIRECTORY_SEPARATOR . $dir($naming['view_dir']) . 'edit.html',
            'js'         => $root . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR . 'admin'
                . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . $dir($naming['module']) . $naming['segment'] . '.js',
        ];
    }

    /**
     * 落盘前的归属闸门：手写文件永远不碰，本工具生成过的文件要勾「覆盖」才重写
     *
     * @param array $targets
     * @param bool  $overwrite
     * @throws \Exception
     */
    protected function assertTargetsWritable(array $targets, $overwrite)
    {
        $handwritten = [];
        $generated   = [];
        foreach ($targets as $path) {
            if (!is_file($path)) {
                continue;
            }
            if ($this->isGeneratedFile($path)) {
                $generated[] = $this->shortPath($path);
            } else {
                $handwritten[] = $this->shortPath($path);
            }
        }
        if (!empty($handwritten)) {
            throw new \Exception('下列文件已存在且不是本工具生成的（手写代码），已拒绝生成以免误删，请直接改那些文件：' . implode('、', $handwritten));
        }
        if (!empty($generated) && !$overwrite) {
            throw new \Exception('下列文件已生成过，勾选「覆盖已生成文件」后再生成：' . implode('、', $generated));
        }
    }

    /**
     * 这份文件是不是本工具产出的：认文件开头的归属标记
     *
     * @param string $path
     * @return bool
     */
    protected function isGeneratedFile($path)
    {
        $head = @file_get_contents($path, false, null, 0, 2048);
        return is_string($head) && strpos($head, self::GENERATED_MARKER) !== false;
    }

    /**
     * 相对项目根的路径，分隔符统一成 /（弹窗里好看，提示语也好复制）
     *
     * @param string $path
     * @return string
     */
    protected function shortPath($path)
    {
        return str_replace('\\', '/', str_replace(root_path(), '', $path));
    }

    /**
     * 目录不存在就建
     *
     * @param string $dir
     * @throws \Exception
     */
    protected function makeDir($dir)
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \Exception('目录创建失败：' . $dir);
        }
    }

    /**
     * 控制器模板：只声明表，没有任何字段代码
     *
     * @param array  $naming resolveNaming() 的结果
     * @param string $title
     * @return string
     */
    protected function controllerCode(array $naming, $title)
    {
        $tpl = <<<'TPL'
<?php

namespace app\admin\controller{{NS}};

use app\admin\traits\ThinCurd;
use app\common\controller\AdminController;
use think\App;

/**
 * {{TITLE}}
 *
 * 由「模型管理 → 生成页面」生成。字段显示与控件全部来自「字段管理」，
 * 加字段、换控件只改字段配置，本文件不用重新生成；
 * 需要复杂业务时直接改这里，重新生成时勾掉「覆盖」即可保留改动。
 */
class {{CLASS}} extends AdminController
{
    use ThinCurd;

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new {{MODEL_FQN}}();
    }
}
TPL;
        return str_replace(
            ['{{NS}}', '{{TITLE}}', '{{CLASS}}', '{{MODEL_FQN}}'],
            [
                $naming['controller_ns'],
                $title,
                $naming['class'],
                // 模型平铺时没有子目录，这里拼成完整类名，避免出现 model\Model 粘成 modelModel
                '\\app\\admin\\model' . $naming['model_ns'] . '\\' . $naming['model_class'],
            ],
            $tpl
        );
    }

    /**
     * 模型模板：只声明表名，被软删除的表才声明 delete_time
     *
     * @param array  $naming resolveNaming() 的结果
     * @param string $table
     * @return string
     */
    protected function modelCode(array $naming, $table)
    {
        $hasDeleteTime = Db::name('system_field')
            ->where('table', $table)
            ->where('field', 'delete_time')
            ->count() > 0;
        $deleteLine = $hasDeleteTime ? "\n    protected \$deleteTime = 'delete_time';\n" : '';

        $tpl = <<<'TPL'
<?php

namespace app\admin\model{{NS}};

use app\common\model\TimeModel;

/**
 * {{TITLE}}
 *
 * 由「模型管理 → 生成页面」生成，只声明表名；
 * 需要关联查询、字段处理时在这里加，生成页面不受影响。
 */
class {{CLASS}} extends TimeModel
{
    protected $name = "{{TABLE}}";
{{DELETE}}
}
TPL;
        return str_replace(
            ['{{NS}}', '{{TITLE}}', '{{CLASS}}', '{{TABLE}}', '{{DELETE}}'],
            [$naming['model_ns'], $this->pageTitle($table), $naming['model_class'], $table, $deleteLine],
            $tpl
        );
    }

    /**
     * 列表视图：只有一个表格容器 + 列定义
     *
     * @param string $href
     * @return string
     */
    protected function indexView($href)
    {
        $tpl = <<<'TPL'
<div class="layuimini-container">
    <div class="layuimini-main">
        <table id="currentTable" class="layui-table layui-hide"
               data-auth-add="{:auth('{{HREF}}/add')}"
               data-auth-edit="{:auth('{{HREF}}/edit')}"
               data-auth-delete="{:auth('{{HREF}}/delete')}"
               data-auth-export="{:auth('{{HREF}}/export')}"
               lay-filter="currentTable">
        </table>
    </div>
</div>
<script>
    // 列定义由控制器按「字段管理」实时算出，改字段后刷新本页即可，不用重新生成
    window.PAGE_COLS = {$pageCols|raw};
</script>
TPL;
        return '<!-- ' . self::GENERATED_MARKER . '：改字段请去「字段管理」，本页可安全重新生成 -->' . "\n"
            . str_replace('{{HREF}}', $href, $tpl);
    }

    /**
     * 表单视图（add/edit 共用）：只有一个容器，控件由控制器渲染进来
     *
     * @return string
     */
    protected function formView()
    {
        $tpl = <<<'TPL'
<div class="layuimini-container">
    <form id="app-form" class="layui-form layuimini-form layui-form-pane" method="post">
        {$formHtml|raw}
        <div class="hr-line"></div>
        <div class="layui-form-item text-center">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit>{:fy('Confirm')}</button>
            <button type="reset" class="layui-btn layui-btn-primary layui-btn-sm">{:fy('Reset')}</button>
        </div>
    </form>
</div>
TPL;
        return '<!-- ' . self::GENERATED_MARKER . '：表单控件由「字段管理」实时渲染，本页可安全重新生成 -->' . "\n" . $tpl;
    }

    /**
     * 页面 JS：列定义取页面上内联的 window.PAGE_COLS
     *
     * @param string $href
     * @return string
     */
    protected function jsCode($href)
    {
        $tpl = <<<'TPL'
define(["jquery", "easy-admin"], function ($, ea) {

    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: '{{HREF}}/index',
        add_url: '{{HREF}}/add',
        edit_url: '{{HREF}}/edit',
        delete_url: '{{HREF}}/delete',
        export_url: '{{HREF}}/export',
        modify_url: '{{HREF}}/modify'
    };

    var Controller = {

        index: function () {
            // 列定义来自「字段管理」，这里只补勾选框和操作列
            var cols = [{type: 'checkbox'}].concat(window.PAGE_COLS || []);
            cols.push({
                width: 150,
                title: '操作',
                templet: ea.table.tool,
                operat: ['edit', 'delete'],
                fixed: 'right'
            });
            ea.table.render({
                init: init,
                limit: CONFIG.ADMINPAGESIZE,
                toolbar: ['refresh', 'add', 'delete', 'export'],
                cols: [cols]
            });
            // 开关列也是「字段管理」配出来的：按列存在的开关逐个绑，新增开关字段不用改本文件
            $.each(cols, function (i, col) {
                if (col && col.templet === 'ea.table.switch' && col.field) {
                    ea.table.listenSwitch({filter: col.field, url: init.modify_url});
                }
            });
            ea.listen();
        },
        add: function () {
            ea.listen();
        },
        edit: function () {
            ea.listen();
        }
    };
    return Controller;
});
TPL;
        return '// ' . self::GENERATED_MARKER . '：列定义来自「字段管理」，本文件可安全重新生成' . "\n"
            . str_replace('{{HREF}}', $href, $tpl);
    }

    // =====================================================================
    // 菜单与权限节点
    // =====================================================================

    /**
     * 父级菜单下拉选项（只列能显示在左侧的菜单）
     *
     * @return array
     */
    protected function menuOptions()
    {
        $rows = Db::name('auth_rule')
            ->where('menustatus', 1)
            ->order('pid ASC,sort ASC')
            ->field('id,pid,title,href')
            ->select()->toArray();
        $byId = [];
        foreach ($rows as $row) {
            $byId[$row['id']] = $row;
        }
        $options = [['id' => 0, 'title' => '新建一级菜单「业务管理」']];
        foreach ($rows as $row) {
            $level = 0;
            $pid   = $row['pid'];
            while ($pid && isset($byId[$pid]) && $level < 3) {
                $level++;
                $pid = $byId[$pid]['pid'];
            }
            $options[] = [
                'id'    => (int) $row['id'],
                'title' => str_repeat('　', $level) . $row['title'] . '（' . $row['href'] . '）',
            ];
        }
        return $options;
    }

    /**
     * 登记菜单与权限节点，重复生成只更新不重复插入
     *
     * @param string $href       页面地址前缀，如 system.zone_uploadfile
     * @param string $title      菜单名
     * @param int    $parentId   父级菜单 ID；0 表示挂到一级菜单「业务管理」
     * @return array
     */
    protected function registerMenu($href, $title, $parentId)
    {
        if ($parentId === 0) {
            $parentId = $this->ensureBusinessMenu();
        } else {
            $parent = Db::name('auth_rule')->where('id', $parentId)->find();
            if (empty($parent)) {
                throw new \Exception('选择的父级菜单不存在，请重新选择');
            }
        }

        $menuHref = $href . '/index';
        $menuId   = Db::name('auth_rule')->where('href', $menuHref)->value('id');
        $sort     = (int) Db::name('auth_rule')->where('pid', $parentId)->max('sort') + 10;
        $menuData = [
            'pid'        => $parentId,
            'href'       => $menuHref,
            'title'      => $title,
            'type'       => 1,
            'status'     => 1,
            'authopen'   => 1,
            'menustatus' => 1,
            'sort'       => $sort,
            'update_time' => time(),
        ];
        if ($menuId) {
            Db::name('auth_rule')->where('id', $menuId)->update($menuData);
        } else {
            $menuData['create_time'] = time();
            $menuId = Db::name('auth_rule')->insertGetId($menuData);
        }

        // 权限节点：不开菜单显示，只做权限判定
        $nodes = [
            'add'    => '添加',
            'edit'   => '编辑',
            'delete' => '删除',
            'export' => '导出',
            'modify' => '属性修改',
        ];
        $nodeIds = [];
        foreach ($nodes as $action => $nodeTitle) {
            $nodeHref = $href . '/' . $action;
            $row = Db::name('auth_rule')->where('href', $nodeHref)->find();
            $data = [
                'pid'        => $menuId,
                'href'       => $nodeHref,
                'title'      => $nodeTitle,
                'type'       => 1,
                'status'     => 1,
                'authopen'   => 1,
                'menustatus' => 0,
                'sort'       => 0,
                'update_time' => time(),
            ];
            if ($row) {
                Db::name('auth_rule')->where('id', $row['id'])->update($data);
                $nodeIds[$action] = (int) $row['id'];
            } else {
                $data['create_time'] = time();
                $nodeIds[$action] = (int) Db::name('auth_rule')->insertGetId($data);
            }
        }

        return [
            'menu_id'   => (int) $menuId,
            'parent_id' => $parentId,
            'nodes'     => $nodeIds,
        ];
    }

    /**
     * 一级菜单「业务管理」：没有就建，有就直接用
     *
     * @return int
     */
    protected function ensureBusinessMenu()
    {
        $id = Db::name('auth_rule')->where('href', 'business')->where('pid', 0)->value('id');
        if ($id) {
            return (int) $id;
        }
        return (int) Db::name('auth_rule')->insertGetId([
            'pid'        => 0,
            'href'       => 'business',
            'title'      => '业务管理',
            'icon'       => 'fa fa-cubes',
            'type'       => 1,
            'status'     => 1,
            'authopen'   => 0,
            'menustatus' => 1,
            'sort'       => 90,
            'create_time' => time(),
            'update_time' => time(),
        ]);
    }
}
