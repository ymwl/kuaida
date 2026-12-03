# 压缩构建

> 事实来源：[app/admin/command/Min.php](../../app/admin/command/Min.php)（282 行）、
> [config/console.php](../../config/console.php)、[extend/tools/Hs.php](../../extend/tools/Hs.php)（`command_exists()` / `findCommand()`）、
> [build.php](../../build.php)、[config/version.php](../../config/version.php)、
> [app/admin/controller/Common.php](../../app/admin/controller/Common.php)（`viewInit()`）、
> [public/static/config-admin.js](../../public/static/config-admin.js)、
> [app/admin/view/layout/default.html](../../app/admin/view/layout/default.html)、
> [app/admin/view/index/index.html](../../app/admin/view/index/index.html)

「构建」在本项目里是**两件互不相干的事**，混起来问最容易答错：

| 事项 | 入口 | 产物 | 谁在用 |
|---|---|---|---|
| 静态资源压缩 | `php think min -r js\|css\|all` | `public/static/**` 下的 `.min.js` / `.min.css` | 后台/前台模板与 RequireJS paths **只引 `.min` 产物**（开发模式下后台全局样式 `public.css` 例外，见 2.1） |
| `build.php` | —— | —— | **无人读取**，框架 8.x 已无 `build` 命令（见第四节） |

## 一、`php think min`：命令与参数

命令由 [config/console.php](../../config/console.php) 第 8 行注册（宿主只注册了 `Curd` 与 `Min` 两个命令）。

[`configure()`](../../app/admin/command/Min.php#L24-L35) 声明了 4 个选项，但 `execute()` **只读 `resource`**：

| 选项 | 声明 | 实际是否生效 |
|---|---|---|
| `-r` / `--resource` | 必填语义 | ✅ 唯一生效项；值必须是 `js` / `css` / `all`，否则抛 `Please input correct resource name`（[48-50 行](../../app/admin/command/Min.php#L48-L50)） |
| `-m` / `--module` | `frontend\|backend\|all` | ❌ 代码里从未读取（清单是写死的） |
| `-o` / `--optimize` | `uglify\|closure\|none` | ❌ 从未读取（压缩参数写死） |
| `-d` / `--is_debug` | 是否开调试 | ❌ 从未读取 |

```bash
php think min -r js     # 只压 JS
php think min -r css    # 只压 CSS
php think min -r all    # 两类都压（但见 1.3 的连带中断）
```

> **这是写操作**：它会覆盖 `public/static/` 下 21 个 `.min` 产物。执行前先确认这些文件没有被手工改过
> （`.min` 产物不该手改，但历史上有人这么干过），必要时先备份。

### 1.1 JS 清单（16 条）与 CSS 清单（5 条）

清单写死在 [77-94 行](../../app/admin/command/Min.php#L77-L94)（JS）与 [163-170 行](../../app/admin/command/Min.php#L163-L170)（CSS），
路径相对于 `public/static/`，不带扩展名。产物规则固定为 `{同路径}.min.{js|css}`，**源文件不动**。

| JS 条目 | 谁引用它 |
|---|---|
| `plugs/easy-admin/easy-admin` | RequireJS path `easy-admin`（[config-admin.js:13](../../public/static/config-admin.js#L13)） |
| `plugs/webupload/layWebupload` | RequireJS path `layWebupload`（8-11 行区段） |
| `plugs/lay-module/selectPage/selectpage` | RequireJS path `selectPage` |
| `plugs/echarts/echarts-theme` | RequireJS path `echarts-theme` |
| `plugs/xm-select/xm-select` | RequireJS path `xm-select`；`fhx-ui` 也依赖它 |
| `plugs/lay-module/layuimini/{miniAdmin,miniMenu,miniTab,miniTheme}` | RequireJS 四个 path |
| `plugs/lay-module/treetable-lay/treetable`、`tableSelect/tableSelect`、`iconPicker/iconPickerFa`、`autocomplete/autocomplete` | RequireJS 四个 path |
| `ueditor/ueditor.all` | 由 easy-admin 在页面出现 `.editor` textarea 时动态 require（见[富文本编辑器](../frontend/editor.md)）；宿主模板无直引 |
| `fhx/fhx-ui` | 前台声明式渲染内核（**本副本宿主模板尚未引用**，见 [前台声明式渲染](front-ui.md)） |
| `config-admin` | 布局模板硬引 [config-admin.min.js](../../app/admin/view/layout/default.html#L28) |

| CSS 条目 | 谁引用它 |
|---|---|
| `admin/css/public` | [layout/default.html:15](../../app/admin/view/layout/default.html#L15)、[index/index.html:18](../../app/admin/view/index/index.html#L18)（带 `?v={$config.VERSION}`） |
| `plugs/lay-module/layuimini/layuimini` | [index/index.html:32](../../app/admin/view/index/index.html#L32) |
| `plugs/lay-module/layuimini/themes/default` | [index/index.html:33](../../app/admin/view/index/index.html#L33) |
| `plugs/zTree/css/zTreeStyle`、`plugs/lay-module/selectPage/selectpage` | 由对应模块/插件按需引入 |

> **不在清单里的 `.min` 文件是第三方自带的**（`jquery-3.4.1.min.js`、`layui.min.js`、`echarts.min.js`、
> `vue.min.js`、`webuploader.min.js`、`citypicker.min.js`、`qrcode.min.js`、`treeGrid.min.js`、
> `jquery.particleground.min.js` 等），`php think min` 不会也不该重压它们。

### 1.2 压缩参数是写死的，且为 IE8 兼容而设

[130-134 行](../../app/admin/command/Min.php#L130-L134) 的 JS 命令固定为：

```
uglifyjs "{源}" -o "{产物}" --compress arrows=false --comments "/^!/" -O keep_quoted_props
```

两个参数各挡一类回归（注释在 [126-129 行](../../app/admin/command/Min.php#L126-L129)）：

- `arrows=false`：禁止 uglify 把函数优化成箭头函数，保证产物仍是 ES5；
- `keep_quoted_props`：保住 `obj["class"]` 这种带引号属性名，不加会被还原成 `obj.class`，
  而 IE8 的 JScript 5.8 把保留字属性当语法错误（error 1028）；
- `--comments "/^!/"`：只保留 `/*! … */` 版权头注释。

CSS 命令由 [`Hs::findCommand('csso')` 定位后拼接](../../app/admin/command/Min.php#L204-L208) `{csso} -i "{源}" -o "{产物}"`。
语法红线与验证方法见 [ES5 / IE8 语法红线](es5.md)。

### 1.3 三种失败模式，表现完全不同

| 情况 | 判定代码 | 表现 | 处理 |
|---|---|---|---|
| **缺 `uglifyjs`** | [`command_exists('uglifyjs')`:96](../../app/admin/command/Min.php#L96) | 打印安装提示后 **`return;`**（107 行） | 装 `npm install -g uglify-js`；**注意 `-r all` 时 CSS 也被连带跳过**（`return` 直接结束整个命令） |
| **缺 `csso`** | [`findCommand('csso')`:172](../../app/admin/command/Min.php#L172) | 同样打印提示后 **`return;`**（184 行） | 装 **`csso-cli`**（提示里特意强调不是 `csso` 包） |
| 源文件不存在 | [120-123](../../app/admin/command/Min.php#L120-L123) / [197-201](../../app/admin/command/Min.php#L197-L201) | `跳过: …(文件不存在)`，**继续下一条** | 清单与磁盘不符，改清单或补文件 |
| 单条压缩失败 | [142/217 行](../../app/admin/command/Min.php#L142) | `❌ 压缩失败` + 一条可直接复制的手动排查命令 | 多为源文件语法错误；产物**保持旧内容**（不会被清空），页面照旧能跑但改动作废 |

两个依赖检测的**不对称**值得注意：

- JS 分支用 [`command_exists()`](../../extend/tools/Hs.php#L84-L88)：只跑 `where`/`which` **看退出码**，
  随后**直接以裸命令名 `uglifyjs` 交给 `exec()`**；
- CSS 分支用 [`findCommand()`](../../extend/tools/Hs.php#L98-L144)：按「项目 `node_modules/.bin` →
  系统 PATH（Windows 优先 `.cmd/.exe/.bat`）→ `npx --no-install` 兜底」三级定位，拿到的是可执行绝对路径。

后果：Windows 上如果 npm 只留了 `.ps1` shim（某些 nvm/volta 布局会出现），`command_exists` 判定会通过，
但 `exec('uglifyjs …')` 解析不到 → 报的是「❌ 压缩失败」，不是「缺少依赖」。
遇到这种「提示缺依赖却装了、或不提示却失败」，先看是否存在同名 `.cmd`。

另外：[52-72 行](../../app/admin/command/Min.php#L52-L72) 计算了 `$nodeExec`（Windows 下探测
`C:\Program Files\nodejs\node.exe`），但**全文没有任何一处使用它**——死变量；
非 Windows 分支里 `node -v` 为空会抛 `node environment not found`，这是命令唯一的 node 硬校验。

### 1.4 命令里的死代码（别被它误导）

- [`writeToFile()`](../../app/admin/command/Min.php#L253-L268) 与 [`getStub()`](../../app/admin/command/Min.php#L277-L280)
  **从未在 `execute()` 中被调用**，配套的 `app/admin/command/Min/stubs/{js,css}.stub` 因此是死模板；
- `app/admin/command/Min/r.js`（约 2.8 万行）是遗留的 RequireJS 优化器，**当前压缩流程完全不用它**
  （现在是一个文件一次 uglify 调用，不做依赖合并）。

## 二、「改了没生效」的两大来源

### 2.1 模板样式按开发模式分流，脚本与第三方样式只认 `.min`

脚本与第三方组件样式引的都是压缩产物：`layui.min.js`、`config-admin.min.js`、`layuimini.min.css`、
`themes/default.min.css`（见 [layout/default.html](../../app/admin/view/layout/default.html#L15-L28)
与 [index/index.html](../../app/admin/view/index/index.html#L13-L33)）；
[config-admin.js](../../public/static/config-admin.js#L6-L30) 的 `paths` 里除 `lang` 外全部指向 `.min`。

唯一例外是后台全局样式 `admin/css/public.css`：开发模式（`.env` 的 `APP_DEV=1`，判定走 `is_dev_mode()`）下，
布局与主框架页都改引未压缩的 `public.css`，关掉后回到 `public.min.css`。

所以：**改源文件 ≠ 改生效文件**。判断顺序：

1. 改的是清单里的 16 JS / 5 CSS 吗？是 → 必须重跑 `php think min -r …`（开发模式下的 `public.css` 例外，见上）；
2. 产物的时间戳是否新于源文件？
   ```powershell
   # 逐条核对（True = 产物比源新，正常）
   Get-ChildItem public\static -Recurse -Include *.min.js,*.min.css | ForEach-Object {
     $src = $_.FullName -replace '\.min\.(js|css)$', '.$1'
     if (Test-Path $src) { "{0}  {1}" -f ((Get-Item $src).LastWriteTime -lt $_.LastWriteTime), $_.Name }
   }
   ```
3. 产物是新的但浏览器还是旧的 → 看 2.2 的版本号；
4. 改的是业务控制器 JS → **跟压缩无关**，见 2.3。

### 2.2 版本号 = 静态资源指纹

RequireJS 全局挂 `urlArgs: "v=" + CONFIG.VERSION`（[config-admin.js:4](../../public/static/config-admin.js#L4)），
而 `VERSION` 的取值是（[Common.php:134](../../app/admin/controller/Common.php#L134)、
[ApiController.php:126](../../app/common/controller/ApiController.php#L126) 同一套逻辑）：

```php
'VERSION' => env('APP_DEBUG') ? time() : config('version.version'),
```

| 环境 | `VERSION` | 效果 |
|---|---|---|
| `APP_DEBUG=true` | 每次请求都变（`time()`） | **永不命中缓存**，改完刷新即生效——所以「本地正常、线上一片旧」几乎总是缓存问题 |
| `APP_DEBUG=false` | 固定取 `config/version.php` 的 `version` | 改了静态资源要**同时升 `version`**（或让用户强刷），否则浏览器/CDN 继续用旧的 |

> 模板里的 `<link … ?v={$config.VERSION}>` 走的是同一个值，因此 CSS 与 JS 的缓存刷新是同步的。

### 2.3 业务控制器 JS 从来不压缩

`CONFIG.CONTROLLER_JS_PATH` 由 [`Common::viewInit()`:119](../../app/admin/controller/Common.php#L113-L134) 拼成
`admin/js/{模块}/{控制器}.js`（`require([BASE_URL + CONFIG.CONTROLLER_JS_PATH], …)` 直接加载），
**不在 `php think min` 清单里，也没有 `.min` 版本**。

两个直接后果：

- `public/static/admin/js/**` 的**源文件就是线上执行的文件**，
  ES5 红线必须写在源文件里（现在还有违规，见 [ES5 / IE8 语法红线](es5.md)）；
- 这类文件也不需要压缩步骤，改完只需处理缓存（2.2）。

### 2.4 跑压缩命令的前置条件

```bash
node -v                # 非 Windows 下命令会硬校验 node 是否存在
where uglifyjs & where csso   # Windows 下确认存在 .cmd/.exe（不是只有 .ps1）
npm install -g uglify-js
npm install -g csso-cli        # 注意包名是 csso-cli，命令名是 csso
```

压缩动作应在**开发机**完成，`.min` 产物随包发布；不要在客户生产环境跑构建。

## 三、`config/version.php`

```php
return ['no'=>…,'id'=>…,'name'=>…,'version'=>…,'build'=>…];
```

| 键 | 用途 | 能不能改 |
|---|---|---|
| `no` / `id` | 授权与在线升级比对标识 | ❌ 改了就对不上（文件头注释也这么写） |
| `name` / `version` | 后台显示名 + **静态资源缓存指纹**（2.2） | `version` 在发版时该升；`name` 影响显示 |
| `build` | 构建时间展示 | 发版时更新 |

> **`secret` 键已移除（本节 2026-11-15 订正）**：旧版这里写的是「该文件带硬编码兜底签名密钥，`.env` 没配 `VERSION_SECRET` 也能跑出签名」。
> 现在数组里没有 `secret` 这一项，全仓（含 `vendor/`）检索 `VERSION_SECRET` 与 `version.secret` 命中 0，`.env` 里配不配它都不影响任何行为。
>
> 现在宿主只剩一条外发请求：
> - 在线升级 `Cloud::update()`（[Cloud.php:34-41](../../app/admin/controller/Cloud.php#L34-L41)）提交 `domain` / `license` / `build` / `php` / `email` / `no`。
>
> 原先还有一条「授权校验」请求（`LicenseService::verifyKeyOnline()`，提交 `k` / `h` / `v` / `t` / `email`），
> 它在本仓早已没有调用方（`Config::check_license_key()` 自身未被调用），已于 2026-11-17 连同响应验签、
> 证书失败降级、openssl 缺失降级、软禁用标记 `runtime/license.lock` 整段删除。现在授权只卡
> 「升级 / 插件下载」两个通道，保存配置时不再外呼，详见 [docs/addons/use.md](../addons/use.md) 第十节。
>
> 交付时只检查 `.env` 里**没有** `VERSION_SECRET`（有值就删掉，别跟着包外发）；旧客户站点的 `.env` 里留着这个键也不报错，只是无用项。

> **升级前自动留底、出问题可还原（2026-11-30 起）**：`Cloud::update()` 在解压前调
> [UpgradeBackup::create()](../../app/admin/service/UpgradeBackup.php)，只把「升级包里已经存在、即将被覆盖」的文件
> 复制到 `runtime/backup/upgrade_{时间戳}/files/`（保留原相对路径），同目录 `manifest.json` 记 sha256、来源/目标版本、
> 本次新增了哪些文件、操作人，只保留最近 5 份；**留底失败直接中止升级**，不带着「没备份」的风险解压。
> 执行 `update/{版本}.sql` 前，把 SQL 里出现的每张表存一份 `SHOW CREATE TABLE` 结构底稿到同目录 `schema/`（几 KB，**不含数据**）。
> 后台「插件 → 还原上次整包升级」调 `cloud/restore`（仅 `group_id=1`）：把被覆盖的文件写回、删掉那次升级新增的文件，
> 还原前先把当前内容另存到 `restore_{时间戳}/`；**数据库不还原，插件升级的回退不在此列**。
> 这个按钮只在存在可还原备份时才渲染（[UpgradeBackup::hasRestorable()](../../app/admin/service/UpgradeBackup.php) 判最近一份备份的清单里有没有文件），
> 从没升级过的站点不会看到一个点了只会报错的按钮；那份备份还原成功（确实退回了文件）之后按钮同样不再出现，避免重复点一次同样的还原。
> 整库备份有意不做：`update/*.sql` 只动配置、菜单、权限类小表与新建表，整库 dump 在虚拟主机上会超时、占满磁盘，
> 失败率比升级本身还高。

## 四、`build.php` 与框架 demo

[build.php](../../build.php)（27 行）是 ThinkPHP 3.2/5.0 时代留下的 demo 模块生成配置
（版权注释停在 2006~2018）。**框架 8.x 源码里没有任何读取 `build.php` 的地方，也没有 `build` 命令类**
（在 `vendor/topthink/framework/src` 下检索 `build.php` 与 `class Build` 均无命中）。
因此：

- 不要试图用 `php think build` 生成模块骨架——本项目生成骨架的命令是 `php think curd`（见 [CURD 命令大全](../curd/command.md)）；
- `config/mcp.php` 的 `commands.forbidden` 里也保留了 `build` 这个名字，属于历史黑名单延续，
  在当前 8.x 下本来就没有这个命令。

## 五、检查清单

- [ ] 改了 `plugs/**` 或 `admin/css/public.css` 等清单内文件：开发机重跑 `php think min -r all`，并核对产物时间戳新于源文件（开发模式下只调 `public.css` 时刷新即可，发版前仍须重压）。
- [ ] 缺依赖时**不要只补 JS 或只补 CSS**：`-r all` 任一依赖缺失都会让整条命令提前返回（另一半也没压）。
- [ ] 改了业务控制器 JS（`public/static/admin/js/**`）：不需要压缩，但要过 ES5 语法检查 + 处理版本号缓存。
- [ ] 生产发版：`APP_DEBUG=false` 时同步升 `config/version.php` 的 `version`，否则用户看到旧资源。
- [ ] `.env` 里没有 `VERSION_SECRET`（该项目已随 `config/version.php` 的 `secret` 键一起废弃，见第三节）。
- [ ] `.env` 里没有任何第三方接口密钥（AI、短信、支付）——密钥在后台插件设置或配置表，见 [配置体系](../config/system.md) 第一节。
- [ ] 交付说明里写明「站点根目录指向 `public/`」。
