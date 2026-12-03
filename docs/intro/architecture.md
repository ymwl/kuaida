# 系统架构

## 分层视图

```text
浏览器
  │  HTTP
  ▼
public/*.php 或 根目录 *.php            入口脚本（绑定应用；决定 __MY_PUBLIC__）
  │
  ▼
think-multi-app（MultiApp::parseMultiApp）  按入口 name() 选定应用，导入该应用中间件
  │
  ├─ 全局路由 app/route/route.php（几乎为空）
  ├─ 应用路由 app/{app}/route/
  ▼
中间件   app/middleware.php（全局）+ app/{app}/middleware.php
  │        全局只有 LoadLangPack；SessionInit 在 admin/index/install 各自启用
  ▼
控制器   app/admin/controller/Common.php → AdminController → 业务控制器
  │        Common::initialize()：登录校验 → 权限节点校验 → viewInit() 注入 window.CONFIG
  ▼
服务层   app/admin/service/*、app/common/service/*、app/service/*
  ▼
模型层   app/admin/model/*（继承 app\common\model\TimeModel）
  ▼
数据层   think-orm → MySQL（前缀 ymwl_、fields_cache、InnoDB）
  │
  ▼
视图     app/admin/view/{控制器路径}/{操作}.html（layout/default.html 包裹）
  │
  ▼
前端     window.CONFIG → config-admin.js(RequireJS) → 控制器 JS → ea.listen()
```

## 一次后台请求的完整链路

以 `GET /admin.php/system.config/index` 为例：

1. `public/admin.php` 检查安装锁 → `$http->name('admin')->run()`；
2. 多应用解析：应用 = `admin`，控制器 = `system.Config`（`.` 表示子目录），方法 = `index`；
3. 中间件：`LoadLangPack`（全局）+ `SessionInit`（`app/admin/middleware.php`）；
4. `app\admin\controller\system\Config` 继承 `AdminController`，`Common::initialize()` 依次完成：
   - 取 `session('admin')`，为空则用 `remember_token` Cookie 自动登录（成功即轮换 token）；
   - 仍为空 → AJAX 请求返回 `code=-200` 带登录地址，非 AJAX 直接重定向登录页；
   - `define('CONTROLLER', ...)`、`define('ACTION', ...)`（均小写）；
   - 组装路径 `控制器/方法`（如 `system.config/index`），用 `CacheService::getAuthRuleId()` 查节点；非超管且节点存在但不在用户组 `rules` 里 → 报「无操作权限」；
   - 数据外泄类动作（默认 `export`）在**节点压根没配**时对非超管直接拒绝；
   - `cache('System')` 取站点配置（缺失则 `savecache('System')` 重建）；
   - POST 请求且当前路径有节点 → 写 `admin_log` 操作日志；
   - `viewInit()` 计算控制器 JS 路径并 `View::assign('config', [...])`。
5. 控制器 `index()`：`isAjax()` 分支走 `buildTableParames()` + `count/select`，返回 `{code:1,count,data}` JSON；否则 `$this->fetch()` 渲染模板。
6. 模板经 `app/admin/view/layout/default.html` 输出：`window.CONFIG`、layui、require.js、`config-admin.min.js`；
7. `config-admin.js` 末尾按 `CONFIG.AUTOLOAD_JS` 自动 `require([BASE_URL + CONFIG.CONTROLLER_JS_PATH])`，再 `eval('Controller.' + CONFIG.ACTION + '()')` 调用 `Controller.index()`；
8. `Controller.index()` 里 `ea.table.render({...})` 发起第 5 步的 AJAX 请求，最后一行 `ea.listen()` 扫描声明式控件。

## 控制器继承链

| 层 | 类 | 职责 |
|---|---|---|
| 1 | `app\BaseController` | 框架基类；`validate()`（支持 `场景` 语法）、`request` 注入；`use \think\addons\traits\Jump`（提供 `success/error/redirect`，配合 `config/jump.php` 的模板） |
| 2 | `app\admin\controller\Common` | 登录 + 权限（判定调 `AuthService::resolve()`，默认拒绝；`AuthService::PUBLIC_ACTIONS` 白名单在入口处理）+ 日志 + 视图初始化；`assignconfig()` |
| 3 | `app\common\controller\AdminController` | `use Curd` trait；`buildTableParames()`、`selectList()`、`validater()`、`checkPostRequest()`、`transformArray()`；属性 `$model/$sort/$allowModifyFields/$noExportFields/$selectWhere/$relationSearch/$layout` |
| 4 | 业务控制器 | 只写差异：属性声明 + 覆写方法 |

前台与接口对应：`app/common/controller/IndexController`（前台）、`app/common/controller/ApiController`（接口）。

## 扩展点（按优先级）

| 需求 | 正确扩展方式 | 不要做 |
|---|---|---|
| 加页面 / 加接口 | `app/admin/controller/` + `view/` + `public/static/admin/js/`；或命令行生成 | 改 `Common.php` 的初始化顺序 |
| 换上传存储 | `config/upload.php` 的 `upload_type`（`local/alioss/qnoss/txcos`） | 改 `vendor/` |
| 加全局函数 | `app/common/functions/*.php`（composer `files` 自动加载） | 在控制器里复制工具方法 |
| 加命令行 | `config/console.php` 注册；**当前只注册了 `Curd` 与 `Min`** | 以为 `menu`/`addon`/`api` 命令可直接跑 |
| 加事件钩子 | `app/event.php` + 插件 `Plugin.php` 公开方法 | 在框架代码里插 `if(插件名==…)` |
| 加 MCP 工具 | 插件根目录 `mcp_tools.php` 申报 + `app/mcp/McpToolRegistry.php` 装配（宿主自带工具加进注册器常量） | 修改 `vendor/ymwl/think8-mcp` |
| 跨域 / 请求改写 | `app/middleware.php`、`app/middleware/AllowCrossDomainMiddleware.php` | 在入口脚本加 `header()` |

## 关键运行时约定

| 约定 | 位置 | 说明 |
|---|---|---|
| 参数绑定来源 = `param` | `config/route.php:31` | `edit($id)` 的 `$id` 可以来自 POST；改成 `route` 会让一批现有控制器签名失效 |
| 伪静态后缀 `html` | `config/route.php`、`config/app.php` | 生成的 URL 形如 `/admin.php/system.config/index.html` |
| 控制器不要求 `Controller` 后缀 | `controller_suffix=false` | 文件 `Config.php`，节点路径 `system.config` |
| 空控制器 | 只有 `config/route.php:24` 一份（`empty_controller='Error'`） | 框架只读 route 配置；项目里没有 `Error.php`，控制器名写错一律 404。历史那个通用增删改的 `EmptyController.php` 已作为死代码删除，不要照它重建 |
| 会话 | `config/session.php`：`name=FHX_SESSID`、`type=file`、`expire=28800`、`path=runtime/session/` | 判断某路由有无 session，要看入口 `name()` 绑定 + 该应用 `middleware.php` |
| Cookie | `httponly=true`、`samesite=Lax`、`secure` 随 HTTPS 自动 | 跨站 iframe 场景带不上 session，见 [验证码](../fhx/captcha.md) |
| 模板 | `config/view.php`：`auto_rule=1`（小写下划线）、`view_depr=目录分隔符`、`tpl_cache=true` | `__MY_PUBLIC__` 等替换串在此定义 |
| 语言 | `config/app.php`：`default_lang=zh-cn`、`lang_switch_on=false` | 后台按控制器路径加载 `app/admin/lang/{lang}/{jsPath}.php`，前端通过 `/ajax/lang` 以 JSONP 形式取 |
| 异常 | `app/provider.php:4` 把 `think\exception\Handle` 绑定到 `app\exception\FhxExceptionHandle`（`config/app.php` 的 `exception_handle` 留空不起作用） | 业务异常用 `BusinessException` / `ValidationException` / `AuthenticationException`；`show_error_msg=0`（`config/app.php`）让非调试模式只回固定文案，异常详情只进日志 |
| 日志 | 文件日志在 `runtime/log`；数据库日志表 `admin_log` / `login_log` 按 `config/app.php` 的 `auto_clear_logs=365`（天，0 不清理）由 `Common::initialize()` 每自然日清理一次（内部用当天缓存标记节流） | 排障顺序：日志摘要 → 最近错误 → 关键日志 → 路由解释 → HTTP 探测 |

## 红线（架构层面不要碰）

1. `vendor/` 内框架包（含 `think8-addons`、`think8-mcp`）零改动；扩展一律走宿主 `config/` 与自定义类。
2. 入口脚本（`index.php` / `admin.php` / `api.php` / `think`）与 `config/` 目录，除非明确需求 + 说明风险，不改。
3. `composer.json` / `composer.lock` 不随手改，不执行 `composer update`。
4. `config/version.php` 的 `no`/`id`/`version`/`build` 影响在线升级比对。
5. 框架表 `admin`、`auth_*`、`config`、`addon*` 禁止清空。

## 事实来源

`public/admin.php`、`public/api.php`、`admin.php`、`config/app.php`、`config/route.php`、`config/session.php`、`config/cookie.php`、`config/view.php`、`config/jump.php`、`config/console.php`、`app/middleware.php`、`app/admin/middleware.php`、`app/admin/controller/Common.php`、`app/common/controller/AdminController.php`、`app/BaseController.php`、`public/static/config-admin.js`、`app/admin/view/layout/default.html`
