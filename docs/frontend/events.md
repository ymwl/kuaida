# 内置监听事件

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)
> （`listen:1425-1860` / `request.ajax:267-329` / `msg:356-404` / `open:1371-1410` / `table.listen*:1156-1254`）

`ea.listen()` 分两半：前半段初始化声明式组件（见 [Form 表单](form.md)），
**后半段在 `body` 上挂一批 jQuery 委托事件**——所有按钮行为都靠属性声明，模板里不写 `onclick`。

## 一、委托事件总表

| 选择器 | 行为 | 读取的属性 |
|---|---|---|
| `[open-select]` | 打开选择弹窗，关闭后回传数据 | `open-select`（地址）、`data-title`、`data-id`、`data-name`、`data-external`、`data-width/height/full` |
| `[select-close]` | 弹窗内点击 → 关闭并把 `data-id`/`data-name` 回传给父页 | `data-id`、`data-name` |
| `[data-open]` | iframe 弹窗 | `data-open`（地址）、`data-title`、`data-checkbox`、`data-table`、`data-external`、`data-width/height/full` |
| `[data-target-url]` | 直接跳转 | `data-target-url`、`target`（默认 `_blank`） |
| `[data-image]` | 图片放大（viewer） | `data-image`、`data-src`/`src`、`alt`；**下一个兄弟元素**带 `data-upload-url` 时改为开新窗口 |
| `[data-table-refresh]` | `table.reload(id)` | 值为空回落 `init.table_render_id` |
| `[data-table-reset]` | 清 `filter/op` 为 `{}` 后回第 1 页 | 同上 |
| `[data-request]` | 确认框 + POST，成功后 reload | `data-request`（地址）、`data-title`、`data-checkbox`、`data-field`、`data-table`、`data-addons`、`data-direct` |
| `[data-table-export]` | 导出三选项弹窗（选中/本页/全部） | `data-table-export`（表格 id）、`data-url`（导出地址）、`data-field` |
| `[data-table-delete]` | 批量删除，**`id` 传数组** | `data-table-delete`（表格 id）、`data-url` |
| `.js-ajax-btn` | 无参 POST 当前页地址或 `data-url` | `data-url`、`data-refresh` |
| `.layui-layer-close` | 关闭当前 iframe 弹窗 | —— |
| `.colorpicker` | layui 取色器 | `data-target`（回填的输入框选择器） |
| `tab(nav-tabs-index)` | 页签切换带查询条件 | 页签上的 `data-field`/`data-value` |

> `.colorpicker` / `.js-ajax-btn` / `.layui-layer-close` 三类外面包了 `if ($('...').length)` 判断，
> **只在 `ea.listen()` 执行的那一刻扫描一次**；DOM 是后来动态生成的，这三类就不会被绑定。
> 其余都是 `body` 委托，天然支持后生成的元素。

## 二、`[data-open]`：弹窗

```html
<a class="layui-btn" data-open="{:url('crm.customer/add')}" data-title="新增客户"
   data-width="900px" data-height="600px">新增</a>
```

- 尺寸由 `calcLayerSize()` 决定（[40-54 行](../../public/static/plugs/easy-admin/easy-admin.js#L40-L54)）：
  `data-full="true"` → 全屏；否则宽度缺省为「视口 ≥1200 取 1200px，不然 100%」，高度缺省为「≥680 取 680px，不然 100%」；
- `data-checkbox="true"` 时先取选中行，**空选直接提示「请勾选需要操作的数据」并中止**，
  然后把 `ids=1,2,3`（逗号串）**拼到 URL 上**，固定用行的 `id` 字段（不认 `data-field`）；
- `data-external` 为真值时**跳过 `admin.url()`**，原样当外部地址；
- 移动端（`ea.checkMobile()`）强制 `layer.full()`；
- 最终调 `admin.open(title, url, w, h)`（[1371-1410](../../public/static/plugs/easy-admin/easy-admin.js#L1371-L1410)），
  第 5、6 个参数依次是 `isResize`、`shadeClose`，**手写 JS 调用时顺序别搞反**。

`ea.open()` 会自动给弹窗页注入 `html,body{background:#fff}` 的 style，并注册窗口 resize 节流（200ms）后 `layer.full`。

## 三、`[data-request]`：确认 + POST

```html
<a class="layui-btn" data-request="{:url('crm.customer/audit')}" data-title="确认审核？"
   data-checkbox="true" data-field="customer_id">批量审核</a>
```

执行顺序（[1653-1703](../../public/static/plugs/easy-admin/easy-admin.js#L1653-L1703)）：

1. `data-direct="true"` → 只弹确认框，确认后 `window.location.href = url`，**此时 `url` 没有过 `admin.url()`**（写相对地址会 404，必须用 `{:url()}`）；
2. `data-checkbox="true"` → 收集选中行的 `data-field || 'id'`，`postData.ids = ids.join(',')`；
3. `data-addons` 为真 → **不加模块前缀**（插件自带绝对地址时用）；
4. 确认框 → POST → 成功提示 → `table.reload(tableId)`。

> 后端接 `ids` 要按**逗号分隔字符串**取：`$this->request->param('ids')` 再 `explode(',')`，
> 不能按数组写（与 `[data-table-delete]` 的 `id` 数组形态不一致，这是框架的历史差异）。

## 四、`[data-table-export]`：导出三选项

点击后弹「选中项(N) / 本页(N) / 全部页」三选一（[1719-1792](../../public/static/plugs/easy-admin/easy-admin.js#L1719-L1792)），
然后 `window.open(导出地址 + '?' + 参数)`：

| 参数 | 来源 |
|---|---|
| `id` + `op[id]=in` | 选「选中项/本页」时写入逗号串；选「全部页」时**不写** |
| `filter` / `op` | `form.val('{tableId}_form')`（即 `renderSearch` 生成的那个搜索表单）逐个非空字段，比较符取 `#c-{field}` 的 `data-search-op`，缺省 `%*%` |
| `init.where` 的其它键 | 一并拼上 |

> 导出走 `window.open`，是 **GET**，与 `Curd::export()` 一致（见 [CURD trait 提供的方法](../controller/curd-trait.md)）。
> 搜索表单的 `lay-filter` 必须是 `{tableId}_form`，自定义搜索区时别改这个名字，否则导出带不上条件。

## 五、`[data-table-delete]` 与 `.js-ajax-btn`

```html
<a class="layui-btn" data-table-delete="currentTableRenderId" data-url="{:url('crm.customer/delete')}">批量删除</a>
```

- 未勾选 → 提示后中止；确认文案固定 `fy('Confirm the deletion')？`；
- 提交 `{id: [1,2,3]}`（**数组**），`Curd::delete()` 的 `param('id')` 支持数组，无需后端改动；
- `data-url` 缺省时用 `window.location.href`（即当前列表地址），此时后端动作要能接受当前 URL。

`.js-ajax-btn` 用于「一键执行」类按钮：POST 后 `res.code` 为真才提示成功；
`data-refresh` 为真值时会 `location.href = location.href` **再** `location.reload()`（两次刷新，冗余但无害）。

## 六、`[data-image]`：图片放大

- 会先判断**紧邻的下一个元素**是否带 `data-upload-url` 且与该图不同 → 是则直接开新窗口（上传组件的缩略图链接场景，见 [上传组件](upload.md)）；
- 否则收集**同容器内所有 `img`** 组成列表交给 viewer（`plugs/viewer/viewer.min`，样式用 `ea.loadStyle` 现加载）；
- 该处理器写法是 `.off('click', '[data-image]').on('click', ...)`，**只有它做了重复绑定防护**。

## 七、`[open-select]` / `[select-close]`

弹窗回传专用，完整用法见 [动态生成下拉选择](select.md) 第三节。要点：
`[open-select]` 上带 `disabled` 属性时**直接 return**（自定义字段的只读控制就靠这个）。

## 八、页签 / 排序 / 开关 / 行内编辑

这四个不是 `body` 委托，而是 layui 事件，由 `ea.table.*` 内部注册：

| 事件 | 注册处 | 备注 |
|---|---|---|
| `form.on('submit({tableId}_filter)')` | `table.listenTableSearch`（[1156-1168](../../public/static/plugs/easy-admin/easy-admin.js#L1156-L1168)） | 把 `getFormWhere()` 结果写进**全局** `admin.init.where` 后 reload |
| `table.on('toolbar({layFilter})')` | `table.listenToolbar` | 只处理 `TABLE_SEARCH` 一个事件：切换搜索区显隐 |
| `form.on('switch({filter})')` | `table.listenSwitch` | 提交 `{id, field, value}`；`value` 是 `1/0`；传了 `ok` 回调则**不发请求** |
| `table.on('edit({layFilter})')` | `table.listenEdit` | 提交 `{id, field, value}`，**`id` 固定取 `data.id`** |
| `table.on('sort({layFilter})')` | `table.render` 内自动绑 | `autoSort: true` 可关掉；结果写进 `admin.init.where.sort_by/sort_order` |
| `element.on('tab(nav-tabs-index)')` | `table.render` 内自动绑 | 见 [Table 数据表格](table.md) 第九节 |

`renderSwitch` 的触发条件是「列上有 `filter` 且 `init.modify_url` 存在」，
而 `ea.table.switch` 模板会给开关写 `value="' + data.id + '"` —— 主键不叫 `id` 的表这两处都会出错。

## 九、`ea.msg` 一览

| 方法 | 实现 | 说明 |
|---|---|---|
| `msg.success(text, cb)` | `layer.msg` icon 1，2s，`shade:[0.02,'#000']`，`shadeClose:true` | 回调在**关闭时**执行 |
| `msg.error(text, cb)` | 同上但 icon 2、4s | 同上 |
| `msg.confirm(text, ok, no)` | `layer.confirm` | `no` 分支里调的是 `self.close(index)`，模块内**没有 `self` 变量**，实际解析到 `window.close()`；靠 layui 取消按钮的默认关闭行为兜底，肉眼看不出问题，但别依赖它 |
| `msg.alert(text, cb)` | `layer.alert` | `end: callback` |
| `msg.tips(text, time, cb)` | `layer.msg` | `shade` 取 `this.shade`，而 `msg` 对象没有该属性 → 实际无遮罩 |
| `msg.loading(text, cb)` / `msg.close(index)` | `layer.msg(icon:16)` / `layer.load(2)` / `layer.close` | 不传文案用 `layer.load` 转圈 |

## 十、`ea.request`

```js
ea.request.post({url: 'x/y', data: {...}, prefix: true, statusName: 'code', statusCode: 1}, ok, no, ex);
```

| 项 | 默认 | 说明 |
|---|---|---|
| `prefix` | `false` | 是否自动加 `CONFIG.MODULEURL` 前缀；**`table` 相关请求传 `true`，其它地方多是先自己调 `admin.url()` 再传 `false`** |
| `statusName` / `statusCode` | `'code'` / `1` | 用 `getFieldValue` 取值比较，写 `'data.code'` 这类深层路径也可以 |
| `headers` | `admin.headers()` | 恒带 `X-CSRF-TOKEN` |
| `timeout` | `60000000` | ≈16.7 小时，等于不设超时 |
| `contentType` | `application/x-www-form-urlencoded` | 传 JSON 要自己改 |
| `res.code == -200` | —— | **`window.top.location.href = res.url`** 跳登录，且不会 return，后面的分支仍会继续跑 |
| 非成功码 | —— | 把 `res.data.token` 回填进 `input[name='__token__']`；**若 `res.data` 不是对象会抛 TypeError**，所以后端失败响应也要保证 `data` 是对象/数组 |

## 十一、重复绑定这条红线

`ea.listen()` 后半段的委托事件**没有 `.off()`**（`[data-image]` 除外），
所以：

- 一个页面**只调一次** `ea.listen()`；
- DOM 动态重建后需要重新渲染组件时，只调对应的 `ea.api.xxx()`
  （`upload` / `editor` / `date` / `rate` / `cityPicker` / `fieldList` / `selectPage` / `select`），
  **不要重复调 `ea.listen()`**，否则一次点击会弹两个层、发两次请求。
