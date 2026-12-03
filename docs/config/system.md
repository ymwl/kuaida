# 系统配置

符号象的配置分三层，**优先级从低到高**：

| 层 | 位置 | 谁能改 | 生效方式 |
|---|---|---|---|
| 环境层 | 根目录 `.env` | 运维 | 每次请求读取，改完即生效 |
| 文件层 | `config/*.php`、`app/admin/config.php` | 开发者 | 改完即生效（OPcache 需重载） |
| 数据层 | 数据库 `system_config` 表 | 后台管理员 | 写入后必须刷缓存 `savecache('System')` |

> 事实来源：[config/](../../config/)、[app/common/functions/cache.php](../../app/common/functions/cache.php)、
> [app/admin/controller/system/Config.php](../../app/admin/controller/system/Config.php)

## 一、`.env`

安装向导会自动写入两行密钥（**不要在文档、提交信息、对话里复制它们的值**）：

| 键 | 写入时机 | 用途 |
|---|---|---|
| `COOKIE_CRYPT_KEY` | 第 4 步生成数据库配置时，`rand_string(18)` | Cookie 加解密 |
| `APP_KEY` | 第 4 步结尾，`bin2hex(random_bytes(32))` | JWT 签名（HS256 需要 ≥32 字节） |
| `APP_DEBUG` | 手工维护 | 调试开关，影响面见下 |
| `APP_DEV` | 手工维护 | 开发模式开关，判定函数 `is_dev_mode()`（`app/common/functions/system.php`）；同时是「程序改自己」的总闸，见下 |
| `APP_HOST` | 后台「系统配置 → 站点地址」保存时写入 | 站点绝对地址，命令行/定时任务拼完整链接用，详见[第五节](#app-host) |
| `TRUSTED_PROXIES` | 手工维护，**可以不配** | 不配（默认）= 按代理头取访客地址，CDN / 反向代理后也能拿到真实 IP；配了就收紧为「只认这里列出的来源」，适合想严格防伪造的站点。逗号分隔，如 `127.0.0.1`（同机反代）；注意收紧后取值必须与代理出口地址一致，写错会让日志里全是代理节点地址 |
| — | — | **第三方接口密钥（AI、短信、支付）不放在这里**：站点根被当作网站根时 `.env` 可被直接下载，密钥请填后台插件设置或配置表 |

`config/database.php` 的所有连接参数都写成 `Env::get('database.hostname', '<安装时落下的字面量>')`，
所以在 `.env` 里加一段即可覆盖，**不必改 `config/`**（红线也禁止随手改）：

```ini
[DATABASE]
HOSTNAME = 127.0.0.1
DATABASE = your_db
USERNAME = your_user
PASSWORD = your_pass
HOSTPORT = 3306
PREFIX   = ymwl_
CHARSET  = utf8mb4
```

### `APP_DEBUG` 的连带效果

| 打开调试 | 表现 | 代码位置 |
|---|---|---|
| SQL 监听 | `trigger_sql=true`，日志里能看到每条 SQL | [config/database.php:56](../../config/database.php#L56) |
| 静态资源不缓存 | `admin/ajax` 返回 JS 时不设 30 天缓存头 | [Admin/Ajax.php:28](../../app/admin/controller/Ajax.php#L28) |
| 版本号变成时间戳 | `CONFIG.VERSION = time()`，强制浏览器刷新 JS | [Common.php:134](../../app/admin/controller/Common.php#L134) |
| 模板路径注释 | 页面顶部注入 `<!--当前页面的模板文件是：…-->` | [AdminController::fetch](../../app/common/controller/AdminController.php#L105) |
| 异常暴露细节 | 报错带文件行号；关闭时只回 `系统繁忙，请稍后再试` | [FhxExceptionHandle.php:21](../../app/exception/FhxExceptionHandle.php#L21) |

**生产环境必须 `APP_DEBUG = false`**，否则会泄漏路径与 SQL。

### `APP_DEV` 的连带效果（生产必须为 0）

| 打开开发模式（`APP_DEV=1`） | 关闭时的表现 | 代码位置 |
|---|---|---|
| 高级表单类型可选（`video/color/json/popup_selection` 等） | 字段管理里只列常用控件 | [system/Fields.php](../../app/admin/controller/system/Fields.php#L266-L275) |
| 模型管理列表显示「生成页面」按钮 | 按钮不显示，直接访问也只返回「仅在开发模式开放」 | [system/models/index.html](../../app/admin/view/system/models/index.html)、[Models.php](../../app/admin/controller/system/Models.php#L192-L220) |
| AI 改代码、建表、改表、生成 CRUD、注册菜单、清空数据表工具可用 | 这几个写工具不进 MCP 工具清单，站内助手也不装配 | [McpToolRegistry.php](../../app/mcp/McpToolRegistry.php)（宿主常驻，按 `WRITE_TOOLS` 剔除）；站内助手的服务类由插件提供，随插件安装写入 |
| MCP 的 `run_php` / `execute_sql` 可用 | 两个工具仍留在清单里，但调用时返回「工具已被配置禁用」 | [config/mcp.php](../../config/mcp.php) 的 `security` 段取值就是 `is_dev_mode()`，判断在 `RunPhpTool` / `ExecuteSqlTool` 内部 |

判定函数是 `is_dev_mode()`（`app/common/functions/system.php`）：只认 `.env` 的 `APP_DEV`，`1`/`true`/`on` 视为开发模式，其余一律关闭；写操作处（AI 改代码 / 建模 / 清表、模型管理「生成页面」）也直接调它。不看「谁登录了」。原因是这些操作改的是服务器上的源码与表结构，被提示注入或越权账号利用一次就是整站级损失。各写服务（改代码、建模、清表、生成页面）在 plan 阶段还会各拒一次，防止配置缓存固化了旧工具清单、或有人绕过界面直接调服务。改完 `.env` 刷新页面即生效，不需要清缓存。

## 二、`config/` 文件速查

| 文件 | 关键项 | 说明 |
|---|---|---|
| `app.php` | `default_app='admin'`、`with_route=true`、`pageSize=15`、`sys_name`、`auto_clear_logs=365`、`max_admin_num=0`、`default_filter='trim'`、`show_error_msg=0` | 后 4 项是本项目自定义键，用 `config('app.xxx')` 读；`show_error_msg=0` 时非调试模式只回 `error_message` 的固定文案，改成 `1` 会把异常原文（SQL 报错、表名、路径）直接吐给浏览器 |
| `route.php` | `url_lazy_route=true`、`empty_controller='Error'`、`action_bind_param='param'`、`url_html_suffix='html'` | `action_bind_param='param'` 让 POST 参数能绑定到 `edit($id)` 形参，**不要改回 `false`** |
| `view.php` | `auto_rule=1`、`tpl_cache=true`、`tpl_start/tpl_end` 定界符、`__MY_PUBLIC__` 常量替换 | 模板改了不生效先关 `tpl_cache` 或清 `runtime/admin/temp` |
| `database.php` | 见上节；`fields_cache=true` | 字段缓存由 think-orm 写进应用缓存池（键 `主机_端口|库名.表名`），**不是** `runtime/schema/`；后台「字段管理」增/删/改字段、「模型管理」建表/删表/同步表结构会自动按表处理字段缓存，直接用 SQL 改表才需清一次 |
| `session.php` | `FHX_SESSID`、`type=file`、`runtime/session/`、有效期 8 小时 | |
| `cookie.php` | 域名、路径、`SameSite=Lax`、加密密钥取 `COOKIE_CRYPT_KEY` | |
| `upload.php` | `upload_type=local`、扩展名/体积/MIME 白名单、4 个云存储占位 | 详见 [静态资源配置](static.md) |
| `paginate.php` | 分页渲染类与每页条数 | 后台列表默认走 `CONFIG.ADMINPAGESIZE` |
| `regex.php` | 验证器可复用的正则 | `validate()` 规则里写 `regex_field` 之类 |
| `jump.php` | 成功/失败都指向 `app/common/tpl/dispatch_jump.tpl` | `$this->success/error` 的跳转模板 |
| `log.php` | 通道 `file`，按日切分 | 排障先看 `runtime/admin/log` |
| `cache.php` | 默认 `file`，前缀 `fhx_` | 缓存文件在 `runtime/cache/fhx_/` |
| `lang.php` | 开启多语言、`zh-cn` 默认 | 文案函数 `fy()` 的后台 |
| `captcha.php` | `fontSize=60`、`length=4` | 见 [验证码统一出口](../fhx/captcha.md) |
| `version.php` | `no` / `id` / `name` / `version` / `build` | 单行返回数组；**已无 `secret` 键**（全仓无代码读 `VERSION_SECRET`，见 [压缩构建](../fhx/build.md) 第三节）。`version` 是静态资源缓存指纹，发版要升 |
| `addons.php` | `autoload` / `hooks.enabled` / `hooks.disabled` / `route` / `service` | 由插件框架自动生成与维护，见 [插件使用](../addons/use.md)；**目录里没有的插件也会留在钩子数组里**，属正常残留 |
| `mcp.php` | `tools`（内置工具开关）/ `custom_tools` / `in_site_tools` / `probe` / `logs` / `commands.forbidden` / `security` | 见 [AI 助手与 MCP 工具](../fhx/ai-mcp.md) |
| `middleware.php`、`provider.php` | 全局中间件、容器绑定 | **异常处理通过 `provider.php` 绑定**，不是 `app.php` 的 `exception_handle`（该项留空） |
| `app/admin/config.php` | `pathinfo_depr='/'` | 应用级覆盖，只这一项 |

> 空控制器只在 `config/route.php` 一处配置（`empty_controller='Error'`）。`config/app.php` 里**不要**再写这一项：
> 框架的 Route 类只读 route 配置（含默认值与合并逻辑），写在 app.php 不会生效，反而会让人以为另有一个空控制器在干活。
> 项目里没有 `Error.php`，所以控制器名写错时直接 404。

## 三、数据层：后台「系统配置」

### 表结构

`ymwl_system_config`（唯一索引在 `field` 上）：

| 列 | 作用 |
|---|---|
| `name` | 变量名称（界面上的标题） |
| `field` | **变量名，代码里用它取值**，正则 `[a-zA-Z]\w*` |
| `identification` | 分组标识，关联 `system_config_group.identification` |
| `value` | 变量值（真正生效的就是这个） |
| `describe` | 说明，渲染成字段下方的提示 |
| `formtype` | 控件类型，默认 `input` |
| `option` | 选项串，格式 `0:关闭,1:开启` |
| `grid` | 布局类名，如 `layui-col-md6`（一行两列） |
| `sort` | 组内排序，默认 100 |
| `status` | `0` 的配置不进缓存，等于对代码不可见 |
| `issystem` | `1` 时禁止在列表页删除（[Config::delete](../../app/admin/controller/system/Config.php#L217-L233)） |

`ymwl_system_config_group`：`name` + `identification`（两个都是唯一索引），一个分组 = 配置页的一个 Tab。初始只有一条 `基础配置 / basic`。

### `formtype` 的 15 种取值

在 [system/Config.php:29-45](../../app/admin/controller/system/Config.php#L29-L45) 里硬编码：

```
input textarea password file files image images radio checkbox select editor switch datetime date time
```

渲染由 [FieldRenderService::formHtml()](../../app/service/FieldRenderService.php) 统一完成，
与「模型字段」「自定义字段」共用同一套规则，详见 [自定义字段渲染](../fhx/fields.md)。

### 读取与写入

```php
// 读（推荐：单键取值，不存在或值为空串时返回默认值；同一请求内只读一次缓存）
$siteAbbr = setting('site_abbr', '符号象');

// 读（推荐：批量，不存在会自动重建）
$system = getsavecache('System');
echo $system['site_abbr'];

// 读（不重建，可能拿到空数组）
$system = cache('System');      // 控制器里一般先取这个，为空再 savecache

// 写之后必须刷
Db::name('system_config')->where('field', 'site_abbr')->update(['value' => '新站名']);
savecache('System');
```

保存入口 [system/Config::config()](../../app/admin/controller/system/Config.php#L144-L189) 的两条约束：

- **白名单**：只更新 `identification` 等于当前分组且 `status=1` 的配置项，POST 里多带或不匹配的键名直接丢弃，全部不命中则报「没有需要保存的配置项」；
- **秘钥校验**：`license_key` 只属于 `basic` 分组，非空检查与在线验证只在保存 `basic` 时执行，新增分组不会被它拦住。

控制器基类已经在 `viewInit()` 里把整份配置注入视图，模板直接可用：

```html
<title>{$system.name|default='符号象'}</title>
```

前端 JS 也能读到部分注入值（`CONFIG.ADMINPAGESIZE` 来自 `system.admin_pagesize`），
见 [必看基础信息](../frontend/basics.md)。

### 读写入口的区别

| 调用 | 行为 |
|---|---|
| `savecache('System')` | 重建 `field => value` 数组并写入带 `system` 标签的缓存，**返回该数组** |
| `cache('System')` | 只读，未命中返回 `null` |
| `getsavecache('System')` | 读，未命中自动 `savecache`（后台控制器基类与登录页就用这一行） |
| `setting('key', $default)` | 单键读取，值为空字符串也返回 `$default`；请求内静态快照，写配置后同请求要读新值请用 `savecache('System')` 的返回值 |
| `\app\common\service\CacheService::getSystemConfig()` | 面向对象封装，内部同样走 `getsavecache('System')`，**没有独立 key 与 TTL**；`clearSystemConfig()` 等于重建该缓存 |

整个应用只有 `System` 一个缓存键（带 `system` 标签、不带 TTL），保存处只要调一次 `savecache('System')` 全局即生效。

同一函数还支持 `'Module'` / `'Field'`（需传 `moduleid`）/ `'cm'` / 任意表名，全部打 `system` 标签；
清缓存时按标签批量删即可。

## 四、加一个配置项的标准做法

**方式 A（推荐，走界面）**：后台「系统配置 → 变量配置」新增，填 `变量名称 / 变量名 / 分组 / 表单类型 / 选项 / 布局`，保存后自动 `savecache('System')`。

**方式 B（走 SQL，需两段式确认）**：

```sql
INSERT INTO `ymwl_system_config`
  (`name`,`field`,`identification`,`value`,`describe`,`sort`,`create_time`,`update_time`,`formtype`,`status`,`option`,`grid`,`issystem`)
VALUES ('客服微信','kefu_wechat','basic','','显示在前台右下角',100,UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),'input',1,'','layui-col-md6',0);
```

插入后**必须**执行一次 `savecache('System')`（或后台随便保存一次配置），否则 `cache('System')` 里查不到新键。

回滚：`DELETE FROM ymwl_system_config WHERE field='kefu_wechat';` + 刷缓存。

<a id="app-host"></a>
## 五、站点地址 `app_host`（后台可改，落到 `.env`）

框架 [config/app.php:22](../../config/app.php#L22) 的 `app_host` 来自 `Env::get('app.host')`，
而 [Env::get](../../vendor/topthink/framework/src/think/Env.php#L70) 会先把 `app.host` 转成 `APP_HOST` 再查，
所以 `.env` 里**顶层写 `APP_HOST = https://www.example.com`** 就生效（不必写 `[APP]` 段）。
命令行、定时任务、插件命令没有网页请求的 Host 上下文，拼完整地址时会得到 `http:///xxx`，因此这一项必须能在后台维护。

| 环节 | 位置 | 说明 |
|---|---|---|
| 表单 | 后台「系统配置 → 基础配置 → 站点地址」，`field=app_host` | 留空 = 不设置 |
| 保存校验 | [system/Config::normalizeAppHost()](../../app/admin/controller/system/Config.php#L253-L267) | 补协议、去尾斜杠，只接受 `scheme://host[:port]`，带路径直接报错 |
| 落盘 | [system/Config::config()](../../app/admin/controller/system/Config.php#L164-L167) 调用 [env_save()](../../app/common/functions/env.php#L18) | 只改 `.env` 里 `APP_HOST` 那一行，其余内容原样保留（含 BOM 与换行风格） |
| 回显 | [system/Config::config()](../../app/admin/controller/system/Config.php#L188) | 以 `config('app.app_host')`（即 `.env`）为准，库里的 `value` 只是上一次保存的备份 |
| 读取方 | `config('app.app_host')` | 需要在后台或命令行拼完整域名的地方都读它，不要自己用请求 Host 拼 |

生效方式：保存后**下一个请求**读 `.env` 即生效，不需要启动监听，也不需要刷缓存。

写入失败（`.env` 不可写、磁盘已满）会直接报错并中断保存，**不会出现「界面显示已保存、实际没生效」**；
Linux 服务器需保证 Web 运行用户对项目根 `.env` 有写权限。

两条容易踩的坑：

- 本项只对**主动读 `config('app.app_host')`** 的代码生效。框架自带的 `url($path, [], false, true)`
  不读它，命令行下仍然生成 `http:///xxx`，需要调用方传完整地址或先用 `request()->setHost()` 注入 host。
- 站点是 https 就必须写 `https://`，这一项不会根据请求自动纠正协议。

回滚：删掉 `.env` 里的 `APP_HOST` 那一行（或在后台把站点地址清空再保存一次）。

## 六、下一节

- [权限与放行配置](auth-ignore.md)
- [静态资源配置](static.md)
