# 升级包与补丁

> 事实来源：[app/admin/service/AddonLifecycle.php](../../app/admin/service/AddonLifecycle.php)、
> [app/admin/service/AddonDownloader.php](../../app/admin/service/AddonDownloader.php)、
> [app/admin/service/RemotePackage.php](../../app/admin/service/RemotePackage.php)、
> [app/admin/service/AddonDemoManager.php](../../app/admin/service/AddonDemoManager.php)、
> [app/admin/service/AddonFileManager.php](../../app/admin/service/AddonFileManager.php)、
> [app/admin/controller/Addon.php](../../app/admin/controller/Addon.php)、
> [extend/tools/Hs.php](../../extend/tools/Hs.php)、
> [public/static/admin/js/addon.js](../../public/static/admin/js/addon.js)

本篇讲三件事：**怎么发升级包**、**补丁（patches）怎么写才卸得干净**、**演示数据的导入与清除规则**。
插件包的静态资源、菜单、SQL 规范见 [插件开发](dev.md)，后台操作见 [插件使用](use.md)。

## 一、先分清三种「更新」

| 方式 | 触发 | 覆盖范围 | 数据库 |
|---|---|---|---|
| 整包重装 | 卸载 → 放新包 → 安装 | 全量 | 重跑 `install.sql`（**数据全丢**） |
| 在线增量升级 | 行内「更新」按钮 → `addon/upgrade` | 只含本次改动的 ZIP | 跑 `update/{version}.sql` + `update/menu_{version}.php` |
| 系统整包升级 | 顶部「更新版本」→ `cloud/update` | 框架自身 | 由系统升级流程负责，与插件无关 |

## 二、升级包结构

```text
demo/                        ← 这一层目录必须保留（ZIP 解压后落到 addons/demo/）
├── info.json                必需：version / build 必须提升
├── app/                     本次改动的后端文件（可选，路径与原包一致）
├── public/                  本次改动的静态资源（可选）
├── library/                 本次改动的工具库（可选，解压即覆盖、不移动）
├── Plugin.php               如果生命周期/钩子有变化就必须带上
├── patches/                 本次【新增】的补丁（只增不改）
└── update/
    ├── 1.0.1.sql            与目标版本号同名的升级 SQL
    └── menu_1.0.1.php       与目标版本号同名的菜单脚本
```

5 条硬规则：

1. ZIP 第一层必须是 `{name}/`，不能把 `app/`、`info.json` 散在压缩包根；
2. `info.json` 的 `version` 与 `build` 必须提升（`build` 决定云端是否还有包可给，`version` 决定按钮显隐与脚本名）；
3. `status` / `install` 不用手工维护：升级完成后 `syncUpgradeInfo()` 把 `install` 强制写回 `1`，`status` 按升级前的启用状态原值写回（停用中升完仍是停用）
   （[AddonLifecycle.php:578-613](../../app/admin/service/AddonLifecycle.php#L578-L613)）；
4. 补丁只增不改（第七节）；
5. 纯 SQL / 菜单升级可以只放 `info.json` + `update/`。

打包时排除运行时文件：`file_map.json`、`db_map.json`、`demo_map.json`、`custom.lock`、`*.tmp`。

## 三、在线升级的完整流程

`AddonLifecycle::upgrade($name, $no, $license, $build)`（[L370-479](../../app/admin/service/AddonLifecycle.php#L370-L479)），
入口 `addon/upgrade` 必须带 `no`，否则报「请求非法」：

| 步 | 动作 | 失败会怎样 |
|---|---|---|
| 0 | `assertUpgradable()`：插件目录有 `custom.lock` 直接拒绝（**在下载之前**） | 抛异常，什么都没动 |
| 1 | `install != 1` → 拒绝「插件未安装，升级失败」（`status=0` 停用中不拦） | 同上 |
| 2 | `downloadUpgrade()` 拉包解压覆盖 `addons/{name}/`（下载前校验地址与证书，解压前逐条校验路径） | 地址/证书不过：什么都没动；解压中才失败：**此时 info.json 已被覆盖** |
| 3 | 用升级包里的 `info.json` 重新做 `checkCompatibility()` | 抛异常，文件已被覆盖（见下方风险提示） |
| 4 | 事务：`update/menu_{version}.php` → `update/{version}.sql` | 回滚 DML；DDL 不受事务保护 |
| 5 | `distributeUpgradeFiles()`：`app/`、`public/` **覆盖移动**；覆盖前先留底 | 与第 6、7 步一起回滚，旧文件从留底写回 |
| 6 | `applyPatches(patches/)` | 回滚 = 还原补丁 + 已移动文件移回 + 被覆盖的旧文件写回 |
| 7 | `mergeUpgradeFileMap()`：`array_merge` 合并账本（提交点，原子写） | 同上 |
| 8 | `syncUpgradeInfo()` 写回 `install=1`、`status` 取升级前的值；`clearCache()` | 不再回滚 |

> **覆盖前自动留底（2026-11-30 起）**：第 5 步覆盖宿主同名文件前，先把旧文件按原相对路径复制到
> `runtime/backup/addon_{name}_{时间戳}/files/`，同名 `manifest.json` 记 sha256 与源/目标；同一插件只留最近 5 份。
> 复制失败直接中止升级（不留「假装备份过」的状态）。它只保证**宿主文件能回到升级前的样子**：
> `addons/{name}/` 里被解压覆盖的内容与第 4 步的数据库变更都不在其中，仍建议先按第十一节备份。

> **第 2、3 步失败的残留风险**：升级包已经解压覆盖了 `addons/{name}/`，但流程在回滚之前就中断，
> `info.json` 是包里的版本（`status`/`install` 通常是 `0`），文件也还是旧位置。
> 表现是「版本号变了但插件显示未安装、卸载按钮也不出现」。
> 手工处置：把 `addons/{name}/info.json` 的 `status`、`install` 改回 `1`（表已存在、文件已发布的前提下），
> 或按第七、八节逐项核对后再决定重装。

> **跨版本升级只跑目标版本的脚本**：第 4 步只认 `$version`（云端返回的**最终**目标版本）
> 对应的 `update/{version}.sql` 与 `menu_{version}.php`，中间版本的脚本不会被补跑。
> 所以升级 SQL 必须写成**幂等/全量**（`CREATE TABLE IF NOT EXISTS`、先 `DELETE` 再 `INSERT`、
> `ALTER` 前判断列是否存在），不能假设客户是从相邻版本升上来的。

> **下载与解压的四条硬门槛（2026-11-30 起）**：包地址必须是 `laikephp.com` 域下的 https（相对路径自动补成云端域名）、
> 传输必须过证书校验、压缩包条目不许出现 `../`／绝对路径／盘符、跟过重定向后落地域名仍在白名单内。
> 报「下载地址不在允许的域名内」「下载地址必须使用 https」「云端证书没通过校验」「安装包内含有非法路径」时，
> **插件目录还没被动过**：先核对服务器时间与出网，仍失败联系技术；不要为“能装上”去放宽判定。

## 四、update/menu_{version}.php

```php
<?php
// 只写【新增】的节点；结构与 menu.php 完全一致（顶层索引数组，首项含 pid）
return [
    [
        'pid' => 0, 'title' => '演示插件', 'href' => 'demo',
        'type' => 1, 'authopen' => 1, 'menustatus' => 1, 'status' => 1,
        'sublist' => [
            ['title' => '导出', 'href' => 'demo.demo/export', 'type' => 1,
             'authopen' => 1, 'menustatus' => 0, 'status' => 1],
        ],
    ],
];
```

执行方式是 `updateMenu($menuConfig, $menuConfig[0]['pid'], $name)`
（[AddonService.php:50-81](../../app/admin/service/AddonService.php#L50-L81)），与安装期的 `addAddonMenu()` 有三个关键差别：

| 行为 | 说明 |
|---|---|
| 定位条件 = `href + plugin + **title**` | **三个都一致才算「已存在」**。改了 `title` 会被当成新节点插入，旧节点留在库里 → 菜单出现两条 |
| 已存在则什么都不做 | 不更新 `pid` / `sort` / `menustatus` / `icon`；要改这些只能自己在脚本里写 `Db::name('auth_rule')->where(...)->update(...)` |
| 不删除历史节点 | 下线某动作时要在升级脚本里显式 `DELETE`，否则节点永久残留 |

`href` / `menustatus` / `safeInsert` 丢弃未知键 / `export` 必须补节点等规则与 [插件开发](dev.md#menuphp) 一致。

## 五、三种 SQL 的执行器不一样（重要）

| 脚本 | 执行函数 | 注释与换行处理 | 前缀替换 | 变量注入 |
|---|---|---|---|---|
| `install.sql` / `uninstall.sql` | `AddonLifecycle::executeSqlFile()` | 删 `--` 整行、删空行、**删掉所有换行** | `` `ymwl_ `` → `` `{prefix} ``（不要求前导空格） | 无 |
| `update/{version}.sql` | [`\tools\Hs::sql()`](../../extend/tools/Hs.php) | **原样保留**（`--` 注释与换行都在） | `` ` ``**空格** `` `ymwl_ `` 才替换 —— 反引号前必须有空白字符 | 无 |
| `demo.sql` / `demo_down.sql` | `AddonDemoManager::executeSql()` | 删 `--` 整行、删空行、**换行替换为空格** | 同上（不要求前导空格） | 前置 `SET @admin_id = {id}; SET @now = {time()};` |

三者都是**一次 `PDO::exec()` 执行整份多语句**，不做逐条解析与错误定位。

写 `update/{version}.sql` 的两条注意事项：

1. 表名前后要有正常空白：``ALTER TABLE `ymwl_addon_demo` ADD ...`` 可以；
   行首直接以 `` `ymwl_addon_demo` `` 开头的写法不会被替换前缀（会操作到字面量 `ymwl_addon_demo` 表）；
2. 因为 `--` 注释不被剥离，别写依赖「注释掉半条语句」的临时调试残留，一旦换行里有分号就会真的执行。

## 六、custom.lock —— 二开锁 <a id="customlock"></a>

企业二开项目里，插件代码被改过，在线升级会同时覆盖 `addons/{name}/` 和项目 `app/`、`public/`，定制代码直接丢失。
解法是在插件目录放一个锁文件：

```json
{
    "reason": "本项目对 demo 的核销流程做了定制",
    "files": [
        "app/admin/controller/demo/Demo.php",
        "public/static/addons/demo/js/demo.js"
    ]
}
```

| 事实 | 说明 |
|---|---|
| 判据只看**文件存在** | 内容不是布尔值、也不是版本号；`reason` 只影响报错文案（缺省用「该插件已完成二次开发，禁止在线升级」） |
| 拦截时机 | `upgrade()` 的**第一步**，在下载解压之前 → 加了锁就是绝对安全 |
| 不拦什么 | 不拦「安装」「卸载」「设置」「启用/禁用」；也不拦手工替换文件 |
| 配合手段 | 同时把 `info.json` 的 `build` 设成远期时间（`2099-12-31 23:59:59`），让「更新」按钮不显示、云端也不发包 |
| 恢复在线升级 | 删除 `custom.lock`；官方更新应通过「人工合并 → 重新发包」而不是放开锁直接升 |

## 七、补丁 patches

补丁用于修改**项目里已经存在的文件**（不能新增文件），一个 JSON 一个补丁，放 `addons/{name}/patches/`。
安装、升级时都会 `applyPatches()`，卸载与安装回滚时 `revertPatches()`。

```text
补丁通用字段：
  type    必填：marker / json_structure / json_object
  target  必填：相对项目根的路径（正斜杠或反斜杠都行，内部会统一）
缺 type 或 target → 抛「插件补丁格式错误: 文件名」；type 不认识 → 抛「插件补丁类型不支持: xxx」
```

### 7.1 marker —— 文本标记块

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

| 字段 | 规则 |
|---|---|
| `marker` | **必填且全局唯一**。幂等判据是目标文件里出现字符串 `==== {marker} BEGIN ====`；还原用的默认值是 `addon:call`——忘写 `marker` 会导致「按空标记插入、按默认标记还原」，卸载还原不掉 |
| `inserts[].anchor` | 必填。先精确匹配，失败后按「换行不敏感」再匹配一次（锚点里的 `\n` 视作 `\r?\n`），兼容 LF/CRLF |
| `inserts[].position` | `after`（默认）/ `before` |
| `inserts[].content` | 插入内容。**BEGIN/END 必须是 `//` 注释形式**，且 BEGIN 行前面只能有空白字符 |
| 失败行为 | 目标文件不存在、缺 `inserts`、缺锚点、锚点找不到 → 全部抛异常中止安装/升级 |

还原逻辑只有一条正则（[AddonLifecycle.php:1027-1036](../../app/admin/service/AddonLifecycle.php#L1027-L1036)）：

```php
/[ \t]*\/\/ ==== {marker} BEGIN ====.*?\/\/ ==== {marker} END ====[ \t]*\r?\n?/s
```

由此推出三条铁律：

1. **HTML 注释包起来的标记还原不了**（`<!-- ==== x BEGIN ==== -->` 不匹配），
   往 `.html` 模板注入时要把整段 `//` 注释写进 `<script>` 内部；
2. **一个文件只保留一对 BEGIN/END**：`preg_replace` 是全局替换，多对会被一起删；
   同一插件要往同一文件插多处，就合并成一个 `inserts` 数组，用**同一个 marker**；
3. `<script src>` 等有顺序依赖的注入别写在 END 之后，还原时只删 BEGIN…END 区间，外部残留内容不会被清掉。

> `revertPatches()` 内部 `try/catch` 只写日志（`插件补丁还原失败`），**不会中断卸载**。
> 所以卸载后务必 grep 一次 marker 名，确认目标文件真的干净。

### 7.2 json_structure —— 往 JSON 数组追加一项

```json
{
    "type": "json_structure",
    "target": "public/static/addons/demo/config.json",
    "array_path": "items",
    "match_key": "id",
    "item": { "id": "demo-item", "title": "示例项" }
}
```

| 字段 | 规则 |
|---|---|
| `array_path` | **只支持一层键**，且该键必须**已经存在且是数组**；不会自动创建缺失的数组（否则抛「插件补丁数组路径无效」） |
| `match_key` | 默认 `root`；幂等判据：数组里已有项的该键值与 `item` 相同 → 跳过 |
| `item` | 必须是数组（对象），否则抛「插件补丁缺少 item」 |
| 写回格式 | `JSON_PRETTY_PRINT` 后把 4 空格替换成 tab（统一 tab 缩进）；**整份 JSON 会被重排版**，原文件里的注释/键序会被规范化 |
| 还原 | 按 `match_key` 值移除匹配项并重排索引 |

### 7.3 json_object —— 往 JSON 对象写一个键

```json
{
    "type": "json_object",
    "target": "public/static/addons/demo/manifest.json",
    "object_path": "thirdParty.plugins",
    "key": "fhx-demo",
    "value": {}
}
```

| 字段 | 规则 |
|---|---|
| `object_path` | **支持点号多级**（`app-plus.nativePlugins`）；路径上任一段不存在或不是对象 → 抛「插件补丁对象路径无效」 |
| `key` | 必填；已存在则跳过（幂等），**不会更新已有值** |
| `value` | 从补丁文件以**对象模式**再读一次原始 JSON，因此空对象 `{}` 与嵌套结构能原样保留；缺失时抛「插件补丁缺少 value」 |
| 注释容忍 | 读目标文件前先剥掉 `/* */` 块注释（HBuilderX 生成的 `manifest.json` 带注释）——**前提是被剥区域内没有字符串级的 `*/`** |

## 八、演示数据 <a id="demo"></a>

演示数据是**安装后可选、可清除**的一层资产，跟插件本体安装状态解耦。
全部规则由 [app/admin/service/AddonDemoManager.php](../../app/admin/service/AddonDemoManager.php) 决定。

### 8.1 文件约定

| 路径 | 作用 | 必须？ |
|---|---|---|
| `demo.sql` | 建演示表 + 插演示记录 | 二选一 |
| `demo_down.sql` | 删除**非演示表**里的演示记录（如菜单、示例业务数据） | 可选 |
| `demo/public/…` | 演示静态资源，导入时按相对路径**复制**到项目 `public/` | 二选一 |
| `demo_map.json` | 导入台账，**由系统生成，作者不要手改、也不要打包** | 运行时 |

`hasDemo()` 的判据是 `is_file(demo.sql) || is_dir(demo)`；`isImported()` 的判据是 `is_file(demo_map.json)`。
`install()` 流程会在建表之前先 `unlink` 掉包里的 `demo_map.json`（[AddonLifecycle.php:87-92](../../app/admin/service/AddonLifecycle.php#L87-L92)），
所以误带开发机台账不会让新环境判定成「已导入」。

### 8.2 导入前的四道预检（错误文案就是排查线索）

`import()` 在执行 `demo.sql` 之前按顺序做四次校验，任何一道不过都**直接抛异常、什么都不执行**：

| 序 | 校验 | 抛错文案 |
|---|---|---|
| 1 | 表名归属：`CREATE TABLE` 解析出的表名必须是 `addon_{name}` 或 `addon_{name}_*` | `演示数据表 xxx 不符合命名规范，表名必须以 addon_{name}_ 开头` |
| 2 | 表不冲突：目标表（含真实前缀）已存在就拒绝 | `演示数据表已存在：xxx，请先清除演示数据或手动处理后再导入` |
| 3 | `DROP TABLE` 白名单：只能删演示表或本文件自己 `CREATE` 的表 | `演示 SQL 试图删除非演示表：xxx，已拒绝执行` |
| 4 | `INSERT` 列兼容：往**已有系统表**插数据时逐列比对 `SHOW COLUMNS` | `演示 SQL 与当前系统表结构不兼容：auth_rule 缺少列 a, b` / `演示 SQL 目标表不存在：xxx，请确认插件已正确安装` |

另有两条运行时校验：执行后表没出现 → `演示数据表创建失败：xxx`；
台账写入失败 → `演示数据台账写入失败/提交失败: 路径`。

重复点「导入演示」会得到 `演示数据已导入，如需重新导入请先清除演示数据`；
包里压根没有演示资产则是 `该插件未提供演示数据`。

### 8.3 demo.sql 的 6 条写作规则

1. 表名一律写 `` `ymwl_addon_{name}_xxx` ``（前缀**必须写死 `ymwl_`**，执行时整体替换为真实前缀）；
2. 一条语句一个分号，整份文件被当作**一次 `PDO::exec()`** 执行，不会逐条定位错误；
3. **禁止行尾注释**：执行器先把 `^--…$` 整行删掉、再把换行压成空格
   （[AddonDemoManager.php:452-469](../../app/admin/service/AddonDemoManager.php#L452-L469)），
   `INSERT …; -- 说明` 会让「说明」之后的**所有语句一起被 MySQL 当成注释**吞掉；
4. 可以用 `@admin_id`（当前管理员 ID）与 `@now`（导入时的 Unix 时间戳）——执行器会前置
   `SET @admin_id = {id}; SET @now = {time};`，直接写进 `VALUES` 里即可；
5. 不要 `DROP`/`TRUNCATE` 任何非演示表（第 3 道预检会拦），要清旧记录请写进 `demo_down.sql`；
6. 往 `auth_rule` 这类框架表插数据前先确认列名在当前版本存在（第 4 道预检会提前告诉你缺哪列）。

### 8.4 台账与静态资源复制

`demo_map.json` 结构（`version/addon/imported_at/admin_id/tables/row_counts/field_counts/files/skipped_files`）：

```json
{
    "version": 1,
    "addon": "demo",
    "imported_at": "2026-11-09 10:00:00",
    "admin_id": 1,
    "tables": ["addon_demo_order"],
    "row_counts": { "addon_demo_order": 12 },
    "field_counts": { "addon_demo_order": 6 },
    "files": {
        "static/addons/demo/img/a.png": { "target": "public/static/addons/demo/img/a.png", "sha256": "…" }
    },
    "skipped_files": ["static/js/config-admin.js"]
}
```

复制规则（[L478-524](../../app/admin/service/AddonDemoManager.php#L478-L524)）：源目录 `demo/public/`，目标项目 `public/`；
**目标已存在则跳过并记入 `skipped_files`，绝不覆盖用户文件**；建目录或 `copy` 失败只记入 `failed_files`（不抛异常）。

导入流程里任何一步抛异常，都会走 `compensate()`：删掉已复制的文件 → 执行 `demo_down.sql` →
`DROP` 已建的演示表 → 清 `system_field` / `system_model` 记录，然后**重新抛出原异常**。
因此演示数据导入失败不会留下半成品表。

### 8.5 清除演示（后台「清除演示」按钮）

入口 `addon/cleardemo`（POST、`auth('addon/install')`）：前置只要求 `info.json` 的 `install` 非空，**停用中的插件也能清**（与启用状态无关）；通过后调用 `cleanup($name, $path, true)`：

1. **新增数据保护**（只在手动清除时生效）：台账里的行数 / `system_field` 字段数比导入时变多 →
   立刻中止，文案原文是
   `演示表 xxx 存在新增数据（当前 30 条，导入时 12 条），已停止清除；请先备份或迁移新增数据后再试`、
   `演示表 xxx 存在新增字段（当前 8 个，导入时 6 个），已停止清除；请先确认字段配置`；
2. 执行 `demo_down.sql`，失败**只记日志**并置 `downOk = false`（不清表演示记录，但继续删表）；
3. 逐张 `DROP TABLE IF EXISTS` 演示表，任一失败 → `allDropped = false`；
4. 删 `system_field`、`system_model` 中对应记录；
5. 删演示静态文件：**只有 sha256 与导入时一致才删**，被用户改过的文件跳过并记
   `演示文件已被修改，跳过删除`；
6. `complete = allDropped && downOk`：完整成功才删 `demo_map.json`；否则保留台账，
   前台提示「演示数据已部分清理，请再次点击「清除演示」重试」，重试即可续清。

**卸载插件时是 `cleanup($name, $path, false)`**：跳过第 1 步的保护，也**不执行 `demo_down.sql`**
（非演示表里的演示记录交给插件自己的 `uninstall.sql` 清理）。所以：
想让卸载清干净，`uninstall.sql` 里必须自己删掉写入系统表的那些演示记录。

安装时勾选演示（`addon/install` 带 `demo=1`）属于**第四阶段**，导入失败**不回滚插件安装**，
只在提示语里追加「，但演示数据导入失败：{原因}」——插件此时已可用，重进列表点「导入演示」即可。

## 九、多版本连续升级

云端可以一次下发**多个**升级包（逐版本递进），链路是三段：

| 环节 | 代码 | 行为 |
|---|---|---|
| 下载 | [`AddonDownloader::downloadUpgrade()`](../../app/admin/service/AddonDownloader.php#L87-L128) | 返回 `version`（本轮目标版本，缺省 `''`）与 `count`（**剩余包数量**，缺省 `1`） |
| 响应 | [`Addon::upgrade()`](../../app/admin/controller/Addon.php#L248-L275) | `count>1` 时提示「升级到版本{x}成功」，并把 `count`/`version` 放进 `data` |
| 续升 | [`upgradeAddons()`](../../public/static/admin/js/addon.js#L269-L287) | `res.data.count>1` → 用**同一个 `data-url` 再发一次请求**，直到 `count<=1` 才 `table.reload` |

每轮请求都会重新读取 `info.json` 的 `build` 作为参数发给云端，所以逐轮推进时 `build` 是最新包的值。

> 每轮只执行**该轮目标版本**的 `update/{version}.sql` 与 `menu_{version}.php`（[L396-423](../../app/admin/service/AddonLifecycle.php#L396-L423)）。
> 一旦你选择发「聚合包」（一个包直接到最新版），中间版本的脚本就不会补跑。
> 结论照旧：**升级 SQL 必须幂等/全量**，菜单脚本必须能重复执行。

## 十、file_map.json 的合并与「新版删掉的文件」

升级的文件分发提交点是 `mergeUpgradeFileMap()`
（[AddonLifecycle.php:542-577](../../app/admin/service/AddonLifecycle.php#L542-L577)）：

```php
$merged = array_merge($existing, $newMap);   // 字符串键：同名覆盖、新文件追加
$this->writeMapFileAtomically($mapFile, ['version' => 1, 'files' => $merged]);
```

| 事实 | 影响 |
|---|---|
| 只做**追加/覆盖**式合并 | 重复升级不会产生重复条目（幂等） |
| `$newMap` 为空直接 `return` | 纯 SQL 升级包不会动账本，账本保持上一次安装/升级的完整映射 |
| **不会删除**已不存在的旧条目 | 新版删掉某个文件时，账本里那条映射永久残留 |
| 回滚时不还原账本旧内容 | 提交点之后的失败才需要还原；合并本身在 `applyPatches` 之后、`syncUpgradeInfo` 之前 |

条目残留的实际后果：卸载时 `moveBack()` 对「项目里不存在的目标文件」是
`if (!is_file($targetFile)) continue;`（[AddonFileManager.php:184-186](../../app/admin/service/AddonFileManager.php#L184-L186)）——**静默跳过、不报错**；
但若用户后来在同一个路径放了同名文件（自己重写、或另一插件/框架自带），卸载会把它**误搬进插件目录**。

所以：**升级包里删了文件，必须同步从 `file_map.json` 删掉对应条目**（这是二开账本维护规则之一，
见 [插件开发](dev.md#mapfile)）。同理，`library/` 目录的文件是解压即覆盖、不移动、不入账，
不需要也无法从账本处理。

## 十一、发版流程与回滚预案

发布前 checklist：

1. `info.json`：`version` 与 `build` 都提升；`build` 用新包的构建时间（决定云端是否还有包）；
2. `update/{version}.sql` 幂等验证：在**已执行过一次**的库上再跑一遍，无报错、无重复数据；
3. `update/menu_{version}.php`：`title` 与安装期节点保持一字不差，否则菜单会重复；
4. `patches/` 只新增文件，不改历史补丁内容（改内容会让已应用用户的 marker 无法还原）；
5. 打包排除运行时文件：`file_map.json`、`db_map.json`、`demo_map.json`、`custom.lock`、`*.tmp`；
6. ZIP 第一层是 `{name}/`；
7. 二开项目：先落 `custom.lock`，并核对 `files` 数组覆盖全部改动路径。

线上执行顺序（**每一步都可回滚**）：

| 步 | 动作 | 回滚手段 |
|---|---|---|
| 1 | 备份 `addons/{name}/` 整目录 + `file_map.json` | 复制回去 |
| 2 | 备份数据库（至少 `auth_rule`、插件业务表） | `RENAME TABLE` / 导入备份 |
| 3 | 点「更新」，观察返回文案 | 失败时看第 2、3 步的残留风险（第三节） |
| 4 | 验证：菜单、核心页面、`hooks`、演示数据按钮 | 出现异常按第十二节定位 |

回滚不能指望「装个旧包」：升级是**覆盖移动**，旧包不会把新版删掉的文件带回来，
`mergeUpgradeFileMap` 也不会缩账本，数据库变更更是 DDL 隐式提交。
`runtime/backup/addon_{name}_{时间戳}/files/` 里的留底能顶一部分——升级失败时自动写回，成功后发现不对也可按原路径手工拷回；
但它只覆盖宿主文件，`addons/{name}/` 与数据库动过的东西不在里面。
**要连插件目录与数据库一起回退，仍然只能靠第 1、2 步的备份**，所以先备份再点更新。

## 十二、常见报错速查

| 报错 | 根因 | 处置 |
|---|---|---|
| `请求非法` | `addon/upgrade` 没带 `no` | 从插件市场/列表按钮进入，别手工裸调接口 |
| `请选择要升级的插件` | `name` 为空 | 同上 |
| `插件未安装，升级失败` | `info.json` 的 `install != 1`（停用中的插件不会被这条拦下） | 先安装；若是升级中途失败留下的残留，见第三节 |
| `该插件已完成二次开发，禁止在线升级；如需合并官方更新，请先备份并人工处理` | 目录里有 `custom.lock` | 正常拦截；要合并就走人工合并重新发包 |
| `插件 xxx 要求 PHP >= 8.0.0，当前 PHP 版本为 …` | 新包 `info.json` 的 `require_php` 不满足 | 注意此时**文件已被覆盖**（第三节第 2、3 步）；要么把 PHP 升到要求版本，要么让插件作者下调 `require_php` |
| `插件补丁格式错误: 文件名` | 补丁 JSON 缺 `type` 或 `target` | 补全字段 |
| `插件补丁类型不支持: xxx` | `type` 不是 marker / json_structure / json_object | 用三种合法类型之一 |
| `插件补丁锚点未找到` | `anchor` 与目标文件文本不一致（含 `\r\n` 差异以外的改动） | 锚点取一小段稳定代码，别带上下文注释 |
| `插件补丁数组路径无效` | `array_path` 不存在/不是数组/超过一层 | 目标键必须预先存在 |
| `插件补丁对象路径无效` | `object_path` 上任一段不存在或不是对象 | 先确认 `manifest.json` 里该结构存在 |
| `插件补丁缺少 value` / `插件补丁缺少 item` | 补丁 JSON 少字段 | 补 `value` / `item` |
| `演示数据表 xxx 不符合命名规范…` | 演示表名前缀不对 | 改成 `addon_{name}_*` |
| `演示 SQL 与当前系统表结构不兼容：…` | demo.sql 插了当前版本没有的列 | 按提示列名修正，或版本判断后再插 |
| `演示表 xxx 存在新增数据（…），已停止清除` | 用户在演示表里录了真实数据 | 先迁移/备份新增行，或改为手工清理 |
| 升级后「更新」按钮还在 / 不出现 | `build`（是否还有包）与 `version`（按钮显隐）没配对提升 | 回 `info.json` 核对两个字段 |
| 升级后菜单出现两条同名项 | `menu_{version}.php` 里改了 `title` | 保持 title 一致，或手工 `DELETE` 旧节点 |

## 十三、打包：`php think addon:pack`

命令在宿主 `app/admin/command/AddonPack.php`，按 `file_map.json` 从宿主直读源码打 ZIP，**全程不往 `addons/{name}/` 写任何文件**，不生成 `app/`、`public/` 镜像（包不要手工重建镜像目录）。

```bash
php think addon:pack source                    # 输出到 runtime/tmp/package/
php think addon:pack source -o E:\dist\        # 指定输出目录
php think addon:pack legacy --skip-table-check # 历史插件跳过表名前缀校验（不建议）
```

| 参数 | 必填 | 说明 |
|---|---|---|
| `name` | 是 | 插件名，必须与 `addons/{name}/` 目录名、`info.json` 的 `name` 都一致 |
| `-o, --output` | 否 | ZIP 输出目录，默认 `runtime/tmp/package` |
| `--skip-table-check` | 否 | 跳过 `install.sql` 表名前缀校验，只给历史插件用 |

产物文件名 `{name}-{version}-{YmdHis}.zip`，例 `source-1.2.0-20261204103000.zip`。

**两种打包形态，靠账本自动判定**：

| 形态 | 判据 | 代码从哪读 |
|---|---|---|
| 已安装态 | `addons/{name}/file_map.json` 里有 `files` 条目 | 按账本的值从宿主 `app/…`、`public/…` 直读；插件目录里若残留同名 `app/`、`public/` 一律忽略 |
| 未安装包态 | 没有账本 | 直接打插件目录里的 `app/`、`public/` |

**打包前的硬校验，任一不过就中止**：

1. PHP 装了 `zip` 扩展；
2. `info.json` 存在且是合法 JSON，`name` 与目录名一致，`version` 非空；
3. 账本每条的值在项目根**真实存在**——缺一个就中止并列清单（宿主已删的文件，先把账本条目一起删掉，见 [插件开发](dev.md#mapfile)）；
4. `install.sql` 里 `CREATE TABLE` 的表名都是 `addon_{name}` 或 `addon_{name}_*`，与安装时的校验同口径。

账本值的顶层不是 `app` / `public` 的条目会被**跳过并告警**（安装时本来就不会搬，打进包没用）。

**包内自动处理的三件事**：

- `info.json` 的 `install` 一律置 0，否则目标站点点安装会被「插件已安装」挡回；
- `config.php` 里标了 `'secret' => true` 的字段 `value` 清空，文件按 `var_export` 重排（客户自己填）；
- `file_map.json`、`db_map.json`、`.DS_Store`、`Thumbs.db` 不进包，由目标站点安装时重新生成。

包内统一带 `{name}/` 一层前缀，解压到 `addons/` 即得 `addons/{name}/`。打包结束会前后比对插件目录快照，输出「插件目录零改动：N 个文件，未生成 app/、public/ 镜像」；出现「插件目录在打包过程中发生变化」的告警就要查是不是有人同时在改。

| 报错 | 处置 |
|---|---|
| `PHP 未安装 zip 扩展，无法打包` | 装上 `ext-zip` |
| `info.json 的 name 与目录名不一致` | 改 `info.json` 或目录名，两者必须一致 |
| `info.json 的 version 为空` | 先把版本号写上；发版时 `version` 与 `build` 一起提 |
| `账本里有 N 条宿主文件不存在，包会缺文件，已中止` | 按清单删账本条目或恢复文件 |
| `install.sql 有表名不符合 addon_{name}_ 前缀` | 改建表名；真老插件才用 `--skip-table-check` |
| `插件目录里既没有 file_map.json，也没有 app/ 或 public/` | 既没装过也没源码，没有可打包的东西 |
