# Table 数据表格

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)
> （`table.render` / `formatCols` / `renderSearch` / `renderToolbar` / `renderSwitch` / `tool` / `listen*`）、
> [app/common/controller/AdminController.php](../../app/common/controller/AdminController.php)

`ea.table.render(options)` 是 layui `table.render` 的包装：负责把简洁的列定义补全成 layui 需要的形态，
并自动接上「搜索 / 工具栏 / 开关 / 行内编辑 / 排序 / 权限」这套后端协议。

## 一、options 全表

| 键 | 默认 | 说明 |
|---|---|---|
| `init` | 模块级 `init` | 地址集合，见下；**会合并进全局 `init`** |
| `elem` | `init.table_elem`（`#currentTable`） | 表格容器 |
| `id` | `init.table_render_id` | layui 实例 id，同时决定 `lay-filter = id + '_LayFilter'` |
| `url` | `init.index_url` | 取数地址，**过 `admin.url()`** |
| `page` | `true` | 分页 |
| `limit` | `15`（生成代码里写 `CONFIG.ADMINPAGESIZE`） | 每页条数 |
| `limits` | `[10,15,20,25,50,100,500,1000]` | 可选条数 |
| `search` | `true` | 是否生成搜索区 |
| `toolbar` | `['refresh','add','delete','export']` | 左上工具栏；传**数组或 undefined** 才会被这套逻辑处理，传字符串（layui 原生模板选择器）则原样保留 |
| `defaultToolbar` | `['filter','print', {TABLE_SEARCH 按钮}]` | 右上工具栏；移动端裁剪为 `['filter', 搜索]` |
| `cols` | `[]` | 二维数组，**只有第一组参与搜索区生成**（源码里有 TODO 说明） |
| `skin` | `''` | 表格皮肤 |
| `modifyReload` | `false` | 开关 / 行内编辑成功后是否重载表格 |
| `autoSort` | 未设（falsy） | 传 `true` 可**关掉自动排序绑定**，自己处理 `table.on('sort')` |
| `response` | 被强制 `{statusCode: 1}` | 与后端 `code=1` 对齐 |
| `headers` | `admin.headers()` | 恒带 `X-CSRF-TOKEN` |

`init` 的六个地址键：

```js
index_url, add_url, edit_url, delete_url, export_url, modify_url
```

缺任何一个，对应按钮/功能就不出现（`export` 还额外要求 `data-auth-export`，
见 [前端 auth 权限验证](auth.md)）。

## 二、请求 / 响应协议

**发出**（GET，由 layui table 自己拼）：

| 参数 | 来源 |
|---|---|
| `page` / `limit` | 分页控件 |
| `filter` | 搜索条件 JSON 串，`admin.getFormWhere()` 生成 |
| `op` | 每个字段的比较符 JSON 串，默认 `%*%` |
| `sort_by` / `sort_order` | 点表头排序时写入 `admin.init.where` |
| 其它 | `admin.init.where` 里的所有键（**初值就是 `{scope:1}`**，所以后台列表默认都带 `scope=1`） |

> `getFormWhere()` 会**跳过值为空串的字段**，所以「清空搜索框 = 不加该条件」；
> 但 `admin.init.where` 是全局的，`render()` 时 `init.where = options.where || {}` 会覆盖它——
> **两个表格要各自传 `where`，否则会互相污染。**

**收回**（后端 `index()` 的 AJAX 分支）：

```json
{"code": 1, "msg": "", "count": 128, "data": [...]}
```

`code != 1` 时表格不渲染且不报错（statusCode 已被锁成 1）。
后端如何把 `filter/op` 转成 where、`limit` 的 1000 硬上限、`range` 的分隔符等，
见 [控制器属性](../controller/properties.md) 与 [CURD trait 提供的方法](../controller/curd-trait.md)。

## 三、列属性（`cols: [[ {...} ]]`）

| 键 | 默认 | 效果 |
|---|---|---|
| `field` | —— | 字段名；**含点号**（`group.name`）且没写 `templet` 时自动用 `ea.table.value`（安全取深层值） |
| `title` | 取 `field` | 表头 |
| `align` | `center`（自动补） | 对齐 |
| `sort` | `id`、`sort` 两个字段自动为 `true`；时间列强制 `true` | 可排序 |
| `templet` | —— | 字符串简写（见下）或函数 |
| `search` | 有 `selectList` 且没写 `search` → 自动 `'select'` | 搜索控件类型 |
| `searchOp` | `%*%` | 比较符，写进 `data-search-op` |
| `searchValue` | `''` | 默认值（`select` 类型会据此 `selected`） |
| `searchTip` | `fy('Please enter') + title` | placeholder |
| `selectList` | `{}` | 值→文字映射，同时驱动搜索下拉与单元格翻译 |
| `timeType` | `datetime` | `search:'range'/'time'` 时 laydate 的 type |
| `imageWidth` / `imageHeight` | `100` / `30`（图片列自动补高 25） | 缩略图尺寸 |
| `imageSplit` / `imageJoin` | `'|'` / `''` | 多值拆分与拼接 |
| `operat` | `templet: ea.table.tool` 时默认 `['edit','delete']` | 操作列按钮 |
| `filter` | `templet: ea.table.switch` 时自动 = `field` | 开关的 `lay-filter` |
| `checked` / `tips` | `1` / `启用|禁用` | 开关列：`checked` 是「开」对应的值，判定用 **`===` 严格比较**，字段在 JSON 里是字符串 `"1"` 时永远不亮（模型未转 int 就要显式写 `checked: '1'`） |
| `extend` | `''` | 追加到操作列按钮上的原始 HTML（`edit` 按钮会带 `option.extend`） |
| `format` | —— | `date/datetime/month` 列的格式串 |

### `templet` 字符串简写（[formatCols:816-836](../../public/static/plugs/easy-admin/easy-admin.js#L816-L836)）

| 写法 | 等价函数 | 说明 |
|---|---|---|
| `'ea.table.date'` | `table.date` | **时间戳（秒）** → `yyyy-MM-dd`，并强制 `sort:true`；`0/null` 显示空 |
| `'ea.table.datetime'` | `table.datetime` | 同上，`yyyy-MM-dd HH:mm:ss` |
| `'ea.table.tel'` | `table.tel` | 包成 `<span class="cell-tel" data-id="{id}">`，配合移动端拨号样式 |
| `'ea.table.switch'` | `table.switch` | layui 开关，同时注册 `form.on('switch(filter)')` 打到 `modify_url` |
| `'ea.table.select'` | `table.select` | 用 `selectList` 翻译，未命中回退原值 |
| `'ea.table.image'` | `table.image` | 缩略图，点击放大（viewer） |
| `'ea.table.file'` | `table.file` | 图片直接显示，其它后缀用 `static/admin/images/upload-icons/{ext}.png` 图标 |
| `'ea.table.url'` | `table.url` | 渲染成 `target="_blank"` 链接 |

也可以直接传函数引用：`ea.table.tool`、`ea.table.list`、`ea.table.text`、`ea.table.value`、
`ea.table.price`、`ea.table.percent`、`ea.table.icon`、`ea.table.month`。

> **`list` 与 `select` 的差别**只在输出是否包 `<span>`；
> `list` 在 `selectList` 未命中时返回原始值，适合「不确定有没有翻译」的历史数据。

> **`switch` 列的值固定取 `data.id`**（[1065 行](../../public/static/plugs/easy-admin/easy-admin.js#L1065)
> 里拼的是 `value="' + data.id + '"`），**主键不叫 `id` 的表开关会传 `undefined`**，
> 这种情况得自己在列上写 `templet` 函数。

## 四、操作列

```js
{field: 'operat', title: '操作', templet: ea.table.tool, width: 160, operat: [
    'edit', 'delete',                       // 字符串：内置按钮
    [{                                       // 对象数组：自定义按钮（一层数组是历史格式，必须保留）
        text: '审核', title: '审核', auth: 'audit',
        method: 'open', url: 'crm.customer/audit', field: 'id',
        icon: 'fa fa-check', "class": 'layui-btn layui-btn-xs layui-btn-normal',
        extend: 'data-iframe="true"',
        extra: 'name',                       // 把该行 name 拼进弹窗标题
        hidden: function (row) { return row.status != 1; }   // 返回 true 不渲染
    }]
]}
```

| 键 | 默认 | 行为 |
|---|---|---|
| `method` | `open` | `open` → `data-open`；`none` → `data-url`（配 `extend` 自己监听）；`target` → `data-target-url`；其它 → `data-request`（确认框 + POST） |
| `field` | `id` | URL 占位符取值的字段 |
| `url` | `''` | 与 `field` 组合成 `xxx?id={id}`；**URL 里已含 `{...}` 时按占位符逐个替换，支持 `a.b` 深层取值** |
| `checkbox` | `false` | 工具栏按钮用，取选中行 `field` 拼成 `ids` |
| `hidden(row)` | —— | 返回 true 跳过该按钮 |
| `extra` | `''` | `title = data[extra] + ' - ' + title` |

`title` 里也支持 `{字段}` 占位（[tool:955-958](../../public/static/plugs/easy-admin/easy-admin.js#L955-L958)）。

内置按钮的行为：`edit` 用 `init.edit_url` 开弹窗；`delete` 写的是 `method:'get'`，
但 `buildOperatHtml` 把非 `open/none/target` 的方法**统一归到 `data-request`**，
所以最终走 `[data-request]` 委托（确认框 + **POST**）。
`data-open` / `data-request` / `data-target-url` 的完整行为见 [内置监听事件](events.md)。

## 五、工具栏

字符串按钮只有 4 个：`refresh`（始终显示）、`add`、`delete`、`export`（后 3 个受 `data-auth-*` 控制）。
自定义按钮写对象数组，键与操作列基本一致，额外支持 `checkbox: true`：

```js
toolbar: [['refresh', 'add', 'delete', 'export',
    [{text: '导入', url: 'crm.customer/import', auth: 'import', checkbox: false},
     {text: '批量审核', url: 'crm.customer/batchAudit', method: 'request', checkbox: true, auth: 'audit'}]
]]
```

- `checkbox: true` 时若未勾选行会提示「请勾选需要操作的数据」，并把选中值拼进 URL（`data-open`）或 `ids` 参数（`data-request`）；
- `method: 'request'` 走 `data-request`，**提交的是 `ids=1,2,3` 逗号串**（[1685 行](../../public/static/plugs/easy-admin/easy-admin.js#L1685)），
  后端用 `$this->request->param('ids')` 再 `explode(',')`，**不要按数组写**。

## 六、搜索区（[renderSearch:560-681](../../public/static/plugs/easy-admin/easy-admin.js#L560-L681)）

`search` 的取值决定生成什么控件、用什么比较符：

| `search` | 控件 | `searchOp` | 后端效果 |
|---|---|---|---|
| `true` | 普通文本框 | `%*%`（可被列的 `searchOp` 改） | `LIKE %v%` |
| `'select'` | 下拉（数据来自 `selectList`，`selectList` 为字符串或空则**不生成**） | 强制 `=` | 等值 |
| `'range'` | 文本框 + laydate `range:true` | `range` | `strtotime` 拆成 `>= / <=`（**要求 `int` 时间戳字段**） |
| `'time'` | 文本框 + laydate | 强制 `=` | 等值 |
| `'between'` | **两个输入框 `name="field[0]"` / `field[1]`** | `between`（后端 `transformArray` 把数组转 `>= / <=`） | 数值/字符串区间 |
| `'city'` | 文本框 + `data-toggle="city-picker"` | `%*%` | 模糊 |
| 其它字符串 | **原样 HTML 注入**（`formHtml += d.search`） | —— | 自己保证 name 正确 |

搜索区默认 `layui-hide`，点右上放大镜（`TABLE_SEARCH`）展开；
重置按钮把 `filter/op` 清成 `{}` 并保留 `init.where` 的其它键。

> **只有 `cols[0]` 参与搜索区**（源码 TODO 明确写了）。多组列时要自定义，别指望第二组生成条件。

## 七、开关与行内编辑

```js
ea.table.render({init: init, modifyReload: true, cols: [[
    {field: 'status', templet: 'ea.table.switch', checked: 1, tips: '正常|关闭'},
    {field: 'sort', edit: 'text'},
]]});
```

| 功能 | 触发条件 | 请求 |
|---|---|---|
| 开关 | `templet === ea.table.switch`（自动补 `filter = field`）**且 `init.modify_url` 存在** | POST `modify_url`，`{id, field, value}`，`value` 为 `1/0` |
| 行内编辑 | 列上写 `edit: 'text'` 且 `init.modify_url` 存在 | 同上，`value` 是编辑后的原文 |
| `modifyReload: true` | 成功后 `table.reload(id)` | 默认 **false**，即成功后不刷新（开关状态靠 layui 自己保持） |

也可以绕过内置请求自己处理：

```js
ea.table.listenSwitch({filter: 'status', url: 'x/modify'}, function (obj) {
    console.log(obj.id, obj.checked);   // 传了回调就不会发请求
});
```

## 八、排序

非 `autoSort` 时自动绑 `table.on('sort(id_LayFilter)')`，
把 `sort_by` / `sort_order` 写进 `admin.init.where` 后 reload。
移动端卡片模式（`ea.booksTemplet()`）另有一套点击表头 `<i>` 的排序处理
（[1334-1351 行](../../public/static/plugs/easy-admin/easy-admin.js#L1334-L1351)）。

后端 `buildTableParames()` 只有在 `sort_by` **和** `sort_order` 都非空、且 `sort_by` 是本模型表的真实字段时才用它，
否则回落到控制器的 `$sort`（默认 `['id' => 'DESC']`）。

白名单来自 `$this->model->getTableFields()`（`isSortableField()` 判定）：带点号的联表字段、不存在的字段、含空格的表达式一律不放行。
`sort_by` 会原样进 `ORDER BY`，字段名合法但不存在时查询直接报错（列表页 500），手工改地址栏就能触发。
要给关联表字段排序，只能在控制器里写死 `$sort`，前端 `sort: true` 对这种列不会生效。

## 九、页签切换带条件

```js
// 模板里的 tab 上写 data-field / data-value，容器带 nav-tabs-index 属性
element.on('tab(nav-tabs-index)', ...)   // ea 内部已监听
```

切页签会把 `where[field] = value` 同时写进 `init.where` 与 `admin.init.where`，
然后模拟点搜索按钮；**没有搜索表单时直接 `table.reload`**（[482-504 行](../../public/static/plugs/easy-admin/easy-admin.js#L482-L504)）。
`field` 或 `value` 缺一个就什么都不做。

## 十、最容易踩的六条

1. `limits` 最大 1000，但**后端 `limit` 被硬夹到 1000**，传更大值静默变 1000；
2. 时间列必须用内置渲染器，按业务需要的粒度选 `ea.table.date`（到日）/ `ea.table.month`（到月，必须传函数引用，写成字符串会被当模板处理）/ `ea.table.datetime`（到秒）（后端存**秒级时间戳 `bigint(20)`**，不用 `int`——2038 年溢出）；存 `datetime` 字符串的列要用
   `templet: ea.table.text` 或自己写函数，否则 `value > 0` 判不住会原样输出；
   **不要手写 `new Date(...)` 拼日期字符串，更不要把旧的手写函数注释掉留着当“备选”**——注释掉的代码不会被检查也不会被执行，只会误导后来人；
   粒度或格式不合就用内置渲染器的 `format` 参数（如 `format: 'yyyy-MM-dd HH:mm'`），或换另一个内置渲染器；
3. `search: 'range'` 要求字段是整型秒值（`bigint(20)`），`'between'` 要求前端 name 带下标；
4. 列里写了 `selectList` 但没写 `templet` → 自动用 `list` 翻译；想同时有搜索下拉，`formatCols` 已经把 `search` 补成 `'select'`，不用重复写；
5. `toolbar` 传字符串（layui 原生 `#toolbar` 模板 id）时**不会**自动补权限控制与内置按钮；
6. 忘了在动作方法里调 `ea.listen()` → 工具栏按钮点了没反应（委托事件根本没绑）。
