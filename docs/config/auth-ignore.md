# 权限与放行配置

本篇讲两件事：**后台请求怎么被鉴权**，以及**哪些情况下会被「放行」**。
放行本身不是配置项，而是三张表 + 一段判定代码共同决定的，所以排查「为什么他能进 / 为什么我进不去」必须一起看。

> 事实来源：[app/admin/controller/Common.php](../../app/admin/controller/Common.php)、
> [app/admin/service/AuthService.php](../../app/admin/service/AuthService.php)、
> [app/common/functions/security.php](../../app/common/functions/security.php)

## 一、三张表

| 表 | 关键列 | 说明 |
|---|---|---|
| `ymwl_auth_rule` | `href`（`控制器/操作`，小写、点号分层）、`title`、`pid`、`type`、`status`、`authopen`、`menustatus`、`icon`、`target`、`plugin`、`sort` | 一个节点 = 一个可授权的操作；`menustatus=1` 才出现在左侧菜单 |
| `ymwl_auth_group` | `id`、`pid`、`title`、`rules`（`auth_rule.id` 逗号串，超管为 `*`）、`status` | 组织架构；**`id=1` 被硬编码为超级管理组** |
| `ymwl_admin` | `admin_id`、`group_id`、`password`、`is_open`、`remember_token` | 主键是 `admin_id`，不是 `id` |

`href` 的写法与 URL 一致：多层控制器用**点号**分隔，例如 `system.config/index`、`auth.group/edit`。

## 二、判定顺序

`Common::initialize()`（每个后台请求都会跑）按顺序做五件事：

```
1  session('admin') 为空 → 用 cookie('remember_token') 免密登录（成功后轮换 token）
2  仍然为空           → AJAX 返回 code=-200 并要求登录；非 AJAX 直接 302 到 login/index
3  按 admin_id 回查 ymwl_admin：记录不存在或 is_open != 1
                      → 清 session + 免密 cookie，按未登录处理（删号 / 停用立即失效）
4  path = 控制器/操作，交给 AuthService::resolve()：一次取回 group_id、已勾选 rules、节点（id + authopen）
5  判定（AuthService::evaluate()）：超管放行；path 不在公共动作白名单时
     - 查不到节点                   → 「该操作未配置权限节点，非超级管理员不可访问」
     - 节点 authopen = 1 且 id 不在 rules 里 → 「您没有该操作权限」
     - 节点 authopen = 0            → 放行（管理员明确设成不校验）
```

判定实现只在 `AuthService::evaluate()` 一处：[Common::initialize()](../../app/admin/controller/Common.php) 调 `resolve()`，
`AuthService::checkPermission()` 与模板里的 `auth()` 都调 `can()`，最终都落到 `evaluate()`。

第 3 步是直查库、不走权限缓存：session 里存的是登录那一刻的快照，账号被删或被停用后旧会话本来会一直有效到过期，不能指望「删除时清过一次缓存」。多一次主键查询，换掉了这个口子。

**默认就是拒绝**：没登记节点的动作只有超管能用，非超管一律拦下——「后台没勾选就进不去」
落到代码上就是这一条。例外只有三处：超管、下面的公共动作白名单、节点 `authopen=0`。

之后：`$this->auto_record_log && $this->HrefId && isPost()` 会写一条 `admin_log`
（**只有配了节点且需要校验的 POST 才记录**，没节点的操作直接被拦，不留痕）。

### 公共动作白名单

`AuthService::PUBLIC_ACTIONS`（[AuthService.php:30](../../app/admin/service/AuthService.php#L30)）是全项目唯一一份白名单，
放的是页面本身就依赖的框架接口（上传、地区、拼音、首屏、退出等），既不适合做成可配置的权限项，也不能拦。
只写精确的「控制器/动作」，**不用通配符**——否则同一个控制器以后新增的危险方法会被顺带放行：

```
ajax/getregion、ajax/lang、ajax/initadmin、ajax/upload、ajax/uploadueditor、
ajax/pinyin、upfiles/md5check、upfiles/merge、
index/index、index/main、index/logout、index/language、general/profile
```

要加新的一条：**只改 `AuthService::PUBLIC_ACTIONS` 这一处**——`Common::$publicActions` 与
`app/common/command/AuthCheck.php` 都直接引用这个常量，不再需要手工同步第二份
（改完 `php think auth:check` 会按这个名单统计命中数）。

### 行内「快速修改」跟随「编辑」

列表页的状态开关、行内排序发的是 `控制器/modify`。它没有单独节点时会**按同一控制器的 `edit` 节点判定**：
`Common::initialize()` 把 `控制器/edit` 作为备用路径传给 `AuthService::resolve()`，主路径查不到节点才用备用。
快速修改本质就是编辑，不单独建节点，组管理员不用为一个开关多勾一次权限。

## 三、放行（不校验）的四种情形

| # | 情形 | 条件 | 影响范围 |
|---|---|---|---|
| 1 | 超级管理组 | `admin.group_id == 1` | 全后台，硬编码，无法关闭 |
| 2 | 公共动作白名单 | 动作在 `AuthService::PUBLIC_ACTIONS` 里 | 只有名单上那几条（上传、地区、首屏、退出…） |
| 3 | 节点关闭校验 | 节点存在且 `authopen = 0` | 管理员明确设成「不校验权限」，任何人都能进 |
| 4 | 未纳入鉴权的控制器 | 控制器不继承 `Common`（如 `Login`、`install/*`、`api` 的公开接口） | 登录页、安装向导天然免登录 |

视图里的 `auth('')` 传空串也会直接 `return 1`，等同于不判断——**别写空参数**。

> 旧版本是「节点不存在就放行」，靠 `$strictAuthActions = ['export']` 单独把导出反过来。
> 现在默认拒绝，`$strictAuthActions` 已删除；白名单只管「页面自带的框架接口」。

## 四、视图与前端怎么配合

模板里用 `auth()` 函数把权限结果写成 `data-auth-*` 属性（CURD 生成的 `index.html` 就是这么写的）：

```html
<table id="currentTable" class="layui-table layui-hide"
       data-auth-add="{:auth('crm.customer/add')}"
       data-auth-edit="{:auth('crm.customer/edit')}"
       data-auth-import="{:auth('crm.customer/import')}"
       data-auth-delete="{:auth('crm.customer/delete')}"
       lay-filter="currentTable">
```

`easy-admin.js` 的 [admin.checkAuth(node, elem)](../../public/static/plugs/easy-admin/easy-admin.js#L250-L255)
只判断该元素上 `data-auth-{node}` 是否**字符串 `'1'`**：

- 工具栏 `add / delete / export` 按钮、行内 `edit / delete`、自定义按钮的 `auth: 'xxx'` 都走它；
- 一个操作列只要**任意一个**按钮有权限就渲染该列。

所以：**前端隐藏按钮 ≠ 权限控制**，后端 `initialize()` 才是唯一关口。
自定义按钮要传 `auth` 字段，否则 `checkAuth(undefined)` 永远返回 `false`，按钮不显示。

`auth()` 的第二个参数 `$strict` **默认就是 `true`**（[security.php](../../app/common/functions/security.php)），
与后端拦截同口径：没建节点就返回 `0`，按钮跟着隐藏（`auth()` 内部直接调 `AuthService::can()`，不是另一份实现）。
写成 `auth('xxx', false)` 才会回到「没节点就当有权限」的旧行为——这种写法只用于历史模板，
新代码不要再用，否则会出现「按钮看得见、点了报无权限」。

## 五、`IS_SUPER_ADMIN` 是个坑

[Common.php viewInit](../../app/admin/controller/Common.php#L131) 里 `'IS_SUPER_ADMIN' => false` 是**写死的常量**，
不是当前登录者的真实身份。前端 `CONFIG.IS_SUPER_ADMIN` 恒为 `false`，
**不要拿它做判断**；需要区分身份请用 `data-auth-*` 属性或后端 `auth()`。

## 六、菜单与节点的关系

左侧菜单由 `auth_rule` 中 `menustatus=1 && status=1` 且**在当前用户 `rules` 里**的节点生成，
分层结构靠 `pid`。三个开关互相独立：

| 列 | 关掉之后的效果 |
|---|---|
| `status=0` | 菜单不显示（节点本身还在，鉴权仍按存在处理） |
| `menustatus=0` | 不显示菜单，但依然可以鉴权 —— 「只给按钮不给入口」就靠它 |
| `authopen=0` | 菜单照旧显示，鉴权跳过 |

`CURD --menu` 会自动插 4 条节点（`index / add / edit / delete`），其中 `index` 是 `menustatus=1` 的菜单项，
另外三条挂在它下面且 `menustatus=0`；**不会**创建 `export`、`import` 等节点，
这些动作要用就去「权限管理」手工补节点（没节点则只有超管能用）。
详见 [CURD 命令大全](../curd/command.md)。

写完代码先跑一次体检，比对着后台逐个点快：

```
php think auth:check         # 列出「网址能命中但没登记」的动作，以及代码里已没有的残留节点
php think auth:check --sync  # 按插件 menu.php 递归补齐插件节点（只插不覆盖）
```

### 权限管理本身的管辖范围

节点校验只管「能不能进这个页面」，进来之后能改哪些数据另有一套范围校验（非超管）：

| 操作 | 范围 |
|---|---|
| `auth.group/index`（部门列表） | 非超管只返回**自己所在组及其下级组**，不会列出整棵部门树 |
| `auth.group/add`（建组） | 只能把组建在自己所在组或下级组下面；父级下拉仍是全量，选错会被拦 |
| `auth.group/edit`（改组） | 只能改下级组；新父级也必须在自己分支内，且不能挂到自己的子孙下 |
| `auth.group/delete`（删组） | 只能删下级组；超管组 `id=1`、有下级组、**组里还有管理员**的组都不能删 |
| `auth.group/access`（授权页，`Group::access`；GET 渲染勾选树、POST 保存） | 打开与保存同口径：非超管只能看/改自己管辖的下级组，改 URL 里的 `id` 也看不到别人的授权情况；勾选的节点不能超出自己拥有的（祖先节点与 `authopen=0` 的节点除外） |
| `Rule::add/edit/order/state/tz/delete/clear`（节点配置，控制器 `auth/Rule.php`，表 `ymwl_auth_rule`） | 节点是全局配置、不属于任何组，**只允许超管** |
| `admin/index`、`Admin::add/edit/delete/state`（员工管理，表 `ymwl_admin`） | 列表按 `Admin::getViewAdminIds()` 只返回自己分支；增删改状态走同一方法 + `Curd::modifyPermissions()`，只能动自己视野内的管理员 |

越权统一回「无操作当前数据权限」；给下级组授了自己没有的节点时，提示「不能授予自己没有的权限：节点名」。
删组前必须先把组内员工调到别的部门：删掉后这些人的 `group_id` 指向不存在的组，登录进来只能看到公共动作页，
比直接拒绝更麻烦。节点配置类动作除 `clear` 外都已登记节点并只授给超管组，`clear` 未登记走默认拒绝；代码里的守卫是防将来把「权限管理」下放给组管理员时一步登天。

## 七、API / 前台应用的放行

| 应用 | 基类 | 鉴权 |
|---|---|---|
| `admin` | `AdminController extends Common` | 上面第二节全套 |
| `api` | `ApiController extends Common` | 复用同一套 `initialize()`；入口 `api.php` **不检查 `install.lock`** |
| `index` | `IndexController extends BaseController` | **不走**后台鉴权，登录态需自行判断 |
| `install` | `BaseController` | 只在入口 `public/install.php` + `install.lock` 层面拦截 |

中间件层面目前**没有任何全局放行/拦截**：

- `app/middleware.php` 只启用 `\app\common\middleware\LoadLangPack::class`（`SessionInit` 是注释掉的）；
- `app/admin/middleware.php` 只启用 `SessionInit`；
- `app/api/middleware.php` 全部注释，跨域中间件 `AllowCrossDomainMiddleware` 处于注释状态；
- `config/middleware.php` 的 `alias`、`priority` 都是空数组。

需要「按 URL 免登录」「统一跨域」时，请**新增中间件并在对应应用的 `middleware.php` 打开**；
只有「页面自带的框架接口」（上传、地区、首屏这类）才进 `AuthService::PUBLIC_ACTIONS`，
不要把业务动作塞进去——那样会把可配置的权限变成硬编码。

## 八、排查清单

| 现象 | 先查 |
|---|---|
| 提示「您没有该操作权限」 | `auth_group.rules` 是否含这个 `id`；节点是否被 `status=0` 关掉 |
| 提示「该操作未配置权限节点」 | 这个 `href` 在 `auth_rule` 里没有节点（默认拒绝）。要到「权限管理」补节点，或确认它属于页面自带的接口、该进 `AuthService::PUBLIC_ACTIONS` |
| 菜单不显示但能访问 | `menustatus=0` 或 `status=0` |
| 加了节点还是不生效 | 权限缓存统一在 `CacheService`：管理员权限快照 `admin_perm_*`（无标签，`clearAdminPermission` 删）+ 节点信息 `auth_rule_info_*`（带版本号，换版本即失效）。后端拦截与模板 `auth()` 读的是同一套；保存权限时会自动调 `clearAuthCache()` 重建，或直接清 `runtime/cache/fhx_` |
| 按钮在前端消失 | `data-auth-xxx` 是不是 `1`；自定义按钮有没有传 `auth` 字段 |
| 登录后跳回登录页 | session 驱动可写（`runtime/session/`）、`FHX_SESSID` cookie 是否被浏览器拦（`SameSite=Lax`）、`admin.is_open` |
| 401/-200 但页面是 iframe 内 | `easy-admin` 对 `code=-200` 会整页跳登录，先确认不是 `login/index` 被嵌套 |

## 九、下一节

- [静态资源配置](static.md)
- [权限节点与注解](../controller/annotation.md)
- [前端 auth 权限验证](../frontend/auth.md)
