# 验证器使用

> 事实来源：[app/BaseController.php](../../app/BaseController.php)、
> [app/common/controller/AdminController.php](../../app/common/controller/AdminController.php)、
> [app/admin/traits/Curd.php](../../app/admin/traits/Curd.php)、
> [app/admin/validate/](../../app/admin/validate/)、[config/regex.php](../../config/regex.php)

## 一、三条入口，选一条

| 入口 | 写法 | 生效时机 | 适用 |
|---|---|---|---|
| `$modelValidate` | 控制器里声明属性，`add()`/`edit()` 自动挂载 | 表单 POST | 常规后台 CRUD（**推荐**） |
| `$this->validater($post, $rule)` | 控制器方法里手工调用 | 你放的那一行 | 局部动作（如 `modify()`、`system/Models` 的自定义保存） |
| `validate('app\admin\validate\Xxx')->check($data)` | 直接调 helper | 你放的那一行 | 手写校验、不走 `$modelValidate` 的动作，如 [Admin.php:132](../../app/admin/controller/Admin.php#L132)（添加）与 [:268](../../app/admin/controller/Admin.php#L268)（修改） |

> **CURD 命令不生成验证器文件**：[BuildCurd.php](../../app/admin/command/Curd/BuildCurd.php) 与
> [Curd.php](../../app/admin/command/Curd.php) 里没有任何 `validate` 相关逻辑，模板目录也只有
> controller / model / view / static 四类。生代码后要校验，得自己建 `app/admin/validate/Xxx.php`。

## 二、`$modelValidate` 的推导规则

`add()` / `edit()` 里就这三行（[Curd.php:86-94](../../app/admin/traits/Curd.php#L86-L94)）：

```php
$name     = str_replace("\\model\\", "\\validate\\", get_class($this->model));
$validate = is_bool($this->modelValidate)
    ? ($this->modelSceneValidate ? $name . '.add' : $name)
    : $this->modelValidate;
validate($validate)->check($post);
```

| 属性写法 | 实际调用的验证器 |
|---|---|
| `$modelValidate = true;` | 同名验证器：模型 `app\admin\model\X` → `app\admin\validate\X`（无场景，全量规则） |
| `$modelValidate = true; $modelSceneValidate = true;` | 同名验证器再加 `.add` / `.edit` 场景（走 `$scene` 定义） |
| `$modelValidate = 'app\admin\validate\Admin';` | 指定类，忽略模型命名空间 |
| `$modelValidate = 'app\admin\validate\Admin.edit';` | 指定类 + 指定场景 |
| `$modelValidate = false;`（默认） | 不校验 |

- 命名空间推导是**纯字符串替换**：模型必须放在 `app\admin\model\...`，插件模型（`addons\...\model\...`）同理要有一个平行的 `addons\...\validate\...` 目录，否则类找不到直接报错；
- `.add` / `.edit` 的分割发生在 [helper `validate()`](../../vendor/topthink/framework/src/helper.php#L518-L541) 里（`str_contains($validate,'.')` → `explode('.')` → `scene()`），**所以类名里不能再有点**；
- **`$modelSceneValidate` 在 trait 里没有默认值**，用场景就必须自己声明（不需要也写 `false`），否则 PHP 8.2 报 `Undefined property`。

## 三、验证器文件骨架

放在 `app/admin/validate/`，类名与模型一致，继承 `think\Validate`。仓库里现成的两种写法：

### 1）管道串写法（[SystemConfig.php](../../app/admin/validate/SystemConfig.php)）

```php
class SystemConfig extends Validate
{
    protected $regex = ['regex_field' => '[a-zA-Z]\w*'];   // 自定义规则名 → 正则

    protected $rule = [
        'name'  => 'require|unique:system_config',
        'field' => 'require|regex_field|unique:system_config',
    ];

    protected $message = [
        'name.require'        => '变量名称必须填写',
        'field.regex_field'   => '变量名以英文字母开头，后面支持数字和_',
        'field.unique'        => '该变量名已存在',
    ];
}
```

- `unique:system_config` 里写的是**不含 `ymwl_` 前缀**的表名（内部走 `Db::name()`）；
- `regex_field` 是通过 `$regex` 注册的**自定义规则名**，规则串里直接写名字即可，不用 `regex:...`。

### 2）批量三元组写法

```php
protected $rule = [
    ['group_id', 'require', '会员所属用户组必须选择'],
    ['pwd',  'require|length:6,25', '登录密码不能为空|登录密码位数不能少于6位或者大于15位'],
    ['tel',  'checkName:tel|unique:member', '手机号码格式不正确|该手机已注册'],
    ['email','email|unique:member', '邮箱格式不正确|该邮箱已注册'],
];

protected function checkName($value, $rule, $data)   // 自定义规则方法，名字必须 check 开头
{
    return is_mobile_phone($value) ? true : '手机号码格式不正确';
}
```

`checkXxx` 是 TP 的自定义验证方法约定：规则里写 `checkName:tel`，就会调用 `checkName($value, 'tel', $data)`，
返回 `true` 通过，返回字符串则把该字符串当错误信息。

> 上面这段取自已删除的旧会员验证器，只作写法参考；`unique:member` 的表名与 `checkName` 里的手机号判定请换成你自己的。

### 3）场景写法

```php
protected $rule = [
    'username' => 'require|length:2,30',
    'password' => 'require|length:6,25',
];

protected $scene = [
    'add'  => ['username', 'password'],   // 只校验这两个字段
    'edit' => ['username'],                // 改密场景下密码可不填
];
```

也可以在场景里做增删：

```php
public function sceneEdit()
{
    return $this->only(['username', 'status'])->remove('username', 'require');
}
```

> 注意：`$scene` 用的是**字段名白名单**，写 `edit` 场景就要保证 `edit` 里出现的字段都被覆盖；
> `'add' => [], 'edit' => []` 这种空场景等于**什么都不校验**，是旧工具生成的占位骨架，别照抄。

## 四、`$this->validater()`（注意多个 `or`）

`AdminController::validater()` 只是把框架的 `validate()` 包成「异常即 `error()`」：

```php
protected function validater(array $data, $validate, array $message = [], bool $batch = false)
{
    try {
        parent::validate($data, $validate, $message, $batch);
    } catch (\Exception $e) {
        $this->error($e->getMessage());
    }
    return true;
}
```

| 事实 | 说明 |
|---|---|
| 定义在 `AdminController` / `ApiController`，**`protected` / `public` 不同** | [AdminController:127](../../app/common/controller/AdminController.php#L127) 是 `protected`；[ApiController:78](../../app/common/controller/ApiController.php#L78) 是 `public` |
| 第一个参数必须是数组 | 签名是 `array $data`，传对象会 TypeError |
| 第二参可以是规则数组 | 传数组时直接 `new Validate()` + `rule($validate)`，**不需要建验证器类** |
| 规则串支持 `字段|中文名` | `'id|ID' => 'require'` 里的 `ID` 是属性名，用于 `:attribute` 占位 |
| 失败即 `error()` 中断 | 内部 `error()` 抛 `HttpResponseException`，**不会继续往下执行** |
| 批量模式 | 第 4 参 `$batch = true` 返回所有错误；也可在控制器里声明 `protected $batchValidate = true;`（[BaseController:36](../../app/BaseController.php#L36)）全局开启 |

最常用的内联写法（[Curd::modify()](../../app/admin/traits/Curd.php#L299-L304)、
[system/Models.php:84](../../app/admin/controller/system/Models.php#L84)）：

```php
$rule = [
    'id|ID'      => 'require',
    'name|名称'  => 'require|length:2,50',
    'status|状态' => 'require|in:0,1',
];
$this->validater($post, $rule);
```

## 五、可用规则清单（重要）

[config/regex.php](../../config/regex.php) 是「字段管理 / 表单设计器」里的**规则中文名映射（19 项）**，
它**不会被注册进 `think\Validate`**（全仓库没有任何 `Validate::extend()` / `Validate::maker()` 调用）。
所以能不能直接用，取决于 TP 是否内置：

| 可直接用 | TP 来源 | 不可直接用（写了不生效） | 应改成 |
|---|---|---|---|
| `require` | 内置 match | `chinese` | `chs` |
| `unique` | 内置方法 | `letters` | `alpha` |
| `number` / `integer` / `float` | match + filter | `qq` | `regex:/^[1-9]\d{4,11}$/` |
| `alpha` / `email` / `url` | regex + filter | `tel` | `regex:` 或 `checkXxx` |
| `mobile` / `idCard` / `zip` | `$defaultRegex` | `username` | `regex:` 或 `alphaDash` |
| `date` | match（`strtotime`） | `time` | `regex:` / `callback` |
| | | `IDcard` | `idCard`（大小写按内置键） |

内置正则键完整清单（[$defaultRegex](../../vendor/topthink/think-validate/src/Validate.php#L222-L233)）：
`alpha`、`alphaNum`、`alphaDash`、`chs`、`chsAlpha`、`chsAlphaNum`、`chsDash`、`mobile`、`idCard`、`zip`；
filter 类（[$filter](../../vendor/topthink/think-validate/src/Validate.php#L239-L246)）：`email`、`ip`、`integer`、`url`、`macAddr`、`float`。

> **`require` 的真实判定是 `!empty($value) || '0' == $value`**
> （[Validate.php:1174](../../vendor/topthink/think-validate/src/Validate.php#L1174)）：
> 字符串 `"0"` 通过，`''` / `null` / `[]` / 未提交 不通过。
> 想校验「可以是 0 但不能为空」直接用 `require`；想允许空值就别加 `require`，其它规则遇到空值会自动跳过。

> **`mobile` 内置正则是 `/^1[3-9]\d{9}$/`（11 位）**，比项目里的
> [is_mobile_phone()](../../app/common/functions/validation.php#L63-L70)（只认 13/15/17/18 号段）更宽。
> 优先用 TP 的 `mobile`，不要用 `checkName:tel` 那套老写法。

## 六、`unique` 怎么排除自己

TP 的 [unique()](../../vendor/topthink/think-validate/src/Validate.php#L1478-L1523) 规则形态：

```
unique:表名或模型类, 字段, 要排除的主键值, 主键名
```

排除逻辑按优先级取：**显式 `$rule[2]` > 数据里的主键值**。
所以 `Curd::edit()` 里那句
`validate($validate)->check(array_merge($post, ['id' => $id]))` 不是多余的——
**它是把 `id` 塞进数据数组，让 `unique` 自动生成 `id <> 当前记录`，从而「改自己不报重复」**。
自己手写 `edit()` 时如果忘了合并 `id`，改原来的邮箱就会误报「该邮箱已存在」。

补充：`unique` 依赖注入的 Db 实例。框架通过
[ValidateService::boot()](../../vendor/topthink/framework/src/think/service/ValidateService.php#L23-L29) 的
`Validate::maker()` 给每个验证实例注入 `lang` / `db` / `request`；
**如果 `$this->db` 为空，`unique()` 直接 `return true`**（静默放行），所以脱离应用容器 new 出来的 Validate 不会做唯一校验。

## 七、前端校验 ≠ 后端校验

| 层 | 机制 | 说明 |
|---|---|---|
| 前端 | layui `lay-verify` | CURD 生成时按字段 `require` 注入 `lay-verify="required"`（[BuildCurd.php:624-627](../../app/admin/command/Curd/BuildCurd.php#L624-L627)）；自定义字段同理（[FieldRenderService.php:244-245](../../app/service/FieldRenderService.php#L244-L245)） |
| 后端 | `think\Validate` | **只有 `$modelValidate` / `validater()` 里写的规则才真正拦得住** |

由此得到两个必须知道的现状：

1. **自定义字段（`system_fields`）的 `rule` 串目前只用来生成前端 `lay-verify="required"`，后端没有等价的规则装配**；
   要做后端强制，在控制器 `add()`/`edit()` 里自己 `validate()`，
   或用现成 helper [field_rule_validate($rule, $table)](../../app/common/functions/field.php#L101-L111)
   把规则串转成 TP 规则（它还会给 `unique` 补上表名）——**该函数当前仓库里没有调用方，属于可直接取用的工具**。
2. 规则串的读写请用 [field.php](../../app/common/functions/field.php) 里的
   `field_rule_parse/name/has/toggle/merge/options/names_csv`，
   **禁止 `str_replace(',', '|', $rule)` 这种粗暴转换**——会破坏 `in:建议,投诉`、`between:1,30` 这类参数化规则内部的逗号。
   `system/Fields` 保存时用的就是 `field_rule_merge()` + `field_rule_set_regex()`
   （[Fields.php:105-108 / 193-196](../../app/admin/controller/system/Fields.php#L105-L108)）。

> 另有一个遗留函数 [getvalidate()](../../app/common/functions/validation.php#L7-L21)（拼 `validate="required:true"` 属性串），
> 全仓库无调用方，新代码不要用它。

## 八、错误提示语言

`Validate::maker()` 注入了 `lang`，但只有三种情况才会走语言包
（[Validate.php:2092-2097](../../vendor/topthink/think-validate/src/Validate.php#L2092-L2097)）：

1. `$message` 写成 `{%语言键%}` 形式；
2. `$message` 的字符串本身在语言包里有同名键；
3. 框架默认 `typeMsg`（如 `:attribute require`）在语言包里有对应词条。

而本仓库的 [app/lang/zh-cn.php](../../app/lang/zh-cn.php) **没有收录 think-validate 的 `typeMsg` 词条**，
所以不写 `$message` 时，用户看到的会是 `字段名 require` 这类原始英文模板。
**结论：验证器里一定要显式写 `$message`（或在规则数组里用三元组把中文提示带上）。**
