# CURD trait 提供的方法

> 事实来源：[app/admin/traits/Curd.php](../../app/admin/traits/Curd.php)、
> [app/common/controller/AdminController.php](../../app/common/controller/AdminController.php)、
> [extend/tools/excel/Excel.php](../../extend/tools/excel/Excel.php)

`app\admin\traits\Curd` 被 [AdminController](../../app/common/controller/AdminController.php) 无条件 `use`，
所以**只要控制器继承 `app\common\controller\AdminController`，这 8 个动作就已经存在**，不需要重写一遍。
属性清单与默认值见 [控制器属性](properties.md)，本篇只讲方法。

## 一、方法总览

| 方法 | 请求方式 | 入参 | 返回 | 备注 |
|---|---|---|---|---|
| `index()` | GET 渲染 / AJAX 取数 | `page/limit/filter/op/sort_by/sort_order` | `{code:1,msg:'',count,data}` | AJAX 且带 `selectFields` 时转给 `selectList()` |
| `add()` | GET 渲染 / POST 保存 | 表单全字段 | `success/error` | 先 `xss_clean()`，再可选验证器 |
| `edit($id)` | GET 渲染 / POST 保存 | 表单全字段 | `success/error` | 记录不存在直接 `error`；校验时自动补 `id` |
| `delete()` | POST | `id`（标量或数组） | `success/error` | 非 POST 直接 `当前请求不合法！` |
| `export()` | GET | 同列表筛选 | 文件流 | 流式导出，见下文 |
| `modify()` | POST | `id / field / value` | `success/error` | 字段白名单，见下文 |
| `selectpage()` | GET/POST | 见协议表 | `{list,total}` | 供前端 `selectPage` 组件调用 |
| `modifyPermissions*()` | 由业务调用 | 被操作者标识 | `true` 或直接 `error` | 数据权限判定 |

> trait 里还声明了 `$modelValidate=false`、`$selectpageFields='`id`,`name`'`、`$exportName`、`$exportFields`、
> `$exportMemoryLimit='512M'`；**但没有 `$modelSceneValidate`**，用到场景验证必须自己声明，
> 否则 PHP 8.2 报 `Undefined property`。

## 二、index()：两条分支

```php
if ($this->request->isAjax()) {
    if (input('selectFields')) {
        return $this->selectList();      // 弹窗表格「带回显」用
    }
    list($page, $limit, $where, $sort) = $this->buildTableParames();
    $count = $this->model->where($where)->count();
    $list = $count ? $this->model->where($where)->page($page, $limit)->order($sort)->select() : [];
    return json(['code' => 1, 'msg' => '', 'count' => $count, 'data' => $list]);
}
return $this->fetch();
```

三个要点：

1. **`count == 0` 时不查列表**，省一次无用的 SQL；
2. 返回的 `code` 是 `1`（不是 `0`），这是 layui table 的约定，前端 `Table` 组件按 `count/data` 渲染；
3. `selectList()` 在 `AdminController` 里，逻辑是
   `$this->model->where($this->selectWhere)->field(input('selectFields'))->select()` 后 `success()`；
   所以要支持弹窗回显，得配好 `$selectWhere` 与字段名。

**要加关联查询 / 附加属性 / 数据权限，正确做法是重写 `index()` 而不是改 trait**：

```php
public function index()
{
    if ($this->request->isAjax()) {
        list($page, $limit, $where, $sort) = $this->buildTableParames();
        $count = $this->model->withJoin(['group'], 'LEFT')->where($where)->count();
        $list = $count ? $this->model->withJoin(['group'], 'LEFT')
            ->where($where)->page($page, $limit)->order($sort)
            ->append(['status_text'])->select() : [];
        return json(['code' => 1, 'msg' => '', 'count' => $count, 'data' => $list]);
    }
    return $this->fetch();
}
```

## 三、add() / edit()：保存链路

两者的 POST 分支完全对称，顺序固定：

```
request->post()  →  xss_clean()  →  （$modelValidate 时）validate()->check()  →  model->save()
```

| 细节 | 行为 |
|---|---|
| XSS 过滤 | `xss_clean($post)` 基于 `voku/anti-xss`，**数组递归**；`p/br/strong/em/span/div/h1-h6/ul/ol/li/img/a/table…` 以及 `style`、`class` 已在白名单里（[security.php:182-205](../../app/common/functions/security.php#L182-L205)），因此富文本正文基本不会被破坏，但 `script`、事件属性仍会被剔掉 |
| 验证器类名 | 由模型类名把 `\model\` 换成 `\validate\` 推导，`app\admin\model\Member` → `app\admin\validate\Member` |
| 场景后缀 | `$modelSceneValidate` 为真时加 `.add` / `.edit` |
| 直接指定验证器 | `$modelValidate` 传字符串（如 `'app\admin\validate\Admin'`）或 `false` 关掉 |
| `edit` 补主键 | 校验数据是 `array_merge($post, ['id' => $id])`，所以 `unique` 规则能正确排除自己 |
| 失败提示 | 验证异常 → `error($e->getMessage())`；`save` 抛异常 → `error('保存失败:' . 异常信息)`；`save` 返回 false → `error(fy('Save failed'))` |

> **`$this->error()` / `$this->success()` 内部是 `throw new \think\exception\HttpResponseException`**，
> 所以写在 `try` 里的 `error()` 不会被下面的 `catch` 二次吞掉，但**也别在 `try` 后面再写代码 expecting 继续执行**。
> 验证细节见 [验证器使用](validate.md)。

## 四、delete()

```php
$id = $this->request->param('id');
$this->checkPostRequest();
$row = $this->model->whereIn('id', $id)->select();
$row->isEmpty() && $this->error(fy('The data does not exist'));
$row->delete();
```

- `param('id')` 同时吃 `id=1`、`id[]=1&id[]=2`、前端批量传的 `ids`（前端工具栏按钮拼的是数组）；
- 先 `select()` 再 `delete()`，因此**模型的事件（`beforeDelete` 等）和软删除会生效**；
- 非 POST 请求被 `checkPostRequest()` 拦住；
- 想加「删除前检查子记录」，重写 `delete()`，在 `parent::delete()` 之前判，或者在模型 `beforeDelete` 里抛异常。

## 五、export()：流式导出

`export()` 走 [tools\excel\Excel::exportStream()](../../extend/tools/excel/Excel.php)：
`cursor()` 逐行取数、边取边写盘，**内存不随行数上涨**；执行时长不限，内存上限取 `$exportMemoryLimit`（默认 `512M`）。

三个可重写的钩子（**要改导出行为就改这三个方法，不要复制 `export()`**）：

| 钩子 | 默认行为 | 典型用途 |
|---|---|---|
| `buildExportColumns()` | 声明了 `$exportFields` 按声明来；否则 `SHOW FULL COLUMNS` 取全部字段，表头用字段注释，跳过 `$noExportFields` | 换表头、加计算列 |
| `buildExportQuery($where, $sort)` | `$this->model->where($where)->order($sort)`（只构造不执行） | 加 `withJoin`、加数据权限 |
| `buildExportFilename()` | `$exportName` 或「模型名转下划线」+ `_YmdHis` | 自定义文件名 |

`$exportFields` 每列支持的写法：

```php
protected $exportFields = [
    'id',                                                 // 简写：字段名当表头
    ['field' => 'status', 'title' => '状态', 'map' => [0 => '禁用', 1 => '启用']],
    ['field' => 'create_time', 'title' => '创建时间', 'type' => 'date', 'arg' => 'Y-m-d H:i'],
    ['field' => 'amount', 'title' => '金额', 'formatter' => fn($row) => number_format($row['price'] * $row['num'], 2)],
    ['field' => 'remark', 'width' => 40],
];
```

| 键 | 说明 |
|---|---|
| `field` | 必填（用 `formatter` 时可以留空字符串） |
| `title` | 表头，缺省用 `field` |
| `type` | `text`（默认）/ `date` / `selectd` / `function` |
| `arg` | `date` 的格式串；`selectd` 的「值 => 文字」映射；`function` 的回调 |
| `map` | 快捷翻译，等价于生成一个 `function` 列：**映射里没有的值原样输出**（不会清空历史数据） |
| `formatter` | 回调，参数是整行数组，返回值即单元格内容 |
| `width` | 列宽（像素），`0` 表示用默认宽度 |

注意：后台是「没登记节点就拒绝」，`export` 也必须补节点，**没节点时非超管就是 403**，
详见 [权限与放行配置](../config/auth-ignore.md)。

## 六、modify()：单字段修改

列表行的开关（`ea.table.switch`）和行内编辑都打这个接口：

```
POST  id / field / value
```

判定顺序：

1. `checkPostRequest()`；
2. `$this->validater($post, ['id|ID'=>'require','field|字段'=>'require','value|值'=>'require'])`；
3. 记录不存在 → `error`；
4. **`field` 不在 `$allowModifyFields` 白名单里 → `error('This field is not allowed to be modified:字段名')`**；
5. `$row->save([$field => $value])`。

> `require` 的实现是 `!empty($value) || '0' == $value`（[Validate.php:1174](../../vendor/topthink/think-validate/src/Validate.php#L1174)）：
> 表单提交的字符串 `"0"` **能过**，但空字符串、`null`、空数组会被拦下——所以**无法用 `modify()` 把字段清空**。
> 需要允许置空就走 `edit()`，或者给该字段改用非开关控件。
> `AdminController` 的默认白名单只有 `status` 等几个，见 [控制器属性](properties.md)。

## 七、selectpage()：协议参数

前端 `data-toggle="selectPage"` 组件按这套参数发请求（见 [动态生成下拉选择](../frontend/select.md)）：

| 参数 | 含义 | trait 里的用法 |
|---|---|---|
| `q_word/a` | 关键词数组（空格分词） | 每个非空词对 `searchField` 做 `LIKE %词%`，词之间按 `andOr` 拼 `AND`/`OR` |
| `pageNumber` | 当前页，默认 1 | `page()` |
| `pageSize` | 每页条数 | `page()` |
| `andOr` | `and` / `or`，内部转大写 | 决定多词逻辑 |
| `orderBy/a` | `[[字段,方向],…]` | 转成 `order` 数组 |
| `showField` | 显示字段，缺省 `name` | 只参与回显，不影响 SQL |
| `keyField` | 主键字段名 | 回显模式下用它构造 `where` |
| `keyValue` | 已选主键值（逗号分隔） | **非空即视为「初始化回显」**：`where[keyField] = explode(',', keyValue)` 且不分页 |
| `searchField/a` | 参与搜索的字段 | 逗号拼成 `a,b` 交给 TP 的多字段 `LIKE` |
| `custom/a` | 附加条件 | 值是 `[op, value]` 二元数组时按 `where(k, op, v)`，否则等值 |

返回**必须是 `{'list': [...], 'total': n}`**（注释里写明：`total` 可选，`total <= list.length` 时前端隐藏分页按钮）。
字段由 `$selectpageFields` 决定，默认 `` '`id`,`name`' `` —— 显示字段不叫 `name` 时必须改这个属性。

> 进 `selectpage()` 前请求会加一层 `filter(['strip_tags','htmlspecialchars'])`，
> 所以这里取到的值都是去过标签的字符串。

## 八、数据权限三兄弟

```php
$this->modifyPermissions($adminId);          // 按管理员 ID
$this->modifyPermissionsByName($name);        // 按用户名，可传字符串或数组
$this->modifyPermissionsByIds($ids);          // 按 ID 集合
```

三者都调 [Admin::getViewAdminIds() / getViewAdminName()](../../app/admin/model/Admin.php)
取「当前登录者能看到的成员范围」：

- 返回 `'ALL'` → 直接通过；
- 单值：不在范围里 → `error('无操作当前数据权限!')`；
- 数组：`array_diff` 非空（只要有一个越界）→ 直接 `error`，**不做部分放行**。

对应角色数据范围是 `0:本人 / 1:下属 / 2:本部门 / 3:仅下属部门 / 4:本部门及下属部门 / 5:全部`。
这三个方法**只管「能不能改」，不管「能不能看」**；列表过滤要自己在 `index()` 里加 `where('admin_id', 'in', $adminIds)`，
四种落地手段见 [权限节点与注解](annotation.md)。

## 九、覆写姿势速查

| 想做的事 | 正确做法 |
|---|---|
| 列表加关联/附加字段 | 重写 `index()` 的 AJAX 分支 |
| 保存前后加业务逻辑 | 重写 `add()`/`edit()`，末尾调 `parent::add()`；或放到模型的 `afterSave` |
| 换导出列 | 配 `$exportFields`，或重写 `buildExportColumns()` |
| 导出加数据权限 | 重写 `buildExportQuery()` |
| 允许更多字段行内改 | 往 `$allowModifyFields` 里加字段 |
| 换 selectpage 的搜索逻辑 | 重写 `selectpage()`（trait 注释本身就写着「请按需重载」） |
| 直接改 `app/admin/traits/Curd.php` | ❌ 所有生成代码共享，升级会被覆盖 |
