# 系统安装

## 安装入口

入口脚本有**两套**：`public/` 下（站点根 = `public/`，推荐）与项目根下同名文件（站点根 = 项目根，兼容老部署）。它们都会先检查安装锁：

| 文件 | 绑定的应用 | 未安装时行为 |
|---|---|---|
| `public/admin.php` | `$http->name('admin')` | `header("location:/install.php")` 并退出 |
| `public/index.php` | `$http->name('index')` | 同上 |
| `public/api.php` | `$http->name('api')` | **不检查安装锁**，只加跨域响应头 |
| `public/install.php` | `$http->name('install')` | 已安装则输出「系统已安装，请勿重复安装！」 |
| 根目录 `admin.php` / `index.php` | 同上 | 逻辑相同，但额外 `define('IS_ROOT_ACCESS', true)`（影响静态资源前缀，见 [静态资源配置](../config/static.md)），且**不检查安装锁** |

安装锁 = 文件 `config/install.lock` 是否存在（`app/install/common.php` 的 `web_is_installed()`）。安装向导第 5 步执行 `@touch(config/install.lock)` 生成它；写不进去会直接报错并提示手工补建，不再静默放过。

> 站点根目录必须指向 `public/`。若指到项目根，`.env`、`config/`、`vendor/` 会被直接下载——这是交付时必须提醒客户的一条。

## 环境要求与自检项

安装向导第 2 步（`app/install/controller/Index.php::step2()`）逐项检测，结果分两级：

- **必须满足**（`block`）：不通过就把「下一步」变成不可点的灰按钮，硬装下去也跑不起来；
- **建议满足**（`warn`）：不通过照样能装、能正常用，但后果分两类，不能一律说成「影响以后的功能」：
  - `impact = feature`（默认，如 Zip、OpenSSL、上传上限）：只影响以后某些功能，网站现在正常使用；
  - `impact = security`（目前只有「站点根目录」）：是安全风险，`.env`、日志、源码可能被网址直接下载，页面底部会单独点名。

  参见 `envCheck()` 第 7 个参数；底部总结语由 `$warn_hint` 按两类后果分别拼接，未通过项的名称会写在黄字里。

| 检测项 | 判定方式 | 级别 | 不通过会怎样 |
|---|---|---|---|
| PHP 版本 | `version_compare(PHP_VERSION, '8.2.0', '>=')` | 必须 | 多个依赖包要求 8.2，装完打开直接白屏 |
| PDO | `class_exists('pdo')` | 必须 | 连不上数据库 |
| PDO_MySQL | `extension_loaded('pdo_mysql')` | 必须 | 连不上 MySQL |
| Curl | `extension_loaded('curl')` | 必须 | 在线授权、在线升级不可用 |
| GD（含 FreeType） | `gd_info()` 且 `FreeType Support` 非空 | 必须 | 验证码、二维码、水印画不出来 |
| MBstring | `extension_loaded('mbstring')` | 必须 | 中文截取与长度校验出错 |
| fileinfo | `extension_loaded('fileinfo')` | 必须 | 上传文件的真实类型判不出来 |
| Session | `function_exists('session_start')` | 必须 | 后台登录状态存不住 |
| fsockopen | `function_exists('fsockopen')` | 必须 | 在线授权、发邮件不可用 |
| Zip | `class_exists('ZipArchive')` | 建议 | 以后不能「在线升级」 |
| OpenSSL | `function_exists('openssl_verify')` | 建议 | 在线授权只能按不验签处理 |
| .env 可写 | 根目录 `.env`（不存在则看根目录）可写 | 必须 | 站点密钥与站点地址写不进去 |
| 站点根目录 | 入口里 `install.php` 所在目录是否就是项目根 | 建议 | `.env` 与 `runtime` 日志可能被网址直接下载（见下节） |
| 附件上传 | `file_uploads` 开启 | 必须 | 后台所有上传功能不可用 |
| 附件上传上限 | `upload_max_filesize` ≥ 2M | 建议 | 传稍大的图片或附件会失败 |
| 目录读写 | `public/upload/`、`config/`、`runtime/` 三个目录 | 必须 | 装不上或装完报错 |

`config/` 目录不可写时，安装器直接 `abort(500, '目录…无法写入！')`（`Index::initialize()`），连向导都进不去。

PHP 版本：`composer.json` 只声明 `>=8.0`，但二维码（`endroid/qr-code`）、文件存储（`topthink/think-filesystem`）、Excel（`phpoffice/phpspreadsheet`）这几个包都要求 `^8.2`，`vendor/composer/platform_check.php` 在加载依赖时按 `>= 8.2.0` 硬判，所以向导按 8.2.0 拦。Excel 包目前只支持 8.2 ~ 8.4，服务器上装的是 8.5 时重装依赖会报版本冲突，建议先把 PHP 定在 8.2 ~ 8.4。MySQL 必须支持 InnoDB（第 3 步填账号密码时用 `SHOW ENGINES` 检查）；编码选 `utf8mb4` 时 MySQL 需 ≥ 5.5.3，版本不够会当场提示改用 `utf8`。

### 站点根自检：能修就修，修不了也只警告

正常部署应把网站根（vhost 的 `DocumentRoot`）指向项目下的 `public/`。相当一部分共享虚拟主机改不了这项，站点根直接落在项目根，于是 `.env`、`runtime/` 日志、`app/`、`config/`、`vendor/` 都在网址可达范围内（本项目靠根目录 `index.php` 转发，这种部署也能正常用）。

向导第 2 步会多出一行「站点根目录」（`fhy_site_root_guard()`），判定顺序：

1. **入口文件所在目录 ≠ 项目根**（即指向 `public/`）：直接绿，什么都不做。
2. **实测 `/.env` 能否下载**（`fhy_sensitive_denied()`，3 秒超时）：已返回 404/403 就判绿——不管理由是之前加固过还是服务商已拦。
3. **Apache 系**（`SERVER_SOFTWARE` 含 Apache / LiteSpeed）：往根 `.htaccess` **开头**插一段带 `BEGIN fhx-deny-sensitive` 标记的拒绝规则，原有伪静态规则原样留在后面；再访问一次 `/.env` 核实，拦住了才判绿。重复安装不会重复插（见标记即跳过）。
4. **Nginx 等不认 `.htaccess` 的服务器**：不写无效文件，页面直接给出可粘贴片段（`location` 四行），客户粘进站点配置后点「重新检测」会再次实测 `.env`。

**任何一档都不阻断安装**：这一项永远是「建议满足」，不参与「必须满足」计数，「下一步」始终可点。理由很实际——共享虚拟主机本就不能改网站根，硬拦等于把客户挡在门外，而“可能被扫描器扒走”的损失远小于“装不上”。

规则挡住的范围：`app`、`addons`、`config`、`docs`、`extend`、`licenses`、`route`、`vendor`、`runtime` 九个目录；`composer.json|lock`、`think`、`build.php`、`nginx.conf`、`htaccess-*`；任何层级的点开头文件（`.env`、`.git`、`.idea` 等）；`.md`、`.log`、`.sql`、`.sh`、`.ps1`、`.lock`、`.bak` 六种后缀。`public/` 下全是静态资源入口，一条都不拦。命中一律返回 404（不用 403，免得告诉扫描器“这里确实有东西”）。

> 与之配套的两条减害：`.env` 里只放运行开关、第三方密钥一律存后台（见 [配置](../config/system.md)）；日志写入前对密码、令牌、密钥类字段打码（`app\service\LogMask.php`，在 `app/event.php` 里挂到框架的 `think\event\LogWrite` 事件上）。三样合起来，就算站点根面拦不住，被下载走的也是不含凭据的东西。

## 安装步骤

| 步骤 | URL | 做什么 |
|---|---|---|
| 1 | `/install.php` | 欢迎页 + 许可声明 |
| 2 | `index/step2` | 环境自检（上表） |
| 3 | `index/step3` | 填数据库信息 + 管理员账号；输入框失焦即校验（`testDbPwd` / `testDataExist`） |
| 4 | `index/step4`（AJAX POST） | 校验表单、建库、判断能不能动已有表，通过后返回下一跳地址 |
| 4-1 | `index/step4run` | 进度页：依次调 `install` → `setDbConfig` → `setSite`，每一步结果逐行显示 |
| 5 | `index/step5` | 生成 `config/install.lock`，显示站点地址与安装体检结果 |

第 3 步走 AJAX 提交，出错只回提示、不刷新整页，已经填好的内容不会被冲掉。检测到本机上次没装完时，会把上次填过的数据库地址、端口、账号、库名、前缀回填进表单（**密码不回填**）。

第 4 步内部顺序（`app/install/controller/Index.php` + `app/install/common.php`）：

1. `updateDbConfig()` 把表单值注入运行时配置，创建名为 `install_db` 的临时连接（**不写进** `config/database.php`，只存在本次请求内）；
2. `CREATE DATABASE IF NOT EXISTS \`{dbname}\` DEFAULT CHARACTER SET {charset}`；
3. `install_tables_present()` 查 `information_schema`，判断目标库里有没有本系统的 16 张表（清单见 `install_expected_tables()`）。有就**拒绝**，除非「勾选确认 + 再输一次库名」两项都对上（覆盖安装）；同一个库、同一个前缀且进度文件记着上次正在装，则视为续装放行；
4. `install`：把整份 `app/install/data/web.sql` 做两处替换（表前缀 `` `ymwl_ `` → 用户前缀；非 `utf8mb4` 时把 `utf8mb4` 整体换成所选字符集）后**一次 `PDO::exec()` 执行完**；执行完再查一遍表，16 张不齐就判失败并报缺哪几张；
5. `setDbConfig`：以 `app/install/data/database.php` 为模板写 `config/database.php`（覆盖），并给 `.env` 写 `COOKIE_CRYPT_KEY`；
6. `setSite`：写管理员（bcrypt 密码哈希、`group_id=1`、`is_open=1`）、重生成 `install_id`（UUID v4）、把站点地址写进 `system_config` 的 `app_host` 与 `domain`、按当前访问域名把 `APP_HOST` 写进 `.env`、为本站生成 `APP_KEY`；
7. `step5`：`touch config/install.lock`，成功后删掉安装进度文件 `runtime/install_state.json`。

为什么不分批执行：整份 SQL 只有 60 多 KB、十几张表，一次执行是毫秒级；切开反而要写「按分号切句」的解析器（引号里的分号容易切歪，切错比原语句更糟），而 `SET FOREIGN_KEY_CHECKS` 是会话级设置，分批跨请求会失效。「装一半」靠三件事兜住：

- **装前拦**：目标库已有本系统的表就先停下来；
- **装后核**：执行完核对 16 张表，少一张就判失败，不把「半成品」当成装完；
- **失败可重来**：`web.sql` 每张表前都有 `DROP TABLE IF EXISTS`，重跑不会撞表；表已经齐的会直接跳过 SQL。

### 站点地址自动填写

安装时把当前访问地址的域名部分（`https://` 或 `http://` + 域名 + 可选端口，不带路径、不带结尾斜杠）写进 `.env` 的 `APP_HOST`，同时写 `system_config` 的 `app_host` 与 `domain`。`APP_HOST` 是站点地址唯一生效源（`config/app.php` 的 `app_host` 读它），装完不用再手工改；以后换域名在后台「系统设置」保存一次即可，保存时会一并改 `.env`。`system_config` 的 `domain`（旧界面叫「资源地址」）目前全仓没有读取方，写它只为后台展示一致。

## 装完之后

- 后台：`http://域名/admin.php`（入口文件名可在交付时改名，改了以后 `MODULEURL` 会跟着变，无需改代码——框架用 `url('/')` 推导）。
- `.env` 只放运行开关与程序内部随机串：`APP_DEBUG`、`APP_DEV`、`APP_HOST`、`COOKIE_CRYPT_KEY`、`APP_KEY`（值不要提交、不要外泄）。**第三方接口密钥（AI、短信、支付）不要写进 `.env`**：站点根被当作网站根时 `.env` 可被直接下载；AI 的密钥请在后台「插件管理 → AI快搭助手 → 设置」里填。**不要再配 `VERSION_SECRET`**：`config/version.php` 已无 `secret` 键，全仓无代码读它，装了也不会被用到（见 [压缩构建](../fhx/build.md) 第三节）。
- 调试开关：`APP_DEBUG=true` 时静态资源版本号改成时间戳（强制刷新缓存）、模板渲染会显示模板路径、SQL 日志开启；生产必须 `false`。

## 重装与迁移

| 场景 | 做法 |
|---|---|
| 重装（推倒重来） | 删 `config/install.lock` + `config/database.php` → 走向导。第 3 步检测到目标库已有本系统的表会**拦住**；确要清空重装：先勾选确认项、再输一次数据库名，两项都对上才允许执行 |
| 装到一半失败 | 不用删任何东西，直接重新走向导：进度文件 `runtime/install_state.json` 会把上次填过的库信息回填（密码除外），已建好的表跳过、缺的补齐；若数据库已导入完成后才失败，重新提交第 3 步会接着走「写配置 / 建管理员 / 加锁」 |
| 换域名 / 换目录 | 只需保证 Web 根指向 `public/`；`upload` 表与附件存的是相对路径，不用改库；站点地址在后台「系统设置」保存一次即可同步 `.env` |
| 整库搬迁 | 导出 SQL（含前缀）→ 新建库导入 → 复制代码 → 改 `config/database.php`（或重跑安装向导第 3 步填写原前缀） |
| 备份 | 程序**不自带**备份 / 还原功能，用外部工具导出：宝塔面板「数据库 → 备份」（可挂定时任务）、phpMyAdmin「导出」（选库，SQL 格式）、命令行 `mysqldump -u 用户名 -p 库名 > 库名.sql`。只改单表就先单独导出那张表；建表、加字段属结构变更，不受事务保护，失败后要人工核对残留表 |

## 常见安装故障

| 现象 | 原因 | 处理 |
|---|---|---|
| 打开后台就跳 `/install.php` | `config/install.lock` 不存在（或 `config/` 下无写权限导致 touch 失败） | 补生成安装锁；核对 `config/` 权限 |
| 第 2 步某些项红字不通过 | 对应扩展未开、PHP 版本过低、目录权限不足 | 按每项下面的红字建议改 `php.ini` 或目录权限，改完点「重新检测」 |
| 第 3 步提示「该数据库下已存在本系统的数据表」 | 目标库里有本站旧表（也可能是同库里另一个站点用同一前缀） | 换库名或表前缀；确要清空重装就勾选确认并再输一次库名 |
| 第 3 步填完提交后提示「安装信息已失效」 | 浏览器没带住 session（域名/端口中途变了、`runtime/session` 不可写） | 核对站点访问地址前后一致；放开 `runtime/session` 写权限 |
| 进度页停在某一步 | 该行提示里有原因，日志 `runtime/log` 里同时间带 `[install]` 前缀的记录是原文 | 按提示修好后点该行的「重试」；已完成的步骤不会重做 |
| 第 5 步提示安装锁写入失败 | `config/` 不可写 | 给写权限，或手工新建一个空的 `config/install.lock` |
| 向导第 2 步全绿但导入失败 | 库名含非法字符、账号无 `CREATE DATABASE` 权限、MySQL 版本不支持 utf8mb4 | 先手工建库并给权限，或把编码改成 `utf8` |
| 装完 500 | `runtime/` 不可写（缓存、session、模板编译都在里面） | `chmod -R 755 runtime` 或修正属主 |
| 后台样式全 404 | Web 根指错（指到项目根或缺 `public/static`） | 站点根改为 `public/` |
| 登录页验证码不显示 | `/captcha.html` 走全局路由，需要 session；`runtime/session/` 不可写 | 放开 `runtime/session` 写权限 |

## 事实来源

`public/admin.php`、`public/install.php`、`app/install/controller/Index.php`、`app/install/common.php`、`app/install/view/{step2,step3,step4,step5}.html`、`app/install/data/web.sql`、`app/install/data/database.php`、`config/database.php`
