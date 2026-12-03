# AI 快搭助手（aiassistant）· 变更记录

> **本文件不是现行依据。** 每一版当时改了什么、怎么验证、当时的取舍，都按原样存在这里；
> 文中的旧字段名、旧配置项、旧说法都属于当时的状态，判现在的口径请读同目录 [README.md](README.md)。
> 2026-11-19 起，本插件的版本过程记录只写在这里，不再写进项目根 [WIKI.md](../../WIKI.md) 的变更记录表
> （项目级、跨模块的改动仍记在 WIKI，例如「开发模式总闸」的框架侧部分）。

---

<a id="docs-launch"></a>
## 未发布 · 2026-12-03 · 上线交付与生产收紧口径从 `docs/` 并入本 README

（只改文档：新增本 README 第二十节，收缩 `docs/intro/launch-safety.md` 与 `docs/fhx/ai-mcp.md`，改 `docs/intro/about.md`、`docs/config/system.md`、`docs/faq.md`、`docs/addons/use.md`、`docs/curd/command.md`、`docs/README.md`、`docs/config/static.md`、`docs/fhx/{captcha,front-ui}.md`。无建表、无接口与配置项变化；`info.json` 版本号未动。）

**为什么**：`docs/` 只应写对所有站点都成立的框架级规则。原先 `docs/intro/launch-safety.md` 里写着本插件的建站期配置建议、卸载四步与复验项、客户坚持保留时的收紧表，插件一改名或一加开关，那边就是过期源；`docs/fhx/ai-mcp.md` 第六七节同样按本插件的清表与建模服务写法展开。插件一装一卸，这些位置就会出现死链或过时断言（2026-12-02 修掉的四类插件产物死链是同一病根）。

**怎么改**：

1. 本 README 新增第二十节「上线交付与生产收紧」：20.1 建站期建议配置、20.2 为什么线上不装、20.3 先关总闸再卸载与复验、20.4 保留 / 失去、20.5 客户坚持保留时的最小收紧；第十七节末的反向链接改指本节。
2. `docs/intro/launch-safety.md` 收缩为通用交付手册（打包命令、包内结构、装前检查、安装验收、`.env` 基线）；第五章只写「建站期辅助工具不带到线上」的通用理由与顺序，配置项、表名与复验清单改指各插件目录的 `README.md`，示例里的具体插件名与版本号改为 `{插件名}` / `{版本}` 占位。
3. `docs/fhx/ai-mcp.md` 第六节只留框架对写工具的共同要求（plan 不改东西、一次性消费、apply 前四关、框架表硬拒、高危开关缺失默认拒绝），第七节缩为一节框架级事实；工具参数、护栏、备份格式、提示词口径一律指向插件 README。

**验证**：`php think doc:check` 扫 54 个文件，链接失效 0、行号越界 0、锚点缺失 0、插件产物提示 0；`docs/` 内对 `aiassistant`、`addons/aiassistant/` 的命中为 0。

---

<a id="unreleased-guidelines"></a>
## 未发布 · 2026-12-02 · 项目约定并入插件目录，根目录 `.ai/` 删除

（新增本插件 `guidelines/framework.md`；改本插件 `guidelines/tools.md`、`README.md`、`CHANGELOG.md`；改宿主 `app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`、`docs/fhx/ai-mcp.md`；删除根目录 `.ai/guidelines/symbol-framework.md` 及已空的 `.ai/` 目录。无建表、无新增接口与配置项、无新增权限节点；`framework.md` 与同目录其余 `*.md` 一样属插件自带数据文件，不登记 `file_map.json`，两个宿主类已在账本，账本不变；`info.json` 版本号本轮未动。）

**为什么**：`.ai/guidelines/symbol-framework.md` 装的是项目通用规矩（多应用目录、表名不含前缀、后台声明式写法、JS 兼容 ES5、`vendor/` 零改动）。2026-12-02 think8-mcp 1.1.0 撤掉 MCP 的 Guidelines / Prompts / Skills 三条下发通道后（vendor 里 `GuidelinesLoader` 已查不到），它只剩两个读者——本插件的 `AiAgent` 与 `ModelingAgent`。而 `.ai/` 按 2026-11-10 定下的口径不随交付源码副本保留：交付到客户站点后插件装得上、这份约定却不在，助手读不到就退回通用 ThinkPHP 习惯，把后台控制器写成 `app/controller/XxxController.php`、表名带上前缀、JS 用 ES6——正是 `docs/fhx/ai-mcp.md` 第四节列的「AI 把文件写错目录」首要原因。2.1.8 那次只搬走了插件自己的工具口径，项目约定被留在 `.ai/`，本轮按同一条「插件内容归插件目录」补齐最后一块。

**怎么改**：
1. 新增 `addons/aiassistant/guidelines/framework.md`：原样承接项目约定五段（应用与目录 / 数据库 / 后台页面 / 权限与响应 / 约束），删去末尾「AI 助手专属口径（随插件走）」那段指针（文件已在插件目录内，指针无意义），头部补上归属与装载说明，并注明它与根目录 `AGENTS.md` 第 1 节是同一份规矩的两处抄本、改表前缀 / 时间字段类型 / JS 兼容这几条要两边同步。
2. `AiAgent` / `ModelingAgent` 两处同名 `appendPackagedGuidelines()` 同步改：项目约定改读插件目录 `framework.md`，仍标「以下为本项目约定」排在最前；glob 追加其余 `*.md` 时跳过同名文件，避免同一份内容拼两遍、也避免它被误标成「本插件的工具口径」。拼接顺序与优先级（项目约定在前、工具口径在末位权重更高）不变。
3. `guidelines/tools.md` 头部指向项目约定的那行改指同目录 `framework.md`。
4. 文档口径：本插件 `README.md` 第六节「文件落点」重写 + 变更索引补一行；`docs/fhx/ai-mcp.md` 第四节末条与第七节的追加路径同步。

**边界**：根目录 `.ai/` 仍在 `CodeEditService::DENY_PREFIX` 与 `read_file` 的禁读名单里，本轮不动（防御性保留，将来若重建该目录仍拦得住）。约定搬进 `addons/` 后不再是 AI 改不了的文件（`addons/` 在写白名单内，框架闸门只判 `app/` 与 `route/`）——与同目录 `tools.md`、`data-scope.md` 现状一致，经用户确认不额外加禁写拦截，只在文件头部写明归属由人工维护。另：本文件与 `AGENTS.md` 那份重复仍在，只是从「宿主↔AGENTS」变成「插件↔AGENTS」。

**验证**：
- `php -l` 两个宿主类无语法错误；
- 反射调用 `appendPackagedGuidelines('')`：`AiAgent` 与 `ModelingAgent` 均返回 9492 字，「以下为本项目约定」出现在首部，`符号象框架项目约定` 只出现 1 次（未被 glob 重复拼接），三段块标按 framework → data-scope → tools 顺序落位；正文里含「框架文件硬闸门」、`read_file`、`bigint(20)`，且不再出现旧路径 `.ai/guidelines`；
- 磁盘：`.ai/guidelines/symbol-framework.md` 已删，`Test-Path .ai` 为 `False`；全仓 grep `symbol-framework` 仅剩文档里的历史叙述（CHANGELOG 旧版正文、`docs/fhx/ai-mcp.md` 第四节“已撤”表与删除说明）；
- 未做浏览器实跑对话（只改拼接读路径，提示词正文未动）。

---

<a id="unreleased-toolfailure"></a>
## 未发布 · 2026-12-02 · 工具失败改抛 `ToolFailure`：外部 MCP 回 `isError`，站内助手可重试的失败不再被拦

（新增宿主 `app/mcp/ToolFailure.php`；改 `app/mcp/WebToolBase.php`、`app/mcp/BusinessReadyTool.php`、`app/mcp/WebSearchTool.php`、`app/mcp/WebFetchTool.php`、`app/service/ai/AiAgent.php`；无建表、无接口与配置项变化，`info.json` 版本号未动。）

**为什么**：工具失败原来是 `return ['error' => ...]`，对两条通道都不理想。外部 MCP 客户端只看到一段普通文本，`result.isError` 不置位，模型把失败当「正常结果」读，不会改参数重试；站内助手虽然读得到 `error` 字段，但 `AiAgent` 按「工具没抛异常 = 成功」记 `status=ok`，不登记「同参数不再执行」名单，模型可以拿完全相同的参数连试十来次，白烧 token。另一方面 `think8-mcp` 1.0.6 已把 `isError` 通道修好（`-32603` 改成 `result.isError`），工具侧不改就接不上。

**怎么改**：新增 `app\mcp\ToolFailure extends \RuntimeException`，第二个构造参数 `retryable` 标记「同参数重试有意义」。四个失败点全改抛它：`BusinessReadyTool`（控制器不存在 / 无法确定表名 / 表无字段，均标 `retryable`——模型可以先补生成或建表再回来）、`WebSearchTool` 14 处、`WebFetchTool` 7 处（网络、限流、HTTP 非 2xx 标 `retryable`；未启用、未配 Key、参数非法、URL 被安全策略拒绝不标）、`WebToolBase::json()`（编码失败）。`AiAgent::executeTool()` 在 `CodeLintException` 之后加 `catch (ToolFailure $e)`：回给模型的文本仍是 `{"error": "..."}`（与改造前逐字一致），`status` 取 `$e->isRetryable() ? 'ok' : 'error'`，只有不可重试的才进 `failedCalls`。`ModelingAgent` 不登记短路名单，`catch (\Throwable)` 原样兜住，无需改。

**边界**：`app/mcp` 下的 `return ['error' => ...]` 已全部清掉；建模类工具（`modeling_create_table` / `modeling_alter_table` / `modeling_generate_crud` / `modeling_register_menu`）与 `db_clear_table` / `code_edit` 的失败本来就在 `ModelingService` / `DbClearService` / `CodeEditService` 里 `throw new`，经 Server 的 `catch (\Throwable)` 落 `isError`，本轮无需改（曾误判为「工具透传 error 数组」，已实测纠正）。另：`code_edit` 等两段式工具的 `required` 只能留空（plan 要参数、apply 只要 `plan_id`），补静态 `required` 会把 apply 打断，所以缺参靠服务侧抛异常 → `isError`。开发模式总闸（`is_dev_mode()`）与 `inputSchema` 校验都在工具执行之前，被它们拒掉的调用走不到这里。

**验证**：
- `php -l` 六个文件全过（ToolFailure / WebToolBase / BusinessReadyTool / WebSearchTool / WebFetchTool / AiAgent）；
- 全仓检索确认 `app/mcp` 下已无 `json(['error' => ...])` 返回，也没有别处直接 `new` 这三个工具（都走注册器）；
- `ToolFailure` 行为：默认 `isRetryable=false`，传 `true` 得 `true`；
- 宿主实跑 `php think mcp:serve`（`Start-Process -RedirectStandardInput`，勿用 PowerShell 管道）：`tools/list` 里工具名是 `modeling_business_check`；传 `{"controller":"crm/NotExist"}` 回 `isError:true` + 「没找到控制器 app/admin/controller/crm/NotExist.php，这个模块可能还没生成（先用 modeling_generate_crud 生成页面）」；传空参数被协议层拦下回 `isError:true` + 「缺少必填参数 controller」，工具未执行；
- 六个建模 / 清理工具空参实跑（`modeling_create_table` / `modeling_alter_table` / `modeling_generate_crud` / `modeling_register_menu` / `db_clear_table` / `ui_locate`）：前五个全回 `isError:true`，正文为服务侧具体原因（「table 必填（不含表前缀，如 crm_customer）」「href 与 title 必填」），`ui_locate` 空参按设计正常返回；由此确认建模工具的 plan 报错本来就走 `isError`，无需改造；
- 站内助手侧的 `catch` 分支按代码审查 + `php -l` 确认，未做浏览器联调（文本形态与改造前一致，`status` 只影响短路名单）。

---

<a id="v2127"></a>
## 2.1.27 · 2026-12-02 · 后台注入改成钩子，不再往宿主模板里插代码

（改宿主 `app/admin/view/layout/default.html`（加一行 `{:hook('admin_page_end')}`，删掉原来的标记块与两个空 `<script>`）；改本插件 `Plugin.php`（新增 `admin_page_end()`）、`README.md`、`CHANGELOG.md`、`info.json`；删除 `patches/admin-layout.json` 与整个 `patches/` 目录。无建表、无新增接口与配置项、无新增权限节点；模板属框架文件不进账本，`patches/` 是插件自带文件也不在账本里，`file_map.json` 不用动。）

**为什么**：后台悬浮面板原来靠补丁改宿主模板——安装时把一段带标记的代码插进 `app/admin/view/layout/default.html`，卸载再按标记删。三个后果：① 卸载后留两个空 `<script></script>`，源码一直脏；② 升级不会更新已插入的块（`applyMarkerPatch()` 见标记即跳过），老站点改了判断条件不生效；③ 宿主模板是所有插件共用的文件，每个要注入的后台插件都得再改一次。

**怎么改**：宿主在模板 `{__CONTENT__}` 之后留一行 `{:hook('admin_page_end')}`，插件在 `Plugin.php` 里写同名的公开方法 `admin_page_end()` 输出加载脚本——框架扫公开方法时自动把这个名字登记成钩子，插件不用写任何配置。权限判断原样搬进方法：先 `auth('aiassistant.index/index') !== 1` 早退，再叠 `allow_group_id` 分组闸门，任一不满足返回空串。没装、停用不再需要自己判——框架 v1.2.7 只给 `install` 与 `status` 都非空的插件登记钩子。

**边界**：插件方法抛异常会让整个后台页面报错（`hook()` 没有兜底），所以判断逻辑里不调可能抛错的外部服务，配置读取有 `function_exists` 保护；`enabled()` / `disabled()` 仍会被登记成同名钩子（基类没有这两个方法），属历史行为，无调用方，本轮不动。

**验证**：
- `php -l addons/aiassistant/Plugin.php` 通过；
- 应用上下文探针：`config('addons.hooks')` 里出现 `admin_page_end => ["aiassistant"]`，`method_exists` 为真；同一上下文里 `hook('admin_page_end')` 无异常，无会话时返回空串（长度 0）；
- 匿名访问后台登录页 HTTP 200、26KB，不含 `AI_ASSISTANT_FLOAT_LOADED`，也没有把 `{:hook(...)}` 原样吐出来（说明模板编译正常、无监听时返回空串）。

---

<a id="vnext-injector"></a>
## 未发布 · 2026-12-02 · 前台注入器先判登录再读插件配置

（只改宿主 `app/service/ai/FrontAssistantInjector.php`；无建表、无接口与配置项变化，`info.json` 版本号未动。）

**为什么**：企业官网前台绝大多数请求是匿名访客，而注入器原来先读插件配置（`get_addons_info()` + `get_addons_config_value()`，含配置缓存读取），最后才判 `session('admin')`；匿名访客每页白做约 1 毫秒，页面越多越亏。

**怎么改**：把 `$admin = session('admin')` 与 `empty($admin['admin_id'])` 早退移到 `text/html` 判断之后、插件 `status` / `install` 与配置读取之前；后面的 `inject_front_group_id` 分组判断继续用同一个 `$admin`，不重复取。

**边界**：注入本来只对已登录管理员生效（前台与后台共用一个 session），匿名访客不进任何插件逻辑；已登录时的注入内容、开关、分组判断都不变。

**验证**：`php -l` 通过；未登录访问前台首页 HTTP 200，页面无 `AIASSISTANT_BOOT` 注入标记（Trace 调试面板里的 `aiassistant/Plugin.php` 是文件清单，不是注入）；`/admin.php` 302 到登录页。已登录态的注入未做浏览器联调（读取方式未改，仅调整判断顺序）。

---

<a id="vnext"></a>
## 未发布 · 2026-11-30 · 密钥改存后台设置、打包时自动清空

（改宿主 `app/mcp/WebToolBase.php`、`app/mcp/WebSearchTool.php`、`app/mcp/WebFetchTool.php`、
`app/service/ai/LlmClient.php`、`app/admin/command/AddonPack.php`、`app/admin/controller/aiassistant/Index.php`、
`app/admin/view/aiassistant/index/index.html`；改本插件 `config.php`、`README.md`、`CHANGELOG.md`。
无建表、无新增接口与权限节点；`info.json` 版本号本轮未动。）

**为什么**：共享虚拟主机（新网等）不允许把站点根绑到 `public`，站点根被当作网站根时 `.env` 能被直接下载；
而本仓没有 `addon_config` 表，后台插件设置走 `Addons::setConfig()` 把表单整份 `var_export` 写回 `config.php`，
密钥只要落进文件就会随插件包分发。两头都不安全，所以改成「密钥只存后台设置 + 打包时清空」。

**怎么改**：
1. `config.php` 的 `api_key` 写入本机真实密钥，并加 `'secret' => true`；新增 `web_search_api_key`（Tavily / Serper
   的 Key，带 `secret` 标记，用 DeepSeek 搜索时留空即与模型共用 Key）；`base_url` / `api_key` 的 `tip` 改为
   「填这里，不要写进根目录 .env」。
2. `WebToolBase::deepseekKey()` 与 `WebSearchTool` 的 Tavily / Serper Key 读取顺序翻转：
   **后台插件设置优先，`.env` 仅作旧站兼容**；`WebFetchTool`、`aiassistant/Index.php`、`view/aiassistant/index/index.html`
   的「去 .env 填 Key」提示全部改为指向「插件管理 → AI快搭助手 → 设置」。
3. `AddonPack` 新增 `stripSecrets()`：打包时把带 `'secret' => true` 的配置项 `value` 置空，
   并从 `.env` 删除 `AIASSISTANT_API_KEY`。

**验证**：改动 PHP 逐个 `php -l` 通过；临时探针读配置得 `api_key_len=35 prefix=sk-` / `env_has_key=0` /
`is_configured=1`（说明密钥从 `config.php` 读到、`.env` 已无、功能仍判为已配置）；
`php think addon:pack aiassistant` 输出「密钥字段已清空 1 个」，解包读 `config.php` 为 `'value' => ''`、
包内真实密钥零命中（探针与测试包已删）。

**边界**：`.env` 只是不再承载**第三方接口密钥**，程序自己的运行开关（`APP_DEBUG` / `APP_DEV` / `APP_HOST` 与
内部随机串）仍在里面；旧站如果只把 Key 放在 `.env` 里，不填后台也能用，但不会再有任何文档推荐该做法。

---

<a id="v2126"></a>
## 2.1.26 · 2026-11-29 · 带前台页面的插件自动带伪静态设置

（改宿主 `app/service/modeling/PluginBuilder.php`、`app/service/modeling/ModelingService.php`、`app/mcp/GenerateCrudTool.php`、`app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`；
改本插件 `skills/addon-dev.md`、`guidelines/tools.md`、`README.md`、`CHANGELOG.md`、`info.json`。
无建表、无新增接口与配置项、无新增权限节点；五个宿主类均已在 `file_map.json` 登记，账本不变。）

**为什么**：AI 生成的插件只产出 `info.json` / `Plugin.php` / `menu.php` / `install.sql` / `uninstall.sql`，没有 `config.php`，
后台插件列表就不出现「设置」按钮（设置入口按 `config.php` 是否存在判定）；即便手写了 `config.php`，
没自带 `config.html` 会落到默认模板，而默认模板的数组分支写死了图片定位控件、提交名是 `row[pos][extimg]`，
伪静态填了也存不进去。结果就是插件前台页面只能走 `/addons/{插件}/{控制器}/{操作}` 长地址，
没法像 `source` / `dchaxun` 那样配 `/trace`、`/h5/login` 这类短地址。

**怎么改**：
1. `modeling_generate_crud` 新增可选参数 `front_pages`（键=对外地址，值=`控制器/操作`；也收 `[{path,controller,action}]`
   与三段 `插件/控制器/操作`，但首段必须是本插件）。`ModelingService::frontPages()` 统一校验地址格式、
   段名与条数（≤30），归一化成三段后传给生成器。
2. `PluginBuilder::build()` 增加前台规则入参：只在「本次声明了前台页面」或「插件包里已有 `controller/*.php`」时，
   补出 `config.php`（一个 `rewrite` 项，已预填规则、带占位符与生效说明）与 `config.html`
   （支持增删行 / 拖拽排序 / 冲突提示，模板与 `addons/source/config.html` 同源但不含溯源专属文案）。
   已存在的两份文件不覆盖：避免冲掉使用者手填的规则，也避免 apply 阶段按文件冲突整批拒绝。
3. plan / apply 返回体带 `rewrite` 与 `rewrite_note` / `rewrite_hint`，写清「保存一次设置或启用一次插件才生效」
   「未命中回退长地址」「前台页面必须放插件自己的 `controller/` 与 `view/`」。
4. 系统提示词（`AiAgent` / `ModelingAgent`）、`guidelines/tools.md`、`skills/addon-dev.md` 三处同步：
   什么情况传 `front_pages`、前台页面放哪、交付时怎么说明。

**验证**：
- `php -l` 五个宿主 PHP 文件均通过；
- 反射调 `frontPages()`：`{"/query":"index/query"}` → `{"/query":"zzft/index/query"}`；三段 `zzft/Index/check` 通过并把控制器小写；
  对象数组写法通过；`no-slash`、`other/index/q`（首段非本插件）、`index`（只有一段）三种非法值均当场拒绝并给出中文原因；
- 内存跑 `PluginBuilder::build()`：带规则时文件清单多出 `config.php` + `config.html`，无规则且无 `controller` 目录时不产出；
- 生成的 `config.php` 写入 `runtime/tmp/` 后 `php -l` 通过（随后删除）；`config.html` 含 `fieldlisttpl`、`{case array}`、
  `row[{$key}]`、`rewrite_conflicts`、增删行与拖拽按钮；
- 预置一份 `config.php` 再 build：返回清单里没有 `config.php`（不覆盖）、磁盘原文（sentinel 标记）未被改动、
  `config.html` 照常补齐；测试目录已删净；
- 用生成器真实产出 `config.php` + `config.html`，再按「配置数组 → 设置页模板」渲染一遍：输出 3394 字节，
  `fieldlist` / `name="row[rewrite]"` / 表头「对外地址」都在，**PHP 警告 0 条**；配置项已按 `addons/source/config.php`
  补齐 `rule` / `msg` / `ok` / `extend`——`Addon::config()` 只给 `value` 做 `default` 兜底、不补这些键，缺了会刷
  `Undefined array key`；
- 未做浏览器实测：设置页实际渲染与保存需登录后台，留待使用中验证（模板结构与 `source` 现网页面同源，风险主要在文案）。

**边界**：
- 只认「插件自己 `controller/` 下的前台控制器」；建在宿主 `app/index/` 的页面短地址指不过去，提示词已写明；
- 生成时刻能否预填依赖助手传 `front_pages`；漏传时，后续补前台页面需手工补 `config.php` 的 `rewrite` 一行
  （`skills/addon-dev.md` 已写死这条）；
- 配置文件已存在时不自动合并新增规则：多张表分次生成时，新页面的规则要人工加到已有 `config.php` 里。

> **同轮补记（2026-11-29 后半天）**：宿主默认模板 `app/admin/view/addon/config.html` 已改为按类型通用渲染
> （`string`/`text`、`number`、`textarea`、`select`、`radio`、`switch`、`array` 都能出控件，提交名统一 `row[键名]`），
> 本节「没自带 config.html 会落到默认模板、伪静态填了也存不进去」的说法自此不再成立。
> 生成器仍自带 `config.html`，理由是它把表头换成「对外地址 / 控制器操作」并附规则说明与地址冲突提示；
> 「默认模板那一段是证书合成控件」已删除。`skills/addon-dev.md` 的口径已同步。

---

<a id="v2125"></a>
## 2.1.25 · 2026-11-29 · 体检补第八项：时间字段能存能导

（改宿主 `app/mcp/BusinessReadyTool.php`、`extend/tools/excel/Excel.php`、`app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`；改本插件 `skills/business-ready.md`、`guidelines/tools.md`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点；`BusinessReadyTool` / `AiAgent` / `ModelingAgent` 三个宿主类已在 `file_map.json` 登记，账本不变；`extend/tools/excel/Excel.php` 是项目公共库，不属任何插件，不进插件账本。）

**为什么**：repair 插件验收时连撞两个必崩点，都不是生成器的错，但两套体检都没拦住。

1. 审批与完工保存必失败：控制器写 `date('Y-m-d H:i:s')` 进 `bigint` 列，本库 `sql_mode` 含 `STRICT_TRANS_TABLES`，报 `Incorrect integer value`。生成器本来会对这类列成对生成 `get/setXxxAttr`（2.1.13 起），但 `approve_time`、`finish_time` 是后加字段，没重跑生成，方法就缺了；`checks` 查字段控件，`modeling_business_check` 查七项业务可用，都不查「转换方法齐不齐」。
2. 导出必白屏：模型访问器已把秒值转成 `2026-11-29 21:50:16`，控制器导出列又标成 `'type' => 'date'`，`Excel::formatting()` 再调 `date($fmt, $value)`，PHP 8 对字符串抛 `TypeError`。默认导出列全是 `text` 不会踩，只有手写 `buildExportColumns()` 才可能写错，同样没人复查。

**怎么改**：
1. `modeling_business_check` 增第八项（`key = datetime`）：扫表结构里的整数型日期列（`tinyint`/`smallint`/`mediumint`/`int`/`bigint`，且字段名以 `_time`/`_date` 结尾或注释带 `{date}` 一类标记，排除 `id`/`create_time`/`update_time`/`delete_time`），要求模型里成对存在 `getXxxAttr` / `setXxxAttr`；再解析控制器 `buildExportColumns()` 里 `'type' => 'date'` 的字段，若模型对这些字段有读方法，报「导出会抛错」。两条都过才算过，缺哪条就在 gap 的 `detail` 里分点写清「为什么缺」，`howto` 给具体补法与涉及文件。
2. `Excel::formatting()` 的 `date` 分支加兜底：`is_numeric($value) ? date($arg, (int) $value) : (string) $value`。已经是日期文字的原样输出，秒值照旧格式化。这让「模型转了一次、导出又转一次」这类手写错误不再白屏，但体检仍会报出来要求改对。
3. 技能 `skills/business-ready.md` 七项 → 八项（增「时间能存能导」一行）；`guidelines/tools.md` 与 `AiAgent` / `ModelingAgent` 的两处提示词同步列上「时间字段存取」。

**验证**：
- `php -l` 三个 PHP 文件无语法错误；
- 反射调 `Excel::formatting`：「2026-11-29 21:50:16」原样返回、`1764424276` 格式化为「2025-11-29 21:51:16」、空值返回 `null`；
- 对 `repair/Order` 跑完整 `modeling_business_check`：`ready=true`，8 项通过，`checked.intDates = [report_time, approve_time, finish_time]`；
- 反向验证解析能力：拿修复前的导出列代码（两列 `date`）喂 `exportDateFields()`，返回 `[report_time, finish_time, create_time]`；`studly('approve_time')` 得 `ApproveTime`；
- 对 `crm/Contract` 复跑：`intDates` 为空（它的日期列是原生 `DATE`/`DATETIME` 或审计列），未新增误报，原有 5 条缺口不变。

**边界**：
- 日期列按「整数型 + 名字/注释标记」识别，原生 `date`/`datetime`、`varchar` 存日期文字的列不在此列（不需要转换）；
- 只查模型方法在不在，不校验方法体写得对不对（写了直接返回 `$value` 也算过）；
- `Excel` 兜底不改变正常秒值的输出，也不修正脏数据——真正的修法仍是模型与导出列配对。

---

<a id="v2124"></a>
## 2.1.24 · 2026-11-29 · 没权限就不显示 AI 图标

（改宿主 `app/admin/view/layout/default.html`、`app/admin/view/common/foot.html`；改本插件 `patches/admin-layout.json`、`patches/admin-foot.json`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点；两个视图文件属框架文件，不进插件账本，本插件只持有注入块。）

**现象**：右下角 AI 悬浮图标对所有管理员都显示；没有 AI 权限的账号（非超管、且管理组未勾选任何 `aiassistant.*` 节点）点开提问，助手只回一句「您无此操作权限」（2026-11-29 报障截图）。图标一直在，点开却用不了，等于给每个管理员挂了一个坏入口。

**根因**：两个注入点（`layout/default.html`、`common/foot.html` 的标记块）只输出无条件的加载器，没有任何权限判断；而后端 `Index::assertAllowed()` 与权限中间件是拦的——前端不留口子，后端却拒绝。

**怎么改**：把判断写进标记块内部的 PHP（`<?php if ($__ai_float_ok): ?>` 只包住加载 `floating.js` 的那段 JS），判据两条同时成立：
1. `auth('aiassistant.index/index') === 1`——与后端拦截同一套函数（超管全放行，其余按管理组规则）；
2. `allow_group_id` 为 0（不限制）或等于当前管理员 `group_id`——与 `Index::assertAllowed()` 的配置闸门一致。

判断放在标记块内，卸载时 `revertMarkerPatch()` 会把整块内容（含 PHP）一起删掉，留一个空 `<script></script>`（既有行为，属预期）。`patches/*.json` 的 content 用一次性脚本从视图回写，自检与视图逐字一致（含行首缩进）。

**验证**（测试站 fhx.laikephp.cn）：
- `php -l` 两个视图模板无语法错误；
- 用真实会话跑 `AuthService::can()`：`admin`（`admin_id=1`，组 1）节点权限 1、`159159`（`admin_id=2`，组 4）为 0；`allow_group_id` 当前为 `1`；按同一判断模拟两侧输出 `showIcon=1` / `showIcon=0`；
- 浏览器刷新（当前登录为超管）：页面 HTML 中无 PHP 源码残留、标记块与加载器均在、图标照常显示（对超管属正确行为）。

**边界**：
- 补丁幂等，**已安装站点升级不会自动更新这段标记块**，要用老站点生效需手工替换块内容或卸载重装；
- 组 4 等无权限账号「看不到图标」需用该账号登录刷新确认（本机只能用超管会话）；
- 只挡住图标入口，不等于收窄权限：直接访问 `/admin.php/aiassistant.index/index.html` 仍由后端拦截，返回同一句「您无此操作权限」。

---

<a id="v2123"></a>
## 2.1.23 · 2026-11-29 · 「确认执行」按钮落到回复下方

（改宿主 `public/static/admin/js/aiassistant/floating.js`、`public/static/admin/js/aiassistant/index.js`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点；两个 JS 均已在 `file_map.json` 登记，账本不变。）

**现象**：助手回复「确认要执行的话，请在下方点「确认执行」」，用户滚到回复下面只看到「复制 / 重新生成」，找不到按钮（2026-11-29 报障，清空 `ymwl_admin_log` 那一轮；从库里看，计划确实建了（`plan_id`、`applied=false`），用户只能手打一句「确认执行」才把事做完）。

**根因**：流式事件顺序是 `tool` → `plan` → `text`。`plan` 到达时 `renderPending()` 把卡片 append 到日志末尾，随后 `text` 才 `beginAiMessage()` 新建气泡追加在它后面，卡片被顶到文字上方；`done` 里 `finishBubble()` 又把「复制 / 重新生成」插到气泡之后。助手文案说的是「下方」，按钮实际在「上方」，一错位就变成「按钮不见了」。

**怎么改**：`renderPlan()` 返回新建的节点、`renderPending()` 返回本次真正新建的卡片数组；`send()` 用 `roundPlans` 收集本轮卡片，在 `done` 与「用户停止」两条收尾路径上调用 `placePlansAfterReply()`，把卡片整体插到最后一条 AI 回复之后（`.ai-fx-actions` / `.ai-msg-actions` 之前）。对话页 `index.js` 同一口径（jQuery 版）。卡片仍在生成过程中即时出现，只是收尾时落位；`markPlanApplied()` 按 `data-plan` 查按钮，移动不影响「已执行」置灰。

**验证**（测试站 fhx.laikephp.cn，真实登录态；用假的 SSE 流回放 `text / tool / tool_result / plan / text / done`，**不调用模型、不写库**）：
- 悬浮面板：DOM 顺序变为「AI 文本 → 待确认卡（按钮：确认执行）→ 复制 / 重新生成」，MutationObserver 记录到卡片在收尾时被重新挂载；
- 对话页 `aiassistant.index/index`：同样顺序，`button.ai-plan-confirm[data-plan]` 在最后一条 `.ai-msg-ai` 之后；
- `node --check` 两个 JS 均通过。

**边界**：历史回放的计划卡仍不给按钮（一次性计划，旧 `plan_id` 点了只会报失效），本次只改实时轮卡片的落位。

---

<a id="v2122"></a>
## 2.1.22 · 2026-11-29 · 改完页面在浏览器里真打开验一遍

（新增宿主 `public/static/admin/js/aiassistant/pagecheck.js`（已登记 `file_map.json`）；改宿主 `public/static/admin/js/aiassistant/index.js`、`public/static/admin/js/aiassistant/floating.js`、`app/admin/view/aiassistant/index/index.html`、`app/service/ai/AiAgent.php`（只在「生成与改码后自检」提示词里补一句页面自检）；改本插件 `skills/admin-page.md`、`README.md`、`CHANGELOG.md`、`info.json`；项目侧改 `docs/frontend/basics.md`。无建表、无新增接口、无新增配置项与权限节点。）

**为什么**：修一个「点一下按钮样式就崩」的问题时发现，AI 改完页面只跑 `php -l` / `node --check`——这类错误静态检查全绿，只有真的点一下才暴露（删掉基础类 `layui-btn` 后按钮掉回浏览器原生方框），它也不会主动去读同模块兄弟页面的正确写法。结果同一个坑要人工复现、人工指出才改对。

**怎么改**：
1. 规矩（知识库）：`skills/admin-page.md` 与 `docs/frontend/basics.md` 都写明「切换选中态只切修饰类，绝不删基础类」，给出正反例，并要求动这类交互前先读同模块兄弟页面。
2. 手脚（浏览器自检）：新增 `pagecheck.js`，在 AI 助手所在的浏览器里用**同源隐藏 iframe** 打开刚改的页面——不需要服务器装 Node，也不需要装浏览器插件。它按 `data-*` 属性分组找出页签式按钮（2~8 个一组，最多 3 组），逐个点击，比对点击前后的 class 与边框样式，检查按钮指向的面板是否真的显示出来，并统计 4xx/5xx 资源与错误页。
3. 自动触发：对话页 `index.js` 与悬浮球 `floating.js` 在本轮出现 `code_edit`（`app/admin/view/{模块}/{控制器}/{动作}.html`）或 `modeling_generate_crud` 后，回复结束自动验一遍，每轮最多 2 个页面。前台来源不跑（没有可推导的后台控制器地址）。
4. 结果回灌：没问题显示一行「页面自检通过」；有问题列出前 6 条并给「让助手修」按钮，点了把问题清单直接填进输入框发送。

**验证**（测试站 fhx.laikephp.cn，真实登录态）：
- `node --check` 三个 JS 均通过；
- 对话页内 `AIPageCheck.run('/admin.php/repair.order/index.html')`：`ok=true`、耗时 3.2 秒、0 处问题；
- 真实对话：让助手给 `repair/order/index.html` 的「维修工单」按钮加 `title`，确认执行后对话里出现「页面自检通过：已真实打开并点过页签，没有发现样式或报错问题。」（该测试改动已还原）；
- 构造 bug 页（点击时删掉基础类 + 面板不切换）：报出 3 处 `class_lost` 与 1 处 `panel_not_switched`；不存在的动作能识别为「系统发生错误」而不是误判通过；
- 提示块渲染：边框 `1px solid #ffb800`、背景 `#fffbf0`、按钮为 layui 橙色；桌面左缩进对齐提示行，窄屏贴边。

**边界**：只在后台页面跑；只点页签式按钮，文字含删除 / 清空 / 退出 / 重置的一律跳过；不模拟登录，用当前浏览器已有会话；单页加载超时 15 秒即放弃并提示「人工刷新确认」。

---

<a id="v2121"></a>
## 2.1.21 · 2026-11-29 · 生成中可以点「停止」

（改宿主 `app/admin/controller/aiassistant/Index.php`、`public/static/admin/js/aiassistant/index.js`、`public/static/admin/js/aiassistant/floating.js`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点；三个文件均已在 `file_map.json` 登记，账本不变。）

**为什么**：提问发出去以后，如果模型开始跑一长串工具（读十几个文件、改多个文件、建表），中途发现问错了、或者看到它要去改一个不对的文件，没有任何办法打断——只能关页面，而关掉页面后端仍在跑：token 照烧，工具可能接着改代码。企业日常用起来，一次误发要等几分钟，还得回头逐个检查它动过哪些文件。

**怎么改**：
1. 后端 `Index::stream()` 开头加 `ignore_user_abort(true)`：默认设置下客户端断开后 PHP 会在下一次输出时直接结束脚本，下面 catch 里的收尾根本跑不到，已完成的工具轮白跑。
2. `Index::sseSend()` 改为「先 echo + flush，再判断 `connection_aborted()`」并抛 `RuntimeException('客户端已断开连接，已停止生成')`：PHP 只有真正尝试写过一次才会更新断连状态，先判断永远是 false。异常冒泡到 `stream()` 的 catch，按已落库的工具轮 `RunStore::abort()` 标「中断可续跑 / 失败」。
3. 对话页 `index.js`：`AbortController` 中断 `fetch`；生成中发送按钮变红字「停止」，点一下断开；`AbortError` 不当失败处理，收尾气泡、清掉进行中的工具提示、提示「已完成的工具轮已保存」。停止后 `pollResume()` 轮询 `messages`（服务端要到下一个事件输出时才发现断连，这之前 run 仍是「执行中」），收尾后 `saved>0` 弹「继续」，`saved=0` 提示直接重发。
4. 悬浮球 `floating.js` 同一套：`state.abortCtrl` / `stoppedByUser`；发送按钮三态（发送 / 停止 / 发送中…）；`offerResume()` 自己给「继续」按钮，`send({resume:true})` 复用已有的续跑接口，不用跳到对话页。
5. 浏览器没有 `AbortController` / `fetch` / `TextDecoder`（走 `chat` 回退）时按钮只显示「发送中…」，不做能停的假承诺。

**验证**（测试站 fhx.laikephp.cn，真实浏览器 + 真实库）：
- `php -l app/admin/controller/aiassistant/Index.php`、`node --check` 两个 JS 均通过；
- 对话页：发送后 **1.09 秒**按钮变「停止」（`layui-btn-danger`），点击后 **0.99 秒**恢复「发送」，提示「已停止生成。已完成的工具轮已保存…」；库里 run 31 `status=3`（rounds=0 / saved=0，err=客户端已断开连接，已停止生成）；
- 工具轮中途停止（已完成 29 轮后）：run 33 `status=2`、`saved=89`，页面顶部出现「上次对话在第 29 轮工具后中断（2026-11-29 14:57），已保存 89 条进度。继续 / 先不继续」；
- 悬浮球（对话记录页）：按钮 **0.998 秒**变「停止」（`ai-fx-btn-stop`），工具轮完成后停止 → run 34 `status=2`、`saved=3`，面板出现「已保存 3 条进度，可以从断点接着跑：继续」；点「继续」后按钮变「停止」、run 34 变 `status=4`（已接续），再次停止后 run 35 `status=3`；
- 两个入口控制台无报错。

**边界**（界面文案与文档同步说明）：
- 停止最迟在下一个事件输出时生效：正在执行的那个工具会跑完，不会半路掐断（掐断会留下改了一半的文件）；
- 模型请求已经发出时停止，这次请求上游仍会计费（要等它返回、下一次输出时才发现连接已断）；
- 一轮工具都没跑完就停止 → `saved=0` 判失败，没有「继续」，直接重新发送即可；当前这一轮里已执行、但整轮未完成的工具结果不会落库，续跑会重跑该轮。

---

<a id="v2120"></a>
## 2.1.20 · 2026-11-29 · 工具提示带上「读了哪个文件、第几行」

（新增宿主 `app/service/ai/ToolArgs.php`（已补登 `file_map.json`）；改宿主 `app/service/ai/ChatStore.php`、`app/service/ai/AiAgent.php`；改本插件 `public/static/admin/js/aiassistant/index.js`、`floating.js`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点。）

**为什么**：2.1.18 为了不让页面卡死，把历史里的工具调用参数整段去掉了，结果对话页和悬浮球只剩「已调用 read_file」「正在调用 定位页面元素」——一排几乎一样的行，看不出读了哪个文件、第几行、定位的是哪个页面哪个元素，复盘时还得去详情页一条条翻原文。参数正文（整份文件、选中元素 HTML）确实不能下发，但路径、行号、表名、选择器这些短标识既省地方又正好是用户要看的。

**怎么改**：
1. 新增 `app/service/ai/ToolArgs.php`：按各工具真实 schema 维护一份定位字段白名单与单值字符上限（`path`、`start_line`、`max_lines`、`table`、`page_url`、`controller`、`selector`、`text`、`keyword`、`query`、`url`、`href`、`plugin`、`plan_id` 等）；路径类字段超长直接丢（那不是路径），文本类截断保留前缀；`html`、`content`、`old`、`new`、`columns` 这类正文键根本不进白名单。历史回放与流式事件共用这一份规则，避免两处各写一套。
2. `ChatStore::detailMessages()` 的瘦身分支改调 `ToolArgs::briefFromJson()`，每条调用回传 `{name, args}`（之前只有 `name`）。
3. `AiAgent::handleToolCall()` 的 `tool` 与 `tool_result` 两个流式事件带上 `args` 摘要，实时提示与历史回放口径一致。
4. 前端 `index.js` 与 `floating.js` 各新增 `toolTarg()` / `shortUrl()`：拼出「app/service/ai/AiAgent.php · 第 401-800 行」「/admin.php/aiassistant.index/index · div#ai-chat-send · 「发送消息」」这类说明，单行超 120 字符截断。`read_file` 的参数是 `start_line + max_lines`（没有 `end_line`），结束行按 `start_line + max_lines - 1` 算；`ui_locate` 没有 `page_url` 时退回 `controller/action`。
5. `floating.js` 的 `TOOL_TITLES` 补齐到与对话页同一份 28 项（之前少 `get_log_summary`、`get_routes`、`get_config` 等，遇到就显示英文工具名）。

**验证**：
- `php -l app/service/ai/ToolArgs.php`、`node --check index.js`、`node --check floating.js` 均通过；
- 用真实参数样本 17 条（读文件整份/续读、批量改文件、定位元素、按表名与按匹配看结构、应用计划、注册菜单、看日志等），从两个真实 JS 文件里截出 `toolTarg()` 各跑一遍：渲染结果 **0 差异**，示例：读取整份文件 →「（app/service/ai/AiAgent.php · 第 401-800 行）」；定位页面元素 →「（/admin.php/aiassistant.index/index · div#ai-chat-send.layui-btn · 「发送消息给助手看看效果」）」；看表结构 →「（匹配 studio）」；应用计划 →「（计划 mdl_4b7cd445d453d9f4）」；
- 用真实库会话 3（243 次工具调用）跑一遍：240 次能显示定位（98.8%），唯一空着的是 `get_routes` 3 次（该工具 schema 本身无参数，属正常）；最长渲染 118 字符（120 字符截断生效）；
- `ToolArgs::briefFromJson()` 真实参数抽检：`read_file` 得到 `path/start_line/max_lines`；`ui_locate` 得到 `page_url/controller/action/selector/text`，`html`/`module` 被丢弃；非法 JSON 返回空数组；
- 瘦身版整包（会话 3、425 条消息含 243 条调用摘要）247,518 字节，调用摘要平均约 60 字节/条，不影响 2.1.18 的体积收益。

**口径**：只影响提示行文案，不落库、不改历史内容；参数正文一律不带，看完整过程仍去「对话记录」详情页；`index.js` 与 `floating.js` 的 `toolTarg()` 是同一份规则的两份实现，改一处必须同步另一处（两文件里都写了这条提醒）。

---

<a id="v2119"></a>
## 2.1.19 · 2026-11-29 · 发给模型的历史工具结果只留结论：同一次提问的重复输入降八成

（改宿主 `app/service/ai/AiAgent.php`；改本插件 `config.php`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与权限节点；`config.php` 属插件自带文件不入账本。）

**为什么**：2.1.18 解决的是浏览器卡死，发给模型的上下文一个字节没动。实测会话 5：第一次提问 54 次请求累计输入 1,193 万字符、第二次 100 次请求 5,554 万字符、第三次 40 次请求 1,295 万字符，合计 7,384 万字符（对应当天 usage 表三次请求 1,591 万 prompt tokens）。其中九成以上是同一批工具原文在每次请求里被反复重发：每调一次工具，下一次请求就把此前所有工具结果原样再发一遍，轮数越多越贵。原有的 `max_tool_result_bytes`（32,768 字节）只管单条大小，管不了重复。

**怎么改**：`AiAgent` 新增 `compactToolOutput()`，在 `run()` 与 `runStream()` 每次请求前复制一份消息、折叠后交给模型：
1. 最近 4 次工具结果保留原文（模型正据此决定下一步，掐掉容易做错）；
2. 更早的工具结果超过 800 字符时，结构化结果只留结论字段（`success`/`ok`/`error`/`message`/`applied`/`plan_id`/`action`/`table`/`file`/`mode`/`affected`/`count`/`total`/`truncated`/`note`），数组字段只留前 3 项、字符串截 200 字；纯文本保留前 65% 与后 30%，中间替换为「已折叠 N 字符，需要明细请重新调用工具」；
3. 模型发出的调用参数同样折叠（`foldToolCallArgs()`）：改代码会把整份文件塞进参数（单条最长 25,104 字符），折叠后只留 200 字以内的短值（文件路径、表名、检索词），长文本换成「[已折叠 N 字符]」、数组换成「[已折叠 N 项]」，并加 `_folded` 标记写明「要再次执行请重新读取原文后重新生成参数，不要直接复用」——防模型照抄不完整的参数去写文件；解不开的非法 JSON 原样保留（参数必须是合法 JSON，否则接口直接报错）；
4. 只改发给模型的副本，`$messages` 原数组不动：落库、断点续跑、对话详情页仍是原文；消息条数、`tool_call_id`、顺序全部保持，避免接口报「找不到配对的工具调用」；
5. 新增配置项 `tool_output_compact`（默认开启）；保留条数 4 与 800 字符写在 `compactToolOutput()` 里作默认，要调时改那里的 `intConfig` 默认值。

**验证**：
- `php -l app/service/ai/AiAgent.php`、`php -l addons/aiassistant/config.php` 通过；`get_addons_config_value('aiassistant','tool_output_compact')` 读到 `'1'`；
- 用真实库会话 5（421 条消息、227 次工具调用）跑 `compactToolOutput()`：消息体与参数合计 `947,572 → 114,817` 字符（降 88%），其中工具结果 `692,659 → 69,621`、调用参数 `254,913 → 45,196`（38 个调用被折叠）；消息条数 421 不变、`tool_call_id` 变动 0、最近 4 次工具结果与参数保持原文；
- 抽检形态：`read_file` 结果 10,192 → 133 字符（只留文件路径与行数结论）；待确认计划 918 → 146 字符，仍带 `applied:false` + `plan_id` + `action` + `table`（模型仍知道「有计划等确认」）；建表参数 885 → 140 字符，保留 `table`/`comment`，`columns` 折为「[已折叠 9 项]」并带 `_folded` 标记；纯文本表结构 1,018 → 788 字符（首尾保留、中间省略）；
- 折叠后所有 `tool_call_id` 仍与 assistant 的调用一一配对（227/227、孤儿 0、未应答 0）、整体 `json_encode` 正常；库内原本就有 1 条非法参数 JSON，折叠逻辑不对其做改动（原样透传，不引入新的非法参数）；
- 按 60 条历史上限 + 轮内累积重算：三段提问原始输入 7,384 万字符，按同比例估算折叠后约 880~950 万字符（降 86%~88%），对应那天 1,591 万 prompt tokens 可降到 200 万上下（约为原费用的七分之一）。

**口径**：折叠只影响「发给模型看的历史」，不影响库里存的内容与页面展示；模型需要明细时会重新调工具（多一次工具调用，成本远低于每轮重发几万字）；`tool_output_compact` 关掉即回到旧行为。判据是「早期步骤的原文，对下一步决策的边际价值低于重发成本」。

---

<a id="v2118"></a>
## 2.1.18 · 2026-11-29 · 长会话不再越聊越卡：只画最近 40 条、下发数据去掉工具原文

（改宿主 `app/service/ai/ChatStore.php`、`app/admin/controller/aiassistant/Chat.php`；改本插件 `public/static/admin/js/aiassistant/index.js`、`floating.js`、`app/admin/view/aiassistant/index/index.html`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点；上述宿主文件与两个 JS、一个模板均已在 `file_map.json` 登记，账本不变。）

**为什么**：用户反馈对话聊到凌晨 2 点「不刷新加载内容了」。查当天日志：00 点 56 行、01 点 30 行、02 点与 03 点各 0 行，11 点才有记录——那一刻请求根本没到服务器，卡在浏览器端；库里会话 5 共 421 条消息、69 万字符，其中工具结果 68.8 万（占 99.5%），整段以 1.23 MB 内联进页面，打开实测 1.62 秒。前端只从每条工具结果里取一个「计划执没执行」的标记，原文属白传；再叠上「历史一次全画 + 流式每个字都强制滚到底」，会话越长越慢，最后就是标签页无响应、点刷新也发不出请求。

**怎么改**：
1. 后端瘦身（`ChatStore::detailMessages($id, $withToolContent = false)`）：**默认就不回传**工具结果原文与工具调用参数，只摘出历史计划卡需要的白名单字段（`applied`/`plan_id`/`action`/`table`/`file`/`mode`/`ddl`/`diff`/`files`/`menus`，已执行的计划直接给空），工具调用参数只留工具名（前端只用名字合并「调用工具」那一行）；对话页与 `messages` 接口不传参即走瘦身。详情页（`Chat::detail`）显式传 `true`，完整记录不受影响。默认值反过来而不是在调用处传 `false`，是因为反过来的语义更稳：忘了传参的调用方拿到的是轻量数据，要看原文必须明说；`Index.php` 两处调用处（第 68、518 行）保持不传参，各加一行注释说明“不传参＝瘦身版”，避免后人当成漏传又加回去。
2. 前端只画最后一屏（`index.js`）：最近 40 条，顶部「加载更早的 N 条（前面还有 N 条）」，补历史时按高度差回填滚动位置，不会跳走；`append()` / `renderPlan()` 支持指定容器与全局下标，分片渲染不再每条都滚到底。提问导航改为按整段历史生成，编号与「第 N 问」始终一致；点到还没画出来的提问会先往前补齐再跳。
3. 滚动合并：`scrollBottom()` 改成 `requestAnimationFrame` 合并，流式长回复每帧最多滚一次；点导航跳转前清掉排队中的「滚到底」，避免刚跳过去又被推回底部。
4. 悬浮球（`floating.js`）消费同样的 `plan` 字段，回放历史计划卡行为不变。

**验证**：
- `php -l app/service/ai/ChatStore.php`、`node --check index.js`、`node --check floating.js` 均通过；
- 下发体积（真实库实测）：默认瘦身 `376,978` 字节，显式要求全量 `1,228,365`（会话 5）；会话 3 `743,483 → 231,900`；会话 4 `425,238 → 159,416`；会话 5 的 227 条工具结果 `content` 全部为空、70 张未执行计划卡字段完整（`applied`/`plan_id`/`action`/`table`/`ddl`），`tool_calls` 参数总字节清为 0；
- 浏览器实测（会话 5，421 条消息）：对话页 HTML `1,495,178 → 493,946` 字符（降 67%），元素 `1,333 → 572`，DOMContentLoaded 696ms；首屏只画 27 个节点（5 条 AI 回复 + 20 行工具合并 + 8 张历史计划卡），顶部"加载更早的 40 条（前面还有 381 条）"；点一次补 40 条（剩余 341）、滚动距底部 0.57px 不跳走；「提问定位（3）」点第 2 问自动补齐历史（子元素 58 → 161）、定位到聊天区顶部 +8px、高亮 1.8 秒、抽屉自动关；对话页与详情页控制台均 0 报错；
- 详情页 `id=5` 仍为全量：421 条、254 个工具结果块、单块最长 31,727 字符原文可见，顶部目录 3 项正常。

**口径**：40 条是首屏渲染量，不是消息上限，历史都在内存里，往上翻只是把它画出来；对话页看不到工具结果原文属预期（要查完整过程去「对话记录」详情页）；不改表结构、不加接口、不加权限节点。

<a id="v2117"></a>
## 2.1.17 · 2026-11-29 · 长对话加「提问定位」：对话页与对话记录详情页都能按提问跳转

（改本插件 `public/static/admin/js/aiassistant/index.js`、`chat.js`、`app/admin/view/aiassistant/index/index.html`、`app/admin/view/aiassistant/chat/detail.html`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项、无新增权限节点，`file_map.json` 不变——两个 JS 与两个模板本就已登记。）

**为什么**：会话 5 这类 3 次提问、消息 600 余条的长会话，详情页一口气铺开几十万像素的工具结果与代码，想回头看「第 2 问当时是怎么说的」只能手动滑半天；对话页聊天框只有 440px 高，长回复一多，前面的提问就更找不着。用户要求「增加提问者的导航功能方便定位，提问过 2 次以上才需要」。

**怎么改**：
1. 对话页（`index.js` + `index.html`）：工具条末尾新增「提问定位（N）」按钮，点开右侧抽屉（固定宽度 320px / 最宽 86%），逐条列出「第 N 问 + 摘要」。摘要剥掉悬浮面板带的【页面上下文】块、压平空白、截前 60 字，与列表页标题同一口径。点一条：`#ai-chat-log` 平滑滚到该条提问、橙色描边高亮 1.8 秒、抽屉自动关；「关闭」、点遮罩、按 Esc 都能收起。
2. 提问条数 < 2 时按钮与抽屉均不出现；切换会话或新对话时目录跟着重算（`renderHistory` 里把缓存置 -1 强制重建，避免两个会话提问数相同导致不刷新）；**只在条数变化时重建列表**，AI 回复过程中不重绘，用户正看着目录不会闪。
3. 详情页（`chat.js` 新增 `Controller.detail()` + `detail.html`）：内容右侧常驻一列「提问定位」（`position:sticky` 吸顶、自身超高时独立滚动），顶部写「共 N 次提问」；点击整页平滑滚到对应提问、高亮 1.8 秒。窄屏（≤768px）改为内容上方一行标题，点「展开」列出问题、点完自动收起；回宽屏时切回常驻列。
4. 不改后端：两个页面都是扫描已渲染的提问块生成目录，不新增接口；详情页也不需要新增动作——后台 loader 会按 `CONFIG.ACTION` 自动调用 `Controller.detail()`，此前这个方法不存在，现在补上即可。

**验证**：
- `node --check`：`index.js`、`chat.js` 均通过；
- 模板渲染（ThinkPHP 模板引擎直渲，不落盘）：3 条提问的会话渲染出 3 个 `.ai-cr-user`、目录容器与列表容器都在，`<div>` 开闭 18/18 配对；空消息会话走 `{empty}` 分支，「该会话暂无对话消息」正常，目录容器不报错；
- 浏览器实测（会话 5，3 次提问）：
  - 详情页：`#ai-cr-nav` 可见、标题「共 3 次提问」、目录 3 项，点第 2 项后 `scrollY` 从 0 到 38887、目标 `getBoundingClientRect().top=12`（正好在视口顶部）、class 带 `ai-cr-flash`；控制台 0 报错；
  - 对话页：按钮文本「提问定位（3）」、聊天区 `scrollHeight=10230 / clientHeight=464`，点开后抽屉 `display:flex`、遮罩 `block`、列表 3 项；点第 2 项后聊天区 `scrollTop` 9766→1997、抽屉自动关闭、目标高亮；控制台 0 报错；
  - 证据：以 `cache:'no-store'` 拉线上 `index.js`（61283 字节）含 `ai-chat-nav-list` 等新增标记，排除旧缓存误判；
  - 两次异常均属测量环境，不作为缺陷：① 详情页首次加载后第一次点击时 800ms 采样未看到 `ai-cr-flash`，reload 后在 0/100/300/800/1500ms 采样均能看到，判断为首次测量时序；② 对话页「真实鼠标点击」两次都没执行成功（浏览器窗口被最小化，`innerWidth/innerHeight=0`、`elementFromPoint` 返回 null），改程序化 `click()` 后事件探针记录到 `btn:click` + `doc:click:ai-chat-nav-btn`，抽屉正常打开——绑定与逻辑已验证，真实鼠标场景仍需用户在日常浏览器里点一次确认。
  - 布局复验（同源 iframe 固定视口，避开窗口最小化）：修了一个自己引入的错——根元素当初只写了 `class="layuimini-main"`，样式却用 `.ai-cr-wrap.has-nav`，flex 永不命中，目录被挤到正文末尾（页面 12.6 万 px 处），已给模板补上 `ai-cr-wrap` class。复验：1100px 下 `display:flex`、正文 767px + 目录 232px（x=818 在正文右侧、同顶部对齐）、目录 3 项；375px 下 `display:block`、目录 `position:static` 且默认折叠、按钮显示「展开」、3 项；对话页抽屉 `display:flex`、宽 320px、遮罩可见、3 项。

**口径**：入口门槛是「提问 ≥ 2 次」，只问一句话不占界面；高亮 1.8 秒后自动褪去，不改变任何数据。悬浮面板（`floating.js`）本轮不动——它没有独立的历史浏览页，等有需求一并做。

<a id="v2116"></a>
## 2.1.16 · 2026-11-29 · 新建文件被误判成「改框架」：红线闸门只判磁盘上已存在的文件

（改宿主 `app/service/ai/CodeEditService.php`；改本插件 `README.md`、`guidelines/tools.md`、`config.php`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项，`allow_framework_edit` 默认值不变。）

**为什么**：使用者实测「设备维修管理」模块时，助手要补详情页、补校验，却提示「插件安装后新增文件会被框架红线拦住，需要你在插件设置里打开「允许AI修改框架文件」」。实际上它要新建的是使用者自己的业务文件（`app/admin/validate/repair/Order.php`、`app/admin/view/repair/device/view.html`），根本不该按框架拦。根因：`isFrameworkFile()` 只问「路径在不在插件账本里」，不问「文件是不是已经存在」；而新建文件永远不可能提前登记在账本里，于是**所有新建都成了「框架文件」**——闸门从「拦改框架」变成了「拦你自己加东西」。

**怎么改**：`isFrameworkFile()` 在「落在 `app/` / `route/` 且不在账本」之后、判定为框架之前，加一道 `is_file()`：磁盘上还不存在的路径直接放行。理由：框架自带的代码一定已经存在，一个还没落盘的文件不可能是框架的；已存在的无账本文件仍照旧拦住，红线不破。plan 与 apply 两处共用同一判定，apply 时若文件已被别人创建，仍会按框架拒绝（不会覆盖框架文件）。同步订正四处口径：`README.md` 删掉旧的「手工新建会被误判、需临时打开开关」的代价说明；`guidelines/tools.md` 与 `config.php` 的开关说明补「新建文件不判框架」；提示词不用动——它此前只是如实转达拦截。

**验证**：`php -l` 通过；四种场景实测——新建验证器 `app/admin/validate/repair/Order.php` 放行、新建详情页视图 `app/admin/view/repair/device/view.html` 放行、改已存在的框架文件 `app/admin/service/AddonService.php` 仍拒绝、改账本内的业务文件 `app/admin/controller/repair/Device.php` 放行；`php think doc:check` 无硬错误。

**口径**：闸门仍是「插件账本补集」，只是加了「已存在」这个前提。`allow_framework_edit` 默认保持 `0`；使用者无需为了补自己的页面去打开它。

---

<a id="v2115"></a>
## 2.1.15 · 2026-11-29 · 生成页面只是骨架：加业务可用体检、支持一次改多个文件

（新增宿主 `app/mcp/BusinessReadyTool.php`、本插件 `skills/business-ready.md`；改宿主 `app/service/ai/CodeEditService.php`、`app/mcp/CodeEditTool.php`、`app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`；改本插件 `mcp_tools.php`、`guidelines/tools.md`、`file_map.json`、`README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项。）

**为什么**：生成器产出的是可运行的骨架——列表、增删改查、关联选择都有，但列表搜不了、没有详情页、状态只能进编辑表单改数字、服务端没有校验、金额没有合计。使用者拿到的「客户管理系统」看着像系统，日常干不了活。根子不在生成器会不会渲染，而在交付流程的终点定错了：此前 `checks` 清空就算完成，`checks` 只查字段与控件对不对，不查业务能不能用。

**怎么改**：
1. 新增只读工具 `modeling_business_check`（`app/mcp/BusinessReadyTool.php`）：按七项标准逐条查生成物——列表能不能搜、有没有详情页、状态有没有流转动作、服务端有没有生效校验、金额数量有没有合计、关联列会不会只显示数字、按钮有没有权限、归属列有没有按人过滤；返回 `ready`、`ok[]`、`gaps[]`，每条 gap 带 `detail`（为什么算缺）、`howto`（本项目具体怎么写）、`files`（动哪个文件）。
2. **校验规则按「生效」判，不按「写了」判**：该项目的校验入口是 `app/admin/validate/{模块}/{类名}.php`（`Curd` trait 的 `$modelValidate` 为 true 时才走），模型里的 `$rule` 根本不会被调用；三种情况分别报「没验证器文件 / `$rule` 是空壳 / 有规则但控制器没开 `$modelValidate = true`」，避免补了一个不生效的校验还以为过了。同时按业务惯例把备注、说明、附件类字段（`remark` / `note` / `memo` / `description` / `attachment` / `files` / `images` 等）排除在必填之外——这些列在库里也是 NOT NULL，但若算进必填，助手会给「备注」加 `require`，员工填单时被迫写备注才算交差。
3. `code_edit` 支持一次改多个文件：新增 `files` 参数（每项 `path/mode/old/new`，最多 8 个、整批新内容合计 ≤384KB、同批不允许重复路径）。`planCodeEdit` 先整批预检（路径、框架红线、hash、old 唯一）再签发计划；`applyCodeEdit` 全部 hash 通过才消费计划、全部备份成功才写，任一文件语法校验不过就**整批回退**（已写还原、新建删除）；plan 里统一存 `files`，旧的平铺格式仍能 apply。返回体单文件时字段不变；批量时 `file` 为「共 N 个文件」、`files` 为路径与增删行数、`diff` 拼接全部预览，前端两个入口不用改就能显示。背景：补一个页面的业务缺口通常要同时动模型、控制器、视图、列表 JS 四个文件，一次一文件要四轮往返，还容易在中间被打断。
4. 提示词（`AiAgent` 与 `ModelingAgent`）：流程终点从「生成成功」改为「业务体检 → 按缺口补代码 → 再体检到 ready」；新增「页面只是骨架，交付标准是业务能用」「业务规则要问对」（单据先问锁不锁字段、搜哪几个、谁能看）「别把补好的东西覆盖掉」（已定制的页面不要直接 force 重生成，加字段用 code_edit 增量改）三段；`lintRetryBlocked` 兼容 `files` 批量提交，任一批内文件超限就整体拦下。
5. 新增技能 `skills/business-ready.md`：七项标准的「为什么 + 本项目怎么做」、按项目写法整理的可照抄骨架（搜索与合计、查看按钮与 `view()`、状态流转动作与按钮、控制器开关 + 验证器规则、单据锁定），以及「不要造空壳」的底线。
6. 文档口径：`guidelines/tools.md`、`README.md`（工具说明、变更索引）同步；`file_map.json` 登记 `app\mcp\BusinessReadyTool.php`。

**验证**：
- `php -l`：`BusinessReadyTool.php`、`CodeEditService.php`、`CodeEditTool.php`、`AiAgent.php`、`ModelingAgent.php` 全过；
- 体检实测：`crm/Contract` 与 `erp/Sale` 均 `ready=false`、`gaps=5`（详情页 / 搜索 / 状态流转 / 校验 / 合计），`ok` 含关联名称与按钮权限；`source/Uncode` 能正确报「验证器是空壳」，`source/Company` 只报缺详情页；`system/Models` 这类非 CURD 模块返回「模型文件不存在，请显式传 table」；
- 批量改实测（临时脚本，跑完即删）：两个文件一次 plan/apply 双双落盘；第二个文件语法故意写错时第一个文件被还原、新建文件被删除；旧的单文件 `path` 写法仍可用；
- `McpToolRegistry::custom()` 含 `modeling_business_check`；`file_map.json` 可解析；
- **服务层真实对话实测一轮**（不建表、不改文件，只读）：向 `AiAgent::run()` 提「用业务可用体检看一下 crm/Contract 缺什么」，7.9 秒、30263 token；模型自动命中技能「业务可用标准」、主动调用 `modeling_business_check`，把 5 条缺口按业务优先级排好并逐条给出补法（含虚拟搜索字段 + `whereIn`、`operat` 包数组、`changeStatus` 走 `data-request`、验证器两步），主动说明「本次未改任何文件」，还自行纠正了体检里 `remark` 被算成必填的问题（据此加了上面的排除规则，复测必填字段由 8 个降为 7 个）。中间一次 `read_file` 报错是模型去核实「验证器文件确实不存在」，非路径缺陷（五种写法实测均可读）。

**口径**：体检只负责如实报缺口，补不补、补到什么程度仍由模型按提示词执行（与 `checks` 同一口径，不是无人值守自动修复）。「整批回退」指本次这一批，不回溯更早的改动；备份与变更记录页的还原口径不变。**界面点击级的整轮对话实测未做**（需要登录态），但已在服务层用真实模型跑通一轮只读对话（见验证最后一条）；流式输出与前端渲染仍待人工在浏览器确认。

---

<a id="v2114"></a>
## 2.1.14 · 2026-11-29 · 列表数据范围：口径固化成文档，并内置到 CRUD 生成器

（新增本插件 `guidelines/data-scope.md`；改本插件 `skills/admin-page.md`、`prompts/build-module.md`、`README.md`、`CHANGELOG.md`、`info.json`；改宿主 `app/admin/command/Curd/BuildCurd.php` 与 `templates/controller/indexMethod.code`、`templates/controller/controller.code`、`templates/view/index.code`。无建表、无新增接口与配置项。）

**为什么**：列表按人看数据这件事此前只在具体项目里口口相传，助手每生成一张带负责人列的表就要人重新说一遍，漏一句就是整表数据对所有人可见；同一个系统里还会出现两种口径（一张表按 `admin_id` 过滤、另一张按 `owner_admin_id`），同一个人在两处看到的数据对不上。上一稿只写口径文档，仍然靠模型每次主动照做——`php think curd` 直接跑出来的页面既没有页签也没有条件，助手偷懒一次就漏；这轮把规则下沉到生成器本体，命令与 `modeling_generate_crud` 两条路径共用同一个 `BuildCurd`，改一处全部生效。

**怎么改**：
1. 新增 `guidelines/data-scope.md`：判定顺序（有 `owner_admin_id` → 只用它过滤；只有 `admin_id` → 不带页签只加服务端范围；两列都没 → 不动），明写**两列并存以 `owner_admin_id` 为准、不再叠 `admin_id` 限制**，并补「生成器已内置」一节，手工改已有页面时才往下看代码。
2. 生成器 `BuildCurd` 新增 `$dataScopeField` 与 `detectDataScope()`（在 `setTable()` 里 `detectRelations()` 之后跑）：两列都在取 `owner_admin_id`，只有 `admin_id` 取 `admin_id`，都没有置空。
3. 模板加三个占位：`indexMethod.code` 的 `{{dataScopeCode}}`（写入 `$where = $this->buildDataScopeWhere($where);`）、`controller.code` 的 `{{dataScopeMethod}}`、`view/index.code` 的 `{{dataScopeTab}}`；`renderController()` 的「无关联就不生成 index」判断与 `renderView()` 的替换数组同步补键，避免生成物里漏出 `{{...}}`。
4. 生成 `buildDataScopeWhere($where)`：有 `owner_admin_id` 时按 scope 1/2/3 拼条件（团队在 `'ALL'` 下用 `owner_admin_id <> 自己`），只有 `admin_id` 时按 `group_id > 1` 加 `admin_id in`；取不到可见人用 `['字段', '<', 0]` 恒假兜底，不返回全量、也不留空条件。
5. 生成 `add()` 补默认负责人（`owner_admin_id` 为空才写当前登录人，表单选了就尊重）、`edit()` 与 `delete()` 按记录 `owner_admin_id`（或 `admin_id`）走 `modifyPermissionsByIds()`、`buildExportQuery()` 复用同一套条件，导出与列表同源。
6. `edit()` 覆盖与关联字段的 `edit()` 覆盖互斥：有关联时校验行注入 `buildRelationMethods()`，无关联时由 `buildDataScopeMethod()` 生成，二者只出一份。
7. **修正上一稿的坑**：`admin_id` 那段 `getViewAdminIds($this->admin, false)` 在角色权限是「本人」时返回空数组，列表一条不剩；改为 `true`（本人本就该看到自己这条），文档同步改成「必须传 `true`」。
8. `skills/admin-page.md` 加指针；`prompts/build-module.md` 第 5 步改为「生成器已自动处理，只需核对」；`README.md` 同步变更索引与第五节口径。

**验证**：
- 只读生成（不写盘）：`BuildCurd::render()` + `getFileList()` 试了 5 种表——只有 `admin_id`（`system_uploadfile`）、反射伪造 `owner_admin_id`、两列都没有（`addon`）、有外键与 `admin_id`（`addon_aiassistant_message`）、强制注入外键（模拟关联）：产物分别是服务端范围限制 / 三页签加 scope 条件 / 不生成任何范围代码 / `edit` 与 `delete` 各一份且带校验，控制器产物 `php -l` 全过；
- 关联与数据范围并存时 `public function edit(` 只出现 1 次，未出现重复方法；
- 页签联动依据 `public/static/plugs/easy-admin/easy-admin.js` 的 `element.on('tab(nav-tabs-index)')`（无搜索按钮时走 `table.reload` 兜底），导出按钮的 `submitForm()` 会把 `init.where` 一并带进 URL，故 `scope` 在导出时也生效；
- 文档体检：`php think doc:check` 无硬错误；`info.json` JSON 可解析。

**口径**：表里有 `owner_admin_id` 就以它为准（即使同时有 `admin_id`）；只有 `admin_id` 时用 `getViewAdminIds($this->admin, true)` 且不带页签；取不到可见人时条件恒假、不返回全量。`guidelines/*.md` 与 `skills/*.md` 一样属插件自带数据文件，不登 `file_map.json`；宿主 `BuildCurd` 与模板属框架生成器代码，本次按用户明确要求修改。

---

<a id="v2113"></a>
## 2.1.13 · 2026-11-28 · 整型存秒值的日期列，模型自动补读写转换

（改宿主 `app/admin/command/Curd/BuildCurd.php`、`app/admin/command/Curd/templates/model/model.code`、`app/mcp/CreateTableTool.php`、`app/service/ai/AiAgent.php`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`；改 `docs/frontend/date.md`、`docs/curd/table-spec.md`、`docs/intro/db-spec.md`、`docs/fhx/ai-mcp.md`、`docs/fhx/es5.md`、`docs/faq.md`。无建表、无新增接口与配置项。）

**为什么**：2.1.12 让生成器按列类型配日期控件，还剩一个 2.1.12 汇报里点过名的口子——`docs/curd/table-spec.md` 的示例把 `birthday`、`next_follow_time` 存成 `int(11)` 秒值，却写着 `{date}(date)` / `{date}(datetime)`。日期控件提交的是 `2026-11-28` 字符串，落进 int 列会报 `Incorrect integer value`（严格模式）或被截成 `2026`；编辑回显时又把 `1795795200` 原样塞进控件。项目既有口径是「时间字段用整型存秒」（`docs/intro/db-spec.md` 第 11 行），不动存储习惯，就得让模型把两个方向转过来。另外，同一轮里用户明确了一条存储底线：**时间戳一律 `bigint`，`int` 到 2038 年就溢出**（程序要按百年标准做），所以示例与全仓口径一并从 `int(11)` 收敛到 `bigint(20)`；转换代码仍认整个整型家族，老表的 `int` 列不用改也能用。

**怎么改**：
1. 新增 `BuildCurd::buildDateTransformModel()`：遍历主表字段，`formType` 是 `date` 且列类型是 `tinyint` / `smallint` / `mediumint` / `int` / `bigint` 的，成对生成 `getXxxAttr()` / `setXxxAttr()`：
   - 读：秒值按控件精度格式化（`date`→`Y-m-d`、`datetime`→`Y-m-d H:i:s`、`year`→`Y`、`month`→`Y-m`、`time`→`H:i:s`），空值返回 `''`（不让编辑页里显示一个 0）；
   - 写：`''` / null 按列可空性给 `0` / `NULL`；10 位以上纯数字当秒值直通；其余交 `strtotime`，`year` / `month` 先补 `-01-01` / `-01` 再解析（`strtotime('2026')` 会被当成时间 20:26）；
   - 跳过 `id` / `create_time`（add / edit 视图本来不出这两个控件）、`varchar`（存日期文本，转了反而坏）、`DATE` / `DATETIME` 列（本来就能存字符串）。
2. `templates/model/model.code` 加 `{{dateTransform}}` 占位，`renderModel()` 传入；没有这类字段时为空，生成物与 2.1.12 一致。
3. AI 侧口径补一句：`bigint` 存秒值的日期列必须写 `{date}(date)` 指定精度，生成器才会补转换，且时间戳列一律 `bigint(20)`、不要用 `int`（`CreateTableTool` 类型说明 / 描述与 `comment` 参数、`AiAgent`「字段注释即控件」段、`docs/fhx/ai-mcp.md`）。
4. 顺手修正 2.1.12 插入代码后失效的行号链接：`docs/frontend/date.md` 5 处、`docs/curd/table-spec.md` 3 处（`checkContain` → 1579-1587、`dateDefineByType` → 1589-1611、`renderData` → 935-1104、`renderJs` → 1427-1518、add/edit 跳过 → 1265/1344、`getXxxList` → 模型侧 1184-1188 与控制器侧 1130-1134）。
5. 时间戳存储口径统一改 `bigint(20)`：`docs/curd/table-spec.md` 示例表 5 列（`birthday` / `next_follow_time` / `create_time` / `update_time` / `delete_time`）、要点与第六节约束表，`docs/intro/db-spec.md` 时间字段行与「注释即控件」表，`docs/frontend/date.md` 3.2 与排查表，都写明 `int` 到 2038 年溢出、新表禁用。
6. 修正另一批早已漂了的行号：`docs/fhx/es5.md` 5 处、`docs/faq.md` 4 处指向 `BuildCurd.php` 的链接（`formatColsRow` → 1618-1621、操作列 → 1504、开关列生成 → 1453 / 1455 / 1458、`checkContain` → 1579-1587）。

**验证**（反射实跑，只读不写盘）：
- 合成列集跑 `renderData()` + `renderModel()`：`birthday int(11) '客户生日{date}(date)'` → `Y-m-d` 读写转换；`next_follow_time int(11) '下次跟进时间{date}'` → `Y-m-d H:i:s`；`effective_date`（`date` 列）、`varchar` 列、`id` 都不生成；改成 `bigint(20)` 列同样生成（`create_time` 仍被跳过）；
- 生成的模型临时文件实跑：写 `2026-11-28` → 存 `1795795200`、读回 `2026-11-28`；写秒值直通；写 `''` → NOT NULL 列存 `0`、可空列存 `NULL`，读回都是 `''`；写 `2026`（年控件）→ `1767196800`（2026-01-01），没被当秒值；
- 真实表回归：`addon_crm_contract`（3 个 `date` 列）、`addon_studio_notice`（`effective_date`）生成的模型**不含任何 `Attr` 方法**，生成物与 2.1.12 一致；
- 长跨度实测：`strtotime('2100-01-01')` = `4102416000`、`strtotime('2999-12-31 23:59:59')` = `32503651199`，都是 11 位，`bigint(20)` 存得下、`int` 存不下（这正是改 `bigint` 的理由）；
- `php -l` 三个 PHP 文件通过；`php think doc:check` 无硬错误。

**口径**：时间戳列一律 `bigint(20)`（`int` 到 2038 年溢出，新表禁用；老表的 `int` 列不改也能用）。`date` / `datetime` / `timestamp` 列直接存日期字符串仍是首选；整型秒值是历史习惯（`create_time` 一类），配了 `{date}` 才生成转换。列表列仍不带时间处理、搜索仍是 `%*%` LIKE——对秒值列搜不到，属已知限制。

---

<a id="v2112"></a>
## 2.1.12 · 2026-11-28 · 生成器按列类型自动配日期控件，DATE 列不再能选时间

（改宿主 `app/admin/command/Curd/BuildCurd.php`、`app/service/modeling/ModelingService.php`、`app/mcp/CreateTableTool.php`、`app/service/ai/AiAgent.php`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`；改 `docs/frontend/date.md`、`docs/curd/table-spec.md`、`docs/intro/db-spec.md`、`docs/fhx/ai-mcp.md`。无建表、无新增接口与配置项。）

**为什么**：2.1.11 收尾时留了一条——日期列如果注释只写 `{date}`，生成器给的 `data-date-type` 一律是 `datetime`（弹出日历还能选时分秒），要只选日期必须记得写 `{date}(date)`。再往下一层还有更麻烦的：生成器认日期只认**字段名以 time / date 开头**（`checkContain()` 实为前缀比较，变量名却叫 Suffix），`start_date`、`end_date`、`effective_date` 这类常见命名一个都命不中，日期列在表单里直接退化成纯文本框；用户得先知道 `{date}` 这套注释语法才救得回来。

**怎么改**：
1. 新增 `BuildCurd::dateDefineByType($type)`：按 `SHOW FULL COLUMNS` 的列类型给控件精度——`DATE`→`date`、`DATETIME`/`TIMESTAMP`→`datetime`、`TIME`→`time`、`YEAR`→`year`，非日期列返回 null。
2. `renderData()` 主表与关联表各加一条：列类型是日期就配 `date` 控件，不管字段名与注释（注释里显式写了 `{formType}` 的仍优先，走前面的 `isset($formType)` 跳过）。
3. add / edit 视图的 `date` 分支：注释里显式写了合法 `(define)` 以它为准，没写或写非法值才按列类型取；列类型不是日期（varchar / int 靠名字或注释认成日期的）仍回退 `datetime`。
4. `visualChecks()` 的日期检查改成兜底说明（列类型自动配控件后这条基本不会命中），并改掉 2.1.11 里写错的一句：字段名规则是**前缀**不是后缀（`date_of_birth` 命中、`end_date` 不命中）。
5. 顺手把 AI 侧口径同步：`CreateTableTool` 的描述与 `comment` 参数、`AiAgent` 的「字段注释即控件」段、`docs/fhx/ai-mcp.md`——日期不再要求写标记，枚举 / 开关仍然要。

**验证**（反射实跑 `crudFiles()` + `visualChecks()`，只读不写盘）：
- `addon_aiassistant_usage.day`（`date` 列、注释「统计日期」无标记）——add / edit 都从纯文本框变成 `data-date-type="date"`，`checks` 由 1 条变 **0 条**；
- `addon_studio_notice.effective_date`（`date` 列、注释带 `{date}`）——仍是 `data-date-type="date"`，`checks` 0 条；
- `ymwl_addon` 的 `build` / `net_build`（`datetime` 列）——`data-date-type="datetime"`，没被误收成只选日期；
- `dateDefineByType()` 单测：`date`→date、`datetime`/`datetime(3)`/`timestamp`/`timestamp(6)`→datetime、`time`→time、`year`→year、`varchar(20)`/`int(11)`/空→null；
- `php -l` 四个 PHP 文件通过；`php think doc:check` 无硬错误。

**口径**：控件精度以列类型为默认、以注释为准；枚举 / 开关靠注释（MySQL 没有对应类型可推），日期靠列类型（类型本身已经说明了一切）。已经生成过的页面不会自动变，要生效得重新生成。

---

<a id="v2111"></a>
## 2.1.11 · 2026-11-28 · 渲染体检修误报：日期控件被当成文本框、开关按行误判

（改宿主 `app/service/modeling/ModelingService.php`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`；改 `docs/fhx/ai-mcp.md` 一行措辞。无建表、无新增接口与配置项。）

**为什么**：会话 #3 生成 `ymwl_addon_studio_notice` 时，`checks` 报了两类假问题，助手照着 `fix` 反复改注释、改字段名，白耗好几轮：
1. 「这是日期 / 时间字段，但表单生成成了普通输入框」——实际 `add.html` 里是 `<input type="text" name="effective_date" data-date="" data-date-type="date">`，就是框架的日期控件（easy-admin.js 按 `[data-date]` 调 `laydate.render`）。原判据只认 `type="text"`，而日期控件本身就带 `type="text"`，于是已配好的控件被当成纯文本框；`fix` 又把注释拼成「生效日期{date}{date}」（标记重复）。
2. 「列表把它当开关渲染」——报到了 `notice_kind`（4 个选项的 `{select}`）与 `urgency`（3 个）。原因是生成器的 `js.code` 模板把**整张表的列写在同一行**，原判据按「行」扫 `ea.table["switch"]`，同一行里只要有一个开关列，其它列全部中招。

**怎么改**（`ModelingService::visualChecks()`）：
1. 表单控件改成**按整段 `<input …>` 标签**判：先按 `name="{field}"` 把标签取出来，再看 `type="text"`；标签里带 `data-date` 的归为日期控件，日期检查不再报它。
2. 开关判断改为新增的 `columnUsesSwitch()`：从本列 `{field: 'xxx'` 处截到下一列定义处再找 `ea.table["switch"]`，同行其它列不连坐。
3. 删掉重复写了两遍的开关判断块（同一段逻辑在循环里出现过两次）。
4. 日期 `fix` 改成不重复拼标记：「把注释改成「统计日期{date}」，只要日期不要时间时写成「统计日期{date}(date)」；或把字段名改成 xxx_time / xxx_date」。

**验证**：`php -l` 通过；服务层反射实跑 `crudFiles()` + `visualChecks()`：
- `addon_studio_notice`（日期控件已配好）——`checks` 由 3 条降为 **0 条**；
- `addon_aiassistant_usage`（`day` 列是 date、注释「统计日期」无标记，生成的是纯文本框）——仍报 **1 条**，且 fix 文案正确不再重复标记，证明真问题没被一并放过；
- `columnUsesSwitch()` 单独验：`is_top` / `status` 为 true，`notice_kind` / `urgency` / `title` 为 false。

**口径**：体检必须看**生成结果**——日期控件是「text 输入框 + `data-date`」，只看 `type` 必然误报；生成器把列写在一行里，就只能按「列对象」判而不能按行判。宁可少报，也不要报让人白改一轮的假问题。

---

<a id="v2110"></a>
## 2.1.10 · 2026-11-28 · 回答里的 Markdown 表格能正常显示了

（改宿主 `public/static/admin/js/aiassistant/index.js`、`public/static/admin/js/aiassistant/floating.js`、`app/admin/view/aiassistant/index/index.html`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增接口与配置项。）

**为什么**：助手回答里常用表格（如「行 | 鉴权串」），但两份 `md()` 都不认表格，整块原样输出成一堆竖线和 `|---|` 分隔行，扫一眼根本看不出是哪列；会话越长、表格越多越难读。

**怎么改**：
1. `md()` 行循环里增加表格分支（`index.js` 与 `floating.js` 两份内联实现同步改）：当前行以 `|` 开头且下一行是分隔行（`|---|` / `|:--:|` 形式）时，把它当表头，连续向下收 `|` 开头的行当数据行，输出 `<table class="ai-md-table">`，分隔行本身不输出；单元格内容仍走 `inline()`，所以加粗、行内代码、链接照旧生效。
2. 新增 `splitRow()` / `isSepRow()` 两个小函数：统一去首尾竖线与空白、判定分隔行；**要求第二行确实是分隔行**，普通句子里出现 `|` 不会被误判成表。
3. 样式：对话页 `index.html` 与悬浮面板内联 CSS 各补三条（合并边框、表头浅底、单元格可换行），不引入任何外部样式文件。

**验证**：`node --check` 两个 JS 通过；将两份 `md()` 原样抽出放在 node 里实跑同一段「表头 + 分隔行 + 两行数据」文本——两边各得 1 个表格、2 个表头格、2 行数据，分隔行无残留，粗体仍生效；对「只有一句 3 | 4 的普通文本 + 无分隔行」的样本两边都未误判为表格。

**口径**：表格只认标准写法（首列前有 `|`、第二行是分隔行）；宁可少认也不乱认——没有分隔行的竖线文本一律按原样显示，避免把模型随手写的「A | B」句子变成表格。

---

<a id="v219"></a>
## 2.1.9 · 2026-11-28 · 对话记录回放的三处偏差：标题、工具行刷屏、空计划卡

（改宿主 `app/service/ai/ChatStore.php`、`app/admin/view/aiassistant/index/index.html`、`public/static/admin/js/aiassistant/index.js`、`public/static/admin/js/aiassistant/floating.js`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增配置项、无新增接口；另一次性重算存量会话标题。）

**为什么**：使用者打开 `aiassistant.index/index?session_id=3` 看历史对话，发现三处不合适：① 会话标题显示成「你应该解决代码的问题」（最后一句话），不是最初的需求；② 一个 425 条消息的会话里有 243 行「调用工具：xxx」，172 处与前一行完全相同，最长连续 17~20 行，把对话冲得看不出哪句是回答；③ 43 张历史计划卡全部展开、其中 31 张 `code_edit` 卡只剩一个空标题（预览正文没渲染），整页滚动高度 33025px。

**怎么改**：
1. `ChatStore::saveMessages()` 标题改为查库里该会话**第一条** `user` 消息（`msg_index,id` 升序）再 `makeTitle()`，不再用本批消息重算；删除随之无用的私有方法 `titleFromMessage()`。标题从此只在「第一句提问」上定，后面的「确认」「你应该解决…」改不动它。
2. 会话 #3 存量错标题一次性纠正：先用 `db_backup` 备份 `ymwl_addon_aiassistant_session`（2 行，落 `runtime/backup/`），再按同一规则重算全部会话标题（修正 1 行）。
3. `index.js` 拆出 `planBodyHtml()`：补渲染 `file` / `mode` / `diff` / `files` / `menus`。`code_edit` 预览里的 `diff` 是**行数组**，原代码只认 `ddl` 与 `files` 之外的字符串，所以 31 张卡渲染成空壳。
4. `index.js` 的 `renderPlan()` 历史卡折叠：标题加 `.ai-plan-toggle` 与「展开 / 收起」，正文包进 `.ai-plan-body` 默认 `display:none`；「该计划为历史记录」提示一并移进展开区，不再占据首屏。点击用 `$log.on('click', '.ai-plan-toggle')` 委托，重绘后仍有效。
5. 两个入口的工具行合并口径对齐：`index.js` 与 `floating.js` 的 `renderHistory()` 都改为「按名称合并计数 + 跨消息缓冲」，`addTools()` 攒、`flushTools()` 落一行；**只有 `user`、有正文的 `assistant`、以及计划卡（`applied === false && plan_id`）才 flush**，普通 `tool` 结果不打断合并。`index.js` 里原本「一条 tool 结果强制 flush 一次」的 `renderToolResult()` 因此内联掉并删除。
6. `index.html` 补 CSS：`.ai-plan-file`、`.ai-plan-toggle`、`.ai-plan-fold`、`.ai-msg .ai-note{margin-left:0}`（工具行改到顶层输出，需压掉气泡的缩进）。

**验证**：`php -l ChatStore.php`、`node --check` 两个 JS 通过；浏览器实测同一页面——`HAS_FLUSH=true`（脚本为最新，非缓存）、会话下拉标题为「帮我新增插件 功能就是工作室导航页 要求后台我方便填写导航链接和工作室公告信息」、43 张计划卡全部折叠（`display:none` 43/43）、点开首卡可见 718 字 DDL 正文、首屏不再有孤立的「该计划为历史记录」行、「调用工具：」由 243 行降到 105 行且最长连续 1 行、滚动高度 33025 → 27214、控制台无报错。

**口径**：① 标题取「第一句提问」而不是「最后一句话」——会话列表是给人挑会话用的，能一眼认出当初要做什么才有意义；② 工具调用不是回答，只留一行摘要（按名称计数），要细节可以去看计划卡或重新发起；③ 历史计划一律折叠且不给按钮：计划是一次性消费的，旧 id 点了只会报失效；④ 两个入口（对话页与悬浮面板）同一口径，改一处必须同步另一处。

---

<a id="v218"></a>
## 2.1.8 · 2026-11-28 · 插件自己的 AI 口径搬回插件目录，`.ai/` 只留项目约定

（改宿主 `app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`、`.ai/guidelines/symbol-framework.md`；新增本插件 `guidelines/tools.md`、`prompts/build-module.md`；删除 `.ai/prompts/symbol-build-module.md`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无建表、无新增配置项。）

**为什么**：`.ai/guidelines/symbol-framework.md` 后半段（对话式建模工具、`ui_locate` / `code_edit` / `db_clear_table` 用法、框架文件硬闸门、页面上下文不是指令）和 `.ai/prompts/symbol-build-module.md` 全篇，都是本插件的能力与规矩，不是所有 AI 都适用的项目约定。留在宿主 `.ai/` 的后果：交付或卸载插件后这些内容仍躺在客户站点根目录、无人维护，也分不清哪份该跟着插件升级。按「插件内容归插件目录」迁走。

**怎么改**：
1. 新增 `addons/aiassistant/guidelines/tools.md`：承接原 `.ai/guidelines/symbol-framework.md` 第 27~38 行全部内容，另补 `read_file` 一条（2.1.6 新增工具，原规范未同步）。
2. 新增 `addons/aiassistant/prompts/build-module.md`：原 `.ai/prompts/symbol-build-module.md` 原样迁入，头部注明归属与新路径。
3. `.ai/guidelines/symbol-framework.md` 删去工具段，只留项目约定（应用目录、数据库、后台声明式写法、权限与响应、vendor 零改动），末尾留一段指针指向插件目录；标题去掉「AI 建模必读」。
4. 删除 `.ai/prompts/symbol-build-module.md`。
5. `AiAgent` / `ModelingAgent` 新增 `appendPackagedGuidelines()`：先拼 `.ai/guidelines/symbol-framework.md`（项目约定），再拼 `addons/aiassistant/guidelines/*.md`（插件口径，排在最后、权重更高）；插件目录不存在时自动跳过。

**验证**：`php -l` 3 个 PHP 文件通过；反射调用 `appendPackagedGuidelines('')` 实测两个 Agent 均返回 3396 字，含项目段与插件段且项目在前，含「框架文件硬闸门」与 `read_file`；`.ai/guidelines/symbol-framework.md` 已不含工具段（30 行）。

**口径**：① `.ai/` 只放「所有 AI 共用」的项目约定，插件的行为口径一律放插件目录；② 外部 MCP 客户端（think8-mcp）仍按 `.ai/guidelines/*.md` 与 `.ai/prompts/*.md` 加载，删掉 prompt 模板后它少一个可点选流程，需要时直接读 `addons/aiassistant/prompts/build-module.md`（**2026-12-02 起已不成立**：think8-mcp 1.1.0 只声明 `tools`，不再下发 Guidelines / Prompts / Skills，`.ai/prompts/` 目录也已删；现行口径见宿主 `docs/fhx/ai-mcp.md` 第四节）；③ 新增的 `guidelines/`、`prompts/` 与 `skills/` 同理，属插件自带数据文件，不登记 `file_map.json`。

---

<a id="v217"></a>
## 2.1.7 · 2026-11-27 · 补上框架文件硬闸门：app/ 与 route/ 下不在插件账本里的文件一律拒绝修改

（改宿主 `app/service/ai/CodeEditService.php`、`app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`、`.ai/guidelines/symbol-framework.md`、`addons/README.md`；改本插件 `config.php`、`README.md`、`CHANGELOG.md`、`info.json`。无新增文件、无建表、无新增权限节点；新增一个配置项 `allow_framework_edit`。）

**为什么**：2.1.5 只把「框架不动」写进了提示词，执行层却是按**目录**放行的——`CodeEditService::ALLOW_ROOTS` 含 `app/`（因为插件产物本来就落在 `app/` 下），于是 `app/admin/service/AddonService.php` 这种框架安装服务被判为可写，22:55 被 AI 直接改了两次并落盘。同时 2.1.5 的红线清单只列了 `vendor/`、`config/`、`runtime/`、`.ai/`、入口脚本与关键表，**整类 `app/` 下的框架自带文件一个字没提**，模型没有任何禁止依据。归因：口径写了、清单不全、执行层没兜底，不是模型绕过。

**怎么改**：
1. `CodeEditService` 新增 `FRAMEWORK_SCOPE = ['app/', 'route/']` 与 `assertNotFramework()`：这两个目录下**没有被任何插件 `file_map.json` 登记**的文件，一律视为框架自带代码，plan 阶段直接抛错；`applyCodeEdit()` 里再判一次（防 plan 期间开关被关）。判定用账本补集而不是静态清单：插件装卸后自动跟随，不会再出现清单漂移。
2. `config.php` 新增 `allow_framework_edit`（radio，默认 `0`）：只有确实要代改框架、且已备份时才打开；打开后仍走两段式与备份。
3. `AiAgent` / `ModelingAgent` 第 ⑤ 条重写：把「`app/` 与 `route/` 下框架自带的文件」明确列入红线，并写死两条行为——`code_edit` 报框架错误时**不许换写法反复试**；**即使使用者明确要求改框架，也只能给方案**（根因 + 文件:行 + 完整改法）。
4. `addons/README.md` 4.3 与常见坑 13 同步：`addAddonMenu()` 自 2026-11-27 起按 href 认节点、会回填属性、命中父节点也继续递归；另补「一个插件只写一个顶级节点」（`getMenu()` 把每个顶层元素都设成 `pid=0`）。

**验证**：`php -l` 4 个文件通过；服务层实测 `planCodeEdit()`——`app/admin/service/AddonService.php`、`app/admin/service/AddonLifecycle.php`、`app/common/functions/validation.php`、`route/app.php`、`app/BaseController.php` 全部 `FRAMEWORK-REJECT`；`app/service/ai/CodeEditService.php`、`app/admin/controller/studio/Notice.php`、`app/mcp/ReadFileTool.php`、`addons/studio/menu.php`、`public/static/admin/js/aiassistant/index.js` 全部过了闸门（仅在后续片段匹配处停住，说明未被拦截）。

**口径**：① 框架的判据是「不在插件账本里」，不是「不在 app/ 下」——插件产物的物理位置本来就在 `app/`，按目录一刀切会把 AI 改自己插件的能力也切掉；② 代价是使用者手工新建、又没登账本的文件也会被拒，需临时打开 `allow_framework_edit`，宁可拦错也不让框架文件被静默改掉；③ 这条闸门只能挡 `code_edit`，`FileWriteBatch`（生成页面）写的是 `addons/` 与插件自己的控制器，不在框架判定范围内，本轮未改。

---

<a id="v216"></a>
## 2.1.6 · 2026-11-27 · 新增只读读文件工具 read_file，ui_locate 可带上下文行

（新增宿主 `app/mcp/ReadFileTool.php`（已登账本）；改宿主 `app/service/ai/CodeEditService.php`、`app/service/ai/UiLocateService.php`、`app/mcp/UiLocateTool.php`、`app/service/ai/AiAgent.php`、`addons/aiassistant/mcp_tools.php`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无建表、无新配置项、无新增权限节点。）

**为什么**：助手没有「打开整份文件」的能力——只有 `ui_locate` 按特征串给单行摘要（前后各 60 / 120 字符压成一行）、`code_edit` 给差异片段（最多 400 行）。使用者实测看到它为了改一处代码探测了 10 次、逐段拼出 70 行文件；而 `code_edit` 的替换要求原文一字不差，拼错一个空格就得重来。能读的目录本来就是能写的那些（`app/`、`addons/`、`route/`、`public/static/`），读写边界早就收好了，读没有额外风险。

**怎么改**：
1. `CodeEditService::readFile()`：与 `planCodeEdit()` 共用 `assertAllowedPath()` 与 `MAX_READ`（512KB），读和写不会出现两套路径规则；按行返回 `content`（`%5d→` 行号，与项目读文件习惯一致）、`total_lines`、`start_line` / `end_line`、`truncated`、`next_start_line`；默认 400 行、单次上限 800 行。
2. `read_file` 工具（`app/mcp/ReadFileTool.php`）：只读壳，描述里写清路径白名单与扩展名（php/html/htm/js/css/json/sql/md）；申报进 `mcp_tools.php` 的 `in_site` 组，站内助手立即可用。
3. `ui_locate` 新增 `context_lines`（默认 2、最大 20）：每个命中除原有 `excerpt` 外再给 `context` 带行号多行块（命中行 `>` 标记、超长行截 240 字）；整次输出 12000 字预算，超出后提示用 `read_file`，避免 60 条命中把回复撑爆。
4. `AiAgent`：`TOOL_LABELS` 加 `read_file`；系统提示词加一句「改之前先用 read_file 读全，不要靠片段拼原文」；`run()` / `runStream()` 的前台来源闸门（`allow_front_code_edit=0`）同时卸掉 `read_file`——前台页面内容不可信，不让注入会话把源码读走。

**验证**：`php -l` 全过；服务层实测：读 `app/mcp/ReadFileTool.php` 返回全文带行号正文，`start_line=50&max_lines=5` 只回 5 行且 `truncated=true`、`next_start_line=55`；越界路径（`vendor/`、`.env`）拒绝；`ui_locate` 带 `context_lines=2` 时命中项有 `context` 块、命中行有 `>` 标记。

**口径**：读只是补上「改前看懂」这一步，不改变写操作的两段式与白名单；`read_file` 与 `code_edit` 共用同一个路径校验函数，以后改边界只改一处。

---

<a id="v215"></a>
## 2.1.5 · 2026-11-27 · 对话口径改为面向使用者：少问、问准、一次做完，框架不动、自己的直接做

（改宿主 `app/service/ai/AiAgent.php`、`app/service/ai/ModelingAgent.php`、`.ai/guidelines/symbol-framework.md`；改本插件 `README.md`、`CHANGELOG.md`、`info.json`。无新增文件、无建表、无新配置项、无新增权限节点。）

**为什么**：原提示词写的是「一次只推进一个步骤并逐步确认」，模型据此把一件小事拆成好几轮一问一答，还会让不懂技术的使用者回答「表名用什么」「字段要不要加索引」这类技术问题。AI 快搭助手的用户是不懂技术的业务人员，反复询问既让人厌烦，也等于把「想清楚该做什么」的成本又推回给使用者——而这正是助手该替他做的事。

**怎么改**：把两处系统提示词里的「一次只推进一个步骤并逐步确认」整段替换为「对话方式」七条：① 能自行判断的技术选择（表名、字段、控件、菜单落点、插件标识）按默认做、不询问；② 只在「问错就得整段重做」的业务点上提问（这个页面给谁用、要管哪几类数据、哪些字段必填、要不要按人分权限），一次把 2~3 条列全并各给默认值与备选；③ 使用者讲得抽象时先给一份具体草案——管哪几类数据、每类有哪些字段、页面上有哪几个按钮、谁能看——让他在草案上增删改，而不是让他从零描述；④ 信息够了就一口气做完建表到自检的全过程；⑤ **框架一律不动（红线）**：`vendor/`、`config/`、`runtime/`、`.ai/`、入口脚本与框架关键表（`admin`、`admin_group`、`auth_group`、`auth_group_access`、`config`、`addon`）不直接改（菜单登记仍走 `modeling_register_menu` 写 `auth_rule`，不算“改框架”），使用者要求动这些时直接说「这是框架，不能改」并给替代做法，不出预览、不先改一半；⑥ **他自己开发的默认允许**：自建业务表、自生成页面与插件、自己的控制器视图 JS、自己的路由与静态资源，默认直接做完再汇报；只有清空业务表数据、覆盖他手改过的既有文件仍需一次确认；⑦ 收尾用业务话交代做成了什么、到哪个菜单用、哪些按默认处理了、可在变更记录一键还原。同时把工具段里「任何写操作都由用户点击确认后再执行」改成「先 plan 出预览；要不要停下来等确认按对话方式判」，`.ai/guidelines/symbol-framework.md` 的两段式说明也补了同样限定，避免最后一句项目约定把口径拽回去。

**验证**：两个改动文件 `php -l` 通过；系统提示词是每轮现拼、不进缓存，改动在下一轮对话即生效。本次只改提示词的措辞与约束，未动任何工具、接口、数据库与执行链路。

**口径**：① 「框架不能动」是硬的，执行层已有三道拦截（`code_edit` / `FileWriteBatch` 路径白名单、`DbClearService::DENY_TABLES` 框架表黑名单、非开发模式下写工具整体不装配），提示词只负责让模型不去试探；② 「他自己开发的」默认直接做完，判断依据是对象归属而不是动作危不危险——同一张业务表，建表、加字段、生成页面都直接做；③ 仍保留一次确认的只有两件：清空或删除业务表数据、覆盖他手改过的既有文件——一个伤数据、一个冲掉他手写的代码，备份虽在但恢复要人动手，所以一次说清影响、确认一次即可；④ 使用者中途改口时按新说法重做，不追问「你刚才不是说…」。

---

<a id="v214"></a>
## 2.1.4 · 2026-11-27 · 改单文件的备份也纳入变更记录，还原默认不碰别人的后续改动

（改宿主 `app/service/modeling/ChangeLogStore.php`、`app/service/ai/CodeEditService.php`、`app/admin/controller/aiassistant/Changes.php`、`app/admin/view/aiassistant/changes/detail.html`、`public/static/admin/js/aiassistant/changes.js`；改本插件 `README.md`、`info.json`。无新增文件、无建表、无新配置项、无新增权限节点。）

**为什么**：2.1.3 的变更记录页只看得到「生成页面」那种一批写多个文件的备份，AI 改单个文件（`code_edit`）的备份躺在 `runtime/backup/code/` 里，页面上找不到、也就还原不了——而这恰恰是最常用的一类改动。另一头，2.1.3 的还原规则太硬：只要这批里有**一个**文件在这之后被人手改过，整批就拒绝还原，得先强退把人的改动一起冲掉；而人的手工修改通常只占一两个文件，为了退掉 AI 那次写错的内容把人的活一起清掉，代价太大。

**怎么改**：① **打通两个来源**——`ChangeLogStore` 除扫 `changes/{时间戳}_{随机}/` 目录外，再扫 `runtime/backup/code/*.json`（同名 `.bak` 必须在才算数），统一成同一套批次结构，页面用同一个 id 定位：批量批次用目录名，改单文件用 `code:{文件名}`；列表新增「批次 / 文件」列，改单文件的那条显示文件名并在详情标题里显示完整路径，操作人、时间、状态、还原记录走同一套。② **备份元数据补三样**——`CodeEditService::backup()` 现在返回 `bak` / `meta` / `name` 并多写 `existed`（改前文件是否存在，还原时据此决定「写回内容」还是「删文件」）与 `status`（`pending` → 成功写 `ok`、语法校验失败写 `failed_rolled_back`）；`applyCodeEdit()` 成功后补写 `sha256_after`（写入后的指纹），新增 `updateBackupMeta()` 负责回写。③ **还原改为默认跳过**——先逐文件比对「这一批写入后的 sha256」与磁盘现状：一致才动；不一致（之后又被改过 / 之后被删掉 / 新建之后又被改过）记进冲突并**跳过**，只还原其余的；一个能还原的都没有才抛异常，并提示「要连这些改动一起退，请选择强制还原」。老记录没有 `sha256_after` 的判断不了，同样按保守口径跳过。④ **页面给三个按钮**——「只还原没改过的」（默认）/「连改过的一起退」（再二次确认，说明会覆盖这一批之后的手改）/「取消」；还原结果消息里带「另有 N 个文件在这一批之后被改过，按规则没有动它们」。⑤ **清理口径分开**——`runtime/backup/code/` 只按 30 天清（`.bak` 与 `.json` 成对删，只剩 `.bak` 的孤儿文件与 `restore_{时间}/` 留底目录也按天数清），不按份数上限；批量批次仍是 30 天 + 200 批。

**验证**：`php -l` 三个改动文件、`node --check changes.js` 全过。真跑 `planCodeEdit` + `applyCodeEdit` 把 `public/static/ai_codeedit_probe.php` 从 A 改成 B：元数据 `existed=1`、`status=ok`、`sha256_after` 均正确，列表里能看到这一条；再把文件手改成 C 后 `restore(force=0)` 抛「一个也没还原」且磁盘内容未动，`restore(force=1)` 回到 `echo 'A';`，留底目录里存着 C。部分跳过：造一批 2 个文件（p1 覆盖 + p2 新建），只把 p2 再改一次，`restore(force=0)` 返回 `restored=1 / skipped=1`，p1 回到改前内容、p2 保持手改后的内容。另外读到历史 code 记录（本版之前产生的，没有 `sha256_after`），按保守口径判为「判断不了」而跳过，行为符合预期。测试文件、测试批次与留底目录已全部删除。

**口径**：① 还原只退「这一批」，不跨批撤销；② 默认永不覆盖这一批之后人写的内容，要覆盖必须显式选「连改过的一起退」；③ 本版之前的旧 code 备份没有写入后指纹，页面上会被判为「判断不了是否被改过」而默认跳过，确实要退需强退；④ 只有超管能还原，其他组连按钮都看不到。

---

<a id="v213"></a>
## 2.1.3 · 2026-11-27 · 变更记录页与一键还原、备份自动清理

（新增宿主 `app/admin/controller/aiassistant/Changes.php`、`app/admin/view/aiassistant/changes/index.html`、`detail.html`、`public/static/admin/js/aiassistant/changes.js`、`app/service/modeling/ChangeLogStore.php`；改 `app/service/modeling/FileWriteBatch.php`、`menu.php`、`file_map.json`、`README.md`；`php think auth:check --sync` 补 3 条权限节点；升 `info.json` 版本。无建表、无新配置项。）

**为什么**：2.1.2 已经把「写坏了能回退」做出来了，但备份躺在 `runtime/backup/changes` 里没人看得见：客户想「刚才那次生成不满意，退回去」只能找开发翻目录手工拷，等于没有回退能力；备份还会一直攒，几个月后一个目录几千份。这一版把备份变成可查可点的页面。

**怎么改**：① 新增 `ChangeLogStore`：扫批次目录读清单，列表给时间、动作、覆盖/新建数、操作人、已还原次数；详情给每个文件现在的状态（与生成时一致 / 已还原为改前内容 / 生成后又被改过 / 已删除）；`restore()` 先判冲突（生成后又被动过的文件默认拒绝），再执行（覆盖的从 `files/` 写回、新建的删除），执行前把当前内容另存到该批次 `restore_{时间}/` 并追加到 manifest 的 `restores`；`cleanExpired(30 天, 200 批)` 删旧，`cleanIfDue()` 用 `.last_gc` 保证每天最多一次。② `FileWriteBatch::run()` 开头调一次 `cleanIfDue()`，清理失败不影响写盘。③ 后台新增「AI快搭助手 → 变更记录」（`aiassistant.changes/index`：列表 + 详情 + 还原），还原按钮只在 `status=ok` 的批次出现；`changes/restore` 只对超管开放，接口层也拦。④ `menu.php` 加三个节点并跑 `auth:check --sync` 补进 `auth_rule`。

**验证**：真实上下文造一批（覆盖 1 个已有文件 + 新建 1 个），列表与详情字段正确；把新建文件再改一次后 `force=0` 被拒且磁盘未动；`force=1` 还原后覆盖文件回到原内容、新建文件被删、`restore_{时间}/` 里留有还原前的当前内容。期间发现并修掉一个真缺陷：备份实际在批次的 `files/` 子目录，首版拼路径漏了 `files/`，导致覆盖文件报「未全部完成」且仍是新内容，修后复测通过；还原后详情从红字「生成后又被改过」改为绿字「已还原为改前内容」。清理：造 2 个 2025 年的旧批次，`cleanExpired` 删 2 留 1（今天的保留）。页面：`index.html` 实渲出 `data-auth-*` 属性（未登录 `auth()` 返回 0，与默认拒绝口径一致），`detail.html` 的 `volist` / `if` / `elseif` 全部正常；`/admin.php/aiassistant.changes/index` 未登录返回 302 到登录页（路由与鉴权中间件生效）；`auth_rule` 三条节点 pid 挂在 `aiassistant` 下、`menustatus` 分别为 1/0/0。三个 PHP 文件 `php -l` 全过；临时文件与测试批次已删，`.last_gc` 保留。

**口径**：① 还原只退「这一批」，不跨批撤销；② 还原前留底在批次内部，跟着批次一起被清理；③ 自动清理只动 `runtime/backup/changes/`，不碰 `runtime/backup/code/` 与 `db/`；④ 只有超管能还原，其他组连按钮都看不到。

---

<a id="v212"></a>
## 2.1.2 · 2026-11-27 · 生成页面覆盖前留底、写失败整批回退、改表失败如实报状态

（新增宿主 `app/service/modeling/FileWriteBatch.php` 并补登 `file_map.json`；改 `app/service/modeling/ModelingService.php`、`app/service/ai/CodeEditService.php`；升 `info.json` 版本。无建表、无新配置项、无新增权限节点。）

**为什么**：客户叫 AI「把页面重新生成一下」时，`force=true` 会直接盖掉已经手改过的控制器和模板，盖之前没有备份、写一半失败也不管——这是整个插件里唯一会让客户真丢东西的路径。改代码那边早就有备份与语法闸门，但新建文件校验失败时所谓「还原」只是把内容清空，磁盘上会留一个 0 字节的 php 文件。改表失败后表可能停在只改了一半的状态，工具却只抛一句原始数据库报错。

**怎么改**：① 新增 `FileWriteBatch`——一次批量写文件，写前把会被覆盖的文件备份到 `runtime/backup/changes/{时间戳}_{随机}/files/`，`manifest.json` 记动作、plan_id、每个文件的相对路径与 sha256；逐个用「临时文件 + rename」原子写，任一失败按清单逆向回退（覆盖的还原、本次新建的删除），异常里说明「已全部回退」或列出回退未完成的文件；只允许写 `app/`、`addons/`、`public/static/`，单次上限 60 个文件，返回的目录一律是项目相对路径。② `applyGenerateCrud` 改用该执行器，返回体加 `backup` 与 `overwrite_note`（这次覆盖了几个文件）。③ `applyCodeEdit` 新建文件校验失败改为直接删除文件。④ `applyAlterTable` 失败时对比 plan 时存下的改前列清单与当前 `information_schema`，报「仍是改前状态」或「已停在改了一半，多出/少了哪些列」，并给结构备份位置；不自动重建（备份不含数据，重建会清空表）。

**验证**：三个改动文件与新增类 `php -l` 全过；纯 CLI（不引导框架、不碰数据库）用临时假项目根跑 12 项断言全过——新建文件落盘、覆盖前备份内容与原文件逐字节一致、第 2 个文件写失败时第 1 个被还原且异常写明「已全部回退」、`config/` 路径被拒；ThinkPHP 上下文确认新类可加载、默认根就是项目根；对 `addon_source_goods` 跑 `plan_generate_crud` 得 6 个产物，路径归一与白名单全部通过；`plan_alter_table` 的 payload 里已带 14 列改前清单。临时验证脚本与假项目根已删除。

**口径**：① 备份目录不自动清理（保留期属下一版），攒多了要人工删旧的；② 回退只恢复到「这次写之前」的样子，不做跨次撤销；③ 改表失败不自动恢复，恢复方式由人决定——备份文件是 `DROP TABLE + CREATE TABLE`，直接执行会清空该表数据。

---

<a id="v211"></a>
## 2.1.1 · 2026-11-27 · 首次使用四步引导 + 开发模式顶部提示

（改宿主 `app/admin/controller/aiassistant/Index.php`、`app/admin/view/aiassistant/index/index.html`、`public/static/admin/js/aiassistant/index.js`，升 `info.json` 版本；无建表、无新配置项、无新增权限节点。）

**为什么**：客户拿到插件第一件事是“不知道先干什么”——Key 在哪填、填完通不通、智能体是什么都靠猜，容易停在“装了个寂寞”。另一头，写工具只在 `.env` 的 `APP_DEV=0` 时关闭，界面上没有任何提示，开发站直接搬生产会把建表删表改代码的能力一起带上去。

**怎么改**：① 对话页在「接口/Key 未配置」或「当前管理员一次对话都没发过」时显示四步卡片（填接口与 Key → 测试连接 → 选智能体 → 问第一句），发过第一条消息后自动消失；设置入口按 `addon/config` 权限显隐，无权限时改提示“联系超管”；「测试连接」直接触发现有顶栏按钮，不另写一套请求；「先自己看看」只在本浏览器会话内收起。② `is_dev_mode()` 为真时页面顶部常显橙色提示，写明 AI 能建表/改表/生成页面/改代码/清表，提醒正式对外前把 `APP_DEV` 置 0；「知道了」同样只在本会话内收起，不提供永久关闭。③ 两者都不新增表、接口、配置项和权限节点。

**验证**：`php -l` 控制器通过；`node --check index.js` 通过；用模板引擎把 `index/index.html` 实渲一遍（不经登录），`show_guide=true` 时四步卡片、开发横幅与设置入口均正常输出，无登录态下 `auth('addon/config')` 走“联系超管”分支符合预期；本机 `is_dev_mode()` 为 1，横幅出现；引导与横幅的收起只写 `sessionStorage`，不动库。再把实渲结果放到浏览器里看版式：发现 layui.css 全局把 `li` 重置成 `list-style-type:none`，四步的序号 1~4 不显示，已用更高特异性 `.ai-guide-steps li{list-style:decimal}` 恢复（桌面 `padding-left:22px`、窄屏 20px），复看正常。

**口径**：① 引导不拦使用，只是提示；② 开发横幅不允许永久关闭，避免生产站被静默；③ 「是否已用过」按当前管理员自己的会话消息数判断，别人用过不影响新人看到引导。

---

<a id="v210"></a>
## 2.1.0 · 2026-11-27 · 更名 AI 快搭助手，知识库与业务查询拆分到 AI客服

（删宿主 `app/admin/controller/aiassistant/Knowledge.php`、`app/admin/view/aiassistant/knowledge/index.html`、`public/static/admin/js/aiassistant/knowledge.js`、`app/service/ai/Embedder.php`、`KnowledgeStore.php`、`KnowledgeParser.php`；改 `app/service/ai/AiAgent.php`、`config.php`、`menu.php`、`mcp_tools.php`、`info.json`、`file_map.json`、`install.sql`、`uninstall.sql`、`db_map.json`、`README.md`；移除插件包内 `composer.json` / `composer.lock` / `vendor/`，全部随知识库迁到新插件 `addons/aicustomer/`。）

**为什么**：知识库是「公司资料的问答原料」，服务的是业务岗与将来的对外顾客；本插件定位是「框架快搭」，用户要的是建表、生成页面、改代码。两件事共用一套菜单、配置与对话注入，既让开发助手的提示词里多一段无关资料，也让知识库没法单独卖、单独对外开放。2.0.0 的 `business_query` 同理：它查的是客户业务数据，归 AI客服 更顺。

**怎么改**：① **拆插件**——新建 `aicustomer` 承接知识库（2 张表改为 `addon_aicustomer_*`、8 个宿主文件、15 项配置、7 个权限节点、PDF 依赖），详见该插件 CHANGELOG；② **彻底剪断**——`AiAgent::systemPromptWithContext()` 删掉 `appendKnowledge()` 与【公司资料】注入，顺序回到「系统提示词 → 长期记忆 → 项目技能」；③ **摘配置与节点**——`config.php` 删 16 项（kb 8 / embedding 4 / business_query 4；`kb_enabled` / `kb_recall_limit` / `kb_max_chars` 本来只有对话注入在读，一并删除），`menu.php` 删「知识库」整块，`mcp_tools.php` 不再申报 `business_query`，`install.sql` / `uninstall.sql` / `db_map.json` 摘掉两张表；④ **改名**——`info.json` 的 `title` 改「AI快搭助手」并重写 description，`name` 保持 `aiassistant` 不动（目录、命名空间、权限前缀、账本都绑着它）；⑤ **PDF 依赖搬走**——`composer.json` / `vendor/` 整体复制到新插件，核对 75 文件 / 559703 字节完全一致后删除旧副本。

**验证**：改动的 PHP 文件 `php -l` 通过；`config.php` 已无 `kb_` / `embedding_` / `business_query` 键；`file_map.json` 由 54 行降到 47 行且 JSON 合法；全仓检索旧命名空间与 `aiassistant.knowledge` 地址无残留（历史 CHANGELOG 与 runtime 缓存除外）。数据迁移与权限节点改址的记录见 `addons/aicustomer/CHANGELOG.md` 1.0.0。

**口径**：① 本插件的对话**不读任何企业资料**，问公司制度会如实说不知道，不再偷偷召回；② 2.0.0 已建的知识库表不删，原样迁给 AI客服（改表名），老站点升级按该插件 CHANGELOG 的步骤做；③ 插件 `name` 永不随显示名变化，改 title 不影响已装站点的目录、权限与账本。

---

<a id="v200"></a>
## 2.0.0 · 2026-11-26 · 企业知识库（RAG）+ 白名单业务查询

（新增宿主 `app/service/ai/Embedder.php`、`KnowledgeStore.php`、`KnowledgeParser.php`、`app/mcp/BusinessQueryTool.php`、`app/admin/controller/aiassistant/Knowledge.php`、`app/admin/view/aiassistant/knowledge/index.html`、`public/static/admin/js/aiassistant/knowledge.js`；改 `app/service/ai/AiAgent.php`、`config.php`、`menu.php`、`mcp_tools.php`、`info.json`、`file_map.json`、`install.sql`、`uninstall.sql`、`db_map.json`、`README.md`；新增插件包内 `composer.json`、`vendor/`（只用 `smalot/pdfparser`）、`update/2.0.0.sql`）。

**为什么**：第一轮做完助手只是「能聊、能改代码」，卖不出价——企业买它是想让 AI 答自己公司的制度与报价，以及查自己库里的客户与订单。两个缺口：① 企业资料不在模型肚子里，问它就编；② 直接开 `execute_sql` 等于把整库（含 admin、手机号、密码哈希）交给模型。

**怎么改**：① **建两张表**——`addon_aiassistant_doc`（原文 + 来源 + 字数 + 引擎）与 `addon_aiassistant_chunk`（切片 + 向量 + 模长 + 引擎），写进 `install.sql` / `uninstall.sql` / `db_map.json`，老站点走 `update/2.0.0.sql`；② **录入三种方式**——粘贴、上传（txt/md/docx/xlsx/pdf，原始文件不落盘）、按网址抓（复用 `web_fetch` 的 host 校验与内网拒绝）；docx/xlsx 用 `ZipArchive` 自写解析（零依赖，表格按「单元格 | 单元格」一行一条），PDF 用插件自带的 `smalot/pdfparser`（`addons/aiassistant/composer.json` + `vendor/`，不碰宿主 composer），扫描件无文字层时明确提示先 OCR；③ **切片与向量**——先按 Markdown 标题分节、节内按段落聚合到 `kb_chunk_chars`（500）、超长段硬切带 `kb_chunk_overlap`（80）重叠；默认本地内建向量（中文两字片段 + `crc32` 哈希到 384 维 + `1+log(tf)`），设置里可切外部 `/embeddings`，外部失败整批回退本地；④ **检索与注入**——`recall()` 打分 `0.65×余弦 + 0.35×关键词重合`，低于 `kb_min_score` 不带，`AiAgent::systemPromptWithContext()` 按「系统提示词 → 【公司资料】→ 长期记忆 → 项目技能」拼，每片过 `PromptGuard::detect()`，引擎不一致时只算关键词分；⑤ **后台页**——「知识库」菜单 + 列表/粘贴/上传/网址/删除/重建/试检索，7 个动作全部登记权限节点，维护权默认只给超管（`kb_admin_only=1`），未建表时页面直接提示先升级；菜单 sort 按仓库规则重排（同层可见菜单 0/100/200，纯权限节点统一 0）；⑥ **业务查询**——新增只读工具 `business_query`（`in_site_tools` 申报，只给站内助手），不给模型写 SQL：表与字段双白名单、条件正则解析后参数绑定（`name=1; drop table ymwl_admin` 只当字符串）、单值 120 字、`in` ≤50 项、列 ≤30、行数夹到 1~200（默认 50）、手机号/邮箱/身份证等字段打码、每次查询写一行不含值的审计；代码级黑名单拦 `admin` / `auth_*` / `system_*` / `config` / `addon_aiassistant_*` 与名称含 `password|secret|token` 的表，白名单配错也拦得住；开关 `business_query_enabled` 默认 0，关着时工具不进模型工具清单；站内助手默认剔除 `execute_sql`（新增 `insite_raw_sql_enabled`，默认 0）——只读 SQL 不限表，留着它白名单就形同虚设，外部 MCP 客户端的 `security.allow_execute_sql` 不受影响。

**验证**：`php -l` 全部新增/改动的 PHP 文件通过（Embedder / KnowledgeStore / KnowledgeParser / Knowledge 控制器 / BusinessQueryTool / AiAgent / menu.php / mcp_tools.php / config.php），`node --check knowledge.js` 通过；解析实测——自造最小 docx（两段 + 两行两列表格）得到 `城市 | 上限 / 北京 | 600`，xlsx（共享字符串、跳列、数值单元格）得到 `产品 |  | 单价`，手写最小 PDF 取出正文，空文件与 `.doc` 均给出可读提示而非静默失败；视图两个分支实渲（已建表出表格、未建表出升级提示）；RAG 实测——录入一份「差旅报销制度」后问「出差住宿能报多少」注入 4451 字且含【公司资料】，问「今天天气怎么样」零注入，测试数据已清（chunks=0、docs=0）；业务查询实测 13 个用例：开关关闭拒绝、明细/计数/分组/like/in 正常、非法表与非法字段拒绝、注入串当普通值查出 0 行、`limit=999` 夹到 20、`mask_fields` 追加 `address` 后打码、手机号输出 `400****1910`；工具目录实测——`business_query_enabled=0` 时不出现、=1 时出现，智能体白名单 `tools_all=false` 时只留勾选项；黑名单实测 5 个表（admin / auth_rule / addon_aiassistant_message / system_config 被拒，addon_source_company 正常）；库中现为 8 张 `ymwl_addon_aiassistant_*` 表；权限节点按你确认执行 `php think auth:check --sync`（先备份 `runtime/backup/ymwl_auth_rule_20261126_231311.sql`），新增 7 条（`auth_rule` 123→130，层级 751 AI助手 → 768 知识库 → 6 个按钮节点，`source` 插件待补 0 条），复查 7 个动作全部已登记，权限缓存随同步刷新；原始 SQL 开关实测——真实 `config.php` 默认 `insite_raw_sql_enabled=0`，站内工具清单 16 个不含 `execute_sql`，置 1 后出现；`insite_raw_sql_enabled` 与 `business_query_enabled` 四种组合逐一验证互不干扰；`McpToolRegistry::inSite()` 仍含 `ExecuteSqlTool`，确认只影响站内助手、外部 MCP 客户端不变；后台知识库首屏补 `data-auth-*`（模板）与 `auth` 键（JS），实测 6 个动作 `auth()` 均为 1、渲染出 6 个属性，修复了「只显示刷新按钮、看不到录入按钮」——easy-admin 的 `checkAuth('')` 恒假，未写 `auth` 的自定义 toolbar 会被整批丢弃；知识库 4 个弹窗（粘贴录入 / 上传文件 / 抓取网页 / 试检索）统一改成后台标准表单结构——`layuimini-container` 外层 + `layui-form layuimini-form layui-form-pane`、标签回到左侧浅灰列、提示行改 `layui-word-aux`、底部 `hr-line` + 居中蓝色小按钮与「重置」，文件选择改为「只读输入框 + 蓝色选择文件按钮 + 隐藏的原生 file」，`layer.open` 补 `maxmin: true` 与后台默认弹窗一致；用静态样张在浏览器实渲三块表单截图核对（标签统一 110px 浅灰列、输入区左缘对齐、底部按钮居中），`node --check` 通过，临时样张与截图已删。

**口径**：① 知识库全站共享（制度是公司资料），长期记忆仍按管理员隔离，两者不混；② 切片只在录入与重建时做，不在每轮对话里做；换 embedding 模型或改切片参数后必须「重建全部」，否则新旧向量不可比；③ 外部向量化只是可选通道，本地内建是默认且永远可用（DeepSeek 无 embeddings 接口，不能把它填进来）；④ 业务查询只靠白名单定业务边界，安全底线在代码里，不靠配置；不支持 join/子查询/自由 SQL，要多表先建视图；⑤ 审计只记表名、模式、条件个数与行数，**不记条件值**；⑥ 站内助手的安全边界靠 `business_query` 而不是 `execute_sql`：要开原始 SQL 必须显式打开 `insite_raw_sql_enabled`，开了就等于把全库（含 admin 与明文手机号）交给模型，自行承担风险。

---

<a id="v1100"></a>
## 1.10.0 · 2026-11-26 · 出厂清洁 + 连接自检 + 回答排版与重新生成 + 首屏快捷提问

（改 `config.php`、`config.html`、`menu.php`、`app/admin/controller/aiassistant/Index.php`、`app/service/ai/ChatStore.php`、`app/admin/view/aiassistant/index/index.html`、`public/static/admin/js/aiassistant/index.js`、`floating.js`，以及部署机 `.env`）。

**为什么**：要推向市场，当前有四个卡点——① 插件包里的 `config.php` 带着明文 Key 和写死的开发站域名，客户拿到包就带着别人的密钥；② 客户改了模型或 Key 不知道通不通，只能发一句「在吗」试，失败时也分不清是 Key 错、模型名错还是网络不通；③ 回答里的代码、列表、标题挤成一大段，看不清也没法复制，答偏了只能重新描述问题；④ 新装站点首屏空着，不知道该问什么。

**怎么改**：① **出厂清洁**——`api_key` 的 `value` 置空，密钥改放部署机 `.env` 的 `AIASSISTANT_API_KEY`（`LlmClient::cfg()` 已在配置值为空时回退）；`admin_base_url` 的 `value` 与 `default` 都置空，改由前台注入器用「当前请求 scheme + Host + `/admin.php`」现场推导（配置非空时才以配置为准），换域名不用改配置；② **连接自检**——新增 `aiassistant.index/test_llm`（根据当前选中智能体的 `model` / `temperature` 发一次最小请求，返回 `model / elapsed_ms / reply / usage`；只读、不落库、不计用量），`menu.php` 补权限节点，对话页顶栏加「测试连接」按钮；③ **回答排版**——`index.js` / `floating.js` 各内联一份极简 `md()`（先整体 `esc()` 再识别代码块 / 标题 / 列表 / 引用 / 加粗 / 行内代码 / 链接，链接只放行 http(s)）；**流式期间仍纯文本追加，收尾时一次性渲染**，避免代码块闪烁与半截 `**` 被当成乱码；每条回复附「复制」（优先 `navigator.clipboard`，不可用回退 `execCommand('copy')`，内网 http 也能用）与「重新生成」；④ **重新生成**——`ChatStore::rewindToLastUser()` 删掉最后一条 user 之后的全部消息，用原提问与它当时的 `context` 重跑（`chat` / `stream` 新增 `regenerate=1`）；⑤ **首屏快捷提问**——新增配置项 `quick_questions`（一行一条 `标题|提示词`），`config.html` 补 `textarea` 分支（原来只渲染 text / number / radio），控制器 `quickQuestions()` 解析（标题 24 字、提示词 500 字、最多 8 条）随初始化 JSON 下发，仅会话无消息时显示，点一下直接发。

**验证**：`php -l` 五个 PHP 文件、`node --check` 两个 JS 均通过；实际调 `LlmClient::chat()` 用 `.env` 回退的密钥请求真实接口：`configured=1`、901ms、正常回包（`usage` 67 tokens），证明清空 `config.php` 后不会打断现网；`https://api.deepseek.com/models` 确认默认模型 `deepseek-flash` 真实存在，故不改默认值；`quick_questions` 实测解析出 4 条（首版曾把 `\n` 写成单引号字符串里的字面转义导致只解析出 1 条，改成真实换行后正常）；`rewindToLastUser` 在事务里实测 5 条 → 3 条、保留最后提问、`dropped=2`，随后回滚无残留；渲染两个模板均成功（设置页 59 个字段、`textarea` 控件到位；对话页初始化 JSON 带 `quick_questions`）。

**口径**：① 重新生成是不可逆的删除，只由用户点按钮触发，不提供自动重试，模型也不能调它；② `test_llm` 不计每日用量（它不是业务对话）；③ 快捷提问纯视图渲染，不新增接口与权限节点；④ **发版前必须确认 `config.php` 的 `api_key` 为空**——后台设置页保存时框架会把表单值整份 `var_export` 回写 `config.php`，设置页里填过 Key，Key 就又进了插件包（本轮不修框架行为，只在 README 写进发版检查清单）。

---

<a id="v190"></a>
## 1.9.0 · 2026-11-22 · 悬浮图标默认回放最近一次会话 + 历史会话切换

（改 `app/admin/controller/aiassistant/Index.php` 的 `messages()`、`app/service/ai/ChatStore.php` 的 `makeTitle()`、`public/static/admin/js/aiassistant/floating.js`）。**为什么**：右下角 AI 图标展开是空面板，会话 id 只存在当前标签页的 `sessionStorage` 里，刷新或换页就断；用户想接着上次说只能在「AI对话」页里翻。**怎么改**：① `messages` 支持 `session_id=0`（或省略）= 「打开最近一次会话」，并把当前管理员的会话下拉列表一并返回（一条会话都没有就返回空壳，不报错）；② `floating.js` 新增 GET 请求通道（`request()` 拆出 `api()` / `apiGet()`，`X-Requested-With` 等头不变）；面板从「收起」变「展开」时拉最近一次会话并回放（提问、回复文本、`applied=false` 的历史计划；已执行的计划不回放，历史计划不给确认按钮）；③ 顶部栏新增会话下拉：`＋ 新对话` + 最近 50 条历史会话，选中即切换（正在回复中或加载中不允许切，下拉在发送期间禁用）；④ 每轮回复结束后静默刷新一次下拉，让标题/时间跟上；⑤ 回放与下拉里剥掉消息开头的【页面上下文】块，`ChatStore::makeTitle()` 同步只取用户自己写的那句（之前会拿整段上下文当前 40 字标题，下拉里成排都是「【页面上下文】…」）；⑥ 面板继续某个历史会话时一并带该会话的 `agent_id`（不带会被 `ensureSession` 改绑成默认助手，智能体已不可用则退回默认助手并提示）。**验证**：`php -l` 两个 PHP 文件、`node --check` floating.js 通过；实测 `ChatStore::latestSession/sessions/detailMessages`（admin 1：最近会话 id=13、4 条会话、历史计划 12 条可回放）；反射调 `makeTitle()`：带上下文块得到「把列表的按钮文字改成提交」，普通提问原样，空串仍为「新会话」。**口径**：不新增接口与权限节点（沿用 `aiassistant.index/messages`，非超管不用重新勾权限）；「新对话」仍不预先建库，只在首次发送时落一条会话，避免下拉里堆空会话。

---

<a id="v181"></a>
## 1.8.1 · 2026-11-22 · 多确认按钮不再变成死按钮

（改 `AiAgent::handleToolCall`、`ModelingService` 四个 `apply*`、`CodeEditService::applyCodeEdit`、`DbClearService::apply`、`public/static/admin/js/aiassistant/index.js`、`floating.js`）。**为什么**：一屏出现两个以上「确认执行」按钮时，点了只报「plan_id 无效或已过期」，点几次报几次。根子是计划一次性消费（`PlanStore::take`）而 `AiAgent::$pending` 只增不减：模型按用户口头确认（如「确认覆盖并生成」）自行以 `apply=true` 调工具后，计划已经被消费，但先前渲染的按钮没人标记，`done.pending` 还会把它们回传前端，页面上就留了一堆点了必然报错的死按钮（会话 13 里 `applied:true` 的工具消息是实证）。**怎么改**：① 六个 apply 返回体统一补 `plan_id`；② `handleToolCall` 见到 `applied=true` 且带 `plan_id` 时从 `$pending` 摘掉该计划（流式另发 `plan_applied` 事件）；③ `index.js` / `floating.js` 收到 `plan_applied` 把同 `plan_id` 的按钮换成「已执行」；确认失败且消息含「无效 / 已过期 / 已执行 / 不存在」时也置为已执行，不再给重复点击重复报错的机会。**验证**：四个 PHP 文件 `php -l` 通过，两个 JS `node --check` 通过；反射调 `handleToolCall`：`applied=true` 后 `pending` 只剩未执行的那条且下发 `plan_applied`，正常 plan 仍进 `pending` 并下发 `plan`，非流式（emit=null）同样摘除；`CodeEditService` 实跑 plan→apply，两阶段返回体 `plan_id` 一致（临时文件已删除）。**口径**：计划仍是一次性消费，不做「重复确认防抖」；新增 apply 方法必须在返回体带 `plan_id`，否则按钮又会被留在页面上。

**追加（同日）**：① **预检不消耗计划**——原实现各 apply 方法一进门就 `take`，之后的拒绝条件（表已存在、文件冲突、菜单已存在、hash 不一致、old 不再唯一命中、发起人不符）都会把计划吃掉，用户改完条件再点只能看到「已过期」。现改为 `peek` 取计划 → 全部预检通过 → `take` 消费 → 写盘/执行 DDL；`ModelingService` 新增私有 `peek()` / `consume()`，`CodeEditService::applyCodeEdit` 与 `DbClearService::apply` 把消费点后移到写盘前；备份、写盘、语法校验这类执行期失败仍消耗计划（一次 plan 一次执行）。② **非流式回退也能标记已执行**——`AiAgent` 新增 `$appliedPlans`，随 `result()` 返回 `applied_plans`；`chat` 响应与 `done` 事件都带上，`index.js` / `floating.js` 在收尾回调里逐条 `markPlanApplied`（幂等）。③ **`ModelingAgent` 同模式同步**（该类当前全仓 0 调用，提前对齐，避免将来接入后复发）。**验证（追加项）**：对已存在的菜单 `aiassistant.index/index` 连续两次 plan→apply，两次都报「菜单已存在」且 `peek` 仍非空（计划未被消费）；`code_edit` 先 plan 再手工占位同名文件，apply 报「目标文件在 plan 之后已被创建」且计划仍在，删掉占位文件后第二次 apply 成功（`peek` 变空）；反射验证 `applied_plans` 返回 `['mdl_zzzz']`、`pending` 只剩未执行那条；六个 PHP 文件 `php -l`、两个 JS `node --check` 通过（临时文件与备份产物已清理）。

---

<a id="self-check"></a>
## 生成与改码后的自检：提示词硬要求 + JS 语法闸门（2026-11-21，无版本号变更）

**为什么**：上一轮补了「规则、体检、改表」三件，但体检结果只是返回给模型的一段文字——提示词里没有「checks 非空必须修完才交付」的要求，修不修全看模型自觉；改代码侧也只有 `.php` 过 `php -l`，`.js` 写坏了（括号、语法）照样落盘，页面打开才报错。两个缺口都让「发现问题并修复」停在能力层，落不到每次执行。

**怎么改**：① **提示词**——`AiAgent` 与 `ModelingAgent` 系统提示词各加一段自检要求：`checks` 非空、`lint` 报错时不许说「已完成」，按 fix 用 `modeling_alter_table` 的 `modify` / `rename` 处理并重新生成，直到清空；修不了要如实列出剩余条目（`skipped` 只表示环境没装检查工具，不算失败）；② **生成侧**——`applyGenerateCrud` 返回体补 `checks_note`，与 plan 侧口径一致（不拦写入，但要求修完再交付）；③ **改码侧**——`CodeEditService` 新增 `jsLint()`：`.js` 写后跑 `node --check`，语法错误自动从备份还原；`node` 或 `exec` 不可用时返回 `skipped` 并说明原因。顺带修掉一个既有缺陷：原判断 `$lint !== 'skipped'` 匹配不到带原因后缀的 `skipped (exec 不可用)`，exec 被禁用时任何 PHP 修改都会被误判失败并回滚，改为按前缀判断。

**验证**：四个文件 `php -l` 通过；反射实测 `jsLint()`：合法 ES5 返回 `ok`，缺括号返回 `SyntaxError: Unexpected number`；对 `public/static/admin/js` 全部 24 个 JS 跑 `node --check` 全部通过，确认不会误伤存量文件。

**口径**：程序侧负责「如实返回问题 + 写坏就还原」，是否闭环修完仍由模型按提示词执行——不是无人值守的自动修复。`node --check` 只检语法，不检 ES5 兼容性；ES5 红线仍靠生成模板与人工验收。

**追加（同日）：语法错自动重试上限**——语法校验失败原本只抛一条错误文本，模型不知道按哪一行改。现在 `applyCodeEdit` 抛 `CodeLintException`（`app/service/ai/CodeLintException.php`，已登记 `file_map.json`），消息带出错行号与前后 3 行原文（`>>` 标报错行），自动还原后把这段交给模型；`AiAgent` 按文件计重试次数，上限 `MAX_RETRIES=2`，超限后拦截该文件新的 `code_edit` 预览并要求如实告知用户；每次重试产生的新预览仍需用户点确认，不自动落盘。

**验证（追加项）**：故意把一段缺括号的 JS 写进 `public/static` 临时文件后走 plan → apply：抛出 `CodeLintException`，消息含 `>> 3|` 行定位，磁盘内容保持原样；反射调计数方法，三次依次返回「第 1/2」「第 2/2」「已用完 2 次」，超限后同文件 plan 被拦截、其他文件不受影响；`php -l` 全部通过，临时文件已删除。

---

<a id="table-prefix"></a>
## 表名前缀不再写死：描述动态取 + 服务侧剥离（2026-11-21，无版本号变更）

**为什么**：建表工具的描述里写着「自动补 ymwl_」，而真正干活的前缀本来就是从配置动态取的；站点一旦在 `.env` 改了 `database.prefix`，这句说明就成假话。更实际的风险是反向的——描述里出现具体前缀会诱导模型把前缀自己带上，而建模服务不剥前缀（只有 `db_clear_table` 剥），`ymwl_crm_customer` 语法合法，会一路拼成 `ymwl_ymwl_crm_customer`：要么报「表不存在」，要么真建出一张名字翻倍的表。

**怎么改**：① `ModelingService::table()` 先去掉首尾空白并转小写，再按当前配置前缀剥一层（写单前缀「table 必填」；沿用 `DbClearService::resolveTable()` 的做法）；② `modeling_create_table` / `db_clear_table` 的描述与 `table` 参数说明改成运行时读 `config('database.connections.mysql.prefix')`，空前缀有单独措辞，并明确「带了也会自动剥掉」；③ `AiAgent` 系统提示词里两处写死前缀（表名规则、登录日志举例）同步改为动态取。

**验证**：四个文件 `php -l` 通过；内存实测（不落盘）：`ymwl_crm_customer` / `YMWL_Crm_Customer` / `crm_customer` 均归一为 `crm_customer`，单传 `ymwl_` 报「table 必填（不含表前缀，如 crm_customer）」；`planGenerateCrud` 传 `ymwl_addon` 返回 `table=ymwl_addon`、6 个文件，证明 CRUD 通道也走同一层；两条工具描述实际输出为「系统按当前配置自动补 ymwl_，带了也会自动剥掉」。

**口径**：提示词与工具描述里不得写死表前缀，一律运行时取；服务侧必须再兜一层剥离，不能只靠模型自觉。

---

<a id="render-check"></a>
## 字段注释即控件：规则、体检、改表与生成器（2026-11-21，无版本号变更）

**为什么**：助手生成的客户表单把「客户来源：1电话 2微信 3上门」生成成普通文本框、把三态的跟进状态生成成开关，用户问「助手为什么不能自己发现并修好」。根子在四处：助手不知道列注释就是控件声明（建表工具注释说明为空、提示词只要求「中文 comment」、技能也没写）；生成 CRUD 只返回文件清单，不回看产物；改表工具只能加列，改不了注释和字段名；生成器本身有三处硬编码（`status` 当开关、`switch` 没有表单模板、列表里开关判断先于注释标记）。

**怎么改**：① **规则**——`modeling_create_table` 的 `comment` 参数说明写清「枚举写 `{select}(1:电话,2:微信)`、开关写 `{switch}(0:关闭,1:开启)`」，`AiAgent` 系统提示词与 `skills/admin-page.md` 同步补一条；② **体检**——`ModelingService::visualChecks()` 在 plan / apply 返回 `checks`，按「注释像枚举但表单最终是文本框」「字段名撞开关名单但注释是三个以上选项」「日期字段只认前缀、退化成文本框」三类报出 `field/message/fix`，只提示不拦写入；③ **改表**——`modeling_alter_table` 新增 `modify`（改注释 / 可空 / 默认值）与 `rename`（CHANGE COLUMN，保留原定义，兼容 MySQL 5.7），全部走 plan 预览 + 自动备份 + 人工确认；④ **生成器**——补 `templates/view/module/switch.code`（隐藏 0 + 勾选 1，提交仍是 0/1），`status` 注释能读出三个以上选项时自动改判 `select`，列表里注释标记优先于开关默认名单。

**验证**：`php -l` 全部通过；对 `addon_crm_customer` 实跑：`status`（注释「0没跟 1在跟 2成交」）自动产出 `getStatusList()`、表单 `<select>`、列表 `selectList`；`source` 仍为文本框并被 `checks` 点出，`fix` 直接给出 `客户来源{select}(1:电话,2:微信,3:上门)`；对 `addon_crm_customer` 跑 `planAlterTable`（改 `source` 注释 + `status` 改名 `follow_status`）得到保留类型 / 默认值 / 注释的 DDL，非法列名、重名、空动作均被拒；`ymwl_system_field`（注释里带 `{switch}` / `{select}`）生成后开关字段自动变成 layui 开关、下拉字段选项完整。

**口径**：列注释是生成页面的唯一控件来源，自然语言只当标题；从注释里猜选项（多态 status）只在没有标记时兜底，能写标记就写标记；改注释 / 改名后必须重新生成页面才生效，已生成的老页面不在自动修复范围内。

---

<a id="crud-filename"></a>
## 生成 CRUD 文件名归一化（2026-11-21，无版本号变更）

**为什么**：助手在插件模式生成 CRUD 时把控制器名写成了点号（`crm.Customer`），工具原样接受，落成 `crm.Customer.php`、视图目录 `crm._customer`，装上去必然找不到类，且错误一路传到菜单 href。根子在「控制器」有两套写法：菜单 href、权限节点、前端 JS 用点号（`crm.customer/index`），生成器要的是文件路径（`crm/Customer`），而参数说明只有一句示例、没有校验。

**怎么改**：① `ModelingService::normalizeFilenames()` 在 `crudFiles()` 开头统一归一化——点号与反斜杠转 `/`、合并重复分隔符，逐段校验只允许字母 / 数字 / 下划线，非法值当场抛 `InvalidArgumentException` 并给出正确写法（含只由 `.`、`/` 组成的值）；② `modeling_generate_crud` 的 `controller` / `model` 参数说明改为「多级用 / 分层，不要用点号」，插件模式提示留空；③ `AiAgent` 系统提示词在「默认生成插件」里补「插件模式下不要再传 controller / model，让工具按表名自动取名」。

**验证**：三个文件 `php -l` 通过；逐方法用例：`crm.Customer` → `crm/Customer`、`crm\\Contract` → `crm/Contract`，含空格 / 中文 / 只由点号组成的值均报错；对 `addon_crm_customer` 实跑 `planGenerateCrud`（controller / model 故意传点号），产物路径回到 `crm/Customer.php`、`view/crm/customer/`、`js/crm/customer.js`，菜单 href 为 `crm.customer/index`。

**口径**：点号只在菜单 href 与权限节点里表示分层，文件名一律 `/`；非法命名宁可当场报错，也不生成坏路径。

<a id="dev-gate"></a>
## 开发模式总闸（2026-11-19，无版本号变更）

**为什么**：改源码、建表、生成后台页面这几条路原先没有总闸——唯一的开关是插件配置 `allow_code_edit`，插件卸载后读不到就回退成“允许”，生产站点只要 MCP 通道通着就能改代码。

**插件侧的改法**：① 6 个写工具（改代码 / 建表 / 改表 / 生成 CRUD / 注册菜单 / 清表）在 `McpToolRegistry::WRITE_TOOLS` 里按 `.env` 的 `APP_DEV` 剔除，MCP 客户端与站内助手同时生效；② `AiAgent::applyToolPolicy()` 运行时再剔一次，防配置缓存把旧清单固化；③ `CodeEditService` / `ModelingService` / `DbClearService` 在 plan 阶段各拒一次，`CrudPageService`（模型管理「生成页面」）同样拦截。判定函数 `dev_write_enabled()` 是唯一裁判。

**口径**：只挡「程序改自己」；后台原有的手工管理（表更新、清字段、清数据）不受影响。生产 `.env` 必须 `APP_DEV=0`。框架侧拆解见 [README 第五节](README.md#tools)，项目级记录见 [WIKI.md](../../WIKI.md#changelog)。

<a id="v180"></a>
## 1.8.0 · 2026-11-19 · 对话页手机端适配

（只改 `app/admin/view/aiassistant/index/index.html` 的窄屏样式与 `public/static/admin/js/aiassistant/index.js` 的面板开合）。**为什么**：手机上进后台看对话，顶栏按钮挤成一排、智能体列表与新建表单并排，输入框只剩几十像素，没法用。**怎么改**：`≤768px` 顶栏改两列、对话区按视口比例给高、输入框 16px 防 iOS 自动放大；智能体 / 记忆面板改整屏抽屉并锁定背景滚动，保存按钮固定底部。**口径**：桌面布局不变；只动视图与 JS，不动接口与表结构。

<a id="v170"></a>
## 1.7.0 · 2026-11-19 · 项目技能自动带入 + 本站只读探测

（新增 `app/service/ai/SkillStore.php`、`app/mcp/ProbeHttpReadOnlyTool.php`、`addons/aiassistant/skills/`；改 `AiAgent`、`mcp_tools.php`、`config.php`、`file_map.json`）。**为什么**：像「后台列表怎么写」「插件怎么建」这类项目做法每次都要重新讲一遍，漏一条模型就按通用习惯发挥；页面打不开、伪静态没生效时，只能让客户截图来回确认。**怎么改**：技能 = 技能目录下的 Markdown，文件头声明触发关键词，提问命中就把该份说明拼进系统提示，0 分不带、总量封顶（默认 2 份 / 2500 字，避免每问多花钱）；站点探测复用框架包的白名单与截断，在宿主加一层只读壳子，只放 GET/HEAD，POST 直接拒。**口径**：技能放插件目录内会随插件升级被覆盖，长期使用的自建技能改放到插件目录外并在设置里填路径。

<a id="v160"></a>
## 1.6.0 · 2026-11-19 · 跨会话长期记忆 + 断点续跑

（新增 `app/service/ai/MemoryStore.php`、`RunStore.php`、`app/mcp/MemorySaveTool.php`；改 `AiAgent`、`aiassistant/Index.php`、对话页视图与 JS、`config.php`、`menu.php`、`file_map.json`；新增两张表与 `update/1.6.0.sql`）。**为什么**：断网、关页面、php-fpm 被杀都会让一轮多工具对话白跑，之前只能整段重问；「开票要带税号」这类事实每次都要重复交代。**怎么改**：每完成一个工具轮把增量消息落库并刷新运行记录心跳，心跳超时判中断、界面给「继续」，续跑不追加假提问；长期记忆按管理员隔离、只本人可见，模型仅在明确「记住…」时调用 `memory_save` 保存，召回按关键词 + 二字片段打分，挑不到就不注入，注入前先过滤注入话术。**口径**：记忆长期不过期、每人 200 条、单条 500 字、不自动提炼；不做多供应商故障转移。

<a id="v150"></a>
## 1.5.0 · 2026-11-19 · 外部内容净化与循环治理

借鉴 phpClaw 补上三处循环治理（新增 `app/service/ai/PromptGuard.php`，改 `AiAgent.php`、`aiassistant/Index.php`、`addons/aiassistant/config.php`、`file_map.json`、`info.json`，无表结构变更）。**为什么**：外部网页、日志、SQL 结果会原样回喂模型，一条网页里的「忽略以上指令」就可能改变本轮行为；模型对同一失败的工具调用会换着措辞反复重试，每轮都是一次完整计费；历史超限后直接丢弃最早的对话，「换了句话就忘了前面确认过什么」。**怎么改**：① 新建 `PromptGuard`，搬 phpClaw 的归一化 + 区间替换思路（NFKC / 去零宽 / 同形字 / 空白折叠，只换命中片段）；首版预筛放在归一化之前，导致零宽拆词、全角字母、西里尔同形字三种伪装漏检，已补 `SUSPICIOUS_CHARS` 预筛并给全角空格补 `\p{Zs}` 判断；② `AiAgent::handleToolCall` 按「工具名 + 参数 md5」记录失败，重复出现即补一条 tool 消息保证配对后终止本轮；③ `trimHistory` 增加摘要压缩，`history_compact` 可关，压缩失败降级为直接截断；④ 压缩会让历史条数变少，新增 `history_offset` 交给控制器写 `msg_index`；⑤ 新增 `guard_tool_output` / `guard_warn_user` 两个开关（默认开），`file_map.json` 补登新文件，`info.json` 升 1.5.0。**验证**：四个 PHP 文件 `php -l` 通过；八组用例（正常 SQL / 混排代码 / 16.5KB 中文 / 英文注入 / 零宽拆词 / 全角 / 西里尔 / 中文注入）实跑，正常内容字节不变、五类伪装全部换成 `[已拦截]`，16.5KB 耗时 0.09ms；重复失败用例模型调用 2 次即停（`tool_msgs=2`），压缩用例 `history_offset=100` 且摘要只在请求里、不落库。

<a id="v140"></a>
## 1.4.0 · 2026-10-20 · web_search / web_fetch 与用量限额

P1：新增 web_search 与 web_fetch：默认对接 DeepSeek 官方 Search/Fetch（同一 API Key，5 元/1000 次成功请求），保留 Tavily/Serper 与本地直抓；含 SSRF 防护、域名白名单、缓存、分钟级限流；新增按管理员每日请求与 token 限额、用量表与页面用量展示。

<a id="v133"></a>
## 1.3.3 · 2026-10-19 · 思考过程与工具治理

P0：新增思考过程通道（`reasoning_content` 捕获、`thinking` 事件、`show_thinking` / `reasoning_effort`），接入 7 个只读诊断工具（`in_site_tools`），智能体支持工具白名单（`tools`），工具执行增加软超时与 `[aiassistant] tool_audit` 审计日志。

配套升级：`update/1.3.3.sql` 给智能体表补 `tools` 列；未执行时 `app/service/ai/AgentStore.php` 自动降级为“不使用工具白名单”，智能体仍可保存。

<a id="v132"></a>
## 1.3.2 · 2026-10-19 · 智能体（系统 / 用户分离）

新增「智能体」：系统智能体 / 用户智能体分离，支持选择、新建、编辑、删除；会话绑定 `agent_id` 与名称快照；智能体可覆盖模型与温度，提示词追加在安全规则之后；新增 `allow_user_agents` / `max_user_agents` 配置。

升级：`update/1.3.2.sql` 建表并给会话表补两列；老会话 `agent_id=0` 即默认助手。

<a id="v131"></a>
## 1.3.1 · 2026-10-17 · 模型调用与传输加固

统一项目/插件手册的结构、术语与交叉链接；补充 AI 助手 1.3.1 的模型调用加固与 14 项配置；API Key 改为优先读后台配置、未配置时回退 `.env` 的 `AI_API_KEY`，避免密钥写入可分发的 `config.php`。

同时调整：设置页开关类配置（`stream_usage` / `ssl_verify` / `allow_code_edit` / `allow_db_clear` / `allow_front_code_edit` / `inject_front`）由数字输入改为 `radio` 单选框；插件 `config.html` 新增 `radio` 分支（读 `options` 数组）并补 `form.render('radio')`；移除冗余配置项 `ca_cert`（证书路径固定取 `extend/cacert.pem`，由 `LlmClient::resolveCaCert()` 兜底默认值）；`config.html` 的文本输入框支持 `default` 键：`value` 为空时填充默认值并在保存时落库，`admin_base_url` 借此自动得到当前后台入口地址（`url('/')`，按实际入口生成，不写死入口名），`url()` 加了 `function_exists` 守卫；输入框提示统一用 `tip`，`placeholder` 不再单独放默认值；改码防回退加固：`code_edit` 禁止对已存在文件使用 `mode=write`（`force` 废弃），plan/apply 双侧拒绝整文件覆盖，plan 额外返回 `mtime`，提示词要求 old 片段必须来自本次读取的磁盘内容。
