# AI 快搭助手 · 列表数据范围（我的 / 团队的 / 全部）

> 本文件随 aiassistant 插件走（`addons/aiassistant/guidelines/`），每轮对话全量注入。
> 生成或改造后台列表页时按本口径办。**不要照抄其它项目的类名**——本项目没有
> `app\service\AdminService`，取「当前登录人能看哪些人」的唯一入口是
> `app\admin\model\Admin::getViewAdminIds()`（`$withself=true` 含自己；角色权限是「全部」时返回字符串 `'ALL'`）。
>
> **生成器已内置**：`php think curd` 与 AI 的 `modeling_generate_crud` 走同一个 `BuildCurd`，
> 建表后按下面第一节的顺序自动判定，并生成页签、范围条件、写操作校验；只有手工改已有页面时才需要阅读本文的后半部分。

## 一、先看表里有哪些「人」字段（判定顺序不能反）

| 表里的列 | 怎么处理 |
|---|---|
| 有 `owner_admin_id` | 列表页带范围页签，**只用 `owner_admin_id` 过滤**；即使同时有 `admin_id` 也不再拿它加限制 |
| 只有 `admin_id` | 不带页签；只在服务端按登录人可见范围限制 `admin_id` |
| 两列都没有 | 不加任何范围，按普通列表生成 |

两列含义不同：`owner_admin_id` 是**负责人**（这条数据归谁管），`admin_id` 可能是创建人、也可能是接收人。
范围页签表达的是「按负责人看数据」，所以只要表里有 `owner_admin_id`，就以它为准，不要在 `admin_id` 上再叠一道条件。

## 二、生成器已经内置（先别手写）

`BuildCurd::detectDataScope()` 在 `setTable()` 阶段按上表判定，生成物里自动带：

| 表里的列 | 生成物 |
|---|---|
| `owner_admin_id` | `index.html` 出三页签；控制器出 `buildDataScopeWhere()`（scope 1/2/3）；`add()` 补默认负责人；`edit()`/`delete()` 越权校验；`export` 与列表同源 |
| 只有 `admin_id` | 不出页签；控制器出 `buildDataScopeWhere()`（用户组 1 不限，其余按本人+下属）；`add()` 补默认创建人；`edit()`/`delete()` 同样校验 |
| 两列都没有 | 不生成任何范围代码，保持普通列表 |

生成后要改口径，就改生成出来的那个方法，**不要在 `index()` 里另写一份**；两列都在时只看 `owner_admin_id`，`admin_id` 不再叠加。

生成物里还有一行 `protected $dataScopeField = 'owner_admin_id';`（或 `'admin_id'`）。它是**越权校验的开关**：
`app\admin\traits\Curd.php` 的 `modify()`（列表里点的开关/排序）靠它判这条记录归谁，没这行就只剩列表过滤、开关仍能改别人的记录。
升级生成器之前生成的老页面没有这一行，要重新生成或手工补上。

## 三、前端：只加页签，不写 JS

生成器已自动输出这段，手工改页面时才需要：

`index.html` 里表格上方加（`data-value` 是 scope 取值，别改）：

```html
<div class="layui-tab" lay-filter="nav-tabs-index">
    <ul class="layui-tab-title">
        <li class="layui-this" data-value="1" data-field="scope">我的</li>
        <li data-value="2" data-field="scope">团队的</li>
        <li data-value="3" data-field="scope">全部</li>
    </ul>
</div>
```

easy-admin 已内置页签监听（`public/static/plugs/easy-admin/easy-admin.js` 里的 `element.on('tab(nav-tabs-index)')`）：
点页签时自动把 `data-field` 当参数名、`data-value` 当值塞进查询条件并重载表格。
**不要另写 `layui.element.on(...)`，不要手改表格 JS**；首屏默认就是「我的」（后端 `scope` 缺省按 1 处理），前端不需要再给初值。

## 四、后端：把范围条件抽成一个方法，列表和导出共用

`index()` 里在 `buildTableParames()` 之后加一行：

```php
$where = $this->buildDataScopeWhere($where);
```

方法本身（表里有 `owner_admin_id` 时）：

```php
/**
 * 列表数据范围条件（列表、导出共用）
 */
protected function buildDataScopeWhere($where)
{
    $scope = (int) $this->request->get('scope', 1);
    $adminModel = new \app\admin\model\Admin();
    if ($scope === 2) {
        // 团队的：下属（不含自己）
        $adminIds = $adminModel->getViewAdminIds($this->admin);
        if (empty($adminIds)) {
            // 取不到可见人：条件恒不成立，不要退化成全部
            $where[] = ['owner_admin_id', '<', 0];
        } elseif ($adminIds === 'ALL') {
            // 权限是「全部」时，团队 = 除自己以外的所有人
            $where[] = ['owner_admin_id', '<>', $this->admin['admin_id']];
        } else {
            $where[] = ['owner_admin_id', 'in', $adminIds];
        }
    } elseif ($scope === 3) {
        // 全部：我和我的团队
        $adminIds = $adminModel->getViewAdminIds($this->admin, true);
        if (empty($adminIds)) {
            $where[] = ['owner_admin_id', '<', 0];
        } elseif ($adminIds !== 'ALL') {
            $where[] = ['owner_admin_id', 'in', $adminIds];
        }
    } else {
        // 我的（默认）
        $where[] = ['owner_admin_id', '=', $this->admin['admin_id']];
    }
    return $where;
}
```

导出跟列表同源，重写这一个方法就够，不要另写一套条件：

```php
protected function buildExportQuery($where, $sort)
{
    return parent::buildExportQuery($this->buildDataScopeWhere($where), $sort);
}
```

`'ALL'` 是非空字符串，`empty()` 不会把它误判成空；**取不到人时不能让条件落空变成全量**——用 `['owner_admin_id', '<', 0]` 恒假兜底（字段是无符号整数，不存在小于 0 的值）。

### 表里只有 `admin_id` 时（不带页签）

```php
// 用户组 1 是超级用户组，不加范围；其余按本人和可见下属限制
if ($this->admin['group_id'] > 1) {
    $adminIds = (new \app\admin\model\Admin())->getViewAdminIds($this->admin, true);
    if (empty($adminIds)) {
        $where[] = ['admin_id', '<', 0];
    } elseif ($adminIds !== 'ALL') {
        $where[] = ['admin_id', 'in', $adminIds];
    }
}
```

**这里必须传 `true`**：`getViewAdminIds($admin, false)` 不含自己，角色权限是「本人」时返回空数组，列表会一条不剩。`admin_id` 代表创建人或接收人，本人本来就该看到自己这条，所以永远传 `true`。

## 五、写操作与新增数据

生成器会自动生成下面几段的版本，手工写页面时照此办：

- `add()`：归属人没填就写当前登录人 `$this->admin['admin_id']`（`owner_admin_id`、`admin_id` 两套都如此），否则新数据在「我的」里看不到；表单里选了负责人/接收人就尊重表单值。
- `edit()`：先 `find($id)`，再 `$this->modifyPermissionsByIds($row['owner_admin_id'])`，越权记录直接改 URL 也要被拦住。
- `delete()`：按 id 取 `column('owner_admin_id')`，再 `modifyPermissionsByIds($rows)`。
- `modify()`：列表里点的开关/排序也是改数据，靠控制器属性 `$dataScopeField` 生效，生成器已写好，手写页面时要自己补这一行属性。
- 列表旁边的导出、统计、批量操作：都是同一个列表的入口，走同一套 `buildDataScopeWhere()`，不要各写一份不同的口径。
- 只有 `admin_id` 的表，上面几处把 `owner_admin_id` 换成 `admin_id`；超管（用户组 1）由 `modifyPermissionsByIds` 里的 `'ALL'` 放行。

## 六、自检

生成完先看四处：`index.html` 有没有页签（只有 `owner_admin_id` 才有）、控制器类体第一行有没有 `$dataScopeField`、
有没有 `buildDataScopeWhere`、`add()` 有没有补归属人。

表格出现在页面上时：切「团队的 / 全部」应真的换数据（看请求里带没带 `scope`）；用非超管账号访问应只看得到自己范围内的记录；
把越权记录的 id 直接贴进 `edit` 地址应被拒绝。
