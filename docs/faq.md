# 常见问题

> 用法：先在 **〇 症状速查表** 里找最像的一行，跳到对应小节；每条都给出「判据」（一眼确认或排除的方法）
> 与权威章节链接。**本篇只写按当前代码核实过的内容**，未列出的现象请按第七节顺序取证，不要猜。
>
> 事实来源（本篇新增核实部分）：
> [app/admin/command/Curd/BuildCurd.php](../app/admin/command/Curd/BuildCurd.php#L1581-L1589)、
> [app/admin/command/Curd/templates/controller/indexMethod.code](../app/admin/command/Curd/templates/controller/indexMethod.code#L24)、
> [vendor/ymwl/think8-addons/src/addons/Route.php](../vendor/ymwl/think8-addons/src/addons/Route.php#L29-L82)、
> [vendor/ymwl/think8-addons/src/addons/Service.php](../vendor/ymwl/think8-addons/src/addons/Service.php#L161-L183)、
> [vendor/ymwl/think8-addons/src/helper.php](../vendor/ymwl/think8-addons/src/helper.php#L170-L190)、
> [app/admin/service/AddonLifecycle.php](../app/admin/service/AddonLifecycle.php#L1187-L1195),
> [config/view.php](../config/view.php#L5-L31)、[config/log.php](../config/log.php)、
> [public/admin.php](../public/admin.php) / [public/index.php](../public/index.php) 等入口脚本。

## 〇、症状速查表

| 症状 | 一句话结论 | 跳转 |
|---|---|---|
| 打开后台被跳回 `/install.php` | `config/install.lock` 不存在 | 1.1 |
| `/install.php` 显示「系统已安装」 | 同一把锁反过来锁住安装入口 | 1.2 |
| 除首页外所有 URL 都 404 | 站点根没指到 `public/`，或缺伪静态 | 1.3 |
| CSS/JS 全 404，路径里多一截 `/public` | `__MY_PUBLIC__` 由入口是否定义 `IS_ROOT_ACCESS` 决定 | 1.4 |
| `create_time` 生成的不是日期框 | CURD 字段名判断是**前缀**匹配 | 2.2 |
| 生成的列表页表格拿不到数据 | 模板返回 `code=0`，前端强制 `statusCode=1` | 2.1 |
| 开关字段在表单里退化成文本框 | 没有 `switch.code` 模板 | 2.3 |
| 改了 JS/CSS 页面没变化 | 只引 `.min`（开发模式下 `public.css` 例外）+ `VERSION` 指纹 + 业务 JS 不压缩 | 3.1 |
| 富文本上传返回 `No direct script access allowed` | 入口未定义 `IS_ROOT_ACCESS` | 3.4 |
| 富文本上传的文件进了附件库吗 | 图片/涂鸦/视频/附件四个动作都登记 `system_uploadfile` | 3.5 |
| 导出按钮不出现 / 点了没反应 | 权限 + `export_url` 双条件；`window.open` 被拦截 | 4.1、4.2 |
| 插件页面 404「addon controller xxx not found」 | 该 404 会掩盖真实异常 | 5.1 |
| 从后台（`admin` 应用）访问 `/addons/...` 必 404 | 插件路由只允许 `index` 应用 | 5.2 |
| 装了插件但钩子不生效 | `info.json` 的 `install` / `status` 不同时为 1（v1.2.7 起停用即不注册钩子） | 5.3 |
| 直接改库后插件配置还是旧值 | `addon_config_{name}` 永久缓存（仅建过该表时；本仓走纯文件模式） | 5.4 |
| 插件设置页某些项只能看不能改 | 模板只有 `string` / `array` 两个可编辑分支 | 5.5 |
| `php think mcp:serve` 说未知命令 | `vendor/services.php` 里没有该服务 | 6.1 |
| MCP 少了一个工具 | `config/mcp.php` 的 `tools` 缺键 = 静默不注册 | 6.2 |
| `php think min` 报「压缩失败」而不是「缺依赖」 | 两类资源的依赖检测方式不对称 | [压缩构建](fhx/build.md) 第 1.3 节 |
| 旧浏览器里整页 JS 失效、报错不带行号 | 尾逗号 / 保留字属性 / ES6 | [ES5 红线](fhx/es5.md) |
| 怕守 ES5 约会影响新浏览器 | 不会，两者等价；但也不要反向削现代接口 | [ES5 红线](fhx/es5.md) 第 1.1 节 |
| 改了 `.html` 模板没生效 | 编译缓存按 mtime 自失效；先查“改对了文件吗”，再查“view_path 被插件切走” | 3.2 |
| 模板里 `<?php ?>` 块报 `ParseError` | `tpl_replace_string` 是**编译期全文替换** | 3.3 |
| 验证码永远校验不过 | 一次性 + Session 通道；`api` 应用没开 Session | 3.6 |

## 一、安装与部署

### 1.1 访问后台被跳回 `/install.php`

**判据**：`Test-Path config\install.lock`。

`public/admin.php:11`、`public/index.php:7` 都在 bootstrap 之前先查这把锁，文件不在就直接
`header("location:/install.php")`。安装最后一步（`app/install/controller/Index.php:338`）才 `@touch` 它。

**注意**：`@touch` 意味着**目录不可写时安装会「成功」但锁没落地**，下次访问又被弹回安装页——
先确认 `config/` 可写。

### 1.2 想重装，但 `/install.php` 说「系统已安装，请勿重复安装！」

`public/install.php:6` 的逻辑与 1.1 相反：锁存在就 `exit`。删掉 `config/install.lock` 即可进入安装向导，
但**这会重新建表/覆盖数据**——属于破坏性操作，先备份数据库再动（红线：不对未备份的库执行 DDL）。

### 1.3 除首页外所有 URL 都 404

按顺序判：

1. **站点根有没有指到 `public/`**？指到项目根时 `/admin.php` 走的是根入口（行为不同，见 1.4 与 3.4）；
2. 伪静态是否生效：Apache 直接用仓库自带的 `.htaccess` 与 `public/.htaccess`；nginx / IIS 把同名模板
   `htaccess-nginx` / `htaccess-iis`（根目录与 `public/` 各一套）改成站点实际读取的名字再用；
   站点配置文件（如 `nginx.conf`）属部署环境自身的东西，不随仓库分发；
3. 用 `index.php?s=` 兼容模式访问一下：能通 = 重写问题，不能通 = 路由/应用问题。

### 1.4 CSS/JS 全 404，URL 里多了一截 `/public`

**根因**：[config/view.php:5](../config/view.php#L5)

```php
define('__MY_PUBLIC__', defined('IS_ROOT_ACCESS') && IS_ROOT_ACCESS ? '/public' : '');
```

所有入口都会定义 `IS_ROOT_ACCESS`，区别只在值：

| 入口 | `IS_ROOT_ACCESS` | 结果 `__MY_PUBLIC__` |
|---|---|---|
| 根目录 `index.php` / `admin.php` / `api.php` / `install.php` | `define(..., true)` | `/public` |
| `public/index.php` / `admin.php` / `api.php` / `install.php` | `define(..., false)` | `''` |

所以：**站点根指 `public/` 时前缀为空**（正确），**指到项目根时前缀是 `/public`**。
两种部署各自自洽，混用（例如根指 `public/` 却用根入口的 URL 形态）就会出现资源 404。

旧写法 `defined('IS_ROOT_ACCESS') ? ...` 只判「有没有定义」，而 `public/` 下入口把它定义为 `false`
也会拼出 `/public` 前缀，导致 CSS/JS 全 404；2026-12-03 已改为同时判值。
详见 [静态资源配置](config/static.md)。

### 1.5 建表/建模到底写不写 `ymwl_` 前缀

`config/database.php:39` 是 `Env::get('database.prefix', 'ymwl_')`——前缀由框架拼接。
**代码与建模工具里一律写不带前缀的表名**（`crm_customer`），落库自动变成 `ymwl_crm_customer`；
手写 SQL 时需要自己补前缀。规范见 [数据库规范](intro/db-spec.md)。

## 二、CURD 生成

### 2.1 生成的列表页表格空白 / 提示接口异常

**判据**：看生成的控制器 `index()` 返回数组里的 `code`。

- 模板写死 `'code' => 0`（[indexMethod.code:24](../app/admin/command/Curd/templates/controller/indexMethod.code#L24)）；
- 前端把成功状态码**强制**为 1：[easy-admin.js:468](../public/static/plugs/easy-admin/easy-admin.js#L468)
  `options.response = $.extend({}, options.response, {statusCode: 1});`（注释里写明「与后端
  `BaseController::success` 保持一致」），取值逻辑见同文件 [274-306 行](../public/static/plugs/easy-admin/easy-admin.js#L274-L306)。

两种处置：把生成的 `0` 改成 `1`，或**直接用 `Curd` trait 的 `index()`**（它本来就返回 `code=1`）。
后者更省事，见 [CURD trait 提供的方法](controller/curd-trait.md)。

### 2.2 `create_time` 生出来是普通文本框，不是日期控件

**反直觉但已核实**：判定函数叫「后缀」，实现是**前缀**匹配
（[BuildCurd.php:1581-1589](../app/admin/command/Curd/BuildCurd.php#L1581-L1589)）：

```php
protected function checkContain($string, $array)
{
    foreach ($array as $vo) {
        if (substr($string, 0, strlen($vo)) === $vo) {   // 取的是头部，不是尾部
```

所以 `$dateFieldSuffix = ['time','date']`（[180 行](../app/admin/command/Curd/BuildCurd.php#L180)）
只能命中 `time_*` / `date_*` 这类**开头**的字段名，`create_time`、`update_time` 一律落回普通输入框。
`image` / `logo` / `photo` / `icon` 同理。

**可靠做法**：在字段注释里显式声明 `{formType}`——注释声明的优先级高于名称推断。
另注意 `ignoreFields` 只有 `['update_time','delete_time']`（[210 行](../app/admin/command/Curd/BuildCurd.php#L210)）。
注释规范见 [表结构与字段注释规范](curd/table-spec.md)。

### 2.3 开关字段在新增/编辑表单里是文本框

`templates/view/module/` 下实际只有
`checkbox / checkboxInput / date / editor / file / files / image / images / input / option / radio / radioInput / select / textarea`
共 14 个模板，**没有 `switch.code`** → `formType=switch` 的字段在表单侧退化为文本输入；
列表侧仍会生成可点击切换的开关模板（现为 `ea.table["switch"]` 方括号形式），带 `define` 时还会生成 `getXxxList()`。

要表单里出现开关，只能在生成的 `form.html` 里手工补 radio/checkbox 结构。

### 2.4 生成的 JS 天生带 ES5 违规（源头已修，存量仍在）

历史上 `templates/static/js.code` 的 [11 行](../app/admin/command/Curd/templates/static/js.code#L11)
与 [41 行](../app/admin/command/Curd/templates/static/js.code#L41) 各有一处对象尾逗号，
`BuildCurd.php` 的 [1455 / 1457 / 1460 行](../app/admin/command/Curd/BuildCurd.php#L1455-L1460)
生成 `templet: ea.table.switch`（保留字点号）。**这三处已于 2026-11-10 修复**，
新生成的文件不再带违规；但**已生成的文件不会自动回改**，存量需手工清。

> 另外两个容易误判的点：生成器最后一列带的**数组**尾逗号（[BuildCurd.php:1506](../app/admin/command/Curd/BuildCurd.php#L1506)）
> 实测在 JScript 5.8 下**不致命**，不必改；而 `buildAdminJS` 清单外的业务控制器 JS 根本不走压缩，
> 没有任何环节会替你洗白。先判致命/非致命再动手，详见
> [ES5 / IE8 语法红线](fhx/es5.md) 第 2.1 与 5.4 节。

## 三、前端与模板

### 3.1 改了 JS/CSS 页面还是老的

**四步判断**（顺序不能颠倒）：

1. 改的是不是 `php think min` 清单里的 16 JS / 5 CSS？是 → 必须重跑压缩（模板与 RequireJS paths **只引 `.min`**；唯一例外是开发模式下的后台全局样式 `public.css`，改完刷新即生效）；
2. 产物时间戳是否新于源文件？
3. 生产环境 `APP_DEBUG=false` 时 `CONFIG.VERSION` 是固定值（`config/version.php` 的 `version`），
   RequireJS 靠 `urlArgs: "v=" + CONFIG.VERSION` 做指纹 → 不升版本号就一直命中缓存；
   `APP_DEBUG=true` 时它是 `time()`，所以「本地正常、线上旧」几乎总是缓存；
4. 改的是 `public/static/admin/js/**`（业务控制器 JS）→ **不压缩**，只需处理缓存。

完整流程与命令见 [压缩构建](fhx/build.md) 第二节。

### 3.2 改了 `.html` 模板没生效

**先纠正一个常见误解**：模板编译缓存**自带 mtime 失效**，正常情况下改完刷新就生效，不需要清缓存。
判据在 [think-template/src/Template.php:339-373](../vendor/topthink/think-template/src/Template.php#L339-L373)：
缓存文件第一行注释里存着「所有被解析模板/Include 文件 ⇒ 编译时 mtime」，逐个比对
`filemtime($path) > $time` 就判定过期（宿主 `config/view.php:33` 的 `tpl_cache => true` 只影响是否启用缓存文件）。

所以真没生效时，按这三条查：

1. **改的是不是真正被解析到的那个模板**：`auto_rule = 1`（小写 + 下划线），
   `Index::addForm()` 找的是 `view/index/add_form.html` 而不是 `view/Index/addForm.html`；
   `view_dir_name`、`view_suffix` 也都在 [config/view.php](../config/view.php#L9-L16)。
2. **视图根目录被切走了**：插件路由执行前会把 `view.view_path` 改成插件自己的 `view/`
   （[Route.php:70-72](../vendor/ymwl/think8-addons/src/addons/Route.php#L70-L72)），
   此时改宿主 `app/*/view/` 下的同名模板不会有任何效果。
3. **文件 mtime 比缓存旧**：从 zip / 备份恢复模板是最典型的场景——恢复出来的文件时间戳早于编译产物，
   `filemtime() > $time` 不成立，缓存就被认为有效。这时才需要手工删 `runtime/{应用}/temp/` 下的编译产物
   （本仓库磁盘上就有 `runtime/admin/temp/*.php`，删这些文件不影响数据）。

### 3.3 模板里 `<?php ?>` 块报 `ParseError`（如 `unexpected token "."`）

[config/view.php:25-31](../config/view.php#L25-L31) 的 `tpl_replace_string`
（`__MY_PUBLIC__`、`__ADMIN__`、`__LAYUI__`、`__HOME__`、`__MOBILE__`）是**编译期纯字符串替换**，
作用范围是模板全文——**包括 `<?php ?>` 代码块内部和注释**。在 PHP 块里写这些占位常量名，
会被替换成它的值（`__MY_PUBLIC__` 在 `public/` 入口下是空串），生成 `'' . '/static/…'` 这类非法 PHP。

**处置**：PHP 块里不要放占位常量；以 `/` 开头的路径交给运行期的 `attrUrl()` 补前缀，
或动态拼接常量名规避替换。

### 3.4 富文本的图片/附件上传返回 `No direct script access allowed`

**根因链**（已在多处核实，此处给最短判据）：

- `Ajax::uploadUeditor()` 只把 `config` / 远程抓图交给
  `require …/public/static/ueditor/php/controller.php`
  （[Ajax.php:182-201](../app/admin/controller/Ajax.php#L182-L201)），四个上传动作已改走 `UploadService`，
  `listimage` / `listfile` 已停用（直接返回空列表）；
- 该文件第 2 行是 `defined('IS_ROOT_ACCESS') OR exit('No direct script access allowed');`，
  只判「有没有定义」，不看值；
- 仓库自带的八个入口全部已定义（根目录入口 `true`、`public/` 下入口 `false`），
  所以**自带入口不会触发这条报错**；只有自建入口漏写 `define` 时才会出现，
  且只影响 `config` / 远程抓图，四个上传动作不受影响。

出现时按站点根是否指向 `public/` 补一行 `define('IS_ROOT_ACCESS', false);`（根指 `public/`）
或 `true`（根指项目根）。旧版 `public/` 下入口曾漏定义该常量导致整条链路不可用，
2026-12-03 已统一补齐，详见 [富文本编辑器](frontend/editor.md) 第六节。

### 3.5 富文本里上传的文件，附件管理能看到吗

能。UEditor 的四个上传动作（图片 / 涂鸦 / 视频 / 附件）已接入框架的 `UploadService`：与后台普通上传
同一套白名单与大小（`config/upload.php`）、按来源 `ueditor` 分目录存储（`/upload/ueditor/images|attach/{Ymd}/`）、
登记 `system_uploadfile`，同内容直接秒传，涂鸦（base64）同样登记。

仍不进附件管理的是 `config` / 远程抓图：前者不产生文件，抓图仍走 UEditor 原生 `action_crawler.php`，
文件落在 `/upload/ueditor/image/`、不登记。编辑器里的「在线管理 / 在线附件 / 在线视频」三个列表页
已于 2026-12-04 移除（这三页只列旧目录、看不到新文件），接口也直接返回空列表。
对比表见 [富文本编辑器](frontend/editor.md) 第六节。

### 3.6 验证码永远校验不过

先分清是哪条通道（两条通道的存储与校验完全不同，见 [验证码统一出口](fhx/captcha.md) 第一节）：

| 现象 | 原因 |
|---|---|
| 提交失败后重新提交就报验证码错 | 校验是**一次性**的，成功即删；失败回调里必须重新拉图 |
| 从来没对过一次（后台/前台页） | Session 没起来或 Cookie 没带上；`config/cookie.php` 的 `samesite=Lax` 会影响跨域 iframe 场景 |
| 在 `api` 应用里用 `captcha_check()` 永远 false | `app/api/middleware.php` 里 `SessionInit` 是**注释掉的**，Session 只在单请求内存在 → 必须用 `sid` + `checkCaptcha()` 通道 |
| 以为 30 分钟过期，实际… | `Captcha::$expire=1800` **是个不起作用的装饰**，`check()` 从不读它；通道 A 的实际有效期 = Session 有效期 |

### 3.7 守 ES5 约定会不会让新浏览器出问题？

**不会。两者不矛盾，不需要选边。**口径是：**新浏览器必须可用（硬要求），PC 端旧内核只是尽量兼容（不作验收条件）**。

| 疑问 | 实测结论 |
|---|---|
| 改写后新浏览器行为会变吗 | 不会。`o.switch === o["switch"]` 在 V8 实测为 `true`；删对象尾逗号后属性个数与顺序完全一致 |
| 压缩参数有影响吗 | 没有。`arrows=false` / `keep_quoted_props` 只决定**产物形态**（不转箭头函数、不脱引号），不改语义 |
| 那守这个约定换得到什么 | 换不到旧浏览器可用（`layui.min.js` 本体在 JScript 5.8 下 `(1, 4) 编译错误`，连解析都过不了），但能保住「旧内核环境下自研 JS 不整文件挂掉」这个下限，以及统一的静态检查抓手 |
| 真正会伤新浏览器的是什么 | **反向过度兼容**：为了旧引擎把 `Promise` / `fetch` 一类浏览器接口退回回调与老式写法。**不要做**，成本纯增、换不来任何可用性 |
| 旧内核真的出问题时怎么办 | 先确认是不是**语法级**挂掉（用第三节闸门跑自己的文件）；依赖库级的问题只能换库版本，改我们的业务 JS 无效 |

完整口径与依据见 [ES5 / IE8 语法红线](fhx/es5.md) 第 1.1 节。

## 四、表格与导出

### 4.1 导出按钮不出现

**三个条件同时成立才渲染**（缺一不显示，不是权限 bug）：

1. 控制器 `init` 里配了 `export_url`；
2. 当前用户有 `export` 权限节点（前端 `checkAuth('export')`）；
3. 用的是默认 `toolbar`（自定义 `toolbar` 数组里没写 `'export'` 就不显示）。

判据与代码位置见 [Excel 导出](fhx/excel.md) 第五节。

### 4.2 点了导出没反应 / 没有下载

按顺序判：

- **弹窗拦截**：导出是 `window.open(url, '_blank')` 实现的，浏览器拦了新窗口 → 看起来「点了没反应」；
- **URL 过长**：勾很多行 + 复杂筛选时是 GET，参数全拼在 URL 上，超过服务器/浏览器上限会直接失败；
- **返回的是 JSON 不是文件**：失败时后端返回 `code=0` 的 JSON（例如「没有可导出的列」），
  新窗口里显示一串文本 —— 那不是「下载坏了」，是接口报错了；
- 选中行导出会把选中项伪装成 `filter['id'] + op['id'] = 'in'`，所以**跨页勾选不会被带上**（只发当前提交的 id 串）。

### 4.3 导出缺列 / 多了不该有的列

**判据**：控制器里有没有 `$exportFields`。

- 没设 `$exportFields` → 走「从表结构反推」：`show full columns` + **字段注释当表头**，
  并跳过 `$noExportFields`（默认 `['delete_time','update_time']`，定义在
  `AdminController.php:52` / `ApiController.php:59`，**不在 Curd trait 里**）；
- 建模/字段配置里把某字段 `export` 设为非 `1`，生成器写的是 `$noExportFields`
  （不是 `$exportFields`）——这两套机制别混着改。

四种写法与优先级见 [Excel 导出](fhx/excel.md) 第 5.4 节。

### 4.4 表格里的开关点了不保存

判据顺序：① `init` 里有没有 `modify_url`；② 该列的 `field` 是否是真实列名（开关走的是「改单字段」接口）；
③ 用户有没有 `modify` 权限节点。另外：内核在识别到 `templet` 是开关时会自动补 `filter`
（[easy-admin.js:843-845](../public/static/plugs/easy-admin/easy-admin.js#L843-L845)），
**自己又写了同名 `filter` 会打断这套联动**。详见 [Table 数据表格](frontend/table.md)。

### 4.5 旧引擎里整页表格 JS 挂掉

十有八九是 `templet: ea.table.switch` 的保留字点号访问，或**对象字面量**尾逗号。
2026-11-10 用 cscript 闸门实测：22 个一等 JS 文件里 **14 个过不了**（一个文件只报第一个错），
保留字点号仍为 **15 处**；而正则报出的 54 处尾逗号候选中只有 43 处是致命的对象尾逗号，
**7 处是数组尾逗号，实测不致命**（但旧引擎会把 `length` 多算 1，见下方第 11 条）。清单、判决方法（含批量脚本的两个误判坑）与修复顺序全部在
[ES5 / IE8 语法红线](fhx/es5.md)。

## 五、插件

### 5.1 插件页 404「addon controller Xxx not found」——**这句话不可信**

`vendor/ymwl/think8-addons/src/addons/Route.php` 把**控制器构造期的任意异常**都吞掉，统一改抛 404：

```php
try {
    $instance = new $class($app);
} catch (HttpResponseException $e) {
    throw $e;                                  // 业务跳转放行
} catch (\Exception $e) {
    throw new HttpException(404, lang('addon controller %s not found', [...]));   // ← 原始异常信息丢失
}
```

所以 `PDOException`、数据库连不上、**插件表没迁移**都会长成「控制器未找到」的样子。
排查手法（临时打点抓真实异常）与一个真实案例见 [插件使用](addons/use.md) 第八节。

同文件还有两个明确的 404 分支：插件信息不存在（[54 行](../vendor/ymwl/think8-addons/src/addons/Route.php#L54)）、
插件被禁用（[58 行](../vendor/ymwl/think8-addons/src/addons/Route.php#L58)）。

### 5.2 从 `admin` 后台访问插件路由必然 404

[Route.php:29-33](../vendor/ymwl/think8-addons/src/addons/Route.php#L29-L33） 有白名单：

```php
$appName = $app->http->getName();
if (!in_array($appName, ['index'])) {
    throw new HttpException(404, lang('addon not available in admin context'));
}
```

**只有 `index` 应用能跑插件路由**。后台要用插件能力，走插件的 admin 控制器目录那条链路
（见 [插件开发](addons/dev.md)），不要去拼 `/addons/...`。

### 5.3 装了插件、`info.json` 里也声明了钩子，但钩子完全不生效

**根因**（v1.2.7 起）：钩子只登记「已安装且已启用」的插件。`info.json` 里 `install` 或 `status` 有一个不是 1，
`Plugin.php` 里基类之外的方法就不会被挂成监听器。旧版本（≤ v1.2.6）是另一回事——那时 `hooks` 缓存没有失效点，
装完插件钩子不生效几乎是必然；v1.2.7 已去掉这个缓存，每请求按当前插件目录重建。

| 位置 | 事实 |
|---|---|
| [Service.php:288-338](../vendor/ymwl/think8-addons/src/addons/Service.php#L288-L338) | `autoload()` 先取 `activeAddonMap()`，不在名单里的插件直接跳过，不登记任何钩子 |
| [Service.php:352-370](../vendor/ymwl/think8-addons/src/addons/Service.php#L352-L370) | `activeAddonMap()`：`install` 与 `status` 都为真才算启用；直读各插件的 `info.json`，不经 `addons_list` 缓存，每请求只算一次 |
| [Service.php:217-243](../vendor/ymwl/think8-addons/src/addons/Service.php#L217-L243) | `loadEvent()` 直接取 `addons.hooks` 配置，不再读写 `Cache::get/set('hooks')` |

处置：先看后台插件列表里这个插件是不是「已安装 + 已启用」；装过没装看 `install`，开关看 `status`。
两者都对了仍不生效，再查方法名是否与基类重名（见 [插件开发](addons/dev.md) 第三节）。

### 5.4 直接改了 `addon_config` 表 / 还原了数据库备份，插件配置还是旧值

**前提**：本节只适用于建过 `addon_config` 表的环境。本仓库当前**没有这张表**（
`SHOW TABLES LIKE '%addon%'` 现场一查即知），读写两侧都在 `try/catch` 里降级为**纯文件模式**：
[helper.php:175-182](../vendor/ymwl/think8-addons/src/helper.php#L175-L182) 查表失败直接返回空数组，
[217-241](../vendor/ymwl/think8-addons/src/helper.php#L217-L241) 写表失败只保留文件。此时配置只存在插件目录的
`config.php`（保存设置后 `value` 直接写回文件），「直接改库」这条路根本不存在，别去查库和缓存。
建过表的环境按下面继续：

[helper.php:170-190](../vendor/ymwl/think8-addons/src/helper.php#L170-L190)：
`get_addons_db_config($name)` 读 `addon_config_{name}` 缓存键，未命中才查库，查到后
`Cache::set($cacheKey, $config)` —— **同样没有 TTL**。
保存配置的路径会 `Cache::delete('addon_config_' . $name)`（[238](../vendor/ymwl/think8-addons/src/helper.php#L238)、
[295](../vendor/ymwl/think8-addons/src/helper.php#L295) 两处），
**但你绕过界面直接改库时没人负责清缓存**。改库后手动删这个键。

### 5.5 插件「设置」页里有些配置项只能看不能改

[app/admin/view/addon/config.html:61-102](../app/admin/view/addon/config.html#L61-L102)
是一个 `{switch $item.type}` 的通用循环，2026-11-29 起支持：

| `type` | 渲染结果 |
|---|---|
| `string` / `text` | 单行文本框 |
| `number` | 数字框（`step="any"`） |
| `textarea` | 多行文本 |
| `select` | 下拉（选项取 `options` 关联数组） |
| `radio` | 单选（选项取 `options`） |
| `switch` | 开关（隐藏域兜底，关掉也存得住） |
| `array` | 可增删行、可拖拽的键值表，提交 JSON |
| 其它 | 落 `{default /}`，输出纯文本（自动转义），不可编辑、不会被提交 |

想让某个配置项可改，就把 `config.php` 里的 `type` 改成上表之一；要用多选、图片上传等
模板里没有的控件，才需要自带 `config.html`。注意 `type` 拼错（如 `textaera`）会静默落到
最后一行的纯文本，页面上看着就像「这个框是灰的」。

### 5.6 卸载插件后宿主目录里还有残留文件

账本机制决定的：只有登记进 `file_map.json` 的文件才会被回滚删除。
手工往宿主目录塞过文件、或改过宿主文件却没回写插件目录 → 卸载不会碰它们（补丁 `patches` 同理）。
账本维护规则与核对方法见 [升级包与补丁](addons/upgrade.md)。

## 六、AI 助手与 MCP

### 6.1 `php think mcp:serve` 报「command not found」

**判据**：`Select-String vendor\services.php -Pattern think8mcp`。

命令注册链是 `composer.json (extra.think.services)` → `php think service:discover` → `vendor/services.php`
→ `RegisterService` → `McpServiceProvider::boot()`。命令找不到，说明 `vendor/services.php` 与
`vendor/ymwl/think8-mcp` 目录状态不一致。
完整链路与验证命令见 [AI 助手与 MCP 工具](fhx/ai-mcp.md) 第二节。

### 6.2 客户端里少了一两个工具，但没报错

**这是设计行为，不是 bug**：`config/mcp.php` 的 `tools` 段**缺哪个键就不注册哪个工具**，
静默生效（整段缺失才由代码兜底成全开）。另外**键名不等于工具的 `getName()`**，
18 项对照表见 [AI 助手与 MCP 工具](fhx/ai-mcp.md) 第 3.1 节。

### 6.3 改了 `vendor/ymwl/think8-mcp/src/config/mcp.php`，一点反应没有

只有**宿主** `config/mcp.php` 生效。包内那份不会被合并（框架只扫项目 `config/` 目录，
`extra.think.config` 没有消费者），README 里「自动加载」的说法与实现不一致。
——同时这也是「红线：不改 `vendor/`」在本项目里的一个具体理由。
详见 [AI 助手与 MCP 工具](fhx/ai-mcp.md) 第 3.1 节。

### 6.4 AI 写工具报「plan 无效 / 已过期」

两段式契约：**一次 `plan` 只能 `apply` 一次**（计划取完即焚），
并且 `action` 必须匹配、发起人必须一致（CLI 发起的跳过这一条）。
重新 `plan` 拿新的 `plan_id` 再 `apply` 即可，不要试图复用。框架对写工具的共同要求见
[AI 助手与 MCP 工具](fhx/ai-mcp.md) 第六节；具体某个工具的表名黑名单、行数上限与备份格式，看它所在插件的 `README.md`。

## 七、静默不一致清单（文档/注释与代码对不上）

这一节专门收集「**不报错、但按注释/文档写就会错**」的条目。都是已核实的现状，改动需人工确认。

| # | 不一致点 | 以什么为准 | 详见 |
|---|---|---|---|
| 1 | [security.php](../app/common/functions/security.php) 里 `checkCaptcha` 的块注释写 `sid` 验证码 TTL「300s」，生成端实际 `600` | **代码：600 秒** | [验证码统一出口](fhx/captcha.md) 第三节 |
| 2 | `Captcha::$expire = 1800` 从未被 `check()` 读取 | 通道 A 有效期 = Session 有效期 | [验证码统一出口](fhx/captcha.md) 第五节 |
| 3 | ThinkPHP 字段缓存（`fields_cache=true`）的写键由框架决定，为 `主机_端口|库名.表名`（[PDOConnection.php:338-341](../vendor/topthink/think-orm/src/db/PDOConnection.php#L338-L341)）；旧版 `extend/tools/Cache.php` 的 `Cache::zdy_fields()` 及其 `{table}_fields_{md5(...)}` 键已于 2026-12-03 整体删除，现在只剩框架这一条 | ✅ `Fields` 与 `Models` 的改表结构分支统一调 `clear_table_fields_cache()` 精确刷新本表（不再整池清）；手工改表仍需手动清 | [自定义字段渲染](fhx/fields.md) 第九节 |
| 4 | ✅ 已消除：`empty_controller` 曾两处取值不同（`config/app.php` 写 `EmptyController`、[config/route.php:24](../config/route.php#L24) 写 `Error`） | 现在只在 `config/route.php` 保留一份（`Error`），`app.php` 那条已删；项目里没有 `Error.php`，控制器不存在直接 404；`app/admin/controller/EmptyController.php` 已作为死代码整体删除 | [系统架构](intro/architecture.md) |
| 5 | [WIKI.md 第十五节](../WIKI.md) 与 `Min.php` 注释曾让你跑 `.tmp_verify/es5check.js`，**该文件与目录都不在仓库里** | ✅ 两处指引已于 2026-11-10 改掉（WIKI 里换成可直接复现的 cscript 三步法，Min.php 注释改指向文档） | [ES5 / IE8 语法红线](fhx/es5.md) 第三节 |
| 6 | `Min.php` 声明了 `-m / -o / -d` 三个选项，`execute()` **一个都不读** | 只有 `-r js\|css\|all` 有效 | [压缩构建](fhx/build.md) 第一节 |
| 7 | `Min.php` 里的 `$nodeExec`、`writeToFile()`、`getStub()`、`Min/stubs/*`、`Min/r.js` 全是**死代码** | 别按它们推断行为 | [压缩构建](fhx/build.md) 第 1.4 节 |
| 8 | `config/version.php` **已无 `secret` 键**（全仓含 `vendor/` 检索 `VERSION_SECRET` / `version.secret` 命中 0，该文件现在只有 3 行）；旧版文档说的「硬编码兜底密钥」已随该键一起移除 | 不需要再配 `.env` 的 `VERSION_SECRET`，读不到它也不是故障；升级与授权实际上报哪些字段见右列 | [压缩构建](fhx/build.md) 第三节 |
| 9 | 菜单字段名是 `menustatus`，`AddonService::addAddonManager()` 读写的是不存在的 `menu_status`，被 `field()+strict(false)` 静默丢弃 | 新插件 `is_nav` 只用 `1` 或 `-1` | [插件开发](addons/dev.md) 第五节 |
| 10 | `Curd` 的字段判定数组叫 `$dateFieldSuffix`（后缀），实现是**前缀**匹配 | 前缀；要稳就在注释里写 `{formType}` | 2.2 |
| 11 | 约定把三类尾逗号一律禁止，但实测**数组尾逗号在 JScript 5.8 下不报语法错**，只是 `[1,2,].length` 旧引擎给 `3`、现代引擎给 `2` | 致命的是**对象字面量**与**实参列表**两类；数组那类属于**跨引擎行为差异**，不致命但仍建议清。判兼容性要**两边对测**，只测一边必得偏方向的结论 | [ES5 / IE8 语法红线](fhx/es5.md) 第 2.1 节 |

## 八、排障起手式

按「**日志摘要 → 最近错误 → 关键日志 → 路由解释 → HTTP 探测**」顺序取证，不要从猜开始。

1. **先分层**：是 500/404（PHP 侧）、还是 200 但页面不对（前端/缓存）、还是接口 200 数据不对（查询/权限）。
2. **看日志**：`config/log.php` 的 `file` 通道 `path` 留空 ⇒ 落在框架默认运行时目录（`runtime/`）；
   `apart_level = ['error','warning']` ⇒ 这两级**单独成文件**，找错误优先看它们；
   单文件上限 `2097152`（2MB）、最多 `120` 个，滚动后旧文件会被编号，别只看「今天」那个。
3. **开调试**：`.env` 的 `APP_DEBUG=true` 同时影响三件事——`trigger_sql`（[database.php:56](../config/database.php#L56)，
   会打 SQL 日志）、静态资源版本号变成 `time()`（永不命中缓存）、后台页面顶部显示当前模板路径。
   **排完务必关掉**，生产开着 `APP_DEBUG` 会泄露路径与 SQL。
4. **确认命令面**：宿主只注册了 `Curd` 与 `Min`（[config/console.php](../config/console.php)），
   加装 MCP 包后有 `mcp:*` 与 `service:*`。`php think list` 是唯一可靠的清单来源。
5. **改 PHP 必过 `php -l`**；改后台/插件 JS **以现代浏览器（Chrome / Edge）实测为验收**，
   ES5 闸门是**需要旧内核兼容时才跑的建议检查**，不是验收门槛（口径见
   [ES5 / IE8 语法红线](fhx/es5.md) 第 1.1 节）。
6. **写操作一律两段式**：先出 plan（DDL / diff / 影响行数），确认后执行，执行后验证并汇报；回滚由用户手工处理，不写进 plan。

### 求助前请准备好

出问题时提供这几项能一次定位：入口 URL（含用的是 `public/` 还是根入口）、
环境信息（PHP 版本、`APP_DEBUG` 开关、站点根指向哪里、`php think list` 的命令清单输出）、
**具体报错原文**（不要只说「不工作」）、最近改过的文件清单、以及是否已备份数据库。
