---
title: 业务可用标准（生成页面后必须补齐）
keywords: 业务,可用,搜索,详情页,状态流转,校验,合计,权限,体检,交付,单据
---

# 业务可用标准

`modeling_generate_crud` 生成的是骨架：列表、增删改查、关联选择都有了，但业务人员日常还用它干不了活。交付前必须调用 `modeling_business_check` 体检，按 `gaps` 补齐，`ready` 为 `true` 才算做完。

## 八项标准

| 标准 | 为什么 | 本项目怎么做 |
|---|---|---|
| 列表能搜 | 数据一多只能翻页找人 | 文本列在列表脚本的列定义里加 `search: true`；枚举列已有 `search: 'select'`；按关联对象名搜（如按客户名搜合同）要加虚拟搜索字段：前端用 `{字段}_text` 当 `field` 并开搜索，控制器用 `buildTableParames(['{字段}_text'])` 的第 5 个返回值拿被排除的条件，先到关联表按名称模糊查出 id 列表，再 `whereIn('{字段}', $ids)`；查不到时 `whereIn('{字段}', [0])`，否则会变成返回全部 |
| 有详情页 | 想看全一条记录只能点编辑，容易误改 | 控制器加 `view($id)`（`find` → 空则 `error` → 有外键先 `relationRowText` → `assign` → `fetch`）；视图目录放只读 `view.html`（复制编辑页，去掉 form 与保存按钮，只输出字段值）；列表 `init` 加 `view_url`，操作列用数组包自定义按钮（见下方骨架） |
| 状态有按钮 | 让业务人员去编辑表单里改数字，等于没做流程 | 控制器加 `changeStatus()`（`checkPostRequest()` + 按允许的流转表判断，不合法 `error` 说明原因）；列表操作列按当前状态显示按钮（`hidden` 函数控制）；`method` 不是 open/none/target 时框架自动弹确认、按 POST 提交、成功后刷新表格，不用自己写确认 |
| 服务端校验 | 填错等着数据库报英文错，业务看不懂 | 两步：控制器加 `protected $modelValidate = true;` 与 `protected $modelSceneValidate = true;`；在 `app/admin/validate/{模块}/{类名}.php` 填 `$rule` / `$message` / `$scene`（必填 `require`、数字 `float`、长度 `max`、单号 `unique`）。**写在模型里的 `$rule` 不会被 Curd 基类调用，等于没校验** |
| 金额数量合计 | 对账要拿计算器加 | 列表脚本的 `ea.table.render` 里加 `totalRow: true`（layui 原生合计，数字列自动求和），需要文字说明再配 `totalRowText` |
| 按钮权限 | 不能让人人都能删单、改金额 | 列表页表格上补 `data-auth-add` / `data-auth-edit` / `data-auth-delete` / 详情页 `data-auth-view`，值用 `{:auth('模块.控制器/动作')}`；控制器方法保留权限注解 |
| 归属过滤 | 「各人只看自己的客户」说得到做不到 | 表里有 `owner_admin_id` 或 `admin_id` 时，生成器已自动带数据范围（`buildDataScopeWhere` + 页签，口径见 `guidelines/data-scope.md`），生成后核对即可；手工改过的页面才需要补：列表与导出查询里调 `$where = $this->buildDataScopeWhere($where)`；业务上允许互相看的，要在交付说明里写明「没做按人过滤」 |
| 时间能存能导 | 库里存秒数、表单交日期文字，两边不转换就存不进去；导出再按秒数格式化就白屏 | 表里 `bigint`/`int` 型且字段名带 `_time`/`_date`（或注释带 `{date}`）的列，模型必须成对提供 `getXxxAttr`（`return $value ? date('Y-m-d H:i:s', (int) $value) : '';`）与 `setXxxAttr`（空值返回 null，十位以上数字直接转 int，否则 `strtotime`）；控制器 `buildExportColumns()` 里这些列用 `'type' => 'text'`，不要再写 `'date'`——模型输出的已是日期文字，导出器再转换会抛错；补字段后重新跑一次 `modeling_generate_crud`，转换方法会自动带出来 |

## 照抄骨架（本项目写法）

**列表搜索 + 合计**（只改列表脚本；文本列开后端不用动，`buildTableParames()` 已把搜索条件拼进 `where`）：

```js
{field: 'contract_no', title: '合同编号', search: true},
{field: 'amount', title: '合同金额', totalRow: true},
// ea.table.render 的 options 里加
totalRow: true
```

**查看按钮**（`init` 加 `view_url`；自定义按钮必须包在数组里）：

```js
var init = { /* ... */ view_url: 'crm.contract/view' };
{width: 200, title: '操作', templet: ea.table.tool, operat: [
    'edit',
    [{text: '查看', url: init.view_url, method: 'open', auth: 'view', "class": 'layui-btn layui-btn-xs layui-btn-normal'}],
    'delete'
]}
```

```php
/**
 * @NodeAnotation(title="查看")
 */
public function view($id = null)
{
    $row = $this->model->find($id);
    empty($row) && $this->error(fy('The data does not exist'));
    $this->assign('row', $this->relationRowText($row));   // 无外键就去掉这一行
    return $this->fetch();
}
```

**状态流转**（控制器动作 + 列表按钮）：

```php
/**
 * @NodeAnotation(title="状态流转")
 */
public function changeStatus()
{
    $this->checkPostRequest();
    $id     = (int) $this->request->param('id');
    $status = (int) $this->request->param('status');
    $row    = $this->model->find($id);
    empty($row) && $this->error('单据不存在');
    $allow = [1 => [2, 4], 2 => [3, 4]];   // 按业务改：键是当前状态，值是允许的下一状态
    if (!isset($allow[(int) $row['status']]) || !in_array($status, $allow[(int) $row['status']], true)) {
        $this->error('当前状态不允许这样操作');
    }
    $this->model->where('id', $id)->update(['status' => $status]);
    $this->success('已更新');
}
```

```js
// init 里加 change_status_url: 'crm.contract/changeStatus'
[{text: '提交', url: init.change_status_url + '?id={id}&status=2', method: 'ajax', auth: 'changeStatus',
  "class": 'layui-btn layui-btn-xs', hidden: function (d) { return d.status != 1; }}]
```

**服务端校验**（控制器开开关 + 验证器填规则，两处都要）：

```php
// 控制器
protected $modelValidate = true;
protected $modelSceneValidate = true;
```

```php
// app/admin/validate/crm/Contract.php
protected $rule = [
    'contract_no' => 'require|max:50',
    'amount'      => 'require|float|egt:0',
];
protected $message = [
    'contract_no.require' => '合同编号不能为空',
    'amount.require'      => '合同金额不能为空',
];
protected $scene = [
    'add'  => ['contract_no', 'amount'],
    'edit' => ['contract_no', 'amount'],
];
```

**单据锁定**（过了草稿态不许改关联对象与金额）：编辑模板里给这些输入加 `disabled`，控制器 `edit()` 保存前再判一次状态，用库里原值覆盖提交值——只靠页面禁用挡不住直接提交。

## 单据类要先问清三件事

有状态列的表（合同、出入库单、退货单）在动手前一次问完，各带默认值：

1. 什么状态之后不允许再改哪些字段（默认：不再是草稿/待处理之后，锁住关联对象与金额，备注可改）；
2. 列表按哪几个字段搜（默认：单号、名称、关联对象名称）；
3. 谁能看、谁能改（默认：全部管理员；要按人分就按归属列过滤）。

锁定字段的实现口径：编辑页把不允许改的输入框设为 `disabled`（不提交，库里保持原值），同时控制器在保存前再判一次状态，防止绕过页面直接提交。

## 不要做的事

- 不要为了通过体检造空壳：加个不生效的搜索、建个空白详情页、写条永远不触发的校验，比不做更糟。
- 表里没有的字段不做，不要顺手改表结构。
- 确实做不了的（审批流、库存扣减联动、外部接口、打印模板）在交付说明里写「没做、为什么、需要什么」，不要静默略过。
- 体检通过只代表八项骨架齐了，业务规则对不对仍要使用者实际点一遍确认。