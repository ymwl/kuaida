# 插件开发

> 事实来源：[vendor/ymwl/think8-addons/src/helper.php](../../vendor/ymwl/think8-addons/src/helper.php)、
> [vendor/ymwl/think8-addons/src/Addons.php](../../vendor/ymwl/think8-addons/src/Addons.php)、
> [vendor/ymwl/think8-addons/src/addons/Service.php](../../vendor/ymwl/think8-addons/src/addons/Service.php)、
> [app/admin/service/AddonLifecycle.php](../../app/admin/service/AddonLifecycle.php)、
> [app/admin/service/AddonService.php](../../app/admin/service/AddonService.php)、
> [app/admin/view/addon/config.html](../../app/admin/view/addon/config.html)、
> [addons/README.md](../../addons/README.md)

本篇是**开发规约 + 每个文件怎么写**。运行时行为（点按钮发生什么）见 [插件使用](use.md)，升级包见 [升级包与补丁](upgrade.md)。

第一次写插件？先看文末 [附：四步跑通一个最小插件](#minimal-walkthrough)，跑通流程再回头读各节。

## 一、动手前必须记住的三条约定

1. **安装是「移动」而不是复制**：`addons/{name}/app/` 里的文件装完就没了（被移到项目 `app/`，
   这两个目录也不再留在插件包里），`addons/{name}/` 剩的是插件元数据与账本。所以**本仓库口径
   （2026-11-13 起）是代码只在项目根维护一份**：二开只改宿主 `app/…`、`public/…`，新增 / 删除文件
   同步补登或移除 `file_map.json` 条目，**不回写插件目录镜像**（第十二节）；
   只有**还没安装的插件包**（如新写的 `demo`）才需要在包内 `app/` 放源码，否则安装时搬不出文件。
2. **两套命名空间不能混**：只有 `Plugin.php` 和插件自带的前台代码用 `addons\{name}\...`；
   `app/` 里的代码用 `app\...`（因为它安装后就在项目 `app/` 下）。
3. **表名只能是 `addon_{name}` 或 `addon_{name}_*`**，SQL 里用 `` `ymwl_` `` 当占位前缀。规范对所有插件一律强制，没有豁免名单。

## 二、目录结构

```text
addons/{name}/
├── Plugin.php          必需   主类：install / uninstall / 钩子 / enabled / disabled
├── info.json           必需   插件信息与兼容性声明（也是列表里显示的那份数据）
├── menu.php            可选   后台菜单与权限节点
├── config.php          可选   配置项定义（有它才会出现「设置」按钮）
├── config.html         可选   设置页模板（不写就用宿主默认模板，已支持 string/number/textarea/select/radio/switch/array）
├── install.sql         可选   安装建表
├── uninstall.sql       可选   卸载删表
├── demo.sql            可选   演示数据
├── demo_down.sql       可选   清除演示数据
├── demo/public/        可选   演示静态资源（按 public/ 相对路径镜像）
├── fun.php             可选   全局函数（每次请求 include_once）
├── route.php           可选   自定义路由（仅 index 入口生效）
├── console.php         可选   命令行注册，返回 ['commands' => [...]]
├── command.php         可选   命令行注册，直接返回命令数组
├── service.json        可选   容器绑定 {"接口FQCN": "实现FQCN"}
├── controller/         可选   插件前台控制器（addons\{name}\controller\Xxx）
├── view/               可选   插件前台模板（Route 会把 view_path 指到这里）
├── app/                可选   后端代码，安装时移动到项目 app/
├── public/             可选   静态资源，安装时移动到项目 public/
├── library/            可选   工具库，留在插件目录不移动
├── patches/            可选   补丁（见 upgrade.md）
├── update/             可选   升级脚本（见 upgrade.md）
├── file_map.json       系统   文件移动账本
├── db_map.json         系统   建表账本
└── custom.lock         可选   二开锁，存在即禁止在线升级
```

> 判定「是不是一个插件」只看两件事：目录里有 `Plugin.php` **且** 有 `info.json`（`get_addons_list()` 缺一即跳过）。
> 空的 `app/`、`public/` 目录会被 `moveBatch` 扫成空映射，不报错但没有意义。
> 本仓库口径（2026-11-13 起）是**安装后不保留镜像**：已装好的插件目录里没有 `app/`、`public/`，代码只有项目根一份。

## 三、Plugin.php <a id="pluginphp"></a>

```php
<?php

namespace addons\demo;

use think\Addons;

class Plugin extends Addons
{
    public function install()      { return true; }
    public function uninstall()    { return true; }

    /** 启用插件后必须存在：后台开关会直接调用 */
    public function enabled()      { return true; }
    /** 禁用插件后必须存在 */
    public function disabled()     { return true; }

    /** 自定义公开方法 = 事件钩子，宿主用 hook('adminLayoutScripts') 触发 */
    public function adminLayoutScripts()
    {
        return '<script src="/static/addons/demo/js/demo.js"></script>';
    }
}
```

| 要点 | 说明 |
|---|---|
| 命名空间必须严格三段 `addons\{name}\Plugin` | `Addons::getName()` 用 `explode('\\', $class)` 取第二段；写成 `addons\{name}\plugin\Plugin` 之类的子层级会让标识名解析错乱 |
| 目录名 = `name` = 命名空间段 | 三者必须一致，且只能用 `[a-zA-Z0-9]`（下划线目录名会被后台接口拒绝） |
| `install()` / `uninstall()` 抽象方法 | 返回 `false` 会中止（分别报「插件安装失败」「插件卸载失败」），返回其它值一律放行 |
| **`enabled()` / `disabled()` 必须写** | `think\Addons` 没有这两个方法，而后台开关在事务提交后会无条件调用；不写就报错且状态已落库不一致 |
| `install()` 执行时机**早于**建表与菜单 | 见 [AddonLifecycle.php:97-130](../../app/admin/service/AddonLifecycle.php#L97-L130)：`Plugin::install()` → 删旧节点 → 写菜单 → 跑 `install.sql`。想在 `install()` 里读写自己的表，表还不存在，必须改为「只建目录/初始化配置」，把依赖表结构的动作放到 `install.sql` 之后（或升级脚本里） |
| `uninstall()` 执行时机**早于**删表 | 可以在这里备份数据；但表还在，`DROP` 交给 `uninstall.sql` |
| 钩子 = 「除基类方法外的全部 public 方法」 | 判据是 `array_diff(get_class_methods(Plugin类), get_class_methods(think\Addons))`（[Service.php:314-316](../../vendor/ymwl/think8-addons/src/addons/Service.php#L314-L316)），v1.2.7 起**只有「已安装且已启用」的插件才登记**（见下方引用块）。**基类已有名字不能再用**：`__construct`、`initialize`、`getName`、`fetch`、`display`、`assign`、`engine`、`setInfo`、`getInfo`、`setConfig`、`getConfig`、`install`、`uninstall` |
| 钩子方法别写重逻辑 | 钩子只做增量（注入脚本、补数据），不要在里面改数据库结构 |

> **未安装/已停用的插件不会注册钩子**（v1.2.7 起）：`autoload()` 先用 `activeAddonMap()` 取「已安装且已启用」
> 名单（[Service.php:352-370](../../vendor/ymwl/think8-addons/src/addons/Service.php#L352-L370)），不在名单里的插件目录直接跳过；
> 名单直读各插件 `info.json`（`install` 与 `status` 同时非空才算启用），不经过 `addons_list` 缓存——那个缓存被清空时会
> 回退成全目录递归扫描（7 个插件实测约 130 毫秒），放在启动期等于让普通请求替后台买单。同一份名单也决定
> `fun.php`、`route.php`、`service.json`、`command.php`、`console.php` 是否加载。因此后台停用插件即等于它的钩子与扩展文件全停，不再需要把目录移出 `addons/`。
> 注意 `enabled()` / `disabled()` 本身也会被当成钩子名登记，停用后同样不再触发。

`getInfo()` / `setInfo()` 的优先级：内存配置 `Config::get("addon_{name}_info")` **优先于** `info.json` 文件；
`setConfig()` 用 `var_export` 整体重写 `config.php`。所以插件内不要直接 `file_get_contents('info.json')` 猜结构，统一走 `get_addons_info($name)`。

## 四、info.json

```json
{
    "name": "demo",
    "title": "演示插件",
    "description": "我的第一个插件",
    "author": "you",
    "website": "",
    "version": "1.0.0",
    "build": "2026-11-09 10:00:00",
    "status": 0,
    "install": 0,
    "is_set": 0,
    "is_admin": "0",
    "is_index": "0",
    "require_php": "8.2.0"
}
```

| 字段 | 谁在用 | 注意 |
|---|---|---|
| `name` | 目录名、命名空间、`auth_rule.plugin` 标记、账本、云端编号 | **发布后永远不要改**，改一次断一片 |
| `title` / `description` / `author` | 列表展示、`updateMenu()` 定位 | 可改；但升级菜单靠 `href + plugin + title` 三者匹配，改 `title` 等于新增节点 |
| `version` | 升级判断（`version != net_version`） | 必须单调递增，语义化 |
| `build` | 升级包索取依据（`net_build > build`） | 升级包必须同步提升；设为远期时间可隐藏「更新」按钮 |
| `status` / `install` | 运行时状态 | 源码里写 `0`，系统在安装/启用/升级时改写；**升级包里不用手工维护**，`syncUpgradeInfo()` 会强制回写 `1` |
| `is_set` | 展示用 | 实际「设置」按钮显隐由 **`config.php` 是否存在**决定（`get_addons_list()` 会强制覆盖这个值） |
| `require_php` | 安装、升级、启用时校验 | 与 `PHP_VERSION_ID` 比较用的是 `version_compare(PHP_VERSION, ...)` |
| `require_framework` | 仅元数据 | **当前安装器完全不校验**，别当安全边界 |

## 五、menu.php <a id="menuphp"></a>

```php
<?php

return [
    [
        'pid'        => 0,
        'title'      => '演示插件',
        'href'       => 'demo',            // 顶级写插件名
        'type'       => 1,
        'authopen'   => 1,
        'menustatus' => 1,                 // 1 显示在左侧菜单，0 仅作权限节点
        'icon'       => 'fa fa-file',
        'sort'       => 100,
        'status'     => 1,
        'sublist'    => [
            [
                'title'      => '演示页面',
                'href'       => 'demo.demo/index',   // 插件名.控制器/方法（多级用点：demo.admin.user/index）
                'type'       => 1,
                'authopen'   => 1,
                'menustatus' => 1,
                'sort'       => 1,
                'status'     => 1,
            ],
            [
                'title'      => '导出',
                'href'       => 'demo.demo/export',
                'type'       => 1,
                'authopen'   => 1,
                'menustatus' => 0,        // 只要方法存在就必须登记节点
                'status'     => 1,
            ],
        ],
    ],
];
```

安装时写入的是**这张表的列**：`href / title / type / status / authopen / icon / condition / plugin / pid / sort / create_time / update_time / menustatus / target`
（[app/install/data/web.sql](../../app/install/data/web.sql)）。

必须知道的规则：

| 规则 | 依据与后果 |
|---|---|
| 顶层必须是索引数组，**首项必须含 `pid`** | 安装走 `addAddonMenu($menuConfig, $menuConfig[0]['pid'], $name)`（[AddonLifecycle.php:114-119](../../app/admin/service/AddonLifecycle.php#L114-L119)），直接 `require menu.php` 的原始数组。`{ 'menu' => [...], 'is_nav' => ... }` 这种包装**只在启用/禁用路径（`getMenu()`）里被支持**，安装阶段用它会取不到 `pid` 报错 |
| 未知键会被静默丢弃 | 写入用 [safeInsert('auth_rule', $v)](../../app/common/functions/validation.php)，它按 `getTableFields()` 做 `array_intersect_key`；`sublist` 因此只用于递归、不会入库 |
| 字段名是 `menustatus`，**不是 `menu_status`** | 拼错会被丢弃 → 菜单默认不显示（`menustatus` 默认 0） |
| 幂等 | 同 `pid + href + plugin` 已存在则跳过；且安装前会先 `DELETE ... WHERE plugin={name}` 清历史残留 |
| `plugin` 由系统写入 | 别自己在 `menu.php` 里写 `plugin` |
| 禁用 ≠ 删除 | 禁用走 `setMenuStatus()`，只把 `status` 置 0；`menustatus` 不动 |
| 新增动作必须补节点 | 后台是「没登记节点就拒绝」：非超管访问没节点的动作会被直接拦下（只有超管、`AuthService::PUBLIC_ACTIONS` 里的框架接口、`authopen=0` 的节点例外） |
| 升级后跑一次体检 | `php think auth:check` 看未登记动作；`--sync` 按 `menu.php` 补齐缺失节点，**只插不覆盖**。要按 `menu.php` 纠正已有节点的标题、父级、排序，走「禁用 → 启用」 |
| 卸载会按 `plugin` 删节点 | 不要在 `uninstall.sql` 手写 `DELETE FROM ymwl_auth_rule`（前提是 `menu.php` 还在，见 [插件使用](use.md) 第七节） |

> **安装与「启用」共用 `AddonService::addAddonMenu()`，2026-11-27 起改为按 `href` 认节点**
> （[AddonService.php:24-65](../../app/admin/service/AddonService.php#L24-L65)）：命中既有节点时复用原编号，
> 并把 `pid / href / plugin / title / icon / sort / menustatus` 纠正为 `menu.php` 的定义，然后**继续递归子节点**——
> 所以升级新增的动作在「禁用 → 启用」时就能补进去，不必再靠 `auth:check --sync`。两个后果要知道：
> ① 后台手工调过的排序与显示状态，会在下次启用插件时被 `menu.php` 覆盖；
> ② 历史已产生的重复节点不会被自动清理，需人工核对
> `SELECT id,pid,href,title,plugin FROM ymwl_auth_rule WHERE plugin='{name}' ORDER BY href,id`。
>
> 升级脚本走的是另一条路径 `updateMenu()`：定位条件是 `href + plugin + title` 三者一致，命中就完全不动，
> 见 [升级包与补丁](upgrade.md) 第四节。

> 已知缺陷：`is_nav = 0`（把菜单挂到「已装插件」父节点）时，`AddonService::addAddonManager()`
> 读写的是不存在的 `menu_status` 列（[AddonService.php:84-108](../../app/admin/service/AddonService.php#L84-L108)）。
> 模型写入走 `field($allowFields) + strict(false)`，该键被静默丢弃 → 父节点的显示状态并不能按预期落库。
> **新插件的 `is_nav` 建议只用 `1`（顶级）或 `-1`（铺平 `menulist`）**。

## 六、install.sql / uninstall.sql

```sql
-- 演示插件主表
CREATE TABLE IF NOT EXISTS `ymwl_addon_demo` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '名称',
  `admin_id` int(11) NOT NULL DEFAULT '0' COMMENT '归属管理员',
  `create_time` bigint(20) unsigned DEFAULT NULL COMMENT '添加时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='演示插件';

INSERT INTO `ymwl_addon_demo` (`name`) VALUES ('初始化');
```

```sql
DROP TABLE IF EXISTS `ymwl_addon_demo`;
```

执行器是 [AddonLifecycle::executeSqlFile()](../../app/admin/service/AddonLifecycle.php#L1170-L1191)，行为与很多人想的不一样，逐条对照：

| 真实行为 | 写 SQL 时的硬约束 |
|---|---|
| 预处理顺序：删掉整行 `--` 注释 → 删掉空行 → **删掉所有换行**（`/\n+/` 替换成空串，不是空格） | **每条语句必须以 `;` 结尾**；不要指望换行分隔；字符串值里跨行书写的内容会被压成一行 |
| 前缀替换是 `str_replace('`ymwl_', '`' . $prefix, $sql)` | 表名**必须写成反引号包裹的 `` `ymwl_xxx` ``**。写成 `` `addon_demo` ``（没前缀）或裸 `ymwl_addon_demo`（没反引号）都不会被替换——后者会真的建出一张叫 `ymwl_addon_demo` 的表 |
| `/* */` 注释不会被剥离 | 别用块注释，会被当成语法错误 |
| 整份 SQL 交给一次 `PDO::exec()` 多语句执行，不逐条定位错误 | 第一条失败即整体失败，报错信息只有 MySQL 原始消息 |
| 建表清单用正则 `` /CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`ymwl_([a-zA-Z0-9_]+)`/i `` 解析 | 只有「反引号 + `ymwl_`」形式的 `CREATE TABLE` 才会进 `db_map.json`；`ALTER TABLE`、`CREATE INDEX` 不参与命名校验 |
| 命名校验 `checkTableNaming()` 只校验解析出的建表清单 | 表名必须 `addon_{name}` 或 `addon_{name}_*`，否则安装报「不符合命名规范」；没有豁免名单 |
| 表名会拼进 `DROP TABLE`（兜底清理）并先过 `is_db_identifier()` | 表名只用字母数字下划线；不合规的会被**跳过删除**（残留），并在日志里告警 |

关于 `db_map.json`：

- 安装时**只在解析出建表清单时整体覆盖写**（`file_put_contents`，非原子）；
- 如果你的 `install.sql` 写法让正则没命中（比如少了反引号），`db_map.json` 就是空的；
  卸载仍有兜底：`SHOW TABLES LIKE '{prefix}addon_{name}\_'` 前缀扫描，所以**只要表名前缀合规就不会残留**；
- 手工建表（框架外 `ALTER TABLE`）后必须刷表结构缓存：`Db::connect()->getSchemaInfo('ymwl_表名', true)`，
  否则 `getTableFields()` 拿到旧列，写入新列报 `fields not exists`。

MySQL 的 DDL 隐式提交：安装/卸载的事务只能回滚 DML，`CREATE`/`DROP` 回滚不掉。脚本失败后必须人工核对残留表再决定重装。

## 七、config.php 与设置页 <a id="configphp"></a>

```php
<?php

return [
    // 常用类型：string / text（单行）、number、textarea、select、radio、switch、array（键值对）
    // 不用再写 name 键：提交名统一取配置项的键名（api_host）
    'api_host' => [
        'title'   => '接口地址',
        'type'    => 'string',
        'value'   => 'https://api.example.com',
        'tip'     => '含协议，结尾不要带斜杠',
    ],
    // 开关用 switch（模板自带隐藏域兜底，关掉也能存住）；选项类用 radio / select + options
    'debug_mode' => [
        'title'   => '调试模式',
        'type'    => 'radio',
        'value'   => '0',
        'options' => ['1' => '开启', '0' => '关闭'],
        'tip'     => '生产环境请关闭',
    ],
    // 伪静态：键 = 对外地址，值 = 插件/控制器/操作（array 渲染成可增删、可拖拽的键值表）
    'rewrite' => [
        'title' => '伪静态规则',
        'type'  => 'array',
        'value' => [
            '/h5/login'  => 'demo/index/login',
            '/h5/check'  => 'demo/index/check',
        ],
    ],
];
```

| 事项 | 规则 |
|---|---|
| 默认模板支持的类型 | `string` / `text`、`number`、`textarea`、`select`、`radio`、`switch`、`array`（键值对）；未知类型走 `{default}` 输出纯文本。需要专用表头/说明或模板没有的控件（多选、图片上传）时才自带 `config.html`，见 [插件使用](use.md) 第六节 |
| 模板里的转义 | 引擎的 `default_filter` 就是 `htmlentities`，普通标签输出已自动转义一次——值直接输出，**再加 `\|htmlentities` 会双重转义**（`&` 显示成 `&amp;amp;`）；`extend` 是整段 HTML 属性，必须加 `\|raw` 原样输出，否则引号被转成 `&quot;` 属性失效。PHP 注释里也不要写大括号变量示例，引擎会把它当标签编译、把 `<?php` 块切断 |
| 自带模板放哪 | `addons/{name}/config.html`，字段名统一 `row[键名]`，渲染变量是 `formData`（整份配置数组）与 `rewrite_conflicts` |
| 读值 | `get_addons_config('demo', true)` 拿键值对；单项用 `get_addons_config_value('demo', 'api_host')`；**不要**用 `config('demo.xxx')` |
| 写值 | `set_addons_config_value()` / `set_addons_config()`：会 `var_export` **整体重写 `config.php`**（手写注释、排版、`default` 里的动态表达式全部丢失），并同步 `addon_config` 表（仅建过该表时；没有这张表就只写文件）、清 `addon_config_{name}` 缓存 |
| `default` 键 | 宿主在渲染与保存时都会做「`value` 为空则用 `default`」兜底，所以默认值会真正落盘。需要动态默认值（如后台入口地址）时写成 `function_exists('url') ? url('/') : ''` |
| 顶层别调框架函数 | `config.php` 会被无框架上下文 `require`（CLI、脚本）；调用 `url()` / `request()` 必须 `function_exists()` 守卫并给空值兜底 |
| 密钥标 `'secret' => true` | `config.php` 随包分发，设置页保存也会把表单值写回文件，所以密钥类配置项必须加这个标记：`addon:pack` 打包时会把该字段 `value` 清空（客户安装后自行填写）。读取侧按「插件配置优先、`.env` 仅作旧站兼容」，新站不要再把密钥写进 `.env`——站点根可能被当作网站根，`.env` 可被直接下载 |
| `rewrite` 生效链 | 保存设置 / 启用插件 → 先 `assertRouteConflictFree()` 撞地址就拦下 → `AddonService::syncPluginRoutes()` **先清后写**（先删掉 `route` 中归属本插件的旧规则，再写入本次规则，后台删掉的地址会真正消失）→ 下次请求 `boot()` 注册。规则值必须是 `插件/控制器/操作` **三段**（`explode('/', $val)` 只取三段） |

**`config/addons.php` 只有一个写盘出口**（框架不变量）：`AddonService::writeAddonsConfig()`。它写前 `unset` 掉 `hooks` 键（那是每请求由 `Service::autoload()` 重建的内存投影，不落盘），并在 `config/addons.php.lock` 上取 `flock` 独占锁把写入串起来——这个锁文件**恒为 0 字节、只作排队用**，别拿它的内容判状态，也别手工删。文件里只存 `autoload` / `route` / `service` 三类真配置。新增写盘路径必须走它；清路由只调 `syncPluginRoutes()`，不要再复制一份「按值前缀判归属」的循环（两份判定会漂移，历史上漏清过带前导斜杠与缺尾段的规则）。

## 八、代码往哪放

| 目录 | 安装后位置 | 命名空间/引用方式 | 备注 |
|---|---|---|---|
| `app/` | 项目 `app/` | `app\admin\controller\demo\Demo` 等，与宿主一致 | **后台页面一律建在宿主 `app/admin/` 下**（`app/admin/controller/{插件名}/`、`app/admin/view/{插件名}/`、`public/static/admin/js/{插件名}/`），不要试图把后台控制器留在插件目录 |
| `public/` | 项目 `public/` | 前台模板里 `__MY_PUBLIC__/static/addons/{name}/...` | 后台 JS 放 `public/static/admin/js/{插件名}/{控制器}.js`（框架自动加载）；前台资源放 `public/static/addons/{name}/`；禁止散在 `public/static/js/`、`public/static/common/` 等公共目录 |
| `library/` | **不移动** | `require root_path() . 'addons/demo/library/tool.php';` | 只此一份，用绝对路径引用 |
| `controller/` | 不移动（插件自带前台） | `addons\{name}\controller\{Studly}` | 前台访问走 `/addons/{name}/{controller}/{action}`；控制器找不到时回退空控制器 `Error`（`config/route.php` 的 `empty_controller`） |
| `view/` | 不移动 | 模板在 `addons/{name}/view/{controller}/{action}.html` | `Route::execute()` 会把 `view_path` 临时指到这里 |

> **覆盖风险（源码依据，不是推测）**：
> 安装/升级调用的是 `moveBatch(..., 'overwrite' => true)`
> （[AddonLifecycle.php:156-179](../../app/admin/service/AddonLifecycle.php#L156-L179)）。
> `AddonFileManager::move()` 在 `overwrite=true` 时**不做冲突检测，直接 `unlink` 目标同名文件再 `rename`**：
> 也就是说同名宿主文件会被**静默删除并覆盖**，不会报「File conflict detected」、也不会让整个安装失败。
> 这条比想象中更危险，因此「静态资源必须独立目录、`app/` 里不要放与宿主同名的框架文件」是硬约束，不是建议。
> 只有 `overwrite=false` 的调用路径（不是插件安装）才会检测冲突并抛异常。

## 九、插件前台（controller/ + view/）

```php
<?php

namespace addons\demo\controller;

use think\addons\Controller;

class Index extends Controller
{
    // 框架不自动校验这两组属性，只是约定，需自己在 initialize() 里判
    protected $noNeedLogin = ['login'];
    protected $noNeedAuth  = ['index'];

    protected function initialize()
    {
        // 构造期可以直接跳转：Route::execute() 会放行 HttpResponseException
        if (!session('demo_uid') && !in_array($this->request->action(), $this->noNeedLogin)) {
            $this->error('请先登录', addon_url('demo/index/login'));
        }
    }

    public function index()
    {
        $conf = get_addons_config('demo', true);
        $this->assign('conf', $conf);
        return $this->fetch();          // addons/demo/view/index/index.html
    }
}
```

| 事项 | 事实 |
|---|---|
| 基类 | `think\addons\Controller`，构造时把 `view_path` 固定为 `addons/{name}/view/` 并强制 `Think` 引擎 |
| 可用方法 | `fetch()` / `display()` / `assign()` / `engine()`；`Jump` trait 提供 `success()` / `error()` / `result()` / `redirect()`，跳转模板优先取宿主 `config/jump.php` |
| 模板位置 | `addons/{name}/view/{控制器}/{方法}.html`；`APP_DEBUG` 下 `fetch()` 会在页面头部注入模板路径注释 |
| 动作解析顺序 | `is_callable([$instance, $action])` → `_empty($action)` → `__call($action)` → 404 |
| 控制器名 | URL 段经 `Str::studly()` 转换；多级用点号（`/addons/demo/admin.user/index` → `addons\demo\controller\admin\User`） |
| 免登录/鉴权 | `$noNeedLogin` / `$noNeedAuth` **框架不消费**，插件必须自己在 `initialize()` 里实现校验 |
| 登录态与鉴权 | 框架不提供插件前台的登录/鉴权中间件，必须自己在 `initialize()` 里实现（会话用 `session()` 助手） |

## 十、扩展文件

`Service::register()` 的固定顺序（[Service.php:92-113](../../vendor/ymwl/think8-addons/src/addons/Service.php#L92-L113)）：

```
loadLang → autoload（扫钩子）→ loadFun → loadEvent → loadRoutes → loadService → loadCommand → loadConfig
```

以下六类扩展文件只在插件「已安装且已启用」时加载（v1.2.7 起，判据同第四节的引用块）：

| 文件 | 加载方式 | 写法 | 坑 |
|---|---|---|---|
| `fun.php` | 每请求 `include_once` | 全局函数，无命名空间 | 必须 `function_exists()` 守卫，否则与宿主/其它插件同名函数冲突直接 fatal |
| `route.php` | `loadRoutesFrom()` | 与 TP 路由脚本一致 | 只在 **index 入口**生效（`boot()` 只给 `index` 注册插件路由，`route.php` 本身虽被 include，但目标解析仍受 `Route::execute()` 的 index 限制） |
| `console.php` | `include_once`，取 `['commands' => [...]]` | `return ['commands' => [\addons\demo\command\Foo::class]];` | 命名与 `command.php` 相反，别写错返回值 |
| `command.php` | `include_once`，直接返回数组 | `return [\addons\demo\command\Foo::class];` | 非数组会被忽略（不报错） |
| `service.json` | `json_decode` 后 `$app->bind()` | `{"app\\demo\\FooInterface": "addons\\demo\\service\\Foo"}` | 多个插件绑同一个接口 → 后加载者覆盖，`array_merge` 无提示 |
| `addons/middleware.php` | **全局文件**（`addons/` 根下，不属于任何单个插件） | `return [ think\addons\middleware\... ]`，以 `route` 分组导入 | 二开新增它会影响所有插件，慎写 |

### mcp_tools.php —— 向 MCP 申报工具

插件若自带 MCP 工具类（实现 `ymwl\think8mcp\MCP\Tools\ToolInterface`），在**插件根目录**放 `mcp_tools.php` 申报，不要回头去改宿主 `config/mcp.php`。它**不走上面的加载链**，由 `app\mcp\McpToolRegistry` 在注册工具时读取：

```php
<?php

return [
    'custom'  => [                          // 外部 AI 客户端可调用；写操作走 plan/apply 两段式
        \app\mcp\CreateTableTool::class,
    ],
    'in_site' => [                          // 只给站内 AI 助手用的只读/低风险工具
        \app\mcp\WebSearchTool::class,
    ],
];
```

- **放插件根目录，不放 `app/`**：安装只搬 `app/`、`public/`，本文件留在插件目录充当申报单，**不进 `file_map.json`**；
- **类名写「安装后的位置」**：工具类仍放插件 `app/mcp/` 下，装完落到宿主 `app/mcp/`，命名空间保持 `app\mcp\...`；
- **生效条件**：注册器只登记「`info.json` 的 `install=1`」且「类文件真实存在」的申报项——卸载后工具自动从清单消失，宿主配置一行不改；
- **装 / 卸后要重连**：正在运行的 MCP 客户端（IDE 工具面板等）重连一次才刷新工具清单；
- 工具类本身的写法（两段式、禁 `echo` / `exit`、输出体量控制）见 [AI 助手与 MCP 工具](../fhx/ai-mcp.md)。

## 十一、事件钩子：注册、触发、消费

```php
// 宿主代码里（模板/控制器/服务）
$extra = hook('adminLayoutScripts');                 // 返回值按字符串拼接
$lists = Event::trigger('apiMenuItems', $admin);      // 需要数组时自己拿原始返回值
```

| 事实 | 说明 |
|---|---|
| 注册判据 | 插件 `Plugin` 类中「`think\Addons` 没有的 public 方法」= 钩子名 |
| 同名钩子共存 | 多个插件实现同名钩子都会执行，`hook()` 的返回是 `join('', Event::trigger(...))`；**返回值是数组时务必用 `Event::trigger()` 而不是 `hook()`** |
| 触发时机由宿主决定 | 框架只保证 `addons_begin` / `addon_module_init` / `addons_action_begin` / `AddonsInit` / `addon_middleware` 这几个插件前台链路上的钩子；其余（如 `adminLayoutScripts`）要有宿主代码显式调用 |
| 缓存 | 无（v1.2.7 起去掉 `hooks` 缓存，钩子表每请求按当前插件目录重建；旧键无人读取） |
| 与 `config/addons.php` | 保存设置 / 启用插件时会把整份 `config('addons')` 用 `var_export` 落盘，但 `AddonService::writeAddonsConfig()` 写盘前已 `unset` 掉 `hooks`，所以该键不会落盘；文件里若见到历史残留的 `hooks`，可手工删除，无代码读取 |
| 保留名 | 别定义 `install` / `uninstall` 以外的同名基类方法（`fetch`、`getInfo`……），它们不会被当钩子，还会把父类行为改掉 |

## 十二、file_map.json 与 db_map.json <a id="mapfile"></a>

两个账本由系统生成，是「卸载能还原、清库不误伤」的唯一依据。格式：

```json
{ "version": 1, "files": { "app\\admin\\controller\\Demo.php": "app\\admin\\controller\\Demo.php" } }
```

```json
{ "version": 1, "tables": ["addon_demo", "addon_demo_item"] }
```

> 键使用 `DIRECTORY_SEPARATOR` 分隔，**Windows 上落盘是反斜杠**；同一台机器上生成的账本换到 Linux 环境还原时，
> 分隔符差异由 `moveBack()` 的路径拼接消化，不要手工改成混合写法。

二开（在已运行的项目里直接改插件代码）五条规则（本仓库不保留镜像，只维护项目根一份）：

1. **修改**：只改宿主 `app/…`、`public/…`，不往插件目录复制；
2. **补登**：在 `file_map.json` 的 `files` 加「相对项目根路径 ⇒ 相对项目根路径」，两侧同构、按字母序插入，已有条目不要改；
3. **删除**：宿主文件与账本条目**两处一起删**；只删账本 → 卸载时漏搬、残留；只删文件 → 卸载时搬一个不存在的文件，账本从此不可信；
4. **建表**：新表在 `db_map.json` 的 `tables` 里补名（**不带** `ymwl_` 前缀）。
5. **搬家**（文件在宿主内换位置）：账本的**键与值一起改到新路径**，否则卸载按旧路径搬不到文件、留下残留。例：后台 JS 从 `public/static/addons/{name}/admin/` 挪到 `public/static/admin/js/{name}/`。

自检两条：账本每个值在项目根存在；宿主里没有漏登的插件文件（键在插件目录不存在是正常态）。

> `db_map.json` 在安装时是**整体覆盖写**（不合并），手工补登要在安装完成后做；
> `file_map.json` 是原子写（`.tmp` + `rename`），升级时是 `array_merge` 覆盖式合并 —— 新版删掉的文件不会从账本里消失，
> 处理方式见 [升级包与补丁](upgrade.md)。

## 十三、发布前自检

| # | 检查 | 命令/方法 |
|---|---|---|
| 1 | PHP 语法 | `Get-ChildItem -Recurse addons\demo -Filter *.php \| ForEach-Object { php -l $_.FullName }` |
| 2 | JS 是 ES5 | 禁 `let/const`、箭头函数、模板字符串、尾逗号；保留字属性写 `obj["class"]`，见 [ES5 语法红线](../fhx/es5.md) |
| 3 | `install.sql` 每条语句以 `;` 收尾、表名写成 `` `ymwl_addon_{name}…` `` | 肉眼看 + 空库试装 |
| 4 | 表名全部 `addon_{name}` / `addon_{name}_*` | `Select-String -Path addons\demo\*.sql -Pattern "ymwl_([a-z_]+)"` |
| 5 | 后台 JS 在 `public/static/admin/js/{插件名}/`、前台资源在 `public/static/addons/{name}/` | 列目录核对 |
| 6 | 每个配置项 `type` 都在默认模板支持范围内，或已自带 `config.html` | 打开宿主默认模板比对 |
| 7 | `Plugin.php` 有 `install` / `uninstall` / `enabled` / `disabled` | 搜索方法名 |
| 8 | `menu.php` 覆盖所有后台动作（含 `export`） | 与控制器 public 方法清单比对 |
| 9 | 打包排除运行时文件：`demo_map.json`、`file_map.json`、`db_map.json`、`custom.lock`、`.tmp` | 用 `php think addon:pack {name}` 时后两项自动排除；手工打 ZIP 前清理 |
| 10 | ZIP 第一层是 `{name}/` | `php think addon:pack` 产物即为此结构；手工包用 `Expand-Archive -DryRun` 或直接列条目 |
| 11 | 空库装一次 → 卸一次 → 再装一次，验证幂等 | 本地库 |
| 12 | 卸载后无残留：`auth_rule`（`plugin={name}`）、`addon_config`、`system_field`、`{prefix}addon_{name}%` 表 | SQL 查询 |

第 9 条特别说明：安装流程会主动删除包内残留的 `demo_map.json`
（[AddonLifecycle.php:87-92](../../app/admin/service/AddonLifecycle.php#L87-L92)），但其它运行时文件仍会随包发出。

## 十四、开发期报错速查

| 报错 | 触发条件 | 修法 |
|---|---|---|
| `插件安装失败，请联系作者` | 目录不存在且没传 `no` | 把包放进 `addons/{name}/` |
| `插件已安装，无需重新安装` | `info.json` 的 `install` 非空（装过就拦，与启用状态无关） | 先卸载 |
| `插件数据表 xxx 不符合命名规范` | `install.sql` 建表名不是 `addon_{name}[_*]` | 改表名 |
| `SQLSTATE[42000] … syntax` | `install.sql` 有 `/* */`、语句缺 `;`、跨行字符串 | 按第六节改写 |
| 建出来的表叫 `ymwl_addon_demo`（没替换前缀） | 表名没写成反引号形式 | 加反引号 |
| `Call to undefined method addons\demo\Plugin::enabled()` | 没实现 `enabled()`/`disabled()` | 补方法（注意状态已落库） |
| `Undefined array key 0` / `pid` 相关 | `menu.php` 顶层写成 `['menu'=>…]` 包装 | 安装阶段用裸索引数组，见第五节 |
| 菜单不显示 | 用了 `menu_status`（正确是 `menustatus`）或 `menustatus=0` | 改字段名/值 |
| 补丁锚点未找到 | `patches` 的 `anchor` 与目标文件不匹配 | 见 [升级包与补丁](upgrade.md) |
| 前台 `/addons/demo/index/index` 404 | 从 `admin.php` 访问；或控制器不在 `addons/demo/controller/`；或插件被禁用 | 见 [插件使用](use.md) 第八节 |
| 钩子完全不生效 | 插件停用（v1.2.7 起停用即不注册钩子）；或 `info.json` 的 `install` 为 0 | 启用插件；再看方法名是否与基类重名 |

## 附：四步跑通一个最小插件 <a id="minimal-walkthrough"></a>

首次写插件建议先按这个顺序跑通，再回头读各节细节。示例插件名 `demo`：一个后台菜单、一张表、一个列表页。

### 第 1 步：建目录，写 info.json

```
addons/demo/
├── info.json
├── Plugin.php
├── install.sql
├── uninstall.sql
└── app/                     ← 只有「还没安装的包」才在这里放源码
    ├── controller/Demo.php          前台控制器
    ├── model/Demo.php               模型
    ├── admin/controller/Demo.php    后台控制器
    └── admin/view/demo/index.html   后台模板
```

```json
{
    "name": "demo",
    "title": "示例插件",
    "description": "一句话说明这个插件解决什么问题",
    "website": "http://example.com/",
    "status": 0,
    "install": 0,
    "is_set": 0,
    "is_hook": 0,
    "is_admin": 1,
    "is_index": 0,
    "author": "you@example.com",
    "version": "1.0.0",
    "build": "2026-12-04 10:00:00",
    "require_framework": "ymwl/think8-addons >=1.0"
}
```

`install` 必须是 0（装完由系统写 1）；`version` 不能为空，空的打包命令直接拒；`is_admin` / `is_index` 表示有没有后台、前台部分。字段细节见第四节。

### 第 2 步：写 Plugin.php 与两段 SQL

```php
<?php

namespace addons\demo;

use think\addons\Plugin as BasePlugin;

class Plugin extends BasePlugin
{
}
```

空类就够跑通。**除基类已有方法外，每个 public 方法都会被当成事件钩子**（第十一节），别随手加。

install.sql 用反引号里开头的 `ymwl_` 当占位前缀，表名必须是 `addon_demo` 或 `addon_demo_*`；换行会被去掉，块注释不剥离：

```sql
CREATE TABLE IF NOT EXISTS `ymwl_addon_demo` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL DEFAULT '' COMMENT '标题',
  `create_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='示例插件';
```

uninstall.sql 只放自己的表：`DROP TABLE IF EXISTS `ymwl_addon_demo`;`（没有自己的表就不用建这个文件）。

### 第 3 步：写 menu.php 与后台控制器

```php
<?php

return [
    [
        'pid'        => 0,
        'href'       => 'demo',
        'title'      => '示例插件',
        'icon'       => 'fa fa-cube',
        'menustatus' => 1,
        'sort'       => 0,
        'sublist'    => [
            [
                'href'       => 'demo.index/index',
                'title'      => '列表',
                'icon'       => 'fa fa-list',
                'menustatus' => 1,
                'sort'       => 0,
                'sublist'    => [
                    ['href' => 'demo.index/add',    'title' => '添加', 'icon' => 'fa fa-plus',   'menustatus' => 0, 'sort' => 0],
                    ['href' => 'demo.index/edit',   'title' => '编辑', 'icon' => 'fa fa-pencil', 'menustatus' => 0, 'sort' => 0],
                    ['href' => 'demo.index/delete', 'title' => '删除', 'icon' => 'fa fa-trash',  'menustatus' => 0, 'sort' => 0],
                ],
            ],
        ],
    ],
];
```

两条最容易踩的：字段是 `menustatus`，不是 `menu_status`；每个要访问的后台动作都得有节点（`menustatus=0` 表示只当权限、不进菜单），漏了非超管会直接 403。见第五节。

控制器放哪、命名空间怎么写，按第八节的映射表；后台模板按后台常规写法放在 `app/admin/view/demo/index.html`。

### 第 4 步：打包 → 安装 → 验收

```bash
php think addon:pack demo
```

产物在 `runtime/tmp/package/demo-1.0.0-<时间戳>.zip`（详见 [升级包与补丁](upgrade.md) 第十三节）。后台「插件管理」上传安装 → 启用，然后验收四件事：

1. 左侧菜单出现「示例插件」，列表页能打开；
2. `ymwl_addon_demo` 表已建好；
3. `addons/demo/file_map.json`、`db_map.json` 已生成，且插件目录里**没有**多出 `app/`、`public/` 镜像；
4. 停用后菜单消失、再启用又回来（顺带验证节点幂等）。

跑通之后改代码：**只改宿主那份** `app/…`、`public/…`，新增文件补登 `file_map.json`（第十二节），不要往 `addons/demo/` 里再放一份。

---

写完插件包要发版：看 [升级包与补丁](upgrade.md)；只想了解后台怎么操作：看 [插件使用](use.md)。
