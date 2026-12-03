# 前端 auth 权限验证

> 事实来源：[app/common/functions/security.php](../../app/common/functions/security.php)、
> [public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)、
> [app/admin/command/Curd/templates/view/index.code](../../app/admin/command/Curd/templates/view/index.code)

后端的请求鉴权（谁能不能访问这个动作）见 [权限与放行配置](../config/auth-ignore.md)。
本篇只管另一件事：**按钮该不该显示**。

## 一、一条链路

```
视图模板  data-auth-add="{:auth('crm.customer/add')}"     →  输出 '1' 或 '0'
    ↓
DOM       <table id="currentTable" data-auth-add="1" ...>
    ↓
JS        admin.checkAuth('add', '#currentTable')  →  attr === '1'
    ↓
渲染      工具栏按钮 / 行内操作按钮 / 整个操作列
```

判定函数只有一行比较（[easy-admin.js:250-256](../../public/static/plugs/easy-admin/easy-admin.js#L250-L256)）：

```js
checkAuth: function (node, elem) {
    if ($(elem).attr('data-auth-' + node) === '1') { return true; } else { return false; }
}
```

由此得到四条必须知道的性质：

1. **必须是字符串 `'1'`**，写 `data-auth-add="true"`、`1`（无引号）、`{:auth(...)}` 返回 `0` 都算无权限；
2. **属性不存在 = 无权限**，所以漏写 `data-auth-xxx` 的按钮直接消失；
3. 属性只在 **`elem`（默认 `#currentTable`）** 上找，写在 `<body>` 或别的容器上无效；
4. `node` 传空串时查的是 `data-auth-`，几乎必然不存在 → 按钮不显示（自定义按钮忘写 `auth` 就是这个现象）。

## 二、谁在调用 `checkAuth`

| 位置 | 代码 | 无权限时 |
|---|---|---|
| 工具栏 `add` | [renderToolbar:530](../../public/static/plugs/easy-admin/easy-admin.js#L530) | 不输出按钮 |
| 工具栏 `delete` | [renderToolbar:534](../../public/static/plugs/easy-admin/easy-admin.js#L534) | 不输出按钮 |
| 工具栏 `export` | [renderToolbar:538](../../public/static/plugs/easy-admin/easy-admin.js#L538) | 需 `checkAuth('export')` **且** `init.export_url` 存在 |
| 工具栏自定义按钮 | [renderToolbar:552](../../public/static/plugs/easy-admin/easy-admin.js#L552) | `vv.auth` 为空 → 查 `data-auth-` → **不显示** |
| 行内 `edit` / `delete` | [tool:905 / 922](../../public/static/plugs/easy-admin/easy-admin.js#L905) | 只跳过该按钮 |
| 行内自定义按钮 | [tool:959](../../public/static/plugs/easy-admin/easy-admin.js#L959) | 只跳过该按钮；`hidden(data)` 返回 true 也会跳过 |
| **整个操作列** | [renderOperat:696-725](../../public/static/plugs/easy-admin/easy-admin.js#L696-L725) | 该列所有按钮都无权限时 `data[i].pop()`——**「操作」列整列消失** |
| `refresh` 按钮 | 不受权限控制 | 永远显示 |

> 「操作列莫名消失」基本可以断定是 `data-auth-edit` / `data-auth-delete` 都是 `0`，
> 这是 `renderOperat` 的既定行为，不是 bug。

## 三、生成的模板缺 `data-auth-export`（已知坑）

CURD 生成的列表页模板只有这四个属性
（[index.code](../../app/admin/command/Curd/templates/view/index.code)）：

```html
<table id="currentTable" class="layui-table layui-hide"
       data-auth-add="{:auth('xxx/add')}"
       data-auth-edit="{:auth('xxx/edit')}"
       data-auth-import="{:auth('xxx/import')}"
       data-auth-delete="{:auth('xxx/delete')}"
       lay-filter="currentTable">
```

**没有 `data-auth-export`**。而 `renderToolbar` 的 `export` 分支要求
`checkAuth('export', elem) && init.export_url` —— 于是**新生成的页面即使 JS 里配了
`export_url`、后端也有 `export()` 方法，导出按钮也不会出现**（本仓库现有视图里确实一处 `data-auth-export` 都没有）。

要显示导出按钮，在模板里手工补一行：

```html
data-auth-export="{:auth('crm.customer/export')}"
```

同时确认 `auth_rule` 里有 `crm.customer/export` 节点并分配给了角色；
现在后台是「**没登记节点就拒绝**」（[`AuthService::PUBLIC_ACTIONS`](../../app/admin/service/AuthService.php#L30) 只管页面自带的
上传、地区这类接口），所以节点不建，非超管根本进不去。

## 四、`auth()` 后端函数

[security.php:112-132](../../app/common/functions/security.php#L112-L132)：

```php
function auth(string $uri, bool $strict = true): int   // 1 有权限 / 0 无权限
```

函数本身只剩参数校验，判定统一调 `AuthService::can()`，跟后端拦截 `Common::initialize()`
是同一套代码（都落到 `AuthService::evaluate()`）：

| 判定顺序 | 结果 |
|---|---|
| `$uri` 为空 | 直接 `1`（**别写空参数**，等于不控权限） |
| 会话里没有管理员编号 / 查不到该管理员 | `0` |
| `group_id == 1` | `1`（超管硬编码在用户组 id 上） |
| `auth_rule` 里**没有**该 `href` | 没登记节点的动作只有超管能用；`$strict = false` 是旧行为（放行） |
| 有节点但 `authopen = 0` | `1`（管理员显式设成「不校验」） |
| 节点 id 不在 `auth_group.rules` 里 | `0` |

**缓存**：与后端共用 `CacheService` 的两份缓存——管理员权限快照 `admin_perm_*`、节点信息
`auth_rule_info_*`（带版本号）。保存权限时会自动调 `CacheService::clearAuthCache()` 重建；
仍然不对就直接清 `runtime/cache`。

还有配套的 [actiongroup($action)](../../app/common/functions/security.php#L134-L154)：
返回「哪些用户组能执行该动作」的组 id 串（组 1 恒在内），用于业务侧的用户组白名单。

## 五、视图 / JS 里的三种写法

### 1）模板里控制按钮

```html
{if auth('crm.customer/import')}
<button class="layui-btn" data-request="crm.customer/import" data-title="导入">导入</button>
{/if}
```

`auth()` 返回的是 **int `1` / `0`**，模板里 `{if}` 直接判没问题（PHP 中 `0` 为假）；
但当它被写进 HTML 属性后就变成了字符串 `"1"` / `"0"`，所以前端必须用 `=== '1'` 比较。
仓库里真实的节点写法参照 [system\models\index.html](../../app/admin/view/system/models/index.html)：
多级控制器的 URI 是 **`system.models/update_select_table`**（目录用点连接、动作用下划线）。

### 2）表格 JS 自定义按钮带 auth

```js
{
    field: 'operat', templet: ea.table.tool,
    operat: [
        [{
            method: 'open',
            auth: 'audit',                    // ← 对应 data-auth-audit
            class: 'layui-btn layui-btn-xs layui-btn-normal',
            title: '审核', text: '审核',
            extend: 'data-iframe="true"',
            url: 'crm.customer/audit'
        }]
    ]
}
```

记得在 `index.html` 的 `<table>` 上补 `data-auth-audit="{:auth('crm.customer/audit')}"`。

### 3）JS 里判断

```js
if (ea.checkAuth('audit', '#currentTable')) { /* ... */ }
```

## 六、和「真权限」的关系

| 层 | 作用 | 能被绕过吗 |
|---|---|---|
| `data-auth-*` + `checkAuth` | 只显示/隐藏按钮 | ✅ 能（改 DOM、直接发请求） |
| `Common::initialize()` 的鉴权 | 拦请求 | ❌ 不能 |
| `modifyPermissions*()` / `selectWhere` | 数据范围 | 只对返回的数据生效 |

**按钮隐藏只是体验，绝不能当成安全边界。** 新增动作时三处都要做：
建 `auth_rule` 节点 → 模板补 `data-auth-xxx` → 控制器按需要做数据范围限制。

> 前端 `CONFIG.IS_SUPER_ADMIN` 恒为 `false`（[Common.php:131](../../app/admin/controller/Common.php#L131) 写死），
> 不要用 `if (CONFIG.IS_SUPER_ADMIN)` 放行任何东西。
