# 插件使用

> 事实来源：[app/admin/controller/Addon.php](../../app/admin/controller/Addon.php)、
> [app/admin/service/AddonLifecycle.php](../../app/admin/service/AddonLifecycle.php)、
> [app/admin/service/AddonService.php](../../app/admin/service/AddonService.php)、
> [app/admin/model/Addon.php](../../app/admin/model/Addon.php)、
> [public/static/admin/js/addon.js](../../public/static/admin/js/addon.js)、
> [vendor/ymwl/think8-addons/src/addons/Service.php](../../vendor/ymwl/think8-addons/src/addons/Service.php)、
> [vendor/ymwl/think8-addons/src/addons/Route.php](../../vendor/ymwl/think8-addons/src/addons/Route.php)

本篇讲**怎么用**：后台点哪个按钮、调哪个接口、按钮为什么看不见、装完为什么不生效。
怎么写插件见 [插件开发](dev.md)，升级包与补丁见 [升级包与补丁](upgrade.md)。

## 一、三层结构先分清

| 层 | 位置 | 职责 | 能不能改 |
|---|---|---|---|
| 框架层 | `vendor/ymwl/think8-addons/` | 插件发现、钩子注册、前台路由 `addons/:addon/[:controller]/[:action]`、`get_addons_*()`/`addon_url()` 等助手函数 | ❌ 红线，零改动 |
| 宿主服务层 | `app/admin/service/Addon*`、`app/admin/controller/Addon.php`、`app/admin/model/Addon.php` | 安装/卸载/升级/演示数据的实际执行、菜单与路由账本、云端下载与授权 | 二开可改，但会随系统升级被覆盖 |
| 插件包 | `addons/{name}/` | 未安装时的业务代码与资源；装好后只剩元数据与账本 | 随意 |

一句话：**安装 = 把插件目录里的 `app/`、`public/` 「移动」到项目根对应位置，并记到账本 `file_map.json`；卸载 = 按账本移回。**
不是复制——标准安装后插件包里的 `app/`、`public/` 已不再保留（文件已到项目根）；
本仓库口径（2026-11-13 起）是**代码只在项目根维护一份**，不回写镜像（见 [addons/README.md](../../addons/README.md)）。
判「源码在哪」看的是装没装：装了就在项目根，未安装的插件包才在 `addons/{name}/app/`。

> **此刻装了哪些插件不在本文写死**：`addons/` 下的目录与 `ymwl_addon` 的行都会随安装 / 卸载增减，写下来就是过期源（举例：某一版把当时 `addons/` 下的目录现状写成事实，下一个插件装进来就整段作废）。现场判：
> 先扫 `addons/*/info.json` 看本地有哪些包，再查 `ymwl_addon` 的 `install` 看装没装（判本地有没有包看 `version` 是否非空；`status` 只表示启用 / 停用，判安装别用它——本地有包的行由 `info.json` 原值回写，只有纯云端行才是 `localDefaults` 写死的 1）。
> 要用没在磁盘上的插件就得先取包放入 `addons/{name}/`（`net_version` 非空表示云端可下载、只是本地未取）。放好后无需重启，后台列表会自动扫到（见 2.1）。

## 二、后台「插件」列表

入口：`admin.php/addon/index`（视图 [app/admin/view/addon/index.html](../../app/admin/view/addon/index.html)，脚本 `public/static/admin/js/addon.js`）。
页面有两个 Tab 和一张表：

| Tab | 请求参数 | 取数条件 | 数据来自 |
|---|---|---|---|
| 本地 | `scope=local` | `version <> ''` | 扫描 `addons/` 目录得到的 `info.json` |
| 互联网 | `scope=net` | `net_version <> ''` | 云端 `https://cloud.laikephp.com/index/fhx.addon/index` 的返回 |

每行数据其实是 `ymwl_addon` 这张**投影表**的字段，不是插件目录本身：

- 每次列表 AJAX 请求都会先 `Cache::delete('addons_list')` 再 `get_addons_list()`，然后 `sync()` 回写数据库
  （[Addon.php:45-48](../../app/admin/controller/Addon.php#L45-L48)）；所以**手工往 `addons/` 放/删目录，刷新列表即可看到**，不需要清缓存；
- `version`（本地来源）与 `net_version`（云端来源）两套字段并存，某一边同步不到时另一边仍保留旧值；
  模型 `rebuild()` 的策略是「只置空本次来源的字段 → upsert → 两边都空才删行」（[Addon.php](../../app/admin/model/Addon.php)）；
- `has_demo` / `demo_imported` 不入库，是每次请求现算的运行时字段：
  `has_demo` = 插件目录存在 `demo.sql` 或 `demo/`；`demo_imported` = 存在 `demo_map.json`；
  插件名不匹配 `/^[A-Za-z0-9_]+$/` 时两者一律为 0；
- 互联网 Tab 的云端结果缓存 300 秒（`addons_sync`）。列表工具栏的**刷新**按钮会置位 `forceSyncOnce`，
  下一次 `addon/index` 请求自动带 `force=1` 跳过缓存立刻拉云端（[addon.js:44-60](../../public/static/admin/js/addon.js)）。

「状态」列的开关只有在 `install==1` 时才渲染，未安装的插件看不到开关。

## 三、按钮、接口与权限对照

行内按钮全部定义在 [addon.js:127-199](../../public/static/admin/js/addon.js#L127-L199)：

| 按钮 | 接口 | 前端 `auth` 标记 | 显示条件 | 后端二次校验 |
|---|---|---|---|---|
| 安装 | `addon/install?name=&no=` | `install` | `install != 1` | 仅插件名正则 |
| 安装+演示 | `addon/install?name=&no=&demo=1` | `install` | `install != 1` 且 `has_demo == 1` | 同上 |
| 设置 | `addon/config?name=&no=` | `config` | `is_set == 1` 且 `install == 1` | 仅插件名正则 |
| 更新 | `addon/upgrade?name=&no=` | `upgrade` | 见下方「更新按钮的显示条件」 | 必须有 `no` |
| 卸载 | `addon/uninstall?name=` | **`add`** | `install == 1` | 仅插件名正则 |
| 清除演示 | `addon/cleardemo?name=` | `install` | `install == 1` 且 `demo_imported == 1` | `checkPostRequest()` + `auth('addon/install')` |
| 状态开关 | `addon/modify` | — | `install == 1` | 只允许 `field=status` |
| 顶部「更新版本」 | `cloud/update` | — | 始终 | 系统整包升级，与插件无关 |

两个坑：

1. **卸载按钮挂的是 `addon/add` 节点**，不是 `addon/delete`。给角色配权限时只勾「删除」是拦不住卸载的；
2. `app/install/data/web.sql` 里插件相关只内置了 4 个节点：`addon/index`、`addon/add`、`addon/edit`、`addon/delete`，
   **没有 `addon/install`、`addon/config`、`addon/upgrade`、`addon/import`**。
   而 [auth()](../../app/common/functions/security.php) 在「节点不存在 + 非严格模式」时返回 `1`，
   所以普通管理员默认能用这些按钮（按钮也照常显示）。**要真正管住插件操作，必须手工把这些节点补进菜单规则并分配角色**，
   规则细节见 [权限与放行配置](../config/auth-ignore.md) 与 [前端 auth 权限验证](../frontend/auth.md)。

「更新」按钮的显示条件（两条满足其一即显示）：

```js
net_version && version != net_version && install == 1 && !build          // 本地没写 build
net_version && version != net_version && install == 1 && net_build > build // 云端 build 更新
```

因此把 `info.json` 的 `build` 写成一个远期时间（如 `2099-12-31 23:59:59`）就能让按钮消失，这是二开项目锁版本的常用手段。

## 四、安装

### 4.1 两种来源

| 场景 | 前端做法 | 后端行为 |
|---|---|---|
| 插件目录已在 `addons/{name}/` | 点「安装」，`no` 为空 | 直接走本地安装流程 |
| 目录不存在（互联网 Tab） | 点「安装」并带上云端返回的 `no` | `AddonDownloader::download()` 拉包解压到 `addons/{name}/` 后再装 |

`no` 为空且目录不存在时报「插件安装失败，请联系作者」（[AddonLifecycle.php:72-78](../../app/admin/service/AddonLifecycle.php#L72-L78)）；
插件名必须匹配 `/^[a-zA-Z0-9]+$/`，带下划线的目录名会被 `install/uninstall/config` 拒绝（只有 `has_demo` 计算允许下划线）。

### 4.2 装完必须做的两件事

1. **刷新后台左侧菜单**：`addon.js` 在 `install`/`uninstall`/`modify` 请求成功后会调 `window.top` 重载 miniMenu；
   如果是在新标签页里操作或该逻辑被打断，菜单看不到新节点，退出重登即可（菜单缓存键 `initAdmin_{admin_id}{lang}`）；
2. **确认插件处于启用状态**：钩子只登记「已安装且已启用」的插件（v1.2.7 起），装在后台却是停用的，钩子不会生效；启用后下一个请求即注册，不必清缓存。

### 4.3 演示数据

勾「安装+演示」时，演示导入失败**不会回滚插件安装**——插件本身已可用，失败原因拼在提示语里
（`插件安装成功，但演示数据导入失败：…`）。清除演示走 `addon/cleardemo`，
若演示表里已有新增数据/新增字段会**拒绝清除**并保留台账，可修正后重试；部分清理成功时提示
「演示数据已部分清理，请再次点击「清除演示」重试」。细节见 [升级包与补丁](upgrade.md#demo)。

## 五、启用与禁用

`addon/modify` 只接受 `id`（`ymwl_addon` 主键）、`field=status`、`value=0|1`。启用时的前置检查：

1. `info.json` 的 `install` 必须为 1，否则「插件尚未安装，请先安装后再启用」；
2. 兼容性检查 `checkCompatibility()`（PHP 版本 + 系统版本）；
3. `assertRouteConflictFree()`：插件的伪静态规则若与其它插件撞地址，直接拦下并提示改用哪个地址。

事务内做的事：写 `info.json` 的 `status` → `getMenu()` + `addAddonMenu()`（启用）或 `setMenuStatus(0)`（禁用，**只隐藏不删节点**）
→ `restorePluginRoutes()` / `clearPluginRoutes()` 同步 `config/addons.php` 的 `route` → 写库 `status`。

> **提交之后**才调用 `$class->enabled()` / `$class->disabled()`，并触发 `AddonEnabled` / `AddonDisabled` 事件
> （[Addon.php:448-455](../../app/admin/controller/Addon.php#L448-L455)）。
> `think\Addons` 基类**没有**这两个方法（只有 `install()` / `uninstall()` 是抽象方法）。
> 因此插件的 `Plugin.php` 若未定义 `enabled()` / `disabled()`，点开关会报错，
> 但 `info.json` 与数据库的 `status` **已经改完并提交了** → 表现是「报错了但状态确实变了」，前后端不一致。
> 开发侧的规避方式见 [插件开发](dev.md#pluginphp)。

## 六、设置页

接口 `addon/config?name={name}`，行为在 [Addon.php:277-346](../../app/admin/controller/Addon.php#L277-L346)：

| 环节 | 规则 |
|---|---|
| 模板选择 | 存在 `addons/{name}/config.html` 用它，否则回落到宿主默认模板 `app/admin/view/addon/config.html` |
| 读值 | `get_addons_config($name)`：文件 `config.php` 为骨架，`addon_config` 表的值覆盖其中的 `value`（只覆盖已定义的键；本仓没有这张表，走纯文件模式） |
| `default` 兜底 | `value === ''` 且 `default` 非空时，用 `default` 填充显示，保存时同样兜底 → 默认值会真正落进 `config.php` 的 `value` |
| 保存 | `type == 'array'` 时 `json_decode` 提交值，**其它类型直接取提交值**；随后 `set_addons_config()` 用 `var_export` **整体重写** `config.php` |
| 伪静态 | 若配置里有 `rewrite`，保存时先 `assertRouteConflictFree()`，再由 `AddonService::syncPluginRoutes()` 按「先清后写」同步进 `config/addons.php` 的 `route`：本插件的旧规则先删掉再写新规则，后台删掉的地址不会残留（无冲突检测的旧版会静默覆盖别人的地址） |
| 生效 | `Cache::set('addons_list', null)` 让下次列表请求重扫；配置缓存键 `addon_config_{name}` 同步清除 |

> **默认模板能渲染什么（2026-11-29 起）**：`app/admin/view/addon/config.html` 是 `{switch $item.type}` 的通用循环，
> 已覆盖 `string` / `text` / `number` / `textarea` / `select` / `radio` / `switch` / `array`（键值对，可增删行、拖拽排序），
> 提交名统一 `row[键名]`；配置项没写 `rule` / `tip` / `options` / `extend` 也不会报错（模板内部补默认值，不回写 `config.php`）。
> 只有两种情况仍需自带 `config.html`：
> ① 要给某个配置项换专用表头或加说明（如伪静态的「对外地址 / 控制器操作」表头 + 地址冲突提示）；
> ② 要用默认模板里没有的控件（多选 checkbox、图片上传、城市选择等）。
> 旧版默认模板把 `array` 写死成证书合成控件、取值用 `$item.name`（而配置项没有这个键，提交名会是空的 `row[]`），
> 那段专用片段已随本次改动删除。写法见 [插件开发](dev.md#configphp)。

## 七、卸载

顺序：`Plugin::uninstall()` → 还原补丁 → 事务（删 `auth_rule` 菜单 + `uninstall.sql`）→ 兜底清库 → 清演示数据 → 按 `file_map.json` 移回文件 → 删账本 → `status/install=0` → 清路由与缓存。

四条必须知道的性质：

1. **不要先删目录再点卸载**。`get_addons_instance()` 拿不到类会返回 `null`，紧接着 `$class->uninstall()` 就是
   `Call to a member function uninstall() on null`，控制器只捕获 `\Exception`，`Error` 直接 500，
   数据库与文件都停在半路。目录已丢的插件请人工清理（建表清单看 `db_map.json`，文件清单看 `file_map.json`）；
2. **删菜单的前提是 `menu.php` 还在**：卸载分支用的是 `get_addons_menu($name)`（内部 `include_once`），
   文件不在 → 返回 `[]` → **不执行** `auth_rule` 删除，菜单节点会残留，需要到「菜单规则」里手工删（按 `plugin={name}` 过滤）；
3. **`file_map.json` 缺失或损坏时跳过文件移回**，不报错也不动文件，后续状态照常置 0；
4. 兜底清库会 `DROP` 所有 `{prefix}addon_{name}%` 的表并清 `system_field`、`addon_config`、`db_map.json`——
   **插件数据不可恢复**，二开项目卸载前先备份。

## 八、前台访问：只有 index 入口

这是使用插件最容易踩的一条硬限制：

| 入口 | 插件前台是否可达 | 依据 |
|---|---|---|
| `index.php`（前台，`$http->name('index')`） | ✅ | [Service::boot()](../../vendor/ymwl/think8-addons/src/addons/Service.php#L130-L136) 与 [Route::execute()](../../vendor/ymwl/think8-addons/src/addons/Route.php#L29-L33) 都只对 `index` 放行 |
| `admin.php`（后台，`$http->name('admin')`） | ❌ 404 `addon not available in admin context` | 同上 |
| `api.php` / `install.php` | ❌ 路由不注册 | 同上 |

可用地址有两种：

```text
原生：  index.php/addons/{插件}/{控制器}/{方法}
伪静态：index.php/{rewrite 里配置的地址}     ← 由 config.php 的 rewrite 键同步进 config/addons.php 的 route
```

要点：

- 插件被**禁用**时，`boot()` 会跳过它的伪静态规则注册（`$addonInfo['status']` 为 0 即 `continue`），地址随之 404，同时 `Route::execute()` 也会以「插件已禁用」404；
- 用原生 `/addons/...` 访问且该控制器动作配了伪静态时，会 **301 到伪静态地址**（只对 GET/HEAD 生效，POST 不跳，见 `redirectToRewrite()`）；
- 伪静态规则的键必须能被路由捕获，参数值只允许 `[\w.\-]+`（字母、数字、下划线、点、横杠；`addon_rewrite_usable()` 与路由注册共用 `addon_rewrite_pattern()`），含 `,/?#` 的值一律留在查询串；
- **插件内跳转一律用 `addon_url('插件/控制器/方法', $params)`**，规则未配置或未命中时它会自动回退到原生 `/addons/...`；
- 后台页面**不属于插件前台体系**：插件的后台控制器安装时被移到宿主 `app/admin/controller/{插件名}/`，走的是正常的 `admin.php/{插件名}.{控制器}/{方法}` 路由，与本节无关。

## 九、缓存与「装完不生效」

插件体系涉及的缓存键与文件，排查「装好了但没反应」按这张表处理：

| 键 / 文件 | 写入方 | 清除方 | 不清会怎样 |
|---|---|---|---|
| `addons_list` | `get_addons_list()`（json 串） | 列表请求每次自动删；生命周期里也会删 | 列表信息是旧的 |
| `addon_config_{name}` | `get_addons_db_config()` | `set_addons_config()`、卸载兜底清理 | 配置改动读不到新值 |
| ~~`hooks`~~ | 已废弃（v1.2.7 起不再读写） | — | 旧站点残留的缓存键无人读取，清一次缓存即消失 |
| `initAdmin_{admin_id}{lang}` | 后台初始化 | 生命周期 `clearCache()`、`Addon::clearCache()` | 左侧菜单没变化 |
| `initMenuConfig{id}` / `adminMenus_{id}` | 菜单服务 | `AddonService::delMenuCache()` | 菜单没变化 |
| `config/addons.php` 的 `route` | 保存设置 / 启用插件 | 禁用插件 / 卸载 | 伪静态地址失效或残留 |

> `hooks` 缓存已于插件框架 v1.2.7 废弃：`loadEvent()` 不再读写它，钩子映射每请求由 `autoload()` 按
> 「已安装且已启用」重建（[Service.php:217-243](../../vendor/ymwl/think8-addons/src/addons/Service.php#L217-L243)、
> [352-370](../../vendor/ymwl/think8-addons/src/addons/Service.php#L352-L370)）；名单直读各插件 `info.json`，
> 不依赖 `addons_list` 缓存，同一份名单也决定 `fun.php` / `route.php` / `service.json` / `command.php` / `console.php` 是否加载。
> 因此启用/停用插件、给 `Plugin.php` 新增或删除钩子方法，都在下一个请求即生效，**不必再清缓存**。
> 旧站点 `runtime/cache` 里可能还留着一个 `hooks` 键，没有任何代码读它，`php think clear` 一次即可清掉。

## 十、云端与授权

| 接口 | 用途 |
|---|---|
| `https://cloud.laikephp.com/index/fhx.addon/index` | 互联网 Tab 拉插件列表 |
| `https://cloud.laikephp.com/index/fhx.addon/install` | 首次安装下载包 |
| `https://cloud.laikephp.com/index/fhx.addon/upgrade` | 升级包下载（按当前 `build` 索取增量，可能一次返回多个包，故 `count` 会 >1） |

授权由 [LicenseService](../../app/admin/service/LicenseService.php) 统一出参，**双通道二选一**：

1. 系统配置里的 `license_key`（`ymwl_system_config`，`status=1` 才取到）；
2. 项目根目录的离线授权文件 `license.php`（故意放根目录而不是 `config/`：`config/` 下的 `.php` 会被框架当配置自动加载并 `exit`）。

离线文件要求：`base64(载荷).base64(签名)` 格式、openssl 扩展验签、载荷里的 `install_id` 必须与本机一致、`expire_time` 过期即拒。
两条都不可用时，`buildCloudAuthParams()` 返回 `ok=false`，互联网 Tab 直接返回 `code:-1` 与提示文案，安装/升级也拿不到包。

**框架本体 Apache-2.0 开源免费，授权凭据只服务两个收费项：自动升级、插件购买后下载**，不对业务功能设锁。后台保存「系统设置 → 基础配置」时秘钥允许留空、也不向授权服务器验签（已填过秘钥的老站点一次性放行，断网也能保存），凭据是否有效由云端在下载时裁决。原在线验签 `LicenseService::verifyKeyOnline()`（连同响应验签、证书失败降级、openssl 缺失降级、软禁用标记 `runtime/license.lock`）已于 2026-11-17 整段删除。

下载细节（[AddonDownloader](../../app/admin/service/AddonDownloader.php) + [RemotePackage](../../app/admin/service/RemotePackage.php)）：
POST 拿 `url` → 相对路径按 `config('fhx.api_domain')` 补全 → 只认 `laikephp.com` 及其子域名的 https 地址 →
带证书校验下载到 `runtime/addons/`（先落 `.part`，成功才改名）→ 逐条检查压缩包内路径 → 解压到 `addons/` → 删除 zip。
依赖 `ZipArchive` 扩展；超时 300 秒。

> 证书校验不再关闭。2026-11-30 之前是 `CURLOPT_SSL_VERIFYPEER`/`VERIFYHOST` 全关（当年给内网证书环境留的口子），
> 叠上解压不检查路径，等于中间人换一个包就能整站换代码；现在两处都收紧了。根证书用项目自带的
> `extend/cacert.pem`——Windows 版 PHP 多数没有系统证书库，不挂这个文件校验必然失败。

## 十一、命令行不可用

`php think addon -a {name} -c install|uninstall|package …` 是从 FastAdmin 移植过来的遗留代码
（原 `app/admin/command/Addon.php`，从未在 `config/console.php` 注册，已于 2026-11-30 随后台死代码一并删除），
依赖 `think\AddonService`、常量 `ADDON_PATH`、`app\common\library\Menu`、`info.ini`、
`public/assets/…` 等**本项目根本不存在**的东西，当年就算写进命令行也跑起来必然报错。
同样，`AddonService::installAddon()` / `uninstallAddon()` / `modifyAddon()` 也是遗留分支（内部调用了框架层没有的
`Service::copyApp()`、`importsql()` 等方法），当前后台**只走 `AddonLifecycle`**。

结论：**插件管理只用后台**；需要脚本化时直接调 `\app\admin\service\AddonLifecycle` 的 `install/uninstall/upgrade`，
并自行准备登录态无关的上下文（`session('admin.admin_id')` 在 CLI 下为 null，会影响演示数据的 `@admin_id`）。

## 十二、速查表

| 现象 | 根因 | 处置 |
|---|---|---|
| 本地 Tab 看不到刚放的插件 | 目录缺 `Plugin.php` 或 `info.json`（`get_addons_list()` 两者缺一即跳过）；或 `info.json` 没有 `name` | 补齐两个文件，刷新列表 |
| 互联网 Tab 空/报授权错误 | `license_key` 与 `license.php` 都不可用；或云端不可达 | 见第十节 |
| 设置按钮不显示 | `is_set` 由 **`config.php` 是否存在**强制决定（不由 `info.json` 的 `is_set`）；或未安装 | 加 `config.php` |
| 设置页只有一堆纯文本、改不了值 | `type` 写错，或用了默认模板不支持的控件（多选、图片上传等） | 对照 [插件开发](dev.md#configphp) 支持的类型；确实要特殊控件就自带 `config.html` |
| 装完钩子/事件没反应 | 插件处于停用状态（v1.2.7 起停用即不注册钩子）；或钩子方法名与基类重名 | 启用插件；方法名对照 [插件开发](dev.md) 第三节 |
| 启用/禁用报 `Call to undefined method` | 插件没写 `enabled()` / `disabled()` | 补方法；注意此时状态已落库 |
| 前台 `/addons/xxx` 404 | 走了 `admin.php`；或插件被禁用；或控制器不在 `addons/{name}/controller/`；或方法名不匹配且无 `_empty`/`__call` | 见第八节 |
| 伪静态地址打不开 | `rewrite` 未保存进 `config/addons.php`；或地址被别的插件占用；或值段含非法字符 | 重新保存设置；看冲突提示 |
| 卸载报 500 | 目录已被手工删除（`$class` 为 null） | 先补回目录再卸载，或人工清理 |
| 卸载后菜单还在 | 卸载时 `menu.php` 已不存在，删菜单分支未执行 | 菜单规则里按 `plugin` 手工删 |
| 升级被拒绝「禁止在线升级」 | 插件目录有 `custom.lock` | 见 [升级包与补丁](upgrade.md#customlock) |
| 更新按钮不出现 | `build` 不早于 `net_build`；或 `version == net_version`；或 `install != 1` | 点工具栏刷新（`force=1`）后再看 |
| 更新时报「插件未安装，升级失败」 | 本地 `info.json` 的 `install` 不为 `1`（从未装过，或升级中途失败留下的残留）；**停用中（`status=0`）不是原因**，停用中的插件可以直接升级，升完仍是停用 | 按 [升级包与补丁](upgrade.md) 第三节核对 |
| 清除演示被拒绝 | 演示表行数/字段数比导入时变大 | 这是保护，确认无真实业务数据后再处理，见 [升级包与补丁](upgrade.md#demo) |

---

下一步：写插件看 [插件开发](dev.md)，发升级包看 [升级包与补丁](upgrade.md)。
