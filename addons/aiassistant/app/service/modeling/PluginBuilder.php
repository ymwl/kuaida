<?php

declare(strict_types=1);

namespace app\service\modeling;

use think\facade\Db;

/**
 * 插件形态组装器。
 *
 * 把 BuildCurd 的产物（app/、public/ 下的绝对路径 => 内容）重定向到
 * addons/{plugin}/ 目录，并补齐 think8-addons 插件骨架文件，使生成的模块
 * 可直接在后台「插件管理」中一键安装 / 卸载。
 *
 * 目录约定（与框架 AddonLifecycle 对齐）：
 *   - addons/{plugin}/app/    → 安装时整体移动到项目 app/（命名空间 app\... 不变）
 *   - addons/{plugin}/public/ → 安装时整体移动到项目 public/
 *   - info.json / Plugin.php / menu.php / install.sql / uninstall.sql
 *   - 带前台页面时另出 config.php + config.html（伪静态可在后台插件设置里改）
 *
 * 数据表命名须为 addon_{plugin} 或 addon_{plugin}_*，install.sql 使用 ymwl_ 占位前缀，
 * 实际安装时由 AddonLifecycle 替换为本项目真实前缀。
 */
class PluginBuilder
{
    private string $dir;

    public function __construct(
        private string $plugin,
        private string $title,
        private string $description = '',
        private string $icon = 'fa fa-cubes',
    ) {
        $this->dir = root_path() . 'addons' . DIRECTORY_SEPARATOR . $plugin . DIRECTORY_SEPARATOR;
    }

    /**
     * @param array<string,string> $crudFiles BuildCurd 渲染产物：绝对路径 => 内容
     * @param array<string,string> $frontPages 归一化后的伪静态规则：对外地址 => 插件/控制器/操作
     * @return array<string,string> 插件全部文件：绝对路径 => 内容
     */
    public function build(string $table, array $crudFiles, array $frontPages = []): array
    {
        $files = [];
        $root  = $this->normalize(rtrim(root_path(), '/\\')) . '/';

        foreach ($crudFiles as $abs => $content) {
            $rel = $this->normalize((string)$abs);
            if (str_starts_with($rel, $root)) {
                $rel = substr($rel, strlen($root));
            }
            $files[$this->path($rel)] = $content;
        }

        $files[$this->path('info.json')]     = $this->infoJson();
        $files[$this->path('Plugin.php')]    = $this->pluginPhp();
        $files[$this->path('menu.php')]      = $this->menuPhp($this->menuHref($crudFiles));
        $files[$this->path('install.sql')]   = $this->installSql($table);
        $files[$this->path('uninstall.sql')] = $this->uninstallSql($table);

        foreach ($this->frontConfigFiles($frontPages) as $rel => $content) {
            $files[$this->path($rel)] = $content;
        }

        return $files;
    }

    /**
     * 只有带前台页面的插件才产出配置入口（config.php + config.html）。
     *
     * 判据两条，命中其一即可：本次生成声明了前台页面（$frontPages 非空），
     * 或插件包里已经有前台控制器（addons/{plugin}/controller/*.php）。
     * 纯后台插件多一个空设置页只会让管理员困惑，所以不产出。
     *
     * 已存在的文件一律不覆盖：config.php 里可能有使用者手工填的规则，
     * 覆盖等于把已生效的伪静态冲掉（此外 apply 阶段还会按文件冲突整批拒绝）。
     *
     * @param array<string,string> $frontPages
     * @return array<string,string>
     */
    private function frontConfigFiles(array $frontPages): array
    {
        if ($frontPages === [] && !$this->hasFrontController()) {
            return [];
        }

        $files = [];
        if (!is_file($this->path('config.php'))) {
            $files['config.php'] = $this->configPhp($frontPages);
        }
        if (!is_file($this->path('config.html'))) {
            $files['config.html'] = $this->configHtml();
        }

        return $files;
    }

    /**
     * 插件包里是否已有前台控制器（插件前台代码放 addons/{plugin}/controller/，安装时不移动）。
     */
    private function hasFrontController(): bool
    {
        $dir = $this->dir . 'controller';
        if (!is_dir($dir)) {
            return false;
        }

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            if (is_file((string)$file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 生成 config.php：只放一个 rewrite 项，规则来自前台页面清单。
     * 伪静态值必须是「插件/控制器/操作」三段（框架按 / 只取三段注册）。
     *
     * @param array<string,string> $frontPages
     */
    private function configPhp(array $frontPages): string
    {
        // rule / msg / ok / extend 是设置页模板会读取的键，必须写全：
        // Addon::config() 只给 value 做 default 兜底，不会补这些键，缺了会刷 Undefined array key 警告。
        $config = [
            'rewrite' => [
                'title'   => '伪静态',
                'type'    => 'array',
                'value'   => $frontPages,
                'rule'    => '',
                'msg'     => '',
                'tip'     => '键填对外访问地址，可用 <参数名> 占位（如 /trace/<code>）；'
                    . '值填 插件/控制器/操作（如 source/index/query）。'
                    . '占位符多的规则排在前面；保存设置或启用插件后才生效，'
                    . '未命中的地址自动回退 /addons/插件/控制器/操作。',
                'ok'      => '',
                'extend'  => '',
            ],
        ];

        return "<?php\n\n/**\n * 插件配置项（后台「插件管理 → 设置」），保存时会整体回写本文件。\n"
            . " * rewrite：键 = 对外访问地址，值 = 插件/控制器/操作；留空表示不使用短地址。\n */\n"
            . 'return ' . var_export($config, true) . ";\n";
    }

    /**
     * 生成 config.html：宿主默认模板自 2026-11-29 起已能通用渲染各类配置项，
     * 这里仍自带一份，是为了把 rewrite 的表头换成「对外地址 / 控制器操作」并附规则说明与冲突提示；
     * 结构与 addons/source/config.html 同源。
     *
     * 转义：模板引擎 default_filter 就是 htmlentities，{$变量} 已自动转义一次，
     * 值不加 |htmlentities（会双重转义）；extend 是整段 HTML 属性，必须 |raw 原样输出。
     */
    private function configHtml(): string
    {
        return <<<'HTML'
<div class="layuimini-container">
    <script>
        window.Form = window.Form || {};
        window.Form.config = window.Form.config || {};
        if (!window.Form.config.fieldlisttpl) {
            window.Form.config.fieldlisttpl = '<tr>' +
                '<td><input type="text" name="<%=name%>[<%=index%>][key]" class="layui-input" value="<%=row.key||\'\'%>" placeholder="对外地址，如 /query" /></td>' +
                '<td><input type="text" name="<%=name%>[<%=index%>][value]" class="layui-input" value="<%=row.value||\'\'%>" placeholder="插件/控制器/操作，如 demo/index/query" /></td>' +
                '<td><span class="layui-btn layui-btn-danger layui-btn-xs btn-remove"><i class="fa fa-times"></i></span> ' +
                '<span class="layui-btn layui-btn-primary layui-btn-xs btn-dragsort"><i class="fa fa-arrows"></i></span></td>' +
                '</tr>';
        }
    </script>
    <form id="app-form" class="layui-form layuimini-form layui-form-pane">

        {foreach name="$formData" id="item" key="key"}
            <div class="layui-form-item">
                <label class="layui-form-label">{$item.title}</label>
                <div class="layui-input-block">
            {switch $item.type}
                {case string|text}
                    <input {$item.extend|raw} type="text" name="row[{$key}]" value="{$item.value}" class="layui-input" lay-verify="{$item.rule}" lay-reqText="{$item.tip}" />
                {/case}
                {case number}
                    <input {$item.extend|raw} type="number" step="any" name="row[{$key}]" value="{$item.value}" class="layui-input" lay-verify="{$item.rule}" lay-reqText="{$item.tip}" />
                {/case}
                {case textarea}
                    <textarea {$item.extend|raw} name="row[{$key}]" class="layui-textarea" rows="4" lay-verify="{$item.rule}">{$item.value}</textarea>
                {/case}
                {case switch}
                    <input type="hidden" name="row[{$key}]" value="0" />
                    <input {$item.extend|raw} type="checkbox" name="row[{$key}]" value="1" lay-skin="switch" lay-text="开启|关闭" {if $item.value == '1'}checked{/if} />
                {/case}
                {case select}
                    <select {$item.extend|raw} name="row[{$key}]" lay-search>
                        {foreach name="$item.options" id="optitle" key="opval"}
                            {if $opval == $item.value}
                            <option value="{$opval}" selected>{$optitle}</option>
                            {else /}
                            <option value="{$opval}">{$optitle}</option>
                            {/if}
                        {/foreach}
                    </select>
                {/case}
                {case radio}
                    {foreach name="$item.options" id="optitle" key="opval"}
                    <input {$item.extend|raw} type="radio" name="row[{$key}]" value="{$opval}" title="{$optitle}" {if $opval == $item.value}checked{/if}>
                    {/foreach}
                {/case}
                {case array}
                    <table class="layui-table fieldlist" data-name="row[{$key}]" lay-skin="nob" lay-size="sm">
                        <tr>
                            {if $key=='rewrite'}
                            <th>对外地址</th>
                            <th>控制器/操作</th>
                            {else /}
                            <th>键</th>
                            <th>值</th>
                            {/if}
                            <th>操作</th>
                        </tr>
                        <tr>
                            <td colspan="3"> <a href="javascript:;" class="layui-btn layui-btn-success layui-btn-xs btn-append"><i
                                    class="fa fa-plus"></i>添加</a></td>
                        </tr>
                    </table>
                    <textarea name="row[{$key}]" class="hide"><?php echo htmlspecialchars(json_encode(is_array($item['value']) ? $item['value'] : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');?></textarea>
                    {if $key=='rewrite'}
                    <div class="layui-form-mid layui-word-aux" style="line-height:20px;">
                        规则说明：<b>对外地址</b> 填访问路径，可用 &lt;参数名&gt; 占位（如 <code>/trace/&lt;code&gt;</code>）；
                        <b>控制器/操作</b> 填 <code>插件/控制器/操作</code> 三段（如 <code>demo/index/query</code>）。
                        占位符多的规则请排在前面；保存或启用插件后才生效，未命中的地址自动回退 <code>/addons/插件/控制器/操作</code>。
                    </div>
                    {if !empty($rewrite_conflicts)}
                    <div class="layui-form-mid" style="line-height:22px;color:#FF5722;">
                        <b>以下伪静态地址已存在，已被其它插件占用：</b><br>
                        {volist name="rewrite_conflicts" id="conflict"}
                        · <code>{$conflict.rule}</code> —— 已被插件【{$conflict.owner_text}】占用<br>
                        {/volist}
                        保存或启用本插件时将被拦截，请更换本插件的地址，或先修改上述插件的伪静态规则。
                    </div>
                    {/if}
                    {/if}
                {/case}
                {default /}<?php echo is_array($item['value']) ? htmlspecialchars(json_encode($item['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') : htmlspecialchars((string)$item['value'], ENT_QUOTES, 'UTF-8');?>
            {/switch}
                    {notempty name="item.tip"}
                    <div class="layui-form-mid layui-word-aux">{$item.tip}</div>
                    {/notempty}
                </div>
            </div>
        {/foreach}

        <div class="hr-line"></div>
        <div class="layui-form-item text-center">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit>{:fy('Confirm')}</button>
            <button type="reset" class="layui-btn layui-btn-primary layui-btn-sm">{:fy('Reset')}</button>
        </div>

    </form>
</div>
HTML;
    }

    /**
     * 由 BuildCurd 的视图路径反推后台菜单 href（点分路径段，如 crm.contract）。
     *
     * @param array<string,string> $crudFiles
     */
    private function menuHref(array $crudFiles): string
    {
        foreach (array_keys($crudFiles) as $abs) {
            if (preg_match('#/app/admin/view/(.+)/index\.html$#', $this->normalize((string)$abs), $m)) {
                return str_replace('/', '.', $m[1]);
            }
        }

        return $this->plugin;
    }

    private function infoJson(): string
    {
        return json_encode([
            'name'        => $this->plugin,
            'title'       => $this->title,
            'description' => $this->description,
            'website'     => 'http://www.laikephp.com/',
            'status'      => 0,
            'is_admin'    => '0',
            'is_index'    => '0',
            'install'     => 0,
            'author'      => '',
            'version'     => '1.0.0',
            'build'       => date('Y-m-d H:i:s'),
            'is_set'      => 0,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    private function pluginPhp(): string
    {
        $plugin = $this->plugin;
        $title  = $this->title;

        return <<<PHP
<?php
namespace addons\\{$plugin};

use think\\Addons;

/**
 * {$title}
 */
class Plugin extends Addons
{
    public function install()
    {
        return true;
    }

    public function uninstall()
    {
        return true;
    }

    public function enabled()
    {
        return true;
    }

    public function disabled()
    {
        return true;
    }
}
PHP;
    }

    private function menuPhp(string $href): string
    {
        $common = ['type' => 1, 'status' => 1, 'authopen' => 1];

        $menu = [[
            'pid'        => 0,
            'href'       => $this->plugin,
            'title'      => $this->title,
            'icon'       => $this->icon,
            'type'       => 1,
            'status'     => 1,
            'authopen'   => 1,
            'menustatus' => 1,
            'sort'       => 99,
            'sublist'    => [[
                'href'       => $href . '/index',
                'title'      => $this->title,
                'icon'       => $this->icon,
                'type'       => 1,
                'status'     => 1,
                'authopen'   => 1,
                'menustatus' => 1,
                'sort'       => 0,
                'sublist'    => [
                    array_merge($common, ['href' => $href . '/add',    'title' => '添加', 'icon' => 'fa fa-plus',    'menustatus' => 0, 'sort' => 50]),
                    array_merge($common, ['href' => $href . '/edit',   'title' => '编辑', 'icon' => 'fa fa-pencil',  'menustatus' => 0, 'sort' => 50]),
                    array_merge($common, ['href' => $href . '/delete', 'title' => '删除', 'icon' => 'fa fa-trash',   'menustatus' => 0, 'sort' => 50]),
                ],
            ]],
        ]];

        return "<?php\n\n/**\n * 插件后台菜单配置（安装时写入 ymwl_auth_rule，卸载时按 plugin 清理）\n */\nreturn " . var_export($menu, true) . ";\n";
    }

    /**
     * 由在线表结构生成安装 SQL（CREATE TABLE IF NOT EXISTS，登录用 ymwl_ 占位前缀）。
     */
    private function installSql(string $table): string
    {
        $prefix = (string)config('database.connections.mysql.prefix');
        $ddl    = '';

        try {
            $rows = Db::query("SHOW CREATE TABLE `{$prefix}{$table}`");
            $ddl  = (string)($rows[0]['Create Table'] ?? '');
        } catch (\Throwable $e) {
            $ddl = '';
        }

        if ($ddl === '') {
            return "-- 未能读取表 {$prefix}{$table} 的结构，请手动补充\n";
        }

        $ddl = preg_replace('/\sAUTO_INCREMENT=\d+/i', '', $ddl, 1);
        $ddl = preg_replace('/^CREATE TABLE `/i', 'CREATE TABLE IF NOT EXISTS `', $ddl, 1);
        if ($prefix !== '' && $prefix !== 'ymwl_') {
            $ddl = str_replace('`' . $prefix, '`ymwl_', $ddl);
        }

        return $ddl . ";\n";
    }

    private function uninstallSql(string $table): string
    {
        return "DROP TABLE IF EXISTS `ymwl_{$table}`;\n";
    }

    private function path(string $rel): string
    {
        return $this->dir . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    }

    private function normalize(string $value): string
    {
        return str_replace('\\', '/', $value);
    }
}
