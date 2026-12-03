# 动态生成下拉选择

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)
> （`api.select:2240-2277` / `api.selectPage:2441-2513` / `api.tableSelect:2514-2606` / `listen:1433`）、
> [public/static/plugs/lay-module/selectPage/selectpage.js](../../public/static/plugs/lay-module/selectPage/selectpage.js)（第三方插件，**禁止改源码**）、
> [app/admin/traits/Curd.php](../../app/admin/traits/Curd.php)（`selectpage()`）

后台有五条「下拉/选择」路径，先选对再写代码：

| 方案 | 声明方式 | 数据量 | 是否被 `ea.listen()` 自动初始化 |
|---|---|---|---|
| 静态枚举 | `<select>` + 列上的 `selectList` | 几十条以内 | 是（`form.render()`） |
| 远程一次性列表 | `select[data-select]` | 小表全量 | **否，要手动调 `ea.api.select()`** |
| 分页下拉选择 | `input[data-toggle="selectPage"]` | 任意（搜索 + 分页） | 是 |
| 弹窗表格选择 | `input[data-toggle="tableSelect"]` | 任意（搜索 + 分页 + 多列） | 是 |
| 弹窗选择 | `a[open-select]` + 页内 `[select-close]` | 需要复杂筛选 | 是（委托事件） |

## 一、静态枚举（最常用，不要用错成远程）

表格列写 `selectList` 即可同时得到「单元格翻译 + 搜索下拉」，见 [Table 数据表格](table.md)；
表单里直接输出 `<option>`。自定义字段的 `select`/`lselect`/`radio`/`checkbox` 由
`system_field.option` 的 `键:值` 串生成，渲染逻辑见 [自定义字段渲染](../fhx/fields.md)。

## 二、`data-select`：远程一次性列表

```html
<select name="group_id" data-select="{:url('system.auth/index')}" data-fields="id,title"></select>
```

| 属性 | 必需 | 说明 |
|---|---|---|
| `data-select` | ✅ | 取数地址。**请求不过 `admin.url()`**（`request.get` 没传 `prefix`），必须写 `{:url()}` 生成完整地址 |
| `data-fields` | ✅ | `值字段,显示字段`，**必须恰好两段**，否则直接 `msg.error` 且不加载 |
| `data-value` | —— | 预选值，比较方式是 `String(key) === value`，所以只能用字符串形态回填 |

请求方式：`GET`，带 `selectFields=值字段,显示字段`。后端由 `Curd::index()` 的这一行接住
（[Curd.php](../../app/admin/traits/Curd.php)）：

```php
if (input('selectFields')) return $this->selectList();
```

`AdminController::selectList()` 执行 `where($this->selectWhere)->field(input('selectFields'))->select()`，
返回 `{code:1, msg:'Get successful', data:[{id:1,title:'...'}, ...]}`。

要点与坑：

1. **限定范围靠控制器属性 `$selectWhere`**（默认 `[]`，即全表）；
2. 只取 `data-fields` 指定的两列，其它列拿不到；显示字段与值字段都必须在表里真实存在；
3. 前端只认 `res.data` 是**行对象数组**：空表返回 `[]`（不报错，只得到空下拉），
   但地址若指向非 `Curd` 系的动作、返回体里没有 `data` 键，`list.length` 会直接抛 TypeError；
4. 生成后调用 `form.render()`，不需要自己渲染；
5. `ea.listen()` 里**没有** `api.select()`，所以模板里写了 `data-select` 必须在控制器 JS 中显式：

```js
Controller.add = function () {
    ea.listen();
    ea.api.select();     // ← 漏这句就是「下拉框永远只有一个空 option」
};
```

## 三、`data-toggle="selectPage"`：分页下拉（推荐的远程选择方案）

### 3.1 声明式属性

```html
<input type="text" name="part_id" data-toggle="selectPage" class="layui-input"
       data-source="{:url('parts/selectpage')}"
       data-field="part_number" data-primary-key="id"
       data-format-item="{part_number} ({model})"
       data-no-result-clean="1"
       value="{$row.part_id|default=''}" placeholder="请选择配件">
```

HTML 的 `data-*` 会被 jQuery 转成驼峰键，`selectpage` 插件在初始化时按
`$.extend({}, defaults, 已有实例option, JS传入的option, $this.data())` 合并 ——
**`data-*` 优先级最高**，`ea.api.selectPage()` 注入的只有 `eAjaxSuccess` / `eSelect` 这类非 data 键能生效。

| data 属性 | 映射到插件选项 | 默认 | 说明 |
|---|---|---|---|
| `data-source` | `data` | —— | 字符串 = 服务端地址（ea 会先过 `admin.url()`）；**JSON 数组 = 本地数据源**（jQuery 自动解析，ea 不会二次拼地址） |
| `data-field` | `showField` | `name` | 显示列 |
| `data-primary-key` | `keyField` | `id` | 值列（提交时存进 hidden） |
| `data-multiple` | `multiple` | `false` | 多选（标签形态） |
| `data-per-page` | `pageSize` | `10` | 每页条数；`data-pagination="false"` 时强制 200 |
| `data-search-field` | `searchField` | = `showField` | 参与检索的列，可逗号多列 |
| `data-and-or` | `andOr` | 默认值 `OR` | 多关键词逻辑；**本地 JSON 源才认这个键，服务端源的逻辑见下方缺陷** |
| `data-format-item` | `formatItem` | —— | 字符串按 `{字段}` 占位编译成函数（[274-286 行](../../public/static/plugs/lay-module/selectPage/selectpage.js#L274-L286)）；ea 额外补了选中后与回显时的输入框文本格式化 |
| `data-no-result-clean` | `noResultClean` | `true` | 无匹配时是否清空输入框（ea 用 `!!parseInt()` 转换） |
| `data-init` | `initRecord` | —— | 回显键值，**优先级高于 `value`** |
| `data-select-only` | `selectOnly` | `false` | 只能选不能输（输入框 `readonly`） |
| `data-params` | `params` | —— | **静态 JSON 附加请求参数**，用来传 `custom` 条件（见 3.3） |
| `data-name` | —— | `{name}_text` | 改「可见输入框」的 name（见 3.2） |

### 3.2 提交的是哪个字段（最容易被绊倒）

插件建 DOM 时会**交换 id/name**（[setElem:568-582](../../public/static/plugs/lay-module/selectPage/selectpage.js#L568-L582)）：

| 元素 | name | id | 内容 |
|---|---|---|---|
| 生成的 hidden `.sp_hidden` | **原 name** | 原 id/name | `keyField` 值，多选用逗号连接 |
| 可见输入框 `.sp_input` | `原name + '_text'`（除非写了 `data-name`） | 原 id/name + `_text` | 显示文本 |

所以后端 `add()/edit()` 收到的是**主键值**，`{name}_text` 是多余的副产物：
验证器里不要把它写成必填，导出/列表字段白名单里也不要有它。

回显：把逗号分隔的 key 直接写在原 `input` 的 `value` 上即可，
插件会把 value 搬到 hidden、清空可见框，再按 key 反查文本（AJAX 源会额外发一次取数请求）。

### 3.3 后端协议：`Curd::selectpage()`

前端**全部用 POST**。普通搜索请求参数（[searchForDb:1212-1224](../../public/static/plugs/lay-module/selectPage/selectpage.js#L1212-L1224)）：

| 参数 | 形态 | trait 里的处理 |
|---|---|---|
| `q_word` | 按空白拆分的数组 | 逐个 `trim` 后拼 `LIKE %v%` |
| `pageNumber` / `pageSize` | 页码 / 每页数 | `page($page, $pagesize)` |
| `andOr` | `AND`/`OR` | 见下方缺陷 |
| `orderBy` | `[[字段,方向],...]` | 转成 `['字段' => '方向']` |
| `showField` / `keyField` / `searchField` / `searchTable` | 列名 / 主键列 / 检索列 / 表名 | trait 只用得到前三个，`searchTable` 被忽略（表由控制器决定） |
| `keyValue` | 回显时带的逗号串 | 走 `where(主键, in, explode(','))` 且不分页 |
| `custom` | `字段 => 值` 或 `字段 => [比较符, 值]` | 只有 `params` 能传进来，见下 |

返回**必须**是 `{"list":[...], "total":N}`；`ea` 注入的 `eAjaxSuccess` 会把
`rows|list|data` 归一到 `list`、`total|totalRow|count` 归一到 `totalRow`，
所以自定义接口只要给出其中任意一种键名即可。查询字段由 `$selectpageFields` 决定，
默认 `` `id`,`name` `` —— **显示字段不叫 `name` 时必须改这个属性**，否则返回的行里没有 `showField` 列。

传附加条件（例如只选启用的记录）只能靠 `params`：

```html
<input ... data-params='{"custom":{"status":["=",1],"group_id":["in","3,5"]}}'>
```

> `data-params` 的值必须是**合法 JSON**（jQuery 才会解析成对象），单引号包外层、双引号写内部。

### 3.4 已知的两个真实缺陷

1. **服务端搜索的多关键词逻辑恒为 OR**：
   [Curd.php:368](../../app/admin/traits/Curd.php#L368) 写的是
   `$logic = $andor == ' AND ' ? ' & ' : ' | ';`，而 `andOr` 归一化后是 `'AND'`（前后无空格），
   **该判断永远不成立**，多词搜索永远是「或」。要真 AND，得重载 `selectpage()`。
2. **默认数据源地址 `ajax/ajaxselect` 在本仓库不存在**：
   自定义字段的 `href` 默认值、`FieldRenderService` 渲染 `aselect`/`treecheckbox` 时的回落值都是
   `ajax/ajaxselect`（见 [FieldRenderService:382](../../app/service/FieldRenderService.php#L382)），
   但 [app/admin/controller/Ajax.php](../../app/admin/controller/Ajax.php) 里**没有 `ajaxselect()` 方法**，
   直接请求会 404。所以关联类字段**必须在字段配置里把 `href` 指到某个控制器的 `selectpage`**
   （形如 `parts/selectpage`），或者自己补一个通用动作。

### 3.5 动态重建 DOM 后的正确姿势

只调 `ea.api.selectPage()`，**不要**自己 `require(['selectPage'])` / 自己 `ea.loadStyle` / 复制
`.sp_input → .sp_hidden` 的 change 转发（`ea` 已用命名空间 `change.spForward` 绑好且做了去重）。
但下拉面板 `.sp_result_area` 挂在 `document.body` 上，不随容器销毁，反复重建要先回收：

```js
$('body').children('.sp_result_area').remove();   // 先清遗留面板
$('#props-panel').html(html);
ea.api.selectPage();                              // 再重新初始化
```

其它可选行为（本地 JSON 数据源示例，字段管理页的「校验规则」多选就是这么写的，
见 [system/fields/_form.html](../../app/admin/view/system/fields/_form.html)）：

```html
<input name="rule" data-toggle="selectPage" data-multiple="true"
       data-source='[{"value":"require","name":"必填"},...]'
       data-field="name" data-primary-key="value" value="require,email">
```

## 四、`data-toggle="tableSelect"`：弹窗表格选择

数据量大、同时要看几列（名称 / 编码 / 规格 / 所属企业）时用它：输入框只读，
点一下弹出带搜索框与分页的表格，选一行回填。写一个 input 就够，不需要在控制器 JS 里写初始化。

```html
<input type="text" name="source_goods_id" class="layui-input"
       data-toggle="tableSelect"
       data-source="source.goods/index"
       data-field="name" data-primary-key="id"
       data-value-text="{$good_name|default=''}"
       data-cols="name:商品名称|code:商品编码|spec:规格|company_name:所属企业"
       value="{$row.source_goods_id|default=''}"
       lay-verify="required" lay-reqtext="请选择所属商品"
       placeholder="点击选择商品，可按名称搜索">
```

| data 属性 | 默认 | 说明 |
|---|---|---|
| `data-source` | —— | **必填**，表格取数地址，会过 `admin.url()`，可写 `source.goods/index` |
| `data-field` | `name` | 选中后回填到可见输入框的列 |
| `data-primary-key` | `id` | 提交值（写进隐藏域），同时是弹窗单选行的键 |
| `data-value-text` | —— | 回显文本，配合 `value="主键"` 使用 |
| `data-cols` | 只显示 `data-field` 一列 | 列定义 `字段:标题\|字段:标题` |
| `data-field-label` | —— | 只显示一列时的列标题 |
| `data-search-field` | = `data-field` | 弹窗搜索栏对应的列 |
| `data-search-placeholder` | `输入关键词搜索` | 搜索框提示语 |
| `data-limit` | `10` | 每页条数 |

### 4.1 提交与回显

1. **提交的是主键**：组件把原 input 的 `name` 摘到同名隐藏域，可见框加 `readonly`
   只负责显示。后端验证器、模型、`input('字段名')` 拿到的仍是主键，与原来
   `<select name="source_goods_id">` 完全一致。
2. **回显写两个属性**：`value="主键"` + `data-value-text="名称"`；只写 `value`
   的话框里是空的（组件不知道名称，不会自己反查）。
3. **选中后触发 change**：隐藏域 `.val(主键).trigger('change')`，联动直接监听
   `input[name="字段名"]`（见下文第六节）。
4. **后端零新增**：弹窗直接用目标列表接口，组件已内置 `response: {statusCode: 1}`
   对齐后端统一 `code=1`；`page` / `limit` / `filter` / `op` 与 `buildTableParames` 同口径。
5. **权限**：弹窗读的是目标列表接口，当前管理员要有该列表的权限节点，否则弹窗里提示无权限。
6. **手机端（≤768px）**：弹窗变成贴底的底部面板（规则在 `public.css` 窄屏段 `body .tableSelect`），
   最高 72vh、内部滚动，搜索栏与分页条 `position:sticky` 吸在两端。

### 4.2 动态重建 DOM

只调 `ea.api.tableSelect()`，不要自己 `require(['tableSelect'])` 或手写 `layui.use`。
已初始化的元素带 `data-ts-ready` 标记，重复调用会跳过；没写 `data-source` 的元素直接忽略（不报错）。

## 五、`open-select` / `select-close`：弹窗选择并回传

适合「选择对象要看树/多列信息」的场景，父页只声明一个链接：

```html
<input type="hidden" name="user_id" value="{$row.user_id}">
<a href="javascript:void(0)" class="layui-input" open-select="{:url('member/index')}"
   data-id="user_id" data-name="user_name" data-title="选择会员">【请点击选择】</a>
<input type="text" name="user_name" class="layui-input">
```

| 属性 | 作用 |
|---|---|
| `open-select` | 弹窗地址（**会过 `admin.url()`**，可写相对地址） |
| `data-id` | 回传的 id 要写入的 hidden 的 `name` |
| `data-name` | 回传的 name 要写入的元素 `name`（可没有该元素，jQuery 选择器空集合静默跳过） |
| `data-title` | 弹窗标题 |
| `data-external` | 真值时地址不加模块前缀 |
| `disabled` | **带这个属性直接 return**，自定义字段的只读态靠它 |

弹窗页（被选中的一侧）在每行放一个 `[select-close]` 按钮即可：

```html
<a href="javascript:void(0)" class="layui-btn layui-btn-xs" select-close
   data-id="{$vo.id}" data-name="{$vo.name}">选择</a>
```

回传实现（[1484-1488 / 1508-1521 行](../../public/static/plugs/easy-admin/easy-admin.js#L1508-L1521)）：
父页把回调挂在 layer 容器的 `data("callback")` 上，子页点 `[select-close]` 后
用 `parent.layui.layer.getFrameIndex(window.name)` 找到自己的层、取出回调、
**先关层再执行** `callback({id, name})`；父页回调把链接文字改成 `data.name`，
并给两个 input `.val(...).trigger('change')`。

> 所以子页**只能用 `[select-close]`**，别自己写 `parent.layer.close()`：
> 关层后 `data("callback")` 就取不到了（`end` 回调会先清掉 `index`）。
> `ea.close(data)` 也不可用，见 [Form 表单](form.md) 第三节。

自定义字段里 `rel_table` 类型生成的就是这套结构，见
[FieldRenderService:517](../../app/service/FieldRenderService.php#L517)。

## 六、选择后的联动怎么写

```js
// selectPage：hidden 的 name 就是原字段名，监听它
$(document).on('change', 'input[name="part_id"]', function () {
    console.log('选中主键：', $(this).val());
});

// tableSelect：同样是隐藏域继承原 name，一行代码同样适用
// 静态 select / switch：用 lay-filter
form.on('select(group_id)', function (data) { /* data.value */ });

// open-select 回传：靠 trigger('change')，同样监听 input 的 change
```

不要用 `ea.listen()` 之后再调一次 `ea.listen()` 来「重新绑定」，
委托事件的重复绑定问题见 [内置监听事件](events.md) 第十一节。
