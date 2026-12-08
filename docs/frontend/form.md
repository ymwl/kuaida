# Form 表单

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)
> （`api.formRequired` / `api.formSubmit` / `api.form` / `api.closeCurrentOpen` / `listen` / `open`）

后台表单**没有手写提交逻辑**，全部靠 `ea.listen()` 扫描 DOM 上的声明式属性来接管。

## 一、`ea.listen(preposeCallback, ok, no, ex)` 干了什么

一次调用依次执行（[1425-1446 行](../../public/static/plugs/easy-admin/easy-admin.js#L1425-L1446)）：

```
api.formRequired()   给 lay-verify="required" 的字段补红星与占位文案
api.formSubmit(...)  绑定所有 [lay-submit] 按钮
api.upload()         上传组件
api.editor()         富文本
api.date()           时间控件
api.rate()           评分
form.render()        layui 统一渲染
api.cityPicker()     省市区
api.fieldList()      可重复字段组
api.selectPage()     下拉分页选择
```

之后还挂了一堆 `body` 级委托事件（`data-open` / `data-request` / `data-table-*` / `[open-select]` …），
完整清单见 [内置监听事件](events.md)。

> **`add()` / `edit()` 动作的 JS 里必须有 `ea.listen()`**，否则表单点了没反应——
> 这是 CURD 生成的 JS 模板里 `add: function(){ ea.listen(); }` 的唯一作用。

## 二、提交按钮的全部可选属性

```html
<button type="button" class="layui-btn"
        lay-submit="{:url('crm.customer/add')}"   ← 提交地址，留空则提交到当前 URL
        lay-filter="customerForm"                  ← 留空自动生成 save_form_1、save_form_2…
        data-refresh="false"                       ← 成功后是否刷新父页表格，默认 true
        data-jump="{:url('crm.customer/index')}"   ← 成功后整页跳转到该地址
        data-noclose="1"                           ← 成功后不关弹窗（多步表单）
        data-type="tableSearch">                   ← 值为 tableSearch 时**跳过**自动提交
```

处理流程（[api.formSubmit:1931-2006](../../public/static/plugs/easy-admin/easy-admin.js#L1931-L2006)）：

| 步骤 | 行为 |
|---|---|
| 1 | `data-type === 'tableSearch'` → 直接跳过（表格搜索自己走 `form.on('submit({tableId}_filter)')`） |
| 2 | `data-refresh === 'false'` → `refresh = false`，**其它任何值（含不写）都是 true** |
| 3 | 无 `lay-filter` → 补 `save_form_{i+1}` |
| 4 | `lay-submit` 为空 → 用 `window.location.href` 作提交地址；非空则过 `admin.url()` |
| 5 | 提交时先扫 `.editor` 元素（**当前实现是空壳，富文本靠 UEditor 自己同步 textarea**） |
| 6 | `preposeCallback(dataField)` → **返回值会替换提交数据**，用来做提交前加工 |
| 7 | `api.form(url, dataField, ok, no, ex, refresh)` 发 POST |

### 三个已知的 `this` 指向缺陷

`data-jump` 与 `data-noclose` 两个分支生成的 `ok` 回调里，嵌套的 `layer.msg` 回调中使用了 `this`：

```js
if (this.jump) {
    this.ok = function (res) {
        if (res.code == 1) {
            admin.msg.success(res.msg, function () {
                window.location.href = admin.url(this.jump);   // ← 这里 this 已不是按钮
            });
        } else { admin.msg.error(res.msg); }
    }
}
```

在该层回调里 `this` 指向的是 msg 对象/`window`，**`this.jump` / `this.refresh` 取到 `undefined`**。
后果与规避：

| 属性 | 现状 | 稳妥做法 |
|---|---|---|
| `data-jump` | 提示后会跳到一个空地址（`admin.url(undefined)` 拼成 `模块/undefined`） | 改用 `ea.listen(null, function (res) { location.href = ea.url('xxx/index'); })` 传自定义 `ok` |
| `data-noclose` | 语义是「不关当前弹窗」，但同时把 `refreshTable` 传成了 `undefined`（≈不刷新） | 需要「不关弹窗 + 刷新表格」就自己传 `ok`，在里面临时调 `parent.layui.table.reload('currentTableRenderId')` |
| 普通提交（不写上面两个） | 正常 | —— |

## 三、默认成功行为：关弹窗 + 刷父表

`ok` 不传时走 [api.form 的默认实现](../../public/static/plugs/easy-admin/easy-admin.js#L1862-L1879)：

```
admin.msg.success(res.msg)  →  admin.api.closeCurrentOpen({refreshTable: true, closeCurrent: true})
```

[closeCurrentOpen(option)](../../public/static/plugs/easy-admin/easy-admin.js#L1881-L1899) 的开关：

| 键 | 取值 | 效果 |
|---|---|---|
| `closeCurrent` | `true` | `parent.layer.close(当前 iframe 索引)` |
| `refreshTable` | `true` / 表格 id | `parent.layui.table.reload(id)`；`true` 时取 `init.table_render_id` |
| `refreshFrame` | `true` | `parent.location.reload()`（整帧刷新，代价最大） |

也可以直接调用：

```js
ea.api.refreshTable('currentTableRenderId');   // 在弹窗里刷新父页表格
ea.api.refreshFrame();                         // 刷新父帧
```

> **弹窗里操作父页一律走 `parent.layui.*` / `parent.$`**，
> 不要用 `ea.close(data)`：那个方法引用了 `parent.Layer`（layui 2.9 只导出小写 `layer`），
> 全仓库也没有任何调用方，属于遗留死代码。弹窗回传的正确写法见
> [动态生成下拉选择](select.md) 的 `open-select` / `select-close`。

## 四、必填标记与提示文案

[api.formRequired()](../../public/static/plugs/easy-admin/easy-admin.js#L1908-L1930) 扫所有 `[lay-verify]`，
只要值里含 `required` 子串（`required`、`required+number` 都算）就做三件事：

1. 找**前一个兄弟节点**，如果是 `<label>` 就加 `class="required"`（红星）；
2. 有 `placeholder` 无 `lay-reqtext` → 用 placeholder 当 `lay-reqtext`；
3. 反过来也补一次。

所以布局必须遵守「`<label>` 与控件是同级兄弟」这个约定，否则红星加不上：

```html
<div class="layui-form-item">
    <label class="layui-form-label">客户名称</label>
    <div class="layui-input-block">
        <input name="name" lay-verify="required" placeholder="请输入客户名称" class="layui-input">
    </div>
</div>
```

> CURD 生成的模板就是按这个结构排的（[templates/view/form.code](../../app/admin/command/Curd/templates/view/form.code)），
> 手工加字段时保持同级关系即可。校验规则本体（`lay-verify` 支持 `required/email/number/date/...`）由 layui 执行，
> **后端仍必须配验证器**，见 [验证器使用](../controller/validate.md)。

## 五、提交前的加工钩子

```js
Controller.add = function () {
    ea.listen(function (data) {
        // data 是 layui 序列化出来的表单对象，返回值就是最终提交体
        data.tags = $('input[name="tags"]').val().replace(/，/g, ',');   // 全角逗号转半角
        delete data.__draft;
        return data;
    }, function (res) {
        ea.msg.success(res.msg, function () { ea.api.closeCurrentOpen({closeCurrent: true}); });
        return false;
    });
};
```

四个回调位：`preposeCallback`（改数据）、`ok`（成功）、`no`（业务失败）、`ex`（网络/异常）。

## 六、字段命名 ↔ 后端接收

| 前端 name | 提交结果 | 后端拿到 |
|---|---|---|
| `name` | `name=x` | 字符串 |
| `tags[]` | `tags[]=a&tags[]=b` | 数组 |
| `list[0][name]` | 同名下标 | `buildTableParames()` 的 `transformArray()` 会把 `xxx[0]` 形态还原成连续数组（[AdminController:137-169](../../app/common/controller/AdminController.php#L137-L169)） |
| `field[0]` / `field[1]`（表格 `search:'between'`） | 两个下标 | 后端转成 `field >= v0` 且 `field <= v1` |

> 所有 POST 数据进 `add()`/`edit()` 都会先过 `xss_clean()`；
> 需要原样保存的富文本正文，白名单标签已在 [security.php](../../app/common/functions/security.php#L182-L205) 放行。

## 七、其它常用属性

| 属性 | 消费方 | 说明 |
|---|---|---|
| `disabled="disabled"` | 自定义字段的 `edit` 控制、`[open-select]` 点击拦截 | `ea.listen` 里 `[open-select]` 遇到 `[disabled]` 直接 return |
| `data-toggle="..."` | 各声明式组件 | 统一入口名，见 [必看基础信息](basics.md) |
| `lay-ignore` | layui | 不让 `form.render()` 美化原生控件 |
| `lay-filter` | `form.on()` | 监听 select/checkbox/switch 事件必需 |

## 八、评分组件（rate，基于 layui rate）

触发选择器 `[data-toggle="rate"]`，源码 `admin.api.rate()`。

| 属性 | 作用 | 默认值 |
|---|---|---|
| `data-toggle="rate"` | 声明评分容器 | — |
| `data-field` | 关联的同容器 hidden 输入 name（提交 / 回显载体） | 必填 |
| `lay-options` | layui rate 选项（layui 原生解析）：`length` 星数 / `half` 半星 / `text` 分值文字 / `theme` 主题色 | `{length:5}` |

值存同容器 hidden 输入，点星星时实时同步；`system_field` 的 `option` 用 JSON 配上面这些选项，经 `FieldRenderService::rateLayOptions()` 白名单转换后输出：

```html
<div data-toggle="rate" data-field="score" lay-options='{"length":5,"text":true,"half":true,"theme":"#FF8000"}'></div>
<input type="hidden" name="score" value="3">
```

## 九、可拖拽字段列表（fieldList）

触发选择器：带 `class="fieldlist"` 的容器（通常是 `table.layui-table`）。

| 属性 / 配置 | 作用 |
|---|---|
| `data-name` | 对应隐藏 textarea 的 name，序列化结果写进这个 textarea |
| `data-template` | 行模板 id（`<script type="text/html">` art-template 模板） |
| 行内按钮 | `.btn-remove` 删除行、`.btn-dragsort` 拖拽排序（内置 dragsort） |

参考 `app/admin/view/addon/config.html` 的用法。新增行 / 删除行 / 排序后框架自动回写 textarea，提交时后端拿到 JSON 即可，不需要前端手工拼字符串。动态重建容器后同样只调 `ea.api.fieldList()`（清单见 [必看基础信息](basics.md) 的 ea.api 专题）。
