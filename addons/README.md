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
| 维护规则 | **只写当下成立的框架级事实**：插件是什么、目录结构、安装 / 卸载 / 升级各步、常见坑与判据；每个文件怎么写、升级包结构、补丁、演示数据、打包这些细则放 [插件开发](../docs/addons/dev.md) 与 [升级包与补丁](../docs/addons/upgrade.md)，本文不重复；不写日期、版本号与变更流水 |
| 改动历史 | 不写进本手册（原「变更记录」一节已于 2026-12-04 停用，原文归档在站点 `runtime/backup/docs/`）。某处为什么这么改，看 git 提交说明 |
| 最后更新 | 2026-12-04 |

> 文档约定：H1 唯一标题；H2 章；H3 节；代码块必须标注语言；字段说明用表格；跨文档引用用锚点。
> 本文只讲插件；后台页面怎么写、`ea.listen()` / `fhx.listen()` 怎么用、验证码与字段渲染怎么接，统一见 [项目手册](../WIKI.md)，本文不重复。
> **文档分层（必须遵守）**：本文只写**框架级**插件规则（生命周期、账本、目录约定、打包升级这类对所有插件都成立的内容）。
> 某个插件自己的**业务规则**（如 `dchaxun` 的核销口径）写在该插件目录内的 `README.md`，例如 `dchaxun/README.md`（该路径**随插件走**，未安装时不存在；`addons/` 下此刻有哪些目录会随安装卸载变化，一律以磁盘现场为准）；
> 插件业务规则不进本文，也不进 [WIKI.md](../WIKI.md)（WIKI 只写项目级内容）。
> 插件的 `README.md` **只写当前口径**，不写版本流水：**`CHANGELOG.md` 已停用**（2026-12-04 起，不再新建也不再维护），改动历史由该插件的 git 提交说明承担，写清「为什么改、定下什么判据」。别人交付的插件若还带着 `CHANGELOG.md`，里面的旧字段名、旧配置项、旧网址都是当时的状态，**不作为现行依据**，只在追溯历史时按需读那一段。

## 目录

1. [插件是什么](#what)
2. [目录结构](#layout)
3. [安装 / 卸载 / 升级发生了什么](#lifecycle)
4. [常见坑](#pitfalls)
5. [细节去哪看](#details)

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

```
addons/{name}/
├── info.json           # 身份与状态：name / version / install / status / is_admin…
├── Plugin.php          # 入口类；除基类方法外，每个 public 方法都是一个事件钩子
├── menu.php            # 后台菜单与权限节点（字段名 menustatus）
├── install.sql         # 建表：表名必须 addon_{name}_*，前缀写 ymwl_ 占位
├── uninstall.sql       # 删表（只删自己的表）
├── config.php          # 设置页字段定义（密钥配 'secret' => true）
├── config.html         # 可选：自写设置页模板
├── fun.php             # 可选：全局函数（每请求 include）
├── route.php           # 可选：插件路由，只在 index 入口生效
├── service.json        # 可选：接口到实现的绑定
├── command.php         # 可选：命令行指令（console.php 是另一个文件，返回结构不同）
├── mcp_tools.php       # 可选：向 MCP 申报工具
├── update/             # 升级用：{version}.sql、menu_{version}.php
├── patches/            # 升级用：补丁 JSON（只增不改）
├── demo.sql            # 可选：演示数据（配 demo_down.sql、demo/public/）
├── custom.lock         # 二开锁：存在即拒绝在线升级
├── file_map.json       # 系统生成的账本，勿手改、不进包
├── db_map.json         # 系统生成的账本，勿手改、不进包
└── app/  public/       # 只有「未安装的包」才放源码，装完被搬空
```

安装后 `app/`、`public/` 里的文件被**移动**到项目根对应位置（如 `app/admin/controller/Xxx.php`、`public/static/admin/js/{name}/`），插件目录只剩元数据与两个账本。每个文件具体怎么写、代码放哪个目录、覆盖风险，见 [插件开发](../docs/addons/dev.md) 第二～十二节。

---

<a id="lifecycle"></a>
## 三、安装 / 卸载 / 升级发生了什么

核心逻辑在 `app/admin/service/AddonLifecycle.php`；文件移动与账本在 `app/admin/service/AddonFileManager.php`。

### 3.1 安装（install）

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

### 3.2 卸载（uninstall）

1. 调 `Plugin::uninstall()`；
2. 还原 `patches/` 补丁；
3. 数据库事务：删除该插件的 `auth_rule` 菜单 → 执行 `uninstall.sql`；
4. 兜底清理：`db_map.json` + `addon_{name}` 前缀扫描删表 → 清 `system_field` 字段配置 → 清 `addon_config` 配置；
5. 按 `file_map.json` 把文件移回插件目录；
6. 文件全部移回成功后才删除 `file_map.json`；
7. 更新 `status` / `install`、清路由与缓存。

若 `file_map.json` 缺失或损坏，系统不会盲目移动文件，而是跳过文件还原；此时需要人工核对手工清理。

### 3.3 升级（upgrade）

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

演示数据（`demo.sql` / `demo_down.sql` / `demo/`）由框架统一导入与清除，文件约定、四道预检与清除判据见 [升级包与补丁](../docs/addons/upgrade.md#demo)。

---

<a id="pitfalls"></a>
## 四、常见坑

1. **`name` 永远别改**：改名会断掉目录名、命名空间、`plugin` 标记、权限节点与账本。只改 `title` 等展示字段。
2. **表前缀写 `ymwl_` 占位**：安装时自动替换，别写真实前缀。
3. **表名必须符合 `addon_{name}` / `addon_{name}_*`**：否则安装被命名检查拦下；规范对所有插件一律强制，没有豁免名单。
4. **`app/` 里的命名空间是 `app\...`**：只有 `Plugin.php` 用 `addons\{name}`。
5. **`file_map.json` / `db_map.json` 要与文件保持一一对应**：新增的补登、删除的随文件一起删，已有的条目不要改；只加不删会把废弃代码打包发出去，文件删了账本不删则卸载会去搬一个不存在的文件、账本从此不可信（五条规则见 [插件开发](../docs/addons/dev.md#mapfile) 第十二节）。唯一例外是文件本身搬家（如后台 JS 从 `public/static/addons/{name}/admin/` 移到 `public/static/admin/js/{name}/`）：账本的键与值要一起改到新路径，否则卸载会按旧路径找不到文件、留下残留。
6. **装/卸是「移动/移回」而不是复制**：标准安装后 `addons/{name}/app/`、`public/` 不存在（文件已在项目根）；本仓库口径是不保留镜像，这两个目录只在两种情况下出现——插件还没安装（源码待搬），或者刚执行过卸载（框架把宿主文件搬回插件目录，此时它们是唯一代码副本，别手工删除）。
7. **静态资源按归属放**：后台 JS 放 `public/static/admin/js/{插件名}/`（框架按控制器名自动加载），前台资源放 `public/static/addons/{name}/`；两类都要求以插件名独立成目录，别散在公共目录里。
8. **默认模板按类型通用渲染**（2026-11-29 起）：`string` / `text`、`number`、`textarea`、`select`、`radio`、`switch`、`array`（键值对）都能直接出控件，未知类型输出纯文本；提交名统一 `row[键名]`，不用再给配置项写 `name` 键。只有要专用表头/说明（如伪静态）或模板里没有的控件（多选、图片上传）时才自带 `config.html`。写自带模板时注意：引擎的 `default_filter` 已是 `htmlentities`，值再加 `|htmlentities` 会双重转义，`extend` 这类属性片段要加 `|raw`。`default` 是宿主兜底用的默认值键：`value` 为空时渲染填充并在保存时落库。
9. **升级三件事**：ZIP 带 `{name}/` 层、`version` + `build` 提升、补丁只增不改。
10. **`library/` 不移动**：用 `root_path() . 'addons/{name}/library/...'` 引用。
11. **DDL 不受事务保护**：`install.sql` / `uninstall.sql` 失败后要人工核对残留表。
12. **新增后台动作要补权限节点**：`menu.php` 里补 `menustatus=0` 的节点，否则非超管进不去（默认拒绝）；插件升级后「禁用 → 启用」即可递归补齐（2026-11-27 起 `addAddonMenu()` 命中已存在父节点也会继续往下走），`php think auth:check --sync` 仍可用于对账。AI 助手插件就是按这个规则维护 `chat` / `stream` / `confirm` 等节点的。工具类动作拿不准要不要单独建节点时，先看它是不是页面自带的框架接口（上传、地区这类走 `AuthService::PUBLIC_ACTIONS`），业务动作一律建节点。
13. **改完代码同步改文档**：框架级规则改本手册，**插件业务规则改插件目录内的 `README.md`**（如 `dchaxun/README.md`，该路径随插件走，未安装时不存在），其余主题改 [docs/](../docs/README.md) 对应篇（[WIKI.md](../WIKI.md) 只放地图与跨领域硬事实）。**版本流水不写进 `README.md`，也不要再开 `CHANGELOG.md`**（该做法已于 2026-12-04 停用）：改动历史交给该插件的 git 提交说明。插件根下的文档类文件（`README.md`）**不进 `file_map.json`**——插件目录本身就是打包基准 ，不搬宿主。
14. **在框架外（如手工 / MCP）执行了 `ALTER TABLE`，必须刷表结构缓存**：`think-orm` 会把表结构缓存在 `runtime/cache`，且 `getTableFields()` 不接受 `force` 参数，直接重新读仍拿到旧列，写入新列时报 `fields not exists`。刷新用 `Db::connect()->getSchemaInfo('ymwl_表名', true)`（或删缓存后 `php think clear`），否则网页端会一直当新列不存在。
15. **菜单 `sort` 按 100 递增预留空档**：`menu.php` 同一层级的可见菜单从 `0` 开始写 `0 / 100 / 200 …`，禁止连号 `1 / 2 / 3`，否则后期往中间插一个菜单就得把后面全部重排；`menustatus=0` 的权限节点不参与排序，统一 `sort=0`。

---

<a id="details"></a>
## 五、细节去哪看

本文只留框架级索引与常见坑。具体怎么写，看 `docs/addons/` 下这三篇（它们是规则的唯一出处，先读再动）：

| 你要做什么 | 看哪一篇 |
|---|---|
| 第一次写插件，四步跑通 | [插件开发](../docs/addons/dev.md) 文末「附：四步跑通一个最小插件」 |
| 每个文件怎么写：Plugin.php / info.json / menu.php / install.sql / config.php | [插件开发](../docs/addons/dev.md) 第三～七节 |
| 代码放哪个目录、命名空间怎么取、覆盖风险 | [插件开发](../docs/addons/dev.md) 第八节 |
| 扩展文件：fun.php / route.php / service.json / command.php / console.php | [插件开发](../docs/addons/dev.md) 第十节 |
| 事件钩子注册与触发 | [插件开发](../docs/addons/dev.md) 第十一节 |
| 二开账本五条规则与自检 | [插件开发](../docs/addons/dev.md#mapfile) 第十二节 |
| MCP 工具申报（mcp_tools.php） | [插件开发](../docs/addons/dev.md) 第十节 |
| 升级包结构、在线升级流程、补丁 patches、演示数据、打包 addon:pack | [升级包与补丁](../docs/addons/upgrade.md) |
| 后台怎么点：安装、启用、设置页、卸载 | [插件使用](../docs/addons/use.md) |

判「本地有没有这个包」看 `info.json` 的 `version` 是否非空，判「装没装」看 `install`，`status` 只表示启用 / 停用——现场查磁盘，别信任何一句话。
