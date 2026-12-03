# 控制器属性

业务控制器**只写属性声明和方法覆写**，不复制方法体。
这一页是全部可声明属性的清单，每个都标了「谁消费它」，方便确认改了有没有用。

> 事实来源：[app/BaseController.php](../../app/BaseController.php)、
> [app/admin/controller/Common.php](../../app/admin/controller/Common.php)、
> [app/common/controller/AdminController.php](../../app/common/controller/AdminController.php)、
> [app/admin/traits/Curd.php](../../app/admin/traits/Curd.php)

## 一、继承链

```
app\BaseController  (abstract, use \think\addons\traits\Jump)
   └── app\admin\controller\Common            登录 / 鉴权 / 日志 / 视图注入
          └── app\common\controller\AdminController   use \app\admin\traits\Curd
                 └── 你的业务控制器
```

平行分支：`ApiController extends Common`（`use \app\api\traits\Curd`）、
`IndexController extends BaseController`（前台，无鉴权）。

## 二、属性总表

### 来自 `BaseController`

| 属性 | 默认 | 消费者 | 说明 |
|---|---|---|---|
| `$batchValidate` | `false` | `BaseController::validate()` | 打开后验证器一次报出所有错误 |
| `$middleware` | `[]` | ThinkPHP 控制器中间件 | 在此声明的中间件只作用于当前控制器 |
| `$request` / `$app` | 注入 | — | 不要重新赋值 |

### 来自 `Common`

| 属性 | 默认 | 说明 |
|---|---|---|
| `$admin` | `[]` | 当前登录管理员数组，主键字段是 `admin_id` |
| `$auto_record_log` | `1` | 置 `0` 关闭操作日志。**只有配了权限节点的 POST 才会记** |
| `$publicActions` | `AuthService::PUBLIC_ACTIONS` | 不需要权限节点、所有登录用户可用的公共动作（上传、地区、拼音、首屏、退出等，**写小写**）；只写精确的「控制器/动作」，不用通配符。权威清单在 `AuthService::PUBLIC_ACTIONS`，这里只是引用 |
| `$system` | 运行时 | `cache('System')`，空则 `savecache('System')` |
| `$authService` / `$adminRules` / `$HrefId` | 运行时 | 权限服务实例、已授权规则数组、当前节点 ID（由 `AuthService::resolve()` 一次算出；授权页 `auth/Group::access` 与 `Ajax::getMenu` 会用 `$adminRules` 过滤） |

### 来自 `AdminController`

| 属性 | 默认 | 消费者 | 说明 |
|---|---|---|---|
| `$model` | 无 | 全 trait | **必须在构造器里赋值**：`$this->model = new \app\admin\model\CrmCustomer();` |
| `$sort` | `['id' => 'DESC']` | `buildTableParames()` | 默认排序；请求带 `sort_by` + `sort_order` 时**被覆盖** |
| `$sort_by` / `$sort_order` | `'id'` / `'DESC'` | 同上（当前只在注释掉的分支里用到） | 实际排序走 `$sort` 或 URL 参数，改这两个通常没有效果 |
| `$allowModifyFields` | `['status','sort','remark','is_delete','is_auth','title']` | `Curd::modify()` | **行内编辑白名单**。不在数组里的字段一律拒绝，是安全边界，不要图省事塞 `password` 之类 |
| `$noExportFields` | `['delete_time','update_time']` | `Curd::buildExportColumnsFromTable()` | 未声明 `$exportFields` 时按表结构导出，这些列被跳过 |
| `$selectWhere` | `[]` | `AdminController::selectList()` | 动态下拉（`selectFields`）的附加条件 |
| `$relationSearch` | `false` | `buildTableParames()` | 打开后筛选字段自动补表名前缀，见第四节 |
| `$layout` | `'layout/default'` | `AdminController::initialize()` | 设 `false` 取消布局（弹窗页、纯片段页） |

### 来自 `Curd` trait

| 属性 | 默认 | 消费者 | 说明 |
|---|---|---|---|
| `$modelValidate` | `false` | `add()` / `edit()` | 打开才走验证器，见 [验证器使用](validate.md) |
| `$modelSceneValidate` | **trait 里没有声明！** | `add()` / `edit()` | 见下方红字 |
| `$selectpageFields` | `` `id`,`name` `` | `Curd::selectpage()` | 远程下拉展示字段；`ApiController` 里默认是 `*` |
| `$exportName` | `''` | `buildExportFilename()` | 文件名前缀，留空用表名；最终拼 `_YmdHis` |
| `$exportFields` | `[]` | `buildExportColumns()` | 留空 = 按表结构全导；配置见 [Excel 导出](../fhx/excel.md) |
| `$exportMemoryLimit` | `'512M'` | `export()` | 行数极多时在子类调大，**不要用 `-1`** |

> **红字：声明了 `$modelValidate = true` 就必须同时声明 `$modelSceneValidate`（不需要场景就写 `false`）。**
> trait 里没有这个属性的默认值，缺失时 PHP 8.2 会报 `Undefined property` 警告。
> 仓库里的正确写法可参照 [system/Config.php:17-20](../../app/admin/controller/system/Config.php#L17-L20)。

## 三、标准控制器骨架

```php
<?php
namespace app\admin\controller\crm;

use app\common\controller\AdminController;
use think\App;

/**
 * @NodeAnotation(title="客户管理")
 */
class Customer extends AdminController
{
    protected $modelValidate     = true;
    protected $modelSceneValidate = false;
    protected $relationSearch    = true;
    protected $allowModifyFields = ['status', 'sort', 'remark'];
    protected $noExportFields    = ['delete_time', 'update_time', 'password'];
    protected $exportName        = '客户台账';
    protected $sort = ['sort' => 'ASC', 'id' => 'DESC'];

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new \app\admin\model\CrmCustomer();
        // 下拉只返回启用中的数据
        $this->selectWhere = ['status' => 1];
    }

    /**
     * @NodeAnotation(title="列表")
     */
    public function index()
    {
        // 需要额外 assign 时覆写；不需要就删掉这个方法，用 trait 的
    }
}
```

要点：

- `parent::__construct($app)` **必须第一句**，否则 `$this->admin`、`$this->system`、鉴权全部不生效；
- 属性声明优先于覆写方法：`index/add/edit/delete/export/modify/selectpage` 已在 trait 里实现，
  只有真的需要差异时才重写，**且重写后仍要保留 `@NodeAnotation`**（见 [权限节点与注解](annotation.md)）；
- 方法名请保持小写单词（`index` / `add` / `edit` / `delete` / `export`），
  路由与权限节点都按 `parse_name()` 后的形式匹配。

## 四、`buildTableParames()` 的协议

trait 的 `index()` 用它把 layui 表格的请求转成 `where`。返回 **5 元组**（多数代码只取前 4 个）：

```php
list($page, $limit, $where, $sort, $excludes) = $this->buildTableParames(['ignore_me']);
```

| GET 参数 | 默认 | 处理 |
|---|---|---|
| `page` | `1` | 页码 |
| `limit` | `15`，**硬上限 1000** | 每页条数；传更大也会被 `min()` 截到 1000 |
| `filter` | `{}` | JSON `{字段: 值}`；值是数组时 → `>= 第0个` + `<= 第1个` |
| `op` | `{}` | JSON `{字段: 操作符}` |
| `sort_by` + `sort_order` | — | 两者**同时非空**才生效，否则用 `$this->sort` |

支持的操作符（大小写不敏感）：

| `op` | 生成条件 |
|---|---|
| `=` | `[$key, '=', $val]` |
| `in` | `[$key, 'in', $val]` |
| `%*%`（**默认**） | `LIKE %val%` |
| `*%` | `LIKE val%` |
| `%*` | `LIKE %val` |
| `range` | 按 `开始 - 结束` 拆分，转 `strtotime` 后 `>=` / `<=`（**分隔符是空格-连字符-空格**） |
| 其它 | `[$key, $op, "%{$val}"]`（注意：会把值再包一层 `%`，非 LIKE 操作符慎用） |

### `$relationSearch` 的确切行为

| 情况 | 结果 |
|---|---|
| `false`（默认） | 字段名原样传下去，关联表字段需要自己写全名 |
| `true` + 字段**不含点**（`name`） | 自动加主表前缀 → `crm_customer.name`，前缀来自 `模型名转下划线` |
| `true` + 字段**含一个点**（`group.name`） | 转成 `group.name` 的下划线形式 → 用于关联查询输出 |

所以关联搜索要三件事同时配好：模型里有 `withJoin` 的关系、JS 里字段写成 `relation.field`、控制器开 `$relationSearch = true`。
实际示例见 [system/Config.php:62-71](../../app/admin/controller/system/Config.php#L62-L71)。

## 五、跳转与响应

来自 `Jump` trait（`BaseController` 与插件基类共用同一实现）：

```php
$this->success($msg = '', ?string $url = null, $data = '', int $wait = 3, array $header = []);
$this->error($msg = '', ?string $url = null, $data = [],  int $wait = 3, array $header = [], $code = 0);
$this->result($data, $code = 0, $msg = '', $type = '', array $header = []);
$this->redirect($url);
```

- `success()` 的 `code` **恒为 `1`**，与前端 `statusCode:1` 对齐；
- `error()` 默认 `code=0`，第 6 个参数可传自定义码（未登录用 `-200`，前端会整页跳登录）；
- AJAX 请求下 `error()` 会往 `data` 里塞新的 `token`（CSRF 轮换），前端自动带走；
- `$url` 传 `null` 时 `success` 回退 `HTTP_REFERER`，`error` 回退 `javascript:history.back(-1);`；
  非绝对 URL 会经 `route->buildUrl()` 解析，所以可以写 `myurl('index')` 这类表达式。

`Curd` 里两个数据外泄口子值得注意：`delete()` 强制 `checkPostRequest()`，
`modify()` 除白名单外同样强制 POST。自己写批量操作时请照抄这个约束。

## 六、trait 提供的现成方法

| 方法 | 注解 | 说明 |
|---|---|---|
| `index()` | `@NodeAnotation(title="列表")` | AJAX 返回 `{code:1,msg,count,data}`；带 `selectFields` 时转 `selectList()` |
| `add()` | `@NodeAnotation(title="添加")` | POST 分支里会 `xss_clean($post)` 再入库 |
| `edit($id)` | `@NodeAnotation(title="编辑")` | 同上；`$id` 能来自 POST 是因为 `action_bind_param='param'` |
| `delete()` | `@NodeAnotation(title="删除")` | 接受 `id` 数组，软删除表按模型 `$deleteTime` 走 |
| `export()` | `@NodeAnotation(title="导出")` | 流式 `cursor()` 导出 Excel |
| `modify()` | `@NodeAnotation(title="属性修改")` | 行内编辑唯一入口，受 `$allowModifyFields` 约束 |
| `selectpage()` | — | 远程下拉分页，返回 `{list,total}` |
| `modifyPermissions($adminId)` 等 | — | 数据权限判断：`modifyPermissions` / `modifyPermissionsByName` / `modifyPermissionsByIds` |

详见 [CURD trait 提供的方法](curd-trait.md)。

## 七、下一节

- [权限节点与注解](annotation.md)
- [CURD trait 提供的方法](curd-trait.md)
- [验证器使用](validate.md)
