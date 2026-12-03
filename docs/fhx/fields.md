# 自定义字段渲染 FieldRenderService

> 事实来源：[app/service/FieldRenderService.php](../../app/service/FieldRenderService.php)、
> [app/admin/controller/system/Config.php](../../app/admin/controller/system/Config.php)、
> [app/admin/common.php](../../app/admin/common.php)、
> [app/admin/controller/system/field/Fields.json](../../app/admin/controller/system/field/Fields.json)、
> [app/admin/controller/system/Fields.php](../../app/admin/controller/system/Fields.php)

后台「系统 → 模型管理 / 字段管理」给任意业务表加字段后，**表单和列表都是运行时渲染出来的**，
承担这件事的内核就是 `app\service\FieldRenderService`。
它取代了旧的「拼模板字符串存库 → `display()` 二次编译」机制，现在直接产出最终 HTML 与列定义数组。

## 一、定位与边界

| 认识 | 结论 |
|---|---|
| 元数据表 | `ymwl_system_field`（一行 = 一个字段配置：`table/field/name/xsname/formtype/option/default/require/list/list_sort/search/width/total/join_table/foreign_key/relationship_primary_key/href/type/is_key/issystem/sort/status`） |
| 渲染时机 | 请求时实时渲染，**不生成任何缓存文件**（缓存只有遗留代码里有，见第八节） |
| 谁调用 | 宿主里目前只有「系统配置」页；业务侧（插件、自建控制器）自己 `use` 它 |
| 谁**不**调用 | `php think curd` 的生成物（`app/admin/command/Curd/BuildCurd.php` 与 `Curd/templates/**` **不读 `system_field` 表**），CURD 生成的表单是静态 HTML；但它会读**列注释**里的 `[join_table:..,foreign_key:..]` 把外键生成为弹窗选择，见 [CURD 关联字段](../curd/command.md#relation-field) |
| 旧机制 | `create_add_input()` / `create_edit_input()` / `create_js_col()` 已从代码里彻底移除（只剩注释提及），`app/service/SystemFieldService.php` 现在是**空类**（占位保留） |

> 所以：**给 CURD 生成的页面加自定义字段不会自动出现**。要么走字段管理 + `FieldRenderService`（动态页），
> 要么重跑 `php think curd`（静态页）。两套机制不混用；只共享列注释这一种写法（外键的 `[join_table:..,foreign_key:..]` 两边都认）。

## 二、四个对外 API

| 方法 | 位置 | 入参 | 返回 |
|---|---|---|---|
| `form($field, $mode='add', $vars=[])` | [45 行](../../app/service/FieldRenderService.php#L45) | 单行字段配置 + `add`\|`edit` + `['row'=>数据行, 关联变量…]` | 该字段的完整 HTML（含 `layui-form-item` 外壳） |
| `formHtml($fields, $mode='add', $vars=[])` | [78 行](../../app/service/FieldRenderService.php#L78) | 字段配置集合 | 拼接后的 HTML 串（逐个调 `form()`） |
| `column($field)` | [90 行](../../app/service/FieldRenderService.php#L90) | 单行字段配置 | layui 表格**一列的列定义数组** |
| `columns($fields)` | [221 行](../../app/service/FieldRenderService.php#L221) | 字段配置集合 | 列定义数组的数组，直接喂 `cols` |

`$mode` 只认 `'edit'`：`$mode = $mode === 'edit' ? 'edit' : 'add';`（[47 行](../../app/service/FieldRenderService.php#L47)）
——传错值不会报错，会**静默按新增态渲染**，这是排障时最容易看走眼的一点。

### 典型用法（两段：查配置 → 渲染）

```php
use app\service\FieldRenderService;

// 表单
$fields = \think\facade\Db::name('system_field')
    ->where('table', 'crm_customer')
    ->where('status', 1)
    ->order('sort ASC,id ASC')
    ->select()->toArray();
$html = FieldRenderService::formHtml($fields, 'edit', ['row' => $row]);

// 列表列（把结果塞进 ea.table.render 的 cols，或服务端 json 输出给前端）
$cols = FieldRenderService::columns($fields);
```

宿主的现成样例：[app/admin/controller/system/Config.php:182](../../app/admin/controller/system/Config.php#L182)
（页面渲染，`assign('fields_str')` 进模板）与
[同文件 213 行](../../app/admin/controller/system/Config.php#L213)（AJAX 切换配置组时直接 `$this->success(..., $fields_str)` 返回 HTML 串）。

> 模板里输出这个串**必须 `|raw`**，否则 HTML 会被转义成文本；
> 与 [Form 表单](../frontend/form.md)、[前端必看基础信息](../frontend/basics.md) 里的约定一致。

## 三、`form()` 的两个提前返回

进入分支树之前有两条短路规则（[52-66 行](../../app/service/FieldRenderService.php#L52-L66)）：

| 条件 | 新增态 | 编辑态 |
|---|---|---|
| `is_key` 为真（主键/业务唯一键） | **返回空串**（什么都不渲染） | 隐藏域 `<input type="hidden" name=… value=… lay-filter=…>` |
| `formtype === 'none'` | 隐藏域，`value` 取 `default` | 隐藏域，`value` 取数据行真实值 |

即：字段管理里把类型选成「`none`（不显示）」，字段仍会**静默提交**，不是不保存。

## 四、add / edit 的差异只有六处

内核是**单入口合并**两棵分支树（设计说明见
[文件头 10-21 行](../../app/service/FieldRenderService.php#L10-L21)），差异集中在：

| # | 差异点 | 具体表现 |
|---|---|---|
| 1 | 值来源 | add 用 `default`，edit 用 `rowValue($row, $field)` |
| 2 | 只读 | 部分类型（如 `city/district`）edit 态才带 `lay-filter`，供 `form.val()` 回填 |
| 3 | 日期格式化 | edit 态走 `dateAttr()`（时间戳 → 文本），add 态直接输出默认值 |
| 4 | 勾选状态 | `radio/checkbox/switch` edit 态才判断 `checked`/`selected` |
| 5 | `lselect` 传值 | 关联多选在 edit 态需要额外拼已选数据源 |
| 6 | 类名 | edit 态默认分支带 `input-{formtype}`（[604 行](../../app/service/FieldRenderService.php#L604)），add 态不带 |

第 6 点是有意的：`easy-admin.js` 里有些联动/校验按 `input-xxx` 类名选择元素，
新增页没这些值所以不挂类名。**别在 CSS 里只靠 `input-{formtype}` 定位**，否则新增页会选不中。

## 五、formtype 支持矩阵（内核分支 vs 字段管理下拉）

内核分支在 `renderControl()`（[237 行](../../app/service/FieldRenderService.php#L237)）
与 `renderThird()`（[434 行](../../app/service/FieldRenderService.php#L434)）；
字段管理 UI 能选的类型清单来自
[app/admin/controller/system/field/Fields.json:281-314](../../app/admin/controller/system/field/Fields.json#L281-L314)。

| formtype | 内核有分支 | UI 可选 | 说明 |
|---|---|---|---|
| `input` `textarea` `password` `tel` `url` | ✅ | ✅ | 走 `renderThird()` 末尾默认分支，产出普通 `layui-input`；**未识别的 formtype 也落到这里** |
| `editor` | ✅ | ✅ | `<textarea class="editor">`，由 `ea.api.editor()` 接管，见 [富文本编辑器](../frontend/editor.md) |
| `radio` `checkbox` | ✅ | ✅ | `option` 用 `键:值,键:值` 串，见第六节 |
| `lradio` `lcheckbox` `lselect` | ✅ | ✅/✅/✅ | 关联表取值（`join_table` + `relationship_primary_key` + `foreign_key`） |
| `select` `selectgroup` `aselect` `treecheckbox` | ✅ | ✅（`aselectgroup` ❌） | `aselect*`/`treecheckbox` 是远程分页选择，见 [动态生成下拉选择](../frontend/select.md) |
| `file` `files` `image` `images` `video` | ✅ | ✅ | 上传类，`option` 里可放 `upload_exts` 等，见 [上传组件](../frontend/upload.md) |
| `datetime` `date` `month` | ✅ | 前两个 ✅ | 走 `dateAttr()` 格式化 |
| `year` `time` | ✅ | ❌（UI 不给） | **不走 `dateAttr()`**，原值进出，见第七节 |
| `switch` | ✅ | ✅ | 编辑态 `$checked = ($rowValue == 1)`；**新增态不拼 `$required`** |
| `color` `icon` `rate` | ✅ | `color`/`rate` ✅ | `rate` 产出 `div[data-toggle=rate]` + 同容器 hidden |
| `city` `district` | ✅ | ✅ | `data-toggle="city-picker"` + `data-level`（[263、269 行](../../app/service/FieldRenderService.php#L263)） |
| `json` | ✅ | ❌ | `renderJsonEdit()`，可增删键值行的 JSON 编辑器 |
| `popup_selection` | ✅ | ✅ | 弹窗选择：hidden + `a[open-select="{href}"]`（[517 行](../../app/service/FieldRenderService.php#L517)） |
| `none` | ✅（隐藏域） | ✅ | 见第三节 |
| `lselects` `optgroup` | ❌ **无分支** | ✅ | **落回默认文本框**（已知不一致，见下） |
| `id`/未识别值 | ✅（默认分支） | — | 当 `input` 渲染 |

### 必须知道的两个不一致

1. **UI 有、内核没有**：`lselects`、`optgroup` 在字段管理下拉里能选，但 `renderControl()`/`renderThird()`
   都没有对应分支，最终**静默按普通文本框渲染**。想真用这两个类型，得自己往 `renderControl()` 加分支。
2. **内核有、UI 没有**：`json`、`aselectgroup`、`icon`、`year`、`month` 只能靠
   直接写库 / 升级脚本 / 插件 `install.sql` 往 `system_field` 插记录才能用上。


## 六、`option` 字段的三种写法

`system_field.option` 是个自由文本列，内核按类型解析成三种东西：

| 写法 | 用在哪些 formtype | 解析者 |
|---|---|---|
| `键:值,键:值` 串（如 `0:关闭,1:开启`） | `radio` `checkbox` `select` `switch` 的列表 `selectList`/`tips` | `optionToMap()`（[730 行](../../app/service/FieldRenderService.php#L730)） |
| JSON 对象 | 上传类（`upload_max`/`upload_exts`/`upload_size_mb`）、`rate`（`length`/`half`/`text`/`theme`） | `parseUploadOption()`（[625 行](../../app/service/FieldRenderService.php#L625)）、`rateLayOptions()`（[672 行](../../app/service/FieldRenderService.php#L672)） |
| **不填**，改用 `join_table` + `relationship_primary_key` + `foreign_key` | `lradio` `lcheckbox` `lselect` `selectgroup` `aselect` `popup_selection` | 关联表查询（下） |

几个必须知道的解析细节：

- **`optionToMap()` 容错**：冒号左边没写值时（`"是,否"` 这种），把键当值自己填自己（`$vv[1] = $vv[1] ?? $vv[0]`），
  于是 `"1:是,0:否"` 与 `"是,否"` 都能出图，但后者键会变成 `是`/`否` 而不是 `1`/`0`。
- **`switch` 的 option 兼容 `1:是,0:否`**：列表侧取 `$optionMap[1]` 当开启文本、`[0]` 当关闭文本，缺省回落
  `fy('Open')`/`fy('Close')`，并生成 `tips = "开启文本|关闭文本"`（[186-196 行](../../app/service/FieldRenderService.php#L186-L196)）。
- **上传 JSON 只有出现这三个键之一才生效**：`parseUploadOption()` 要求字符串**以 `{` 开头**，
  且至少含 `upload_max` / `upload_exts` / `upload_size_mb` 之一，否则返回 `[]` 走框架默认（见 [上传组件](../frontend/upload.md)）。
  写成 `upload_max_size_mb` 是**前台 fhx-ui 的配置键名**，后台这里不认。
- **`rate` 只走白名单**：`length` 取 2-10 之外的值一律回落 5；`theme` 必须是 `#RGB`-`#RRGGBBAA` 形式；
  最终 `htmlspecialchars(json_encode(...), ENT_QUOTES)` 输出到 `lay-options`——
  因为 layui 是用 `new Function` 解析该属性，内容必须完全可控（[666-688 行](../../app/service/FieldRenderService.php#L666-L688)）。

### 关联表取值的三条公共函数优先

`optionInput()` / `checkboxInput()` / `selectListMap()`（[746-804 行](../../app/service/FieldRenderService.php#L746-L804)）
都先判断 `function_exists('build_option_input' / 'build_checkbox_input' / 'build_select_list')`，
存在就复用 [app/admin/common.php:69-92](../../app/admin/common.php#L69-L92) 里的公共实现，不存在才用内联等价逻辑。
**因此后台内和前台/CLI 里渲染出来的关联选项可能来自两份代码**——改行为时两边都要看，别只改一处。

内联实现里有两个固定筛选条件：`where('status','=',1)`、`order('sort ASC,id DESC')`；
`admin` 表特例为 `is_open=1` + `admin_id ASC`（[770-772 行](../../app/service/FieldRenderService.php#L770-L772)）。
关联表**没有 `status` 列会直接 SQL 报错**，这是插件建表时最常踩的坑——
插件里的 `l*` 字段要么补 `status`/`sort` 列，要么改用 `select`+`option` 串。

多选（`checkboxInput()`）的提交格式是 **英文逗号分隔的 ID 串**，
渲染时 `is_array($value) ? $value : explode(',', $value)` 两种都吃（[782 行](../../app/service/FieldRenderService.php#L782)）。

## 七、值、日期与两个高频陷阱

| 环节 | 实现 | 位置 |
|---|---|---|
| 取值 | 对象走 `ArrayAccess` 或属性，数组走键名，取不到返回 `null`（输出成空串） | [641 行](../../app/service/FieldRenderService.php#L641) |
| 日期格式化 | `is_numeric($value)` 当**秒级时间戳** `mydate($format,$value)`，否则原样 | [658 行](../../app/service/FieldRenderService.php#L658) |
| JSON 控件 | 编辑态渲染 `field[key][]` / `field[value][]` 成对输入，第一行带 `+`、其余带 `-` | [694 行](../../app/service/FieldRenderService.php#L694) |

两个陷阱：

1. **`year` / `time` 不走 `dateAttr()`**（直接输出原值）。库里若存了 int 时间戳，回显就是一串数字。
   这两类必须存可读文本（`2026`、`12:30:00`）。详见 [时间控件](../frontend/date.md)。
2. **`null` 值与 `0` 值的判断**：多处用 `$rowValue ?? ''`，`0` 会被当有效值输出；
   而 `renderJsonEdit()` 用 `if ($value)` 判断，**`'0'` 和空数组都会走「新增一行」分支**。
   给字段选 `json` 类型前先确认存的不是标量 `0`。

## 八、列表列 `column()` 的产出规则

`column()` 先给四个基础属性（`field`、`title`、可选 `sort`、`search`、可选 `width`），
再按 `formtype` 补 `templet`/`selectList`/`tips`。`title` 用 `fy()` 包一层，
优先取 `xsname`（简称）、否则 `name`（[94-95 行](../../app/service/FieldRenderService.php#L94-L95)）。

### 8.1 「基础列」白名单（[28-31 行](../../app/service/FieldRenderService.php#L28-L31)）

```text
input textarea editor none video checkbox json datetime lcheckbox lradio color selectgroup treecheckbox date time month
```

命中白名单时：`field === 'id'` → 只加 `totalRowText='合计'`；
否则按 `search` 配置细分（[139-168 行](../../app/service/FieldRenderService.php#L139-L168)）：

| 条件 | `search` 产出 |
|---|---|
| `checkbox` / `lcheckbox` | `true`（普通文本框搜索） |
| `datetime` / `date` / `month` | `'range'`（区间） |
| `input` 且 `type` 是数值列（`tinyint…bigint`、`double/float/decimal/numeric`） | `'between'` |
| `lradio` / `selectgroup`（`aselectgroup` 也在判断里，但它**不在白名单**，该分支不可达） | 列 `field` 改写成 `get{去下划线字段名}field.{外键}`，`title` 追加关联字段名 |
| 其它 | `true`，`search` 未开则 `false` |

`total=1` 会在以上各分支顺带打开 `totalRow`（合计行）。

> `columns()` 只产 `field` 级列，**不含 `type:'checkbox'` 之类的操作列**；
> 自建页面要自己拼 `[[ {type:"checkbox"}, ...FieldRenderService::columns($fields), {title:'操作',templet:ea.table.tool} ]]`，
> 规则见 [Table 数据表格](../frontend/table.md)。

### 8.2 白名单之外（走 `elseif` 链）

| formtype | 产出 | 位置 |
|---|---|---|
| `aselect` | `field` 改成 `驼峰关联表.外键`（值由列表查询端提供关联对象） | [170-172 行](../../app/service/FieldRenderService.php#L170-L172) |
| `lselect` | `search=='select'` + `selectList`（`selectListMap()` 现查关联表） | [173-177 行](../../app/service/FieldRenderService.php#L173-L177) |
| `radio` / `select` | `search` 为 `'select'` 或 `false`，`selectList=optionToMap(option)`，`templet='ea.table.select'` | [178-185 行](../../app/service/FieldRenderService.php#L178-L185) |
| `switch` | `templet='ea.table.switch'` + `tips`，开搜索时给 `selectList=[0=>关文本,1=>开文本]` | [186-196 行](../../app/service/FieldRenderService.php#L186-L196) |
| `city` / `district` | 开搜索时 `search='city'` | [197-200 行](../../app/service/FieldRenderService.php#L197-L200) |
| `tel` / `url` | `templet='ea.table.tel'` / `ea.table.url` | [201-204 行](../../app/service/FieldRenderService.php#L201-L204) |
| `image` / `images` / `file` / `files` | 强制 `search=false` + `templet='ea.table.image'` / `ea.table.file` | [205-210 行](../../app/service/FieldRenderService.php#L205-L210) |
| `popup_selection` | `field` 改成 `驼峰关联表.外键` | [211-213 行](../../app/service/FieldRenderService.php#L211-L213) |
| 其余（含 `aselectgroup`、`lselects`、`optgroup`、`rate`） | **不加任何 `templet`**，列表显示原始值 | — |

## 九、缓存：元数据不缓存，字段缓存按表精确刷新

| 代码 | 事实 |
|---|---|
| `FieldRenderService` | **不读写任何缓存**，每次请求现查 `system_field`（宿主只有系统配置页用它，量小） |
| ThinkPHP 字段缓存 | [config/database.php:58](../../config/database.php#L58) 的 `fields_cache => true`：think-orm 把「表 → 列名/类型」写进**应用缓存池**，键为 `主机_端口\|库名.表名`（表名含 `ymwl_` 前缀），见 [PDOConnection.php:338-341](../../vendor/topthink/think-orm/src/db/PDOConnection.php#L338-L341)。**不是** TP5/6 时代的 `runtime/schema/` 目录 |
| `clear_table_fields_cache($table)` | [app/common/functions/cache.php](../../app/common/functions/cache.php)：调 `getSchemaInfo(表, true)` 跳过缓存回源查库，再把最新结构写回同一条键；只影响这一张表。表已删时回源必然失败，退回调 `forget_table_fields_cache()` 按框架同规则删键 |
| `Fields::add()` / `edit()` / `delete()` | 三个会改表结构的分支成功后各调一次上面的函数；`modify()` 只改元数据（列表/搜索/必填等），2026-11-18 已删掉那行空转的 `cache($table.'_fields')` |
| `Models::add()` / `edit()` / `delete()` / `update_select_table()` / `updateTable()` | 「模型管理」的五个改表入口（含建表、删表）同样在成功后各调一次；改表名走 `ALTER TABLE ... RENAME`，刷的是新表名（`system_field` 的 `table` 已同步改名） |

三条结论：

1. 后台「字段管理」新增/删除字段、改列名，以及「模型管理」建表、删表、编辑表、选择表更新、单表更新，字段缓存**当场按表处理**，不需要手动清；
2. 后台「清除缓存」是整池 `Cache::clear()`，覆盖范围包含字段缓存，所以手动点一次一定有效；
3. 直接用 SQL 或外部工具改表结构**没有调用点**，仍需手动清一次，否则查询会继续按旧列名拼 SQL、报「字段不存在」。

### 「表更新」按列名做差集同步字段登记，不冲掉手工配置

`update_select_table()` / `updateTable()` 落到 [TablHandle::updatetable()](../../app/admin/model/traits/TablHandle.php#L91-L252)：先由 [dropMissingFields()](../../app/admin/model/traits/TablHandle.php#L253-L278) 按列名比对，**只删「登记里有、数据库里已不存在」的那几条**，再逐列 upsert。

| 情形 | 结果 |
|---|---|
| 列名两边都有 | 走 `update`，只提交列类型与字段注释解析出的属性（`name`、`type`、`field_length`、`sort`、`is_key`、`width`、`default`、`is_null`，以及注释里**真的写了的** `formtype`/`option`/`list`/`edit`/`search`/`total`/`export`/`join_table`/`foreign_key`）；`xsname`、`rule`、`msg`、`grid`、`describe`、`icon`、`form`、`list_sort`、`href`、`relationship_primary_key`、`issystem`、`status` 不在提交清单内，**原值保留** |
| 注释没写的控件/选项/开关 | `formtype`、`option`、`list`/`edit`/`search`/`total`/`export` 都不进提交清单，字段管理里手改过的控件、选项、开关不会被一次表更新刷回默认；注释里写了 `{控件}`、`(a:A级,b:B级)`、`[list:1,search:0]` 这类声明的仍按注释改。新登记的列没声明控件类型时落「单行文本」 |
| 数据库新增列 | 插入登记，`sort` 取这一列在数据库里的先后位置（第 1 列落 1，依此类推）；列注释里显式带了 `sort` 的按注释值入库不覆盖。另按常见列名补默认：`id` 列表显示 + 主键标记 + 宽 80、`status` 可编辑且默认值 1、`create_time` 列表显示、时间列宽 200 |
| 数据库已删列 | 只清掉这几条登记；留着会让列表页按不存在的列拼 SQL、报「字段不存在」 |
| 实际列清单为空 | `dropMissingFields()` 直接返回，不会误删整表登记 |

会被「表更新」按数据库现状刷新的配置：字段名称、类型、长度、宽度、默认值，以及注释里**显式声明**的控件类型、选项、列表/编辑/搜索/合计/导出开关与联表配置（`{控件}`、`(a:A级,b:B级)`、`[list:1,search:0]`、`[join_table:ymwl_customer,foreign_key:name]`）；注释没声明的控件、选项、开关、联表一律保持原值（这是 2026-11-18 改的口径，之前会把没声明的控件刷回单行文本、选项清空、开关补 0 提交，运营在字段管理里调过的配置会被一次同步刷掉）。其中 `name` 取自字段注释，**注释为空即被写成空串**，等于覆盖在字段管理里手改的字段名称；要保住就得给列写注释。

主键识别（`is_key` 的来源）查 `INFORMATION_SCHEMA.COLUMNS` 时必须带 `TABLE_SCHEMA` 限定并按 `ORDINAL_POSITION` 排序：同实例其它库常有同名表，不限库会拿错主键列。

列注释 `[...]` 里能写进登记的键只有上面清单里那些：旧注释用的 `show` 自动当 `list`，其余键（`status`、`describe`、错字）一律丢弃——否则会抛 `fields not exists` 把整张表的同步（含「新建表」）一并中断；只写键名不写值（`[list]`）按开启处理。过滤在 [TablHandle::CommentKeyFilter()](../../app/admin/model/traits/TablHandle.php#L34-L48) 里收口。

其中 `join_table`、`foreign_key` 属于联表配置（联动下拉框到哪张表取值、显示哪个字段），注释里写了就照写进登记：手工建表或建模时直接在注释里写 `[join_table:ymwl_customer,foreign_key:name]`，点一次「表更新」就能把联动下拉框配好，不用再进字段管理逐项选；登记行被删了重加也能靠注释恢复。

写进注释的那一侧只写能解析回来的键：后台「新增字段 / 修改字段」拼注释统一走 [TablHandle::buildColumnComment()](../../app/admin/model/traits/TablHandle.php#L529-L558)，带 `{控件}`、`(选项)` 与 `[list/edit/search/total/export/sort/default]`，真的选了链接表时再追加 `join_table` 与 `foreign_key`；开关没打开就不写（没写＝没表态，表更新不会把它刷回去），没选链接表时连 `foreign_key` 也不写（字段表单给 `foreign_key` 预置了默认值 `name`，不判断就会给普通文本字段也描上 `foreign_key:name`）。`status`（状态记录）与 `describe`（最长 3000 字的描述）不写进注释：它们各有独立的列和编辑框，塞进注释只会拉长且有超长/转义风险；`width` 也不写，宽度以登记表那一列为准。

### 排序口径：写入按数据库列序，读取按正序

读 `system_field` 的地方一律是 `order('sort ASC, id ASC')`（字段管理页 `system/Fields.php` 的 `$sort`、[CrudPageService::fieldRows()](../../app/admin/service/CrudPageService.php#L229-L235)、[ThinCurd::thinFields()](../../app/admin/traits/ThinCurd.php#L39-L48)），所以写入端按列序落数即可：`id` 是首列自然排第一，`status`、`create_time`、`update_time`、`delete_time` 建表时就在末尾自然排最后，不必再给具体列名写死排序值。

| 要点 | 现行做法 |
|---|---|
| 新登记的列 | `sort` = 该列在数据库里的位置；列注释里带了 `sort` 的按注释值 |
| 已登记的列 | 「表更新」走 update 分支**不提交 `sort`**，字段管理里手工调过的序不会被冲掉 |
| 在两个字段之间插一位 | `sort` 是 float，填小数即可（如把某字段改成 1.5 就挤到 1 与 2 之间） |
| 字段管理手工新增字段 | 表单默认 `sort=100`，列数不到 100 的表会落在末尾，需要插中间时手改排序 |

> 历史：2026-11-18 之前写入的是按倒序读法设计的写死常量（`id`=9999、`name`=9000、`status`/时间列=10、`delete_time`=0，其余走库默认 100），换成正序读后 `id`、`name` 全部掉到末尾，已废弃；现存登记已按真实列序刷过一遍（备份见 `runtime/backup/ymwl_system_field_20261118_214619.sql`）。同批删掉了零调用方的死代码 `TablHandle::updatetables()`（批量强制更新，内含同一套倒挂常量）与空壳方法 `updatetableField()`，表结构反向同步只保留 `updatetable()` 一条路径。

前端提交前会弹一次确认（[models.js 的 `update_select_table`](../../public/static/admin/js/system/models.js)），列出上面会被注释重新覆盖的配置项；确认后才真正提交。注意该脚本经 require.js 按 `urlArgs: v=CONFIG.VERSION` 加载，改完源码需强刷或动版本号才会看到新行为。

> 历史：2026-11-18 之前这里是「登记条数或列名集合与实际列不一致就整表清空重建」，加一列即冲光全部手工配置；已废弃，弹窗里的旧警告同步撤下（[update_select_table.html](../../app/admin/view/system/models/update_select_table.html)）。

> 历史提示：`Fields.php` 早期在删除分支清的是 `cache($table.'_fields')`，那是旧版 `extend/tools/Cache.php`（已于 2026-12-03 整体删除）里的键名，与 think-orm 实际使用的键无关，等于空转；2026-11-18 起已改为按表精确刷新（同源问题已收录进 [常见问题](../faq.md)）。

## 十、二次开发检查清单

- [ ] 字段配置来源明确：动态页查 `system_field`，静态页重跑 `php think curd`，不混用。
- [ ] 改了表结构（加列/删列/改列名）就调一次 `clear_table_fields_cache(表名)`；只改控件类型、选项这类元数据不需要。
- [ ] `formtype` 在第五节矩阵里**内核有分支**；选了 `lselects`/`optgroup` 就等于选了 `input`。
- [ ] `l*`/`aselect` 类字段的关联表有 `status`、`sort` 列，`option` 留空、外键三件套填全。
- [ ] 关联类字段的 `href` 显式指向存在的 `selectpage` 动作（默认回落 `ajax/ajaxselect` 在本仓库不存在，见 [动态生成下拉选择](../frontend/select.md)）。
- [ ] 模板输出用 `|raw`；`$mode` 拼写正确（只有 `'edit'` 走编辑态）。
- [ ] 列表侧需要 `type:'checkbox'` 与操作列时自行补齐 `cols`。
- [ ] 改完渲染分支，用「同一份字段配置分别跑 add/edit」对拍一遍 HTML，确认第六处差异（`input-{formtype}` 类名）没丢。
