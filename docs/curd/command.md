# CURD 命令大全

一条命令，按数据表结构生成后台的「控制器 + 模型 + 三个视图 + 控制器 JS」，可选顺带建菜单。

```bash
php think curd -t crm_customer
```

> 命令注册在 `config/console.php`，当前**只注册了两条**：`app\admin\command\Curd`（`curd`）与 `app\admin\command\Min`（`min`）。
> 仓库里还存在 `Menu.php`、`Addon.php`、`Api.php` 三个命令文件，但**未注册**，直接 `php think menu` 会报命令不存在；
> 而且 `Menu.php` 使用的字段（`name`/`route`/`ismenu`）与本项目的 `auth_rule` 表结构（`href`/`title`/`menustatus`）不一致，属遗留代码，不要指望它。

## 参数总表

| 选项 | 简写 | 是否要值 | 作用 |
|---|---|---|---|
| `--table` | `-t` | 必填 | 主表名，**不含前缀**（写 `crm_customer`，不是 `ymwl_crm_customer`） |
| `--controllerFilename` | `-c` | 必填 | 控制器文件名，可带目录（`crm.Customer` 写法请传 `crm/Customer`）；默认由表名推导 |
| `--modelFilename` | `-m` | 必填 | 模型文件名；默认 `ucfirst(lineToHump(表名))` |
| `--checkboxFieldSuffix` | — | 可多次 | 指定哪些后缀的字段渲染成复选框 |
| `--radioFieldSuffix` | — | 可多次 | 单选框后缀 |
| `--imageFieldSuffix` | — | 可多次 | 单图后缀（默认含 `image,logo,photo,icon` 等） |
| `--imagesFieldSuffix` | — | 可多次 | 多图后缀 |
| `--fileFieldSuffix` | — | 可多次 | 单文件后缀 |
| `--filesFieldSuffix` | — | 可多次 | 多文件后缀 |
| `--dateFieldSuffix` | — | 可多次 | 日期后缀 |
| `--switchFields` | — | 可多次 | 指定开关字段（默认 `status`） |
| `--selectFileds` | — | 可多次 | 指定下拉字段（注意拼写是 `Fileds`，不是 `Fields`） |
| `--editorFields` | — | 可多次 | 指定富文本字段 |
| `--sortFields` | — | 可多次 | 指定排序字段 |
| `--ignoreFields` | — | 可多次 | 忽略字段（默认 `update_time,delete_time`） |
| `--relationTable` | `-r` | 可多次 | 关联表名 |
| `--foreignKey` | — | 可多次 | 关联外键（按 `-r` 顺序对齐） |
| `--primaryKey` | — | 可多次 | 关联主键 |
| `--relationModelFilename` | — | 可多次 | 关联模型文件名 |
| `--relationOnlyFileds` | — | 可多次 | 关联模型中只显示的字段，逗号分隔 |
| `--relationBindSelect` | — | 可多次 | 填**关联表里的字段名**（按 `-r` 顺序对齐）。作用：把主表的外键字段改成下拉选择，并给控制器补 `selectList` 数据源接口、给关联模型补取值方法 |
| `--force` | `-f` | **要值**（`-f 1`） | 覆盖已存在文件；会先列出文件并要求输入 `yes` |
| `--delete` | `-d` | **要值**（`-d 1`） | 删除本次会生成的那批文件；同样要输入 `yes` 确认 |
| `--menu` | `-u` | **要值**（`-u 1`） | 生成后向 `auth_rule` 写菜单与权限节点 |

所有值型选项都必须显式给值：`-f`、`-d`、`-u` 是 `VALUE_REQUIRED`，光写开关不跟数字会报参数缺失。

## 生成什么、放在哪

表名 `crm_customer` 默认推导结果：

| 产物 | 路径 | 说明 |
|---|---|---|
| 控制器 | `app/admin/controller/crm/Customer.php` | `class Customer extends AdminController`，构造里 `$this->model = new \app\admin\model\CrmCustomer()` |
| 模型 | `app/admin/model/CrmCustomer.php` | 继承 `app\common\model\TimeModel`；`protected $name = 'crm_customer'`（不带前缀）；有 `delete_time` 则 `$deleteTime='delete_time'` |
| 列表视图 | `app/admin/view/crm/customer/index.html` | 只有 `<table id="currentTable" lay-filter="currentTable">` + 四个 `data-auth-*` |
| 添加视图 | `app/admin/view/crm/customer/add.html` | `form.code` 模板 + 按字段类型拼的表单块 |
| 编辑视图 | `app/admin/view/crm/customer/edit.html` | 同上 |
| 控制器 JS | `public/static/admin/js/crm/customer.js` | `define(["jquery","easy-admin"],...)`，`init` 里是六条 URL，`Controller.index` 调 `ea.table.render()` |

模板本体在 `app/admin/command/Curd/templates/`（`controller/`、`model/`、`view/`、`view/module/`、`static/js.code`），想改生成风格改这里，不要改 `BuildCurd.php` 的拼装逻辑。

`index.html` 里的权限开关：

```html
<table id="currentTable" class="layui-table layui-hide"
       data-auth-add="{:auth('crm.customer/add')}"
       data-auth-edit="{:auth('crm.customer/edit')}"
       data-auth-delete="{:auth('crm.customer/delete')}"
       lay-filter="currentTable">
```

<a id="relation-field"></a>
## 关联字段（外键）：自动识别与注释声明

`xxx_id` 这类外键列不再当普通文本框，生成器会把它做成「弹窗选表格」：

| 环节 | 产物 |
|---|---|
| 新增 / 编辑表单 | `<input data-toggle="tableSelect" data-source="crm.customer/index" ...>`：点开弹窗，可搜索、可翻页选一行，提交的是 id（由 `ea.listen()` 接管，见 [ea.listen() 声明式渲染](../../WIKI.md#admin-ui)） |
| 编辑回显 | 覆盖 `edit()`：GET 时用 `relationRowText()` 查出名称，塞进 `data-value-text`，否则框里只有数字 |
| 列表 | 列定义带 `templet: function(d){return d.xxx_id_text || d.xxx_id;}`，显示关联名称而不是数字；`index()` 里 `relationListText()` 按字段批量查一次（不是逐行查）；主表冗余的 `xxx_name` 列**不会单独出一列** |
| 冗余名称列 | 主表若还有 `xxx_name` 字符列，表单和列表都不再出现（选择列与关联列已经显示名称），表单里只留一个隐藏域，选中后由 `easy-admin.js` 按 `data-sync-field` 回填；数据照常写入，导出仍能用 |

**怎么找到被关联的那张表**（注释优先，其次按字段名猜）：

1. 列注释里写了 `[join_table:表名,foreign_key:显示列]`——与「字段管理 → 表更新」同一套写法：`join_table` 不带前缀（写 `crm_customer`），`foreign_key` 是被关联表的显示列（默认 `name`）；
2. 没写注释时按字段名猜：`customer_id` 在全库找名为 `customer` 或 `*_customer` 的表；命中多张（如 `addon_a_goods` 与 `addon_b_goods`）优先与本表同前缀（`addon_a_`）的那张，仍不唯一就放弃、保留文本框。`parent_id` 不参与识别。

**前提**：被关联的表必须已经有后台列表页（控制器继承 `AdminController`），生成器要拿它的地址当弹窗数据源。没有就先给那张表生成页面，否则本列保持文本框，并在生成结果体检里报出来。

`--relationTable` / `--relationBindSelect` 那套（给控制器补 `selectList`、表单落下拉）仍然可用，适合选项很少、不需要搜索翻页的场景；外键字段推荐直接用上面的自动识别，不必再传参数。

## `--menu` 到底写了什么

以 `crm.customer` 为例，`-u 1` 在 `ymwl_auth_rule` 里插 4 条（事务内，失败回滚）：

| href | title | menustatus | pid |
|---|---|---|---|
| `crm.customer/index` | 表注释去掉结尾的「表」字（正则 `/表$/`） | `1`（进左侧菜单） | `0` |
| `crm.customer/add` | 添加 | `0`（仅权限节点） | 上一行的 id |
| `crm.customer/edit` | 编辑 | `0` | 同上 |
| `crm.customer/delete` | 删除 | `0` | 同上 |

公共字段：`type=1`、`status=1`、`authopen=1`。若 `crm.customer/index` 已存在，**整段跳过**（不补 add/edit/delete）。

注意两点：

1. **不生成 `export` 节点**。后台是「没登记节点就拒绝」，所以带导出的模块要么手工补节点，要么删掉导出按钮。见 [权限与放行配置](../config/auth-ignore.md)。
2. 菜单挂到顶级（`pid=0`），需要归到某个父菜单时，装完在「权限管理」里拖，或直接改 `pid`。

## 常用配方

```bash
# 最小生成（表名即模块）
php think curd -t user

# 指定控制器与模型名（放到子目录）
php think curd -t crm_customer -c crm/Customer -m CrmCustomer

# 覆盖已存在文件（会列清单并要求输 yes）
php think curd -t crm_customer -f 1

# 生成 + 建菜单与权限节点
php think curd -t crm_customer -u 1

# 一对多关联：客户表带跟进记录（外键 customer_id 显示为分页下拉，选项取 crm_customer.name）
php think curd -t crm_follow -r crm_customer \
    --foreignKey customer_id --primaryKey id \
    --relationBindSelect name

# 字段类型纠正（注释没写对时临时指定）
php think curd -t goods --editorFields detail --switchFields is_hot --ignoreFields seo_kw

# 撤销本次生成
php think curd -t crm_customer -d 1
```

## 生成后必做的三步

1. **语法检查**：`php -l app/admin/controller/crm/Customer.php`（模板拼装偶尔会因注释里的引号出岔子）。
2. **改一个已知不一致**：生成的 `index()` 里 AJAX 返回 `'code' => 0`（模板 `controller/indexMethod.code`），而前端 `ea.table.render` 把成功状态码统一成了 **1**（`easy-admin.js:468`）。要么把生成的 `code` 改成 `1`，要么直接删掉这个 `index()` 用 `Curd` trait 自带的实现（trait 返回 `code=1`）。
3. **JS 保持 ES5**：生成的 `public/static/admin/js/*.js` 是 ES5 风格，**生成器自身的三处违规已于 2026-11-10 修掉**
   （`templates/static/js.code` 的两处对象尾逗号、`BuildCurd.php` 生成的 `ea.table.switch` 点号），
   新生成的文件可直接过 cscript 闸门；手工补代码时同样禁 `let/const`/箭头函数/模板字符串/对象尾逗号，
   见 [ES5 语法红线](../fhx/es5.md)（该章 5.1 列出了 **2026-11-10 之前**生成的存量文件仍带违规，改一个跑一个）。

## 事实来源

`app/admin/command/Curd.php`、`app/admin/command/Curd/BuildCurd.php`、`app/admin/command/Curd/templates/`、`config/console.php`、`public/static/plugs/easy-admin/easy-admin.js`、`app/admin/traits/Curd.php`
