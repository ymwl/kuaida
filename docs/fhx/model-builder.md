# 快搭：模型管理 → 生成页面

> 本篇原在项目手册 `WIKI.md`。讲后台「模型管理」这个薄壳怎么把一张表变成 CRUD 页面；命令行那条路见 [CURD 命令大全](../curd/command.md)。


## 核心结论

后台「模型管理」每行有「生成页面」按钮：选表 → 核对字段（列表 / 表单 / 搜索三个勾）→ 点确定，一次产出 6 个文件，并把菜单节点与权限节点一并登记好。生成的 add/edit 是**薄壳**——视图里只有一个表单容器，控件由 `FieldRenderService` 在每次请求时按「字段管理」现场渲染；列表列定义同样每次请求现算。所以：

- 加字段、改显示名、换控件、调列宽、开搜索 → 只改「字段管理」，页面不重新生成、不清缓存、不改代码；
- 要复杂业务（多表联查、自定义按钮、特殊保存）→ 直接改生成的控制器与 JS，重新生成时**不勾「覆盖」**就绝不会冲掉手改的内容；
- 对应实现：[CrudPageService.php](../../app/admin/service/CrudPageService.php)（生成 + 登记菜单）、[ThinCurd.php](../../app/admin/traits/ThinCurd.php)（薄壳增删改查）。

> **仅在开发模式可用（2026-11-19 起）**：`.env` 的 `APP_DEV` 不为 1 时，列表里的「生成页面」按钮不显示，`system.models/page_plan` 与 `generate_page` 也直接返回「仅在开发模式开放」——生成器写的是服务器上的源码文件，生产站点不应能用。判定与三道闸门见 [addons/aiassistant/README.md](../../addons/aiassistant/README.md#tools) 的「开发模式总闸」，项目级影响面见 [系统配置](../config/system.md) 的 `APP_DEV` 小节。

## 产出文件（目录与命名跟命令行 `php think curd` 一致，以表 `system_zone_uploadfile` 为例）

| 文件 | 说明 |
|---|---|
| `app/admin/controller/system/ZoneUploadfile.php` | `use ThinCurd`，只声明模型，没有一行字段代码 |
| `app/admin/model/SystemZoneUploadfile.php` | 平铺在 `model/` 根目录，只声明 `$name`；表里有 `delete_time` 才写 `$deleteTime` |
| `app/admin/view/system/zone_uploadfile/index.html` | 空表格 + `window.PAGE_COLS` |
| `app/admin/view/system/zone_uploadfile/add.html` / `edit.html` | 只有 `{$formHtml}` 容器（两份内容相同，框架按动作名找模板） |
| `public/static/admin/js/system/zone_uploadfile.js` | 勾选框 + 操作列 + 开关列绑定 |

## 命名与路径约定（改生成器前必看）

规则抄自命令行生成器 [BuildCurd.php](../../app/admin/command/Curd/BuildCurd.php)（`setTable()` 的默认控制器名 + `buildViewJsUrl()`），实现见 `CrudPageService::resolveNaming()`：

- **表名第一段当控制器目录，其余拼驼峰类名**：`system_zone_uploadfile` → `controller/system/ZoneUploadfile.php`；只有一段的表（如 `category`）直接放控制器根目录 `Category.php`，页面地址不带点；
- 页面地址、视图目录、JS 文件名都取地址那一段：`system.zone_uploadfile` → `view/system/zone_uploadfile/`、`admin/js/system/zone_uploadfile.js`（JS 路径由 `Common::viewInit()` 按控制器名算，视图由框架按 `.` 拆目录）；
- **模型平铺**在 `app/admin/model/`，类名是整张表转驼峰（`SystemZoneUploadfile`），与仓库里现成的 `SystemUploadfile.php` 一致；
- **只有一个例外：插件表** `addon_{插件}_{业务}` 按插件惯例落进插件自己的目录——`addon_source_goods` → `controller/source/Goods.php` + `model/source/Goods.php`。不这么做文件就归不到 `addons/{name}/file_map.json` 的账上，打插件包会漏文件；
- 权限节点 href 与页面地址同口径（`system.zone_uploadfile/{index|add|edit|delete|export|modify}`），与 [后台权限](../config/auth-ignore.md) 的「没登记就拒绝」一致。

**为什么不会冲掉手写页面**：路径按上面的规则算，会落进 `system/`、`auth/` 这些已有手写控制器的目录（如 `system_config_group` → `system/ConfigGroup.php` 就是现成功能）。所以落盘前逐个文件认归属标记「由「模型管理 → 生成页面」生成」：带标记的（本工具生成过）勾「覆盖已生成文件」才重写；不带标记的一律拒绝落盘，核对弹窗里标红为「手写文件」并提前提示——要改那种页面请直接改原文件，别指望生成器。

## ThinCurd 做了什么

在 `Curd` trait 之上只加三件事：

1. `index/add/edit` 先按 `system_field` 现算列定义与表单 HTML，再交给父类做原来的增删改查；
2. `modify()` 把本表里配置成 `switch` 控件的字段临时加进 `allowModifyFields`——不这么做，列表里的开关点了会报「该字段不允许修改」（父类白名单是写死的）；
3. 列表与表单字段除 `delete_time` 外一律按「字段管理」的 `list` / `form` 开关走，页面上不再有第二处字段清单。

## 字段核对会写回「字段管理」

核对弹窗里改的三个勾（列表 / 表单 / 搜索）在生成时写回 `system_field` 的同名列，所以「核对」这一步是有效果的，不只影响这一次生成。关联类控件（`lselect` / `aselect` / `popup_selection` 等）的「列表」默认禁勾并给提示：列表要显示名称得手工加关联查询，本次生成只把它们放进表单。

## 菜单与权限节点

生成成功后按页面 href **幂等 upsert**：菜单节点 `{页面地址}/index`（如 `system.zone_uploadfile/index`，默认挂到一级菜单「业务管理」，没有就建，`href=business`），另加 add / edit / delete / export / modify 五个节点（`menustatus=0`，只做权限判定），最后清一次权限缓存。要挂到别的菜单就在弹窗下拉里选父级。

## 模型管理页本身怎么进（2026-11-18 打通）

「模型管理」是建表工具，属管理员专属。原先 `auth_rule` 里没有它的任何节点，所以后台左侧看不到，只能超管直接敲地址 `…/system.models/index`。现已登记菜单节点「模型管理」（挂在「网站配置」下，`menustatus=1`、`authopen=1`），超管登录后侧栏可见；非超管不勾这个节点仍会被拒，口径与 [后台权限](../config/auth-ignore.md) 的默认拒绝一致。

页面里两处挡流程的缺陷一并修掉：

| 位置 | 原现象 | 现行为 |
|---|---|---|
| 列表工具栏「表更新」（`system/models/index.html` + `models.js`） | 只在开发模式（`.env` 里 `APP_DEV=1`）可见；即便看见，请求地址缺控制器前缀会打到 `/admin.php/get_tables`，弹窗里没有任何表可勾 | 改为按 `system.models/update_select_table` 节点判定可见性（超管恒可见，非超管没节点即隐藏）；请求地址改为 `system.models/get_tables` |
| `ModelHandle::createTable()` | 回写分页与表类型时带了 `where('databases', …)`，而 `system_model` 表没有该列，新建表必报「未知列」 | 去掉该条件，按表名回写；`is_page` 未提交按 0 处理（开关关掉也能存进去） |

建第一张模型的顺序：模型管理 →「表更新」勾选要纳入的表 → 确定（写入 `system_model` 与 `system_field`）→ 回到列表点「生成页面」。

## 与两个生成器的关系

| 场景 | 用哪个 |
|---|---|
| 一张表 + 常规字段，要长期「改字段不用改代码」 | 模型管理 → 生成页面（本节薄壳） |
| 要联表、要自定义按钮、要特殊保存逻辑 | 先薄壳生成再改，或直接手写控制器 |
| 需要整份静态代码、不依赖 `system_field` | 命令行 `php think curd`（`app/admin/command/Curd/BuildCurd.php`） |

旧的整页生成器 `app/admin/model/publicuse/MyCurd.php`（1559 行、全仓零调用）已于 2026-11-18 移除，备份在 `runtime/backup/MyCurd_20261118.php`，配套模板在 `runtime/backup/publicuse_src_20261118/`（见「变更记录」2026-11-18 条）。

<a id="excel-export"></a>
