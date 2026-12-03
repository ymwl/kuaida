# 插件开发手册（Addons）

<a id="doc-info"></a>
## 文档信息

| 项 | 内容 |
|---|---|
| 适用范围 | `addons/` 下的全部插件；框架层 `vendor/ymwl/think8-addons` 零改动 |
| 读者 | 插件开发者、运维人员、AI 协作代理 |
| 配套手册 | [项目手册](../WIKI.md)（框架、后台/前台渲染、验证码、字段渲染、AI 助手） |
| 项目约定 | [项目手册](../WIKI.md) 与 [AGENTS.md](../AGENTS.md)（框架级红线与工作方式） |
| AI 协作 | [AGENTS.md](../AGENTS.md) · 打包与升级流程见 [插件升级与发版](../docs/addons/upgrade.md)（原指向 `.ai/` 与 `.dsh/skills/` 的引用已于 2026-11-10 移除，那些目录不随源码副本保留） |
| 事实来源 | `app/admin/service/AddonLifecycle.php`（生命周期）、`app/admin/model/Addon.php`（info 字段）、`app/admin/service/AddonFileManager.php`（文件账本） |
| 最后更新 | 2026-12-02 |

> 文档约定：H1 唯一标题；H2 章；H3 节；代码块必须标注语言；字段说明用表格；跨文档引用用锚点。
> 本文只讲插件；后台页面怎么写、`ea.listen()` / `fhx.listen()` 怎么用、验证码与字段渲染怎么接，统一见 [项目手册](../WIKI.md)，本文不重复。
> **文档分层（必须遵守）**：本文只写**框架级**插件规则（生命周期、账本、目录约定、打包升级这类对所有插件都成立的内容）。
> 某个插件自己的**业务规则**（如 `dchaxun` 的核销口径）写在该插件目录内的 `README.md`，例如 `dchaxun/README.md`（该路径**随插件走**，未安装时不存在；`addons/` 下此刻有哪些目录会随安装卸载变化，一律以磁盘现场为准）；
> 插件业务规则不进本文，也不进 [WIKI.md](../WIKI.md)（WIKI 只写项目级内容）。
> 插件的**版本过程记录**（每版改了什么、当时怎么验证、当年怎么回退）写在插件目录的 `CHANGELOG.md`，`README.md` 只留**当前口径** + 一版一行的变更索引（章节号与 `CHANGELOG.md` 对齐）；`CHANGELOG.md` 里的旧字段名、旧配置项、旧网址都是当时的状态，**不作为现行依据**，只在追溯历史时按需读那一段。

## 目录

1. [插件是什么](#what)
2. [目录结构](#layout)
3. [从零写一个最小插件](#minimal)
4. [各文件详细写法](#files)
5. [安装 / 卸载 / 升级发生了什么](#lifecycle)
6. [插件升级教程](#upgrade)
7. [补丁 patches 怎么写](#patches)
8. [常见坑](#pitfalls)
9. [变更记录](#changelog)

---

<a id="what"></a>
## 一、插件是什么

插件就是一个目录：`addons/{name}/`。后台点「安装」后，系统按 `info.json` 识别、按 `install.sql` 建表、按 `file_map.json` 把代码移动到项目对应位置；点「卸载」再按账本移回、按 `db_map.json` 清理数据。

一个插件可以做：

- 后台加菜单、加页面（`app/` 控制器 + `menu.php`）；
- 建表/删表（`install.sql` / `uninstall.sql`）；
- 增量修改现有文件（`patches/`）；
- 挂事件钩子（`Plugin.php` 里的其它公开方法）；
- 提供配置页（`config.php` + 可选 `config.html`）；
- 提供命令行（`console.php`）。

### 找插件参考什么

**插件清单不写进手册**：`addons/` 下的目录和 `ymwl_addon` 的行都会随安装 / 卸载 / 云端同步随时增减，写死即过期源（上一版写死「几行、`version` 全空、没有一个插件可用」，插件一装就整段作废）。要判此刻的状态，现场查：

```sql
-- version 非空 ⇒ 本地 addons/{name}/ 有包；install=1 ⇒ 已安装；status 只表示启用/停用，别拿它判安装
SELECT `name`, `version`, `net_version`, `install` FROM `ymwl_addon` ORDER BY `id`;
```

再用 `Glob addons/*/info.json` 确认插件目录真的在磁盘上——**引用任何 `addons/{name}/` 内的文件前先确认它存在**，投影表里有行不代表本地有包。

下表只留「找谁抄作业」这种不随安装状态变化的经验：

| 插件 | 适合参考什么 |
|---|---|
| `source` | 完整形态：后台控制器 / 模型 / 视图 / 语言包 / JS 齐全 + 前台 `controller/` 查询页 + `console.php` 命令行任务 + 自带 `config.html` + 溯源码批量导入 |
| `aiassistant` | 补丁注入、生命周期钩子、配置项、升级后的文档同步 |
| `nav` | 精简结构、`install.sql` / `uninstall.sql`、`file_map` |
| `formcollect` | 大型插件、前台模板、`view/` 多皮肤 |
| `dchaxun` | 多套前台模板、查询类插件、伪静态隐藏插件名、H5 扫码页 |

> 「适合参考什么」记的是这些插件**当初的开发形态**，目录不在本副本时无法逐一复核，取到包后再校验；`wechat` / `database` / `aimodeling` 本手册未收录其用法。

> **判定口径（源码依据，别再用 `status` 判安装）**：「是否已安装」看 `install` 字段——安装完成时
> [AddonLifecycle.php:217-222](../app/admin/service/AddonLifecycle.php#L217-L222) 会同时写 `status=1` 与 `install=1`，
> 卸载时（[:346-347](../app/admin/service/AddonLifecycle.php#L346-L347)）两者都归 0；后台点启用还会先查
> `empty($addoninfo['install'])` 并报「插件尚未安装，请先安装后再启用」（[controller/Addon.php:390-394](../app/admin/controller/Addon.php#L390-L394)）。
>
> **更关键：`ymwl_addon` 本身只是可查询投影**（见 [model/Addon.php:124-132](../app/admin/model/Addon.php#L124-L132) 的注释），权威源是 `addons/{name}/info.json` 与云端接口，所以表里的 `status` 要**分行看**：
>
> - **本地有包的行**（`version` 非空）：`rebuild('local')` 第 1 步先整体清成默认值，第 2 步再按 `info.json` 的原值回写（[model/Addon.php:148-165](../app/admin/model/Addon.php#L148-L165)），因此 `status=0` 就是「这个插件在本地被停用了」，可以信；
> - **纯云端行**（`version` 为空、只有 `net_version`）：`status` / `install` 取 `localDefaults` 的写死值（`status=1`、`install=0`，[model/Addon.php:23-35](../app/admin/model/Addon.php#L23-L35)），没有意义——这种行界面上连开关都不显示。
>
> 结论：判「装没装」只看 `install`；判「启没启用」看本地 `info.json` 的 `status`（或本地行的 `status`），**别拿纯云端行的 `status` 下任何结论**。
>
> **怎么读这三个字段**（稳定判据，不随插件增减变化）：`version` 非空 ⇒ 本地 `addons/{name}/` 有包（[model/Addon.php:15-20](../app/admin/model/Addon.php#L15-L20) 注释即为此口径）；`install=1` ⇒ 已安装；`net_version` 非空 ⇒ 云端可下载，与本地无关。
> 本节不再记录「此刻有几行、谁装了谁没装」——上一版那样写，插件一装整段就作废，故改为上面的现场查法。
>
> **不需要手工写库**：重新打开一次后台「插件」列表就会走 `sync() → rebuild('local')`，其第 3 步把
> `version` 与 `net_version` **都为空**的行归入「两个来源都不存在」并自动删除（[model/Addon.php:167-171](../app/admin/model/Addon.php#L167-L171)），
> 会被清掉的只有两个字段都为空的行；`net_version` 非空的行会正常保留，属「云端有、本地未取包」的常态，不是脏数据。注意这一步是后台页面自带的正常行为，但会 `DELETE` 投影行，
> 因此在未备份的库上执行前请先确认。
>
> **历史布局备注**（插件文件在本副本时成立，重装后可对照）：`dchaxun` 的 `public/` 已发布到宿主 `public/`，
> `controller/`、`view/`、`fun.php` 属历史遗留布局仍留在插件目录，其中 `controller/` 就是该插件的前台入口（如 `verifier/login`）；
> `formcollect` 的 `addons/{name}/app/`、`controller/`、`view/`、`public/` 也曾留在插件目录里。这套遗留布局**新插件不要沿用**。
>
> `dchaxun` 的核销模块可当作「插件前台 H5 + 台账」的**形态参考**（历史记录：本副本内 `app/admin/controller/dchaxun/` 与 `public/static/addons/dchaxun/` 均不存在，以下路径随插件走）：前台 `controller/Verifier.php`（`login` / `hexiao` / `mine` / `records` / `records_data` / `check` / `writeoff`）配 `view/verifier/*.html`，扫码库落在 `public/static/addons/dchaxun/verifier/html5-qrcode.min.js`（本地文件，不走 CDN），核销流水写宿主表 `ymwl_addon_dchaxun_writeoff_log`，后台报表在宿主 `app/admin/controller/dchaxun/Writeoff.php`。插件自身没有路由/模型目录时，后台页面一律建在宿主 `app/admin/` 下，跟其它模块保持一致。

---

<a id="layout"></a>
## 二、目录结构

标准插件（新插件按这个写）：

```text
addons/{name}/
├── Plugin.php          # 必需：插件主类（install / uninstall / 事件钩子）
├── info.json           # 必需：插件信息与兼容性声明
├── menu.php            # 可选：后台菜单与权限节点
├── config.php          # 可选：配置项定义
├── config.html         # 可选：配置页模板（不写则用默认模板）
├── console.php         # 可选：命令行注册
├── install.sql         # 可选：安装建表
├── uninstall.sql       # 可选：卸载删表
├── app/                # 可选：后端代码，安装时移动到项目 app/（装好后本目录不留，见下文）
├── public/             # 可选：静态资源，安装时移动到项目 public/（同上）
├── library/            # 可选：工具库，留在插件目录不移动
├── patches/            # 可选：补丁，安装时修改现有文件
├── update/             # 可选：升级脚本（升级包用）
├── file_map.json       # 文件移动账本（系统生成；二开按需补登/移除）
└── db_map.json         # 建表账本（系统生成；二开按需补登/移除）
```

`file_map.json`、`db_map.json` 由系统在安装/升级时生成，是卸载还原与兜底清库的依据。

**二开（在已运行的项目里直接改插件代码）时必须同步维护这两个账本**。框架的安装是「移动」、卸载是「按账本移回」：账本里没有的文件，卸载时既不搬回也不删除，会残留在项目目录里。

**本仓库口径：插件目录不保留 `app/`、`public/` 镜像，代码只有宿主一份**（2026-11-13 起，`source` 已按此清空）。改代码只改宿主，不用维护两份；插件目录里只留安装时不搬的原生部分（`Plugin.php`、`info.json`、`library/`、`view/`、`controller/`、`data/`）。规则四条：

1. **修改**：只改宿主 `app/...`、`public/...`，不往插件目录复制；
2. **补登**：新增文件时在 `file_map.json` 的 `files` 里加「相对项目根路径 => 相对项目根路径」（两侧同构、反斜杠分隔、按字母序插入），已有的条目不要改；
3. **删除**：宿主文件与 `file_map.json` 里对应的那一条，两处一起删。只删账本不删文件，卸载时会漏搬、留下残留；只删文件不删账本，卸载时会去搬一个已经不存在的文件，账本从此不可信。数据表同理，从 `db_map.json` 的 `tables` 里移除；
4. **建表**：新增数据表在 `db_map.json` 的 `tables` 里补表名（**不带** `ymwl_` 前缀）。

底线：账本每个**值**（项目根路径）必须真实存在；**键**（插件目录路径）允许不存在，这就是标准安装态。正常安装与在线升级由系统整体重写账本，不需要人工干预。

自检两条：账本每个值在项目根存在；宿主里没有漏登的插件文件。

**要单独发这个插件的 ZIP 时用 `php think addon:pack {name}`**（框架安装靠「把 `app/`、`public/` 搬到项目根」，包里没有源码就装不出文件）：命令按 `file_map.json` 从宿主**直读**源码写进 ZIP，全程不往 `addons/{name}/` 写文件，**不产生镜像副本**；包内自动把 `info.json` 的 `install` 置 0（目标站点靠它判断能不能点安装，写 1 会被「插件已安装」挡回）、自动排除 `file_map.json` / `db_map.json`、按 `install.sql` 校验 `addon_{name}_` 表名前缀；账本有条目在宿主不存在时直接中止并逐条列出，修好账本再打。ZIP 第一层是 `{name}/`，解压到 `addons/` 即得 `addons/{name}/`。若坚持手工打包，仍按 [docs/addons/dev.md](../docs/addons/dev.md)「发布前自检」第 9 条排除两个账本。

**密钥不随包出门**：插件 `config.php` 里标了 `'secret' => true` 的配置项（如 `api_key`、`embedding_api_key`），打包时由命令把 `value` 清空并打印「密钥字段已清空 N 个」，客户安装后在后台自己填。新增密钥类配置项时**必须补这个标记**，否则会随包发出去。

---

<a id="minimal"></a>
## 三、从零写一个最小插件

目标：只加一个后台菜单和一个空白页面，先跑通流程。

### 第 1 步：建目录和 info.json

`addons/demo/info.json`：

```json
{
    "name": "demo",
    "title": "演示插件",
    "description": "我的第一个插件",
    "author": "you",
    "website": "",
    "version": "1.0.0",
    "build": "2026-10-17 10:00:00",
    "status": 0,
    "install": 0,
    "is_set": 0
}
```

| 字段 | 含义 | 备注 |
|---|---|---|
| `name` | 英文标识 | 只能小写字母/数字；决定目录名、命名空间、权限标记，**安装后永远不要改** |
| `title` | 显示名 | 后台菜单与插件列表显示，可改 |
| `description` | 描述 | 插件列表展示 |
| `author` / `website` | 作者与主页 | 可为空 |
| `version` | 版本号 | 升级判断依据，必须单调递增 |
| `build` | 构建时间 | 升级包必须同步提升 |
| `status` / `install` | 安装状态 | 源码默认 `0`；安装后系统写 `1`，升级包不用手工维护 |
| `is_set` | 是否有设置页 | 有 `config.php` 时置 `1`，没有则 `0` |
| `is_admin` / `is_index` | 模板预留标记 | 保持默认 `"0"` |
| `require_php` | 最低 PHP 版本 | 运行时校验，如 `"8.2.0"` |
| `require_framework` | 框架版本声明 | **元数据**：当前安装器不校验，只用于云端/展示 |

### 第 2 步：写 Plugin.php

```php
<?php

namespace addons\demo;

use think\Addons;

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
}
```

要点：

- 命名空间固定 `addons\{name}`；
- 类名固定 `Plugin`，继承 `think\Addons`；
- `install()` / `uninstall()` 必须实现，返回 `true` 表示本步成功；
- 其它公开方法会自动注册为事件钩子（见 4.1）。

### 第 3 步：写 menu.php

```php
<?php

return [
    [
        'pid'        => 0,
        'title'      => '演示插件',
        'href'       => 'demo',
        'type'       => 1,
        'authopen'   => 1,
        'menustatus' => 1,
        'icon'       => 'fa fa-file',
        'sort'       => 0,
        'status'     => 1,
        'sublist'    => [
            [
                'title'      => '演示页面',
                'href'       => 'demo.demo/index',
                'type'       => 1,
                'authopen'   => 1,
                'menustatus' => 1,
                'sort'       => 100,
                'status'     => 1,
            ],
        ],
    ],
];
```

字段说明：

| 字段 | 作用 |
|---|---|
| `pid` | 父级 id；顶级菜单写 `0` |
| `title` | 菜单文字 |
| `href` | 顶级写插件名；子菜单写 `插件名.控制器/方法` |
| `menustatus` | `1` 显示在左侧菜单；`0` 仅作权限节点 |
| `type` / `authopen` / `status` | 按模板保留（`1`） |
| `icon` | Font Awesome 类名 |
| `sort` | 排序，越小越靠前。**同一层级从 0 开始按 100 递增**（`0 / 100 / 200 …`），预留空档方便后期往任意两项之间插菜单，不用把后面的序号全改一遍；纯权限节点（`menustatus=0`）不参与展示排序，统一填 `0` |
| `sublist` | 子菜单数组，可嵌套 |

### 第 4 步：加一个后端页面

> 这里是**还没安装的插件包**，源码得写在包内 `app/` 下，安装时才会被搬到项目根；
> 已经装好的插件只改宿主（见本文「二、目录结构」里的二开维护规则），插件目录不保留 `app/`、`public/` 镜像。

`addons/demo/app/admin/controller/Demo.php`：

```php
<?php

namespace app\admin\controller;

use app\common\controller\AdminController;

class Demo extends AdminController
{
    public function index()
    {
        return '演示页面';
    }
}
```

> 文件在插件的 `app/` 下，但命名空间是 `app\admin\controller\...`，不是 `addons\demo\app\...`。安装时 `app/` 内容会被移动到项目 `app/`，命名空间必须与项目对齐才能自动加载。

把插件目录放进 `addons/`，到后台「插件管理」点安装，左侧出现「演示插件」即成功。

---

<a id="files"></a>
## 四、各文件详细写法

### 4.1 Plugin.php —— 事件钩子

除 `install` / `uninstall` 外，Plugin 类里定义的其它公开方法会自动注册为事件钩子。例如：

- `adminLayoutScripts()`：向后台布局注入 JS；
- `apiMenuItems($admin)`：向手机端功能列表注入菜单；
- `ssoTokenIssued($params)`：单点登录后触发。

触发点用 `hook('方法名')` 或 `Event::trigger('方法名', 参数)`；多个插件定义同名钩子会共存（按返回值拼接或合并）。钩子只做“增量”，不要在这里改数据库结构。

**只有「已安装且已启用」的插件才登记钩子**（框架 v1.2.7 起）：`info.json` 的 `install` 与 `status` 同时非空才会扫描它；后台停用插件后钩子在下一个请求即不再触发，不需要把目录移出 `addons/`。同一份名单也决定 `fun.php` / `route.php` / `service.json` / `command.php` / `console.php` 是否加载，所以 `uninstall()` 不要依赖 `fun.php` 里定义的函数（停用状态下卸载时它没有被 include）。

### 4.2 info.json —— 版本与兼容性

- 运行时校验：`require_php`（PHP 版本下限），不满足直接报错阻止安装/升级；
- 仅元数据：`require_framework`，当前安装器不校验，不要把它当安全边界；
- 升级时系统会强制把 `status` / `install` 恢复为 `1`，作者不用手工维护这两个字段。

### 4.3 menu.php —— 菜单树

`href` 规范：

- 顶级：插件名（`demo`）；
- 菜单/按钮：`插件名.控制器/方法`（`demo.demo/index`）。

`sort` 规范：同一层级的可见菜单从 `0` 开始按 `100` 递增（`0 / 100 / 200 …`），不要写连号 `1 / 2 / 3`；`menustatus=0` 的权限节点统一 `sort=0`。

安装时整个菜单树写入 `ymwl_auth_rule`，每个节点带 `plugin={name}` 标记；卸载按标记统一删除，**不需要**在 `uninstall.sql` 里手写删菜单。新增动作（如 `stream`、`confirm`）必须补 `menustatus=0` 的节点，否则非超管进不去（后台是「没登记节点就拒绝」）。菜单写入 / 删除 / 改显示状态后，框架会调一次 `CacheService::clearAuthCache()`，新菜单与新节点对已登录管理员即时生效，不需要手动清缓存。

**升级后节点补齐（2026-11-27 起口径已变）**：`AddonService::addAddonMenu()`（安装与「启用」共用）改为**按 href 认节点**，不再把 `pid` 纳入判重；命中既有节点时复用原编号，并把 `pid / href / plugin / title / icon / sort / menustatus` 纠正为 `menu.php` 的定义，然后**继续递归子节点**——所以升级新增的动作在「禁用 → 启用」时就能补进去，不必再靠 `php think auth:check --sync`。`updateMenu()`（升级路径）同口径，标题与父级变化都不再新增节点。两个后果要知道：① 后台手工调过的排序与显示状态，会在下次启用插件时被 `menu.php` 覆盖；② 历史已经产生的重复节点不会被自动清理，需人工核对（`SELECT id,pid,href,title,plugin FROM ymwl_auth_rule WHERE plugin='{name}' ORDER BY href,id`）。`auth:check --sync` 仍可用来对账（只插不覆盖），`auth:check` 用于体检。插件若有 `export` 等数据外泄动作，`menu.php` 里必须有对应节点，否则只有超管能用。详见 [WIKI.md](../WIKI.md#admin-auth)。

**一个插件只写一个顶级节点**：`getMenu()` 会把 `menu.php` 的**每个顶层元素**都设成 `pid=0`，所以顶层写成两条就会出现两个并列的一级菜单（controller 入口不要单独摆顶层，放进 `sublist`）。正确形状是「1 个顶级（`href` 写插件名）+ `sublist` 里挂各控制器入口」，参照 `PluginBuilder::menuPhp()` 生成的模板。

### 4.4 install.sql / uninstall.sql —— 建表删表

表名统一用 `ymwl_` 当占位前缀，安装时替换为实际前缀：

```sql
CREATE TABLE IF NOT EXISTS `ymwl_addon_demo` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '名称',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='演示插件';
```

```sql
DROP TABLE IF EXISTS `ymwl_addon_demo`;
```

命名硬规则：表名必须是 `addon_{name}` 或以 `addon_{name}_` 开头（如插件 `demo` → `addon_demo` / `addon_demo_item`）；历史白名单插件 `wechat`、`database` 豁免。不符合会在安装时直接报错。

> MySQL 的 DDL 会隐式提交：安装/卸载事务能回滚 DML，但已执行的 `CREATE TABLE` / `DROP TABLE` 不会随事务回滚。脚本失败后要人工核对残留表，再决定重装或清理。
>
> 安装成功后系统把 `install.sql` 里的表名写入 `db_map.json`；卸载时按 `db_map.json` + `addon_{name}` 前缀扫描兜底删表，并清理这些表的 `system_field` 配置与 `addon_config` 配置。

### 4.5 config.php —— 配置项

```php
<?php

return [
    'wss_host' => [
        'title' => 'WSS 连接地址',
        'type'  => 'text',          // 常用：string|text / number / textarea / select / radio / switch / array
        'value' => '127.0.0.1',
        'tip'   => '说明文字（给填的人看）',
    ],
];
```

业务代码取值：

```php
$conf = get_addons_config('demo', true); // true 返回 ['wss_host' => '127.0.0.1'] 键值对
echo $conf['wss_host'];
```

约定：

- 默认 `config.html` 只渲染 `text` 与 `number`；开关类用 `radio` 时把配置项 `type` 写成 `radio` 并加 `options` 数组（如 `['1' => '开启', '0' => '关闭']`，取值仍是 `0/1`），模板需自带该分支——`aiassistant` 就是这么做的（参考 `addons/aiassistant/config.html`，**随插件走**，引用前先查该插件目录在不在）；需要 `array`、多选、上传等控件时同样自带 `config.html`；
- `default` 键由宿主 `Addon::config()` 统一兜底：配置项 `value` 为空时用它填充输入框，保存时同样兜底，因此默认值会真正落到 `config.php` 的 `value`（如 `aiassistant` 的 `admin_base_url` 自动取当前后台入口地址：`url('/')` 按实际入口生成，入口改名后自动跟随，不写死 `admin.php`）。注意保存会 `var_export` 回写整个数组，`default` 的动态表达式会被固化为当时的字符串；
- `config.php` 顶层会被无框架上下文 `require`（如 CLI 脚本），**不要直接调用 `url()`、`request()` 等框架函数**，需要时加 `function_exists()` 守卫并给出空值兜底；
- `config.html` 里的字段名统一 `row[键名]`；
- 键 `rewrite` 的数组会被同步进 `config/addons.php` 的 `route`（键 = 对外 URL，值 = `插件/控制器/操作`），同步方式是**先清后写**：本插件的旧规则先被删掉再写入本次规则，所以后台删掉的地址会真正从 `route` 消失（旧版用 `array_replace` 只增不删，删掉的地址会一直生效）；同一个 URL 只能属于一个插件，冲突会在保存配置和启用插件时拦下；前台页面/接口同样可以用它把插件名藏掉：`dchaxun` 用 `/h5/login` → `dchaxun/verifier/login`、`/h5/hexiao` → `dchaxun/verifier/hexiao`；插件内跳转一律用 `addon_url('dchaxun/verifier/hexiao')` 生成，规则尚未同步或未命中时自动回退原生 `/addons/...` 地址；
- `config/addons.php` 只保存 `autoload` / `route` / `service` 三类真配置，**`hooks` 不落盘**：它是每个请求由 `think\addons\Service::autoload()` 按当前插件目录重建的「插件方法名 → 插件」投影（`register()` 里 autoload 先于 loadEvent），文件里那份只是上次写盘的快照；手工从磁盘删插件目录不会触发改写，快照就会残留成本地已不存在的名字（历史上留下过 `wechat`/`dchaxun`/`formcollect`，还会被下次请求的 autoload 又并回内存）。`AddonService::writeAddonsConfig()` 是**唯一写盘出口**：写前 `unset` 掉 `hooks`，并在 `config/addons.php.lock` 上取 `flock` 独占锁把写入串起来（该锁文件恒为 0 字节，只作排队用，别拿它的内容判状态、也别手工删），防「保存插件配置」「启用/禁用插件」「卸载清 route」并发时后写者覆盖前者。2026-12-02 收掉两处旁路：卸载不再自行 `file_put_contents`，`clearPluginRoutes()` 里那份按「值以 `插件名/` 开头」判归属的重复循环也删掉、统一转调 `syncPluginRoutes($name, [])`（两份归属判定会漂移：旧写法漏清带前导斜杠或缺尾段的规则，数组写法的规则值进 `strpos()` 还会直接致命错误）——**新加写盘路径必须走 `writeAddonsConfig()`，不要自己写文件；清规则也只调 `syncPluginRoutes()`，不要再复制一份判定循环**；
- 保存设置时 `set_addons_config()` 会重写插件目录的 `config.php`，并在 `addon_config` 表存在时同步一份；读取时数据库值优先、回退 `config.php` 默认值，`addon_config` 表不存在则自动降级为纯文件模式；
- **密钥类配置项要标 `'secret' => true`**：`config.php` 属于插件包、设置页保存也会把表单值写回文件，所以密钥会随包分发。标了这个键之后，`addon:pack` 打包时自动把该字段 `value` 置空（客户安装后自行填写，输出会打印「密钥字段已清空 N 个」）。**不要再用 `.env` 存密钥**：站点根被当作网站根时 `.env` 可被直接下载；读取侧按「插件配置优先、`.env` 仅作旧站兼容」。

### 4.6 app/、public/、library/ —— 代码往哪放

| 目录 | 装到哪里 | 用途 |
|---|---|---|
| `app/` | 项目 `app/`（移动） | 控制器、模型、服务等后端代码 |
| `public/` | 项目 `public/`（移动） | JS / CSS / 图片等静态资源 |
| `library/` | **留在插件目录不移动** | 只存在一份的工具库，用绝对路径引用 |

静态资源按归属分开放（硬性规定）：

- **后台侧（admin 模块）**：控制器、模型、视图在 `app/admin/.../{插件名}/`；后台控制器 JS 放 `public/static/admin/js/{插件名}/{控制器}.js`，文件名与控制器一致，框架会按控制器名自动推导路径（`source.Goods` → `admin/js/source/goods.js`），控制器里不需要写 `assignconfig`。
- **前台侧（插件自己的页面）**：必须放 `public/static/addons/{name}/`，模板用 `__MY_PUBLIC__/static/addons/{name}/...` 引用。

| 阶段 | 后台 JS（admin 模块） | 前台资源 |
|---|---|---|
| 插件包内 | `addons/{name}/public/static/admin/js/{插件名}/...` | `addons/{name}/public/static/addons/{name}/...` |
| 安装后 | `public/static/admin/js/{插件名}/...` | `public/static/addons/{name}/...` |
| 模板/加载 | 框架按控制器名自动加载，无需手写路径 | `__MY_PUBLIC__/static/addons/{name}/...` |

原因：安装时目标位置有同名文件会导致整个安装失败；目录独立才能保证卸载干净、多插件共存、升级只覆盖自己。后台 JS 放 `public/static/admin/js/{插件名}/` 是有意为之：路径能被框架自动推导，省掉每个控制器里一行 `assignconfig`，也不会因为漏写某一处而导致页面没脚本；同时仍以插件名独立成目录，不与宿主或其它插件撞名。仍然**禁止**散放在 `public/static/js/`、`public/static/admin/js/` 根下、`public/static/common/` 等公共目录，也禁止多个插件共用目录。

> 后台侧示例：插件 `demo` 的后台 JS 落在 `public/static/admin/js/demo/`，装好后由 `file_map.json` 记录、卸载时按账本搬回；具体哪个插件带了哪些脚本，以磁盘现场和该插件的账本为准。

`library/` 用绝对路径引用，例如：

```php
require root_path() . 'addons/demo/library/tool.php';
```

### 4.7 mcp_tools.php —— 向 MCP 申报工具

插件若自带 MCP 工具类（实现 `ymwl\think8mcp\MCP\Tools\ToolInterface`），在**插件根目录**放一个 `mcp_tools.php` 申报，不要回头去改宿主 `config/mcp.php`：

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
- **类名写“安装后的位置”**：工具类仍放插件 `app/mcp/` 下，装完落到宿主 `app/mcp/`，命名空间保持 `app\mcp\...`；
- **生效条件**：宿主 `config/mcp.php` 的 `custom_tools` / `in_site_tools` 调用 `app\mcp\McpToolRegistry`，注册器只登记「`info.json` 的 `install=1`」且「类文件真实存在」的申报项——卸载后工具自动从清单消失，宿主配置一行不改；
- **装/卸后要重连**：正在运行的 MCP 客户端（IDE 工具面板等）重连一次才刷新工具清单；
- 工具类本身的写法要求（两段式、禁止 `echo`/`exit`、输出体量控制）见 [AI 助手与 MCP 工具](../docs/fhx/ai-mcp.md)。

---

<a id="lifecycle"></a>
## 五、安装 / 卸载 / 升级发生了什么

核心逻辑在 `app/admin/service/AddonLifecycle.php`；文件移动与账本在 `app/admin/service/AddonFileManager.php`。

### 5.1 安装（install）

1. 插件目录不存在时从云端下载解压到 `addons/{name}/`；
2. 读取 `info.json`，已安装（`status=1`）则拒绝重复安装；
3. PHP 版本检查（`require_php`）；
4. 调 `Plugin::install()`；
5. 数据库事务：清理历史权限节点 → 写菜单（`menu.php`）→ 执行 `install.sql`；
6. 解析 `install.sql` 的建表清单，写 `db_map.json`；
7. **移动文件**：把 `app/`、`public/` 原子移动到项目对应目录（覆盖同名宿主文件前先留底到 `runtime/backup/addon_{name}_{时间戳}/`）；
8. 全部成功后写 `file_map.json`（提交点）；
9. 应用 `patches/`、写配置、刷新插件列表与缓存。

第 7、8 步是整体原子的：全部移动成功才写账本；任一步失败会把已移动的文件移回，
并把被覆盖掉的宿主旧文件从留底写回（否则那些位置会变空）。

### 5.2 卸载（uninstall）

1. 调 `Plugin::uninstall()`；
2. 还原 `patches/` 补丁；
3. 数据库事务：删除该插件的 `auth_rule` 菜单 → 执行 `uninstall.sql`；
4. 兜底清理：`db_map.json` + `addon_{name}` 前缀扫描删表 → 清 `system_field` 字段配置 → 清 `addon_config` 配置；
5. 按 `file_map.json` 把文件移回插件目录；
6. 文件全部移回成功后才删除 `file_map.json`；
7. 更新 `status` / `install`、清路由与缓存。

若 `file_map.json` 缺失或损坏，系统不会盲目移动文件，而是跳过文件还原；此时需要人工核对手工清理。

### 5.3 升级（upgrade）

0. 前置检查（都在下载之前）：目录有 `custom.lock` 直接拒绝；`install != 1` 报「插件未安装，升级失败」——**`status=0`（停用中）不拦**，故障插件先停用、等修版再升级是常态；
1. 下载升级包并解压到 `addons/{name}/`；
2. 重新读取升级包里的 `info.json` 做兼容性检查；
3. 数据库事务：执行 `update/menu_{version}.php` → 执行 `update/{version}.sql`；
4. 文件分发：`app/`、`public/` 覆盖移动到项目（覆盖前把宿主旧文件留底到 `runtime/backup/addon_{name}_{时间戳}/`，同一插件只留最近 5 份，留底失败即中止）；
5. 应用本次新增补丁；
6. 合并新增映射到 `file_map.json`（提交点）；
7. 回写 `info.json`：`install` 强制为 `1`，`status` 保持升级前的启用状态（升级不会把停用中的插件打开），清缓存。

失败回滚：补丁还原 + 本次移动的文件移回 + 被覆盖的宿主旧文件从留底写回；账本不提交。
留底只能把宿主文件退回升级前，`addons/{name}/` 里被解压覆盖的内容与数据库变更都不还原。

> **二开锁定**：企业二开项目可在插件目录放 `custom.lock`（JSON，含 `reason` 与二开文件清单）。`AddonLifecycle::upgrade()` 会在下载升级包之前读取该文件并直接拒绝升级，避免 `addons/{name}/` 与项目 `app/public` 下的定制代码被覆盖。删除该文件即可恢复在线升级；同时建议把 `info.json` 的 `build` 设为远期时间（如 `2099-12-31 23:59:59`），让后台「更新」按钮不显示、云端也无包可发。

### 5.4 演示数据（demo）

插件可选提供演示数据包，框架统一负责安装时导入、卸载或「清除演示」时清理，插件本身不需要写演示代码。

目录约定：

```text
addons/{name}/
├── demo.sql            # 可选：演示 SQL（建表、插数据、system_field 配置）
├── demo_down.sql       # 可选：清除演示数据的 SQL（只清非演示表里的演示记录）
├── demo/public/        # 可选：演示静态资源，导入时按相对路径复制到项目 public/
└── demo_map.json       # 框架生成，勿手改
```

后台行为：

- 插件未安装且插件目录存在 `demo.sql` 或 `demo/` 时，才显示「安装+演示」按钮；「安装+演示」= 安装成功后调用 `AddonDemoManager::import()`；
- 演示数据导入成功后显示「清除演示」按钮，执行：`demo_down.sql` → 删除演示表 → 删除 `system_field/system_model` → 删除导入时实际复制的演示文件 → 删除 `demo_map.json`；
- 清除前会核对演示表当前行数/字段数与导入时是否一致；存在新增数据或新增字段时**拒绝清除**，避免误删用户后来录入的数据；
- 安装时会清理插件包内可能残留的 `demo_map.json`（它只应存在于运行时，打包时应排除）；
- 卸载插件时自动清理演示表、字段配置、实际复制的演示文件和台账（不执行 `demo_down.sql`，由插件 `uninstall.sql` 负责）。

`demo.sql` 约定：

1. 表名必须以 `addon_{name}` 或 `addon_{name}_` 开头；
2. 不要依赖固定自增 ID；跨表引用用 `LAST_INSERT_ID()`；
3. 管理员 ID 用 `@admin_id`、当前时间用 `@now`（框架执行前自动设置）；
4. `INSERT` 的列必须与目标系统表结构一致（框架会预检并给出明确错误）；
5. 演示表不能已存在；不要用 `DROP TABLE` 清理非演示表；
6. 演示静态资源放在 `demo/public/`，按项目 `public/` 的相对路径镜像；目标文件已存在时跳过、不覆盖。

> 演示数据是否设为默认查询等业务语义由插件自己的 `demo.sql` 决定，框架不做业务假设。

---

<a id="upgrade"></a>
## 六、插件升级教程

升级包是给已安装插件打的增量 ZIP，只放本次改动。

### 6.1 升级包结构

```text
demo/                        ← 这一层必须保留
├── app/                     # 本次改动的后端文件（可选）
├── public/                  # 本次改动的静态资源（路径与原包一致）
├── library/                 # 本次改动的工具库（可选）
├── info.json                # 必需：version / build 必须提升
├── update/                  # 可选：升级脚本
│   ├── menu_1.0.1.php       # 菜单更新
│   └── 1.0.1.sql            # 升级 SQL
└── patches/                 # 可选：本次新增的补丁（只增不改）
```

### 6.2 一次完整升级

以 `demo` 从 `1.0.0` 升到 `1.0.1`（改一个控制器、加一张表）为例：

1. **改 `info.json`**：`version` 改 `1.0.1`，`build` 同步更新；
2. **放改动文件**：新版控制器放 `demo/app/admin/controller/Demo.php`；
3. **写升级 SQL**：`demo/update/1.0.1.sql`，文件名与版本号严格对应；
4. **打 ZIP**：压缩后第一层必须是 `demo/`，不能把 `app/`、`info.json` 散在根上；
5. **后台升级**：插件列表点「升级」。

### 6.3 升级时文件怎么分发

- `app/`、`public/`：覆盖移动到项目；同名旧文件先删再换，新文件追加；
- `library/`：解压即覆盖，不移动；
- `update/*.sql`、`update/menu_*.php`：执行数据库与菜单更新；
- `patches/`：只应用本次新增的补丁（幂等）。

升级成功后 `file_map.json` 合并新映射（同名覆盖、新增追加），保证卸载仍能完整还原。

### 6.4 升级包硬规则

1. ZIP 必须带 `{name}/` 这一层；
2. `info.json` 的 `version` 与 `build` 必须提升；
3. `status` / `install` 不用手工改，升级后系统会恢复为 `1`；
4. 补丁只增不改（见 7.3）；
5. 纯 SQL/菜单升级可以只放 `info.json` + `update/`。

---

<a id="patches"></a>
## 七、补丁 patches 怎么写

补丁用于修改项目里**已有的文件**（不是新增文件），放 `patches/`，一个 JSON 一个补丁。

| 类型 | 作用 | 典型场景 |
|---|---|---|
| `marker` | 往文本文件插入带标记的代码块 | 往 `config/console.php` 注册命令、往布局注入 loader |
| `json_structure` | 往 JSON 数组追加一项 | 往 `pages.json` 的 `subPackages` 注册分包 |
| `json_object` | 往 JSON 对象写一个键 | 往 `manifest.json` 的 `nativePlugins` 声明原生插件 |

### 7.1 marker

```json
{
    "type": "marker",
    "target": "config/console.php",
    "marker": "addon:demo",
    "inserts": [
        {
            "anchor": "'app\\admin\\command\\Min',",
            "position": "after",
            "content": "\n        // ==== addon:demo BEGIN ====\n        ['app\\admin\\command\\Demo'],\n        // ==== addon:demo END ===="
        }
    ]
}
```

- `target`：相对项目根的文件；
- `marker`：标记名，插入内容包在 `// ==== 标记 BEGIN/END ====` 之间，卸载按标记删除；
- `inserts`：`anchor` 锚点、`position`（`before` / `after`）、`content` 插入内容。

> 往 HTML/JS 注入时，`//` 注释必须写在 `<script>` 内部；一个文件只保留一对 BEGIN/END；`<script src>` 不要放在 END 之后。

### 7.2 json_structure

```json
{
    "type": "json_structure",
    "target": "public/static/addons/demo/config.json",
    "array_path": "items",
    "match_key": "id",
    "item": {
        "id": "demo-item",
        "title": "示例项"
    }
}
```

### 7.3 json_object

```json
{
    "type": "json_object",
    "target": "public/static/addons/demo/manifest.json",
    "object_path": "thirdParty.plugins",
    "key": "fhx-demo",
    "value": {}
}
```

### 幂等与「只增不改」

- 补丁应用是幂等的：marker 已有标记、数组已有同 `match_key` 项、对象已有该 `key` 时跳过；
- 升级包的 `patches/` 只放**新增**补丁，历史补丁不用重复放；
- **已发布的补丁文件不要再改内容**：卸载按文件名与标记还原，改旧补丁会导致“装的是旧内容、还原按新内容”而卸不干净。要改就新增补丁文件。

---

<a id="pitfalls"></a>
## 八、常见坑

1. **`name` 永远别改**：改名会断掉目录名、命名空间、`plugin` 标记、权限节点与账本。只改 `title` 等展示字段。
2. **表前缀写 `ymwl_` 占位**：安装时自动替换，别写真实前缀。
3. **表名必须符合 `addon_{name}` / `addon_{name}_*`**：否则安装被命名检查拦下；规范对所有插件一律强制，没有豁免名单。
4. **`app/` 里的命名空间是 `app\...`**：只有 `Plugin.php` 用 `addons\{name}`。
5. **`file_map.json` / `db_map.json` 要与文件保持一一对应**：新增的补登、删除的随文件一起删，已有的条目不要改；只加不删会把废弃代码打包发出去，文件删了账本不删则卸载会去搬一个不存在的文件、账本从此不可信（见「插件是什么」一节的二开规则）。唯一例外是文件本身搬家（如后台 JS 从 `public/static/addons/{name}/admin/` 移到 `public/static/admin/js/{name}/`）：账本的键与值要一起改到新路径，否则卸载会按旧路径找不到文件、留下残留。
6. **装/卸是「移动/移回」而不是复制**：标准安装后 `addons/{name}/app/`、`public/` 不存在（文件已在项目根）；本仓库口径是不保留镜像，这两个目录只在两种情况下出现——插件还没安装（源码待搬），或者刚执行过卸载（框架把宿主文件搬回插件目录，此时它们是唯一代码副本，别手工删除）。
7. **静态资源按归属放**：后台 JS 放 `public/static/admin/js/{插件名}/`（框架按控制器名自动加载），前台资源放 `public/static/addons/{name}/`；两类都要求以插件名独立成目录，别散在公共目录里。
8. **默认模板按类型通用渲染**（2026-11-29 起）：`string` / `text`、`number`、`textarea`、`select`、`radio`、`switch`、`array`（键值对）都能直接出控件，未知类型输出纯文本；提交名统一 `row[键名]`，不用再给配置项写 `name` 键。只有要专用表头/说明（如伪静态）或模板里没有的控件（多选、图片上传）时才自带 `config.html`。写自带模板时注意：引擎的 `default_filter` 已是 `htmlentities`，值再加 `|htmlentities` 会双重转义，`extend` 这类属性片段要加 `|raw`。`default` 是宿主兜底用的默认值键：`value` 为空时渲染填充并在保存时落库。
9. **升级三件事**：ZIP 带 `{name}/` 层、`version` + `build` 提升、补丁只增不改。
10. **`library/` 不移动**：用 `root_path() . 'addons/{name}/library/...'` 引用。
11. **DDL 不受事务保护**：`install.sql` / `uninstall.sql` 失败后要人工核对残留表。
12. **新增后台动作要补权限节点**：`menu.php` 里补 `menustatus=0` 的节点，否则非超管进不去（默认拒绝）；插件升级后「禁用 → 启用」即可递归补齐（2026-11-27 起 `addAddonMenu()` 命中已存在父节点也会继续往下走），`php think auth:check --sync` 仍可用于对账。AI 助手插件就是按这个规则维护 `chat` / `stream` / `confirm` 等节点的。工具类动作拿不准要不要单独建节点时，先看它是不是页面自带的框架接口（上传、地区这类走 `AuthService::PUBLIC_ACTIONS`），业务动作一律建节点。
13. **改完代码同步改文档**：框架级规则改本手册，**插件业务规则改插件目录内的 `README.md`**（如 `dchaxun/README.md`，该路径随插件走，未安装时不存在），只有项目级内容改 [WIKI.md](../WIKI.md)。**版本流水不写进 `README.md`**：过程记录（每版改了什么、当时怎么验证、当年怎么回退）放插件目录的 `CHANGELOG.md`，`README.md` 只留当前口径加一版一行的变更索引（章节号与 `CHANGELOG.md` 对齐）；`CHANGELOG.md` 里的旧字段名、旧配置项、旧网址都是当时的状态，不作现行依据。插件根下的文档类文件（`README.md`、`CHANGELOG.md`）**不进 `file_map.json`**——插件目录本身就是打包基准，不搬宿主。已分层的插件现场看 `addons/*/CHANGELOG.md` 在不在，本手册不记名单。
14. **在框架外（如手工 / MCP）执行了 `ALTER TABLE`，必须刷表结构缓存**：`think-orm` 会把表结构缓存在 `runtime/cache`，且 `getTableFields()` 不接受 `force` 参数，直接重新读仍拿到旧列，写入新列时报 `fields not exists`。刷新用 `Db::connect()->getSchemaInfo('ymwl_表名', true)`（或删缓存后 `php think clear`），否则网页端会一直当新列不存在。
15. **菜单 `sort` 按 100 递增预留空档**：`menu.php` 同一层级的可见菜单从 `0` 开始写 `0 / 100 / 200 …`，禁止连号 `1 / 2 / 3`，否则后期往中间插一个菜单就得把后面全部重排；`menustatus=0` 的权限节点不参与排序，统一 `sort=0`。

---

<a id="changelog"></a>
## 九、变更记录

| 日期 | 变更 |
|---|---|
| 2026-12-03 | **移除 `uniapp/` 的安装/升级搬移**：`AddonLifecycle` 安装阶段与 `distributeUpgradeFiles()` 里「插件有 `uniapp/` 且项目有 `crm_uniapp/` 时搬到项目根」的分支删除，`AddonPack` 的 `$movableDirs` 收窄为 `app`/`public`。该分支只对固定目录名的手机端工程生效，属宿主特例，删掉后插件带 `uniapp/` 只会作为原生文件随包分发、不再移动。同步更新 `docs/addons/dev.md`、`docs/addons/upgrade.md`。 |
| 2026-12-02 | **订正 4.5 那条写盘不变量（此前是假话）**：手册原写「所有写 `config/addons.php` 的路径（含卸载时清 route）都走 `AddonService::writeAddonsConfig()`」，实际卸载走 `AddonLifecycle` 自己那份 `file_put_contents`（无文件锁，还把运行时 `hooks` 投影整份落盘）；`AddonService::clearPluginRoutes()` 里又有一份按「值以 `插件名/` 开头」判归属的重复循环（带前导斜杠或缺尾段的规则漏清，数组写法传进 `strpos()` 在 PHP 8 直接致命错误）。两处旁路已收掉：卸载改调 `clearPluginRoutes()`，该方法现在只转调 `syncPluginRoutes($name, [])`，归属判定全仓只剩一份；不变量里补上文件锁与锁文件口径（`config/addons.php.lock` 恒为 0 字节，只作排队用，别当状态标记读、也别手工删）。改 `app/admin/service/AddonLifecycle.php`、`app/admin/service/AddonService.php`；`php -l` 通过，探针实测写盘产物与磁盘现内容逐字节相同（幂等）。 |
| 2026-12-02 | **停用插件的扩展文件一律不加载 + 启用名单直读 `info.json`**（框架 v1.2.7）。原实现只让钩子按启用状态过滤，`fun.php` / `route.php` / `service.json` / `command.php` / `console.php` 仍照常加载，插件停用后同名函数还会与其它插件撞名报错；现在五类加载器与钩子共用同一份「已安装且已启用」名单（`activeAddonMap()`），每请求只算一次。名单改为直读各插件 `info.json`，不再依赖 `addons_list` 缓存——那个缓存被后台清空后会回退成全目录递归扫描（7 个插件 395 个文件实测约 130 毫秒），放在启动期等于让下一个普通请求替后台买单。**兼容性**：插件的 `uninstall()` 不要依赖 `fun.php` 里定义的函数（停用状态下卸载时 `fun.php` 不会被 include）。同步更新 `docs/addons/dev.md`、`docs/addons/use.md`。 |
| 2026-11-30 | **打包清空密钥**：插件 `config.php` 中标记 `'secret' => true` 的配置项（`api_key`、`embedding_api_key`），由 `addon:pack` 在打包时把 `value` 置空并打印「密钥字段已清空 N 个」。配套把 AI 密钥的存放口径从 `.env` 翻转为后台插件设置（`.env` 只放运行开关），`WebToolBase::deepseekKey()` 改为后台优先。根因：共享虚拟主机不能改站点根时 `.env` 可被直接下载。 |
| 2026-11-29 | 插件打包命令化：新增 `php think addon:pack {name}`（原文教「按账本复制回插件目录、打完再删」的手工临时重建镜像，容易漏文件、产物还会受插件目录残留影响）。命令宿主直读、不落镜像，包内 `install` 自动置 0，校验 `install.sql` 表名前缀，账本条目在宿主缺失直接中止。实现 `app/admin/command/AddonPack.php`，注册于 `config/console.php`（红线文件，经用户授权新增一行）。 |
| 2026-11-18 | **新增 4.7：插件用 `mcp_tools.php` 申报 MCP 工具**。宿主 `config/mcp.php` 的 `custom_tools` / `in_site_tools` 不再写死类名，改为调用 `app\mcp\McpToolRegistry` 动态装配（框架内置 + 已安装插件申报），插件卸载后工具自动消失、宿主配置无需回改。同步更新 `docs/fhx/ai-mcp.md`、`WIKI.md`、`docs/intro/architecture.md`。 |
| 2026-11-14 | **订正 `status` 的错误断言 + 停用中的插件允许在线升级**。原文写「`localDefaults` 写死 `status=1`，表里 `status` 拿它判任何状态都是误读」，实际 `rebuild('local')` 第 2 步会用 `info.json` 原值覆盖回去：本地有包的行 `status=0` 就是真停用，只有纯云端行才是写死的 1。据此重写「找插件参考什么」的判定口径与该节 SQL 注释，并同步 `docs/addons/use.md`、`docs/addons/upgrade.md`、`AGENTS.md`。同时 `AddonLifecycle::upgrade()` 前置检查由 `status != 1` 改为 `install != 1`（停用中也能升级，避免「禁用后的插件点更新报插件未安装」），升级完成后 `syncUpgradeInfo()` 只强制 `install=1`，`status` 按升级前原值写回，不静默启用。同时 `install()` 的重复安装拦截由 `status == 1` 改为 `install` 非空，避免「已安装但被停用」的插件被接口直接重装；`addon/cleardemo` 的前置检查同步改为 `install` 非空，停用中的插件也能清演示数据（`docs/addons/dev.md` 报错速查、`docs/addons/upgrade.md` 第八节同步）。 |
| 2026-11-14 | **新增「README.md 只写当前口径，版本流水进 CHANGELOG.md」分层规则**（纯文档）。背景：插件 README 按版本堆流水账，口径正文只占少数，要么整读吃掉大量上下文、要么被旧字段名旧配置项误导判现状。第 14 条常见坑与「文档分层」块同时写入该规则与「插件根文档不进 `file_map.json`」的口径，已分层的插件名单不写本手册，现场看 `addons/*/CHANGELOG.md` 是否存在。 |
| 2026-11-13 | 「找插件参考什么」节去掉正文里残留的快照数字：原写「已被实测证伪：现有 8 行，`source` 是 `version=1.0.0`、`install=1`」与「已由 7 行变 8 行、`source` 已安装」——这两句本身就是上一版要清除的那类易变快照（插件一装一卸就变假），现只留「写死即过期源」的教训与现场查法。**下方 2026-11-13 那一行里的行数属当时实测记录，按约定不改写；插件现状一律现场查，以本条为准。**本次由 `php think doc:check` 的易变断言提示逐条复核发现，修后全量体检链接 / 行号 / 锚点均为 0 错误。 |
| 2026-11-13 | 删除写死的「本站插件现状」快照：原记「7 行、`version` 全空、没有一个插件可用」已被实测证伪（现有 8 行，`source` 为 `version=1.0.0`、`install=1`）。该节改为「找插件参考什么」，只留不随安装状态变化的内容：字段判读口径（`version` 非空 = 本地有包、`install=1` = 已安装、`status` 恒 1 不可作判据）、现场查询 SQL 与「找谁抄作业」经验表；自愈说明里去掉具体行名。同步修正文档分层备注中的“本副本只有本手册”，以及 `dchaxun` 历史备注里 `public/static/addons/` 的存在性描述（该目录已因 `source` 而存在，改指 `public/static/addons/dchaxun/`）。 |
| 2026-11-11 | 明确 `menu.php` 的 `sort` 规范：同一层级可见菜单从 `0` 开始按 `100` 递增，权限节点统一 `0`；`source` 插件菜单按此重排，并把「公司信息」提到「商品管理」之前。 |
| 2026-10-18 | 补充 `config.html` 自定义控件约定：`type=radio` 需自带模板分支并配 `options` 数组，取值仍 `0/1`；`aiassistant` 设置页 6 个开关项已由 number 改为 radio；`default` 键由宿主 `Addon::config()` 兜底（`value` 为空时渲染填充并在保存时落库，`aiassistant` 的 `admin_base_url` 自动取当前后台入口地址（`url('/')`，不写死入口名）），`config.php` 顶层避免直接调用框架函数需加 `function_exists` 守卫；输入框提示用 `tip`。 |
| 2026-10-17 | 统一手册结构与术语；按当前代码修正：补齐 `build` / `is_set` 等字段说明、明确 `require_framework` 仅元数据、补充表名规则、`config.html` 类型限制、`uniapp` 生效条件、`aiassistant` 静态资源例外与 DDL 事务提示。 |
| 2026-09-30 | 初版：目录结构、最小插件、生命周期、升级与补丁。 |
