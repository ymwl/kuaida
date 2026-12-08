# AI 助手与 MCP 工具

> 事实来源：[config/mcp.php](../../config/mcp.php)（7 个顶层键）、
> [app/mcp/McpToolRegistry.php](../../app/mcp/McpToolRegistry.php)（工具清单装配）、
> `vendor/ymwl/think8-mcp/`（`composer.json` 的 `extra.think`、`src/Commands/ServeCommand.php`、
> `src/MCP/{Server,Protocol}.php`、`src/MCP/Tools/*`）、
> [vendor/services.php](../../vendor/services.php)、[composer.json](../../composer.json)
>
> 插件装好后写入宿主的工具类与服务类（`app/mcp/*Tool.php`、`app/service/*`）不列在这里：它们属于插件产物，装不装、叫什么名字都随插件走，本章只在「注册器怎么发现它们」的意义上提及。

本章只讲**框架侧**能确证的部分。`vendor/` 零改动是本项目红线，所以对包的阅读一律是「读它怎么跑」，
不是「改它」。

> 站内 AI 助手、建模、清表这类功能归各自的插件：怎么用、有哪些配置项，写在那个插件目录的 `README.md` 里（版本演化见提交说明，不再单写 `CHANGELOG.md`）。
> 本章只保留框架侧视角——MCP Server 怎么装、工具怎么被发现、注册器怎么装配、写操作有什么硬要求。

## 一、先分清三条 AI 通道

| 通道 | 载体 | 谁在用 | 当前工作副本状态 |
|---|---|---|---|
| **A. MCP Server** | `php think mcp:serve`（STDIN/STDOUT 上的 JSON-RPC 2.0 常驻进程） | Claude Code / Cursor / Codex 等外部 AI 客户端 | **可用**：包已装、`vendor/services.php` 已登记服务 |
| **B. 站内 AI 助手** | 以插件形态提供的后台对话入口（HTTP + SSE） | 后台页面里的对话框 | **随插件安装**：控制器 / 视图 / 后台 JS 装后在宿主同名目录，未安装时宿主没有这些文件；插件目录不保留 `app/`、`public/` 镜像（2026-11-13 起，见 [addons/README.md](../../addons/README.md)），判安装现场查 `addons/{插件}/info.json` 的 `install` |
| **C. AI 工具与服务类** | 插件申报的 `app/mcp/*Tool.php`、`app/service/*` | A 与 B 共用 | **随 B 一起装/卸**：装后位于宿主同名目录；卸载后文件被搬回插件目录，注册器与 `class_exists` 都找不到，自动从工具清单消失 |

> 也就是说：**工具清单能不能出现，取决于插件装没装**。宿主常驻的只有装配用的
> `app/mcp/McpToolRegistry.php`（见第五节）；插件未装时 `custom_tools` 是空数组，不报错、不告警。

## 二、MCP Server 是怎么被装进项目的

链路四跳，任一环节断了命令就不存在：

1. [composer.json](../../composer.json) `require` 里有 `"ymwl/think8-mcp": "@dev"`；
2. 包 `composer.json` 的 `extra.think.services` 声明 `ymwl\think8mcp\McpServiceProvider`
   → `php think service:discover` 把它写进 [vendor/services.php](../../vendor/services.php)（该文件当前第 5 行就是它）；
3. 框架 `think\initializer\RegisterService` 读 `vendor/services.php` 并实例化服务；
4. [`McpServiceProvider::boot()`](../../vendor/ymwl/think8-mcp/src/McpServiceProvider.php#L27) 注册 **3 个命令**：
   `mcp:install` / `mcp:serve` / `mcp:update`。

验证与接入：

```bash
php think list | findstr mcp        # 看到 mcp:serve 即说明链路通
php think mcp:serve --debug         # 手动起一个，STDERR 会打印「已加载工具: …」
```

> **`config/console.php` 里看不到 mcp 命令是正常的**：宿主只在那儿注册了 `Curd` 与 `Min`，
> MCP 命令由服务提供者注册，两条完全不同的路径（见 [系统配置](../config/system.md)）。

AI 客户端配置由 `php think mcp:install` 生成。客户端清单在
[src/Install/Agents/](../../vendor/ymwl/think8-mcp/src/Install/Agents/)（think8-mcp 1.2.0 起 10 家，`mcp:install` 与 `mcp:update` 共用同一份），分两类：

- **能写项目级配置文件的**：Claude Code（`.mcp.json`）、Cursor（`.cursor/mcp.json`）、
  Qoder（`.qoder/mcp.json`）、CodeBuddy（`.codebuddy/mcp_settings.json`）、Windsurf（`.windsurf/mcp_config.json`）、
  GitHub Copilot（`.vscode/mcp.json`，键名是 `servers` 且条目带 `type: stdio`）、
  Gemini CLI（`.gemini/mcp.json`）、Codex（`.codex/mcp.json`）；
- **只能在界面里粘贴的**：Trae、通义灵码 / Qoder CN。向导不猜路径写文件（写了也没程序读，反而让人以为配好了），
  而是打印一段可直接粘的 JSON，并往项目根落一份 `mcp-config.json` 备复制。

其余客户端内容都是 `{"mcpServers":{"think8-mcp":{"command":"php","args":["think","mcp:serve"]}}}`。
排障时在 `args` 追加 `"--debug"`，调试信息只写 STDERR，不会污染协议流。

## 三、`config/mcp.php`：七个键的真实语义

| 键 | 类型 | 谁读它 | 关掉/写错会怎样 |
|---|---|---|---|
| `tools` | 18 个布尔开关 | [`ServeCommand:110-111`](../../vendor/ymwl/think8-mcp/src/Commands/ServeCommand.php#L110) | **键缺失 = 该工具不注册**（见下方警告） |
| `custom_tools` | 类名数组（由 `app\mcp\McpToolRegistry::custom()` 生成） | [`ServeCommand:123-142`](../../vendor/ymwl/think8-mcp/src/Commands/ServeCommand.php#L123-L142) | 注册器已过滤不存在的类，正常不会出现「跳过无效类」提示；**非开发模式（`.env` 的 `APP_DEV` 不为 1）还会剔除 6 个写工具**（改代码、建表、改表、生成 CRUD、注册菜单、清空数据表），只剩只读能力 |
| `in_site_tools` | 类名数组（由 `McpToolRegistry::inSite()` 生成） | **包内零读取**（只给站内助手用） | 在 MCP Server 侧完全惰性，见第五节 |
| `probe` | `allowed_hosts` / `timeout` / `max_body` | `ProbeHttpTool` | 白名单外的 host 直接拒绝请求 |
| `logs` | `path` / `max_lines` | 日志类工具 | 路径写错 → 日志工具读不到文件 |
| `commands.forbidden` | 命令名数组 | [`CommandsTool::getForbiddenList()`](../../vendor/ymwl/think8-mcp/src/MCP/Tools/CommandsTool.php#L206-L217) | **与包内置默认黑名单合并**，不是替换 |
| `security` | `allow_execute_sql` / `allow_run_php` | `ExecuteSqlTool` / `RunPhpTool` 内部 | 取值就是 `is_dev_mode()`（即 `.env` 的 `APP_DEV`），**不单独配置**；线上 `APP_DEV=0` 时两者自动 `false`，工具仍在列表里但**调用时返回「已被配置禁用」** |

### 3.1 三个最容易搞错的点

1. **只有 `config/mcp.php`（项目根）生效，包内那份不生效。**
   包 README 与本项目配置头部都写着「包内自带此文件，ThinkPHP 会自动加载」——
   这与框架实现不符：`think\App::loadConfig()` 只扫 `config/` 目录，
   `extra.think.config` 没有任何消费者，`McpServiceProvider::register()` 是空方法。
   所以**新环境必须把包内 `config/mcp.php` 复制成项目 `config/mcp.php`**（本项目已经有了）。
2. **`tools` 的「默认全部启用」只在整段缺失时成立。**
   `ServeCommand:105` 是 `$config['tools'] ?? array_fill_keys(array_keys(self::TOOL_MAP), true)`；
   一旦写了 `tools` 段但漏了某个键，`!empty($toolsConfig[$key])` 为假 → **该工具静默不注册**。
   包升级新增工具后「工具数量变少」就是这个原因：**补齐键名，而不是以为它默认开**。
3. **`tools` 键名 ≠ 工具名。** AI 侧看到的是 `getName()` 的返回值，注册开关用的是 `TOOL_MAP` 的键。
   对照（代码实证，非 README 转述）：

| `tools` 键 | 实际工具名 | `tools` 键 | 实际工具名 |
|---|---|---|---|
| `app_info` | `get_app_info` | `execute_sql` | `execute_sql` |
| `routes` | `get_routes` | `run_php` | `run_php` |
| `schema` | `get_database_schema` | `format_code` | `format_code` |
| `db_connections` | `database_connections` | `get_absolute_url` | `get_absolute_url` |
| `commands` | `run_think_command` | `log_summary` | `get_log_summary` |
| `logs` | `get_logs` | `probe_http` | `probe_http` |
| `last_error` | `get_last_error` | `explain_url` | `explain_url` |
| `config` | `get_config` | `inspect_addon` | `inspect_addon` |
| `db_backup` | `db_backup` | `inspect_template` | `inspect_template` |

### 3.2 Server 的运行时设置（排障时必须知道）

[`ServeCommand::execute()`](../../vendor/ymwl/think8-mcp/src/Commands/ServeCommand.php#L59-L161) 在启动主循环前做了六件事，
它们同时决定了「为什么看不到报错」：

| 行为 | 位置 | 影响 |
|---|---|---|
| 第一行就 `ob_start()`，收尾时丢弃启动期间积累的 STDOUT | 62-63、152-155 | **任何 `echo`/`print` 都不会进协议流**（启动期的会被丢掉） |
| `memory_limit=-1`、`set_time_limit(0)` | 68-69 | 长驻进程不做限制，大表 schema 不会 OOM；相应地失控也不会自己停 |
| `display_errors=0`、`log_errors=1`、`error_log=stderr` | 72-74 | **所有 PHP 报错走 STDERR**，客户端界面上才看得到 |
| 注册 fatal shutdown handler | 77-82 | 致命错误打印 `[think8-mcp] Fatal: …` 到 STDERR |
| 有 `pcntl_signal` 才忽略 `SIGPIPE` | 86-89 | Windows 常见环境没有 pcntl，这段保护不生效；客户端异常断开时写入失败的行为交由运行环境决定 |
| 协议版本协商 | [Protocol.php:16-21](../../vendor/ymwl/think8-mcp/src/MCP/Protocol.php#L16-L21) | 声明 `2025-11-25`，兼容 `2025-06-18` / `2025-03-26` / `2024-11-05`，客户端在列表内则沿用其版本 |

### 3.3 工具失败怎么回：`isError` 与协议错误的边界

2026-12-02（think8-mcp 1.0.6）起，`tools/call` 的失败分成两类回包，排障时别再把所有失败都当 `-32603` 查：

| 失败类型 | 回包形态 | 触发点 | 客户端表现 |
|---|---|---|---|
| 参数不合规 | `result.content[].text` + `result.isError = true` | 调用前按工具自己的 `inputSchema` 校验不过，**工具不执行** | 正文进模型上下文，模型能改参数重试 |
| 工具执行出错 | 同上 | 工具 `execute()` 抛异常（推荐抛 `ToolFailure`） | 同上 |
| 请求本身不合法 | JSON-RPC `error.code`：缺 `name` = `-32602`、工具不存在 = `-32601` | 报文层 | 多数客户端当传输/客户端故障，正文不一定进模型 |

校验由 [`InputValidator`](../../vendor/ymwl/think8-mcp/src/MCP/InputValidator.php)（1.0.6 新增）完成，只认工具自己声明的这些关键字：`required` / `type` / `enum` / `minimum` / `maximum` / `minLength` / `maxLength` / `minItems` / `maxItems` / `items.type`。**刻意宽松**：`"5"`→`5`、`1`→`"1"`、`0/1` 与 `"true"/"false"`→布尔这类无损转换直接转过来交给工具，不报错；转不了的才判错，错误正文写成中文并指到字段（`缺少必填参数 table`、`参数 level 取值必须是 error / warning / info / …`），单次最多 6 条。

三条使用注意：

1. **站内 AI 助手不走这里**：站内助手直接 `$tool->execute($args)`，既没有协议层也没有这层校验。要拦站内助手的参数，得在工具自己的 `execute()` 里做。
2. **工具失败请抛 [`app\mcp\ToolFailure`](../../app/mcp/ToolFailure.php)，不要 `return ['error' => ...]`**：抛了才走 `isError`；`return` 出去的只是普通结果，模型看不出失败。构造第二个参数 `retryable` 标「同参数重试有意义」（网络错误、限流、前置条件可补），站内助手据此不把这次失败记进「同参数不再执行」名单。写服务在 plan / apply 阶段的失败直接抛异常，同样落到 `isError`。
3. **两段式工具的 `required` 只能留空**：plan 阶段要业务参数、apply 阶段只要 `plan_id`，静态 `required` 表达不了两阶段的差异——补成业务参数会把 apply 打断。所以凡以 plan / apply 两段式工作的工具，`required` 一律写 `[]`；缺参由服务侧抛异常、回到 `isError`，正文写服务侧的具体原因。

## 四、`initialize` 只声明 tools：规范与提示词不从这里下发

2026-12-02（think8-mcp 1.1.0）起，服务端握手时只声明 `capabilities.tools` 一项，不再下发任何项目规范、提示词模板或技能文档。此前挂过的三样东西一并撤除：

| 已撤 | 原出口 | 撤除原因 |
|---|---|---|
| Guidelines（`.ai/guidelines/*.md`） | `initialize` 的 `instructions` | MCP 服务端该管「能干什么活」和「能查什么数据」，不该管「该怎么写代码」；包内置的默认规范描述的又是**单应用**结构（`app/controller/`、`route/app.php`、控制器带 `Controller` 后缀），与本项目多应用 + EasyAdmin 风格相反，客户端一旦采信就写错目录 |
| Prompts（`.ai/prompts/*.md`） | MCP prompts | 随包内置的 `create-crud` 等问法直接教人建 `app/model/`、`app/controller/`、`route/app.php`，与本项目声明式后台写法冲突 |
| Skills（`.ai/skills/{name}/SKILL.md`） | MCP resources（`thinkphp://skills/{name}`） | 一千余行通用 ThinkPHP 示例，对本项目只起带偏作用；技能与规范属于 AI 编程工具 / 客户端侧（如客户端的 `AGENTS.md`），不该由服务端塞进协议流 |

撤除的连带影响：

- 客户端不再收到 `instructions`，也看不到 `prompts/list` / `resources/list`——这两个方法现在回 `-32601`（方法不存在），属预期；
- 命令表从 5 条收敛到 3 条，`mcp:add-skill` / `mcp:list-skills` 与配套的远程技能下载（`src/Skills/Remote/`）一并删除；
- 项目根目录的 `.ai/` 已整体删除——站内 AI 助手读的项目约定由该插件自己携带（放在插件目录的 `guidelines/` 下，由插件代码直接读文件拼进系统提示），仍不经过 MCP；
- 外部 AI 客户端要遵守本项目规矩，靠客户端侧的 `AGENTS.md`，不靠 MCP 握手。

## 五、`custom_tools` / `in_site_tools`：由注册器装配，插件自己申报

工具类要求（[ToolInterface](../../vendor/ymwl/think8-mcp/src/MCP/Tools/ToolInterface.php)）：
实现 `getName()` / `getDescription()` / `getInputSchema()` / `execute(array $params): string` 四个方法，
**构造函数接收 `\think\App`**（`new $class($app)`）。

宿主 `config/mcp.php` 里只有两行，不再出现任何插件类名：

```php
'custom_tools'  => \app\mcp\McpToolRegistry::custom(),
'in_site_tools' => \app\mcp\McpToolRegistry::inSite(),
```

[app/mcp/McpToolRegistry.php](../../app/mcp/McpToolRegistry.php) 的装配规则：

| 来源 | 组成 | 能否随插件变化 |
|---|---|---|
| 框架内置（`IN_SITE_HOST` 常量） | 7 个只读工具：表结构、日志、最近错误、日志摘要、只读 SQL、路由、单表备份 | 固定，不随插件 |
| 插件申报（`addons/*/mcp_tools.php`） | 每个已安装插件申报的 `custom` / `in_site` 两组类名 | 安装后出现、卸载后消失 |
| 宿主常驻（`CUSTOM_HOST` 常量） | 目前为空（清表类工具随插件走） | 固定 |

登记门槛两条，缺一不登记：

1. 插件目录 `info.json` 的 `install` 为 `1`（**不是 `status`**：停用但未卸载的插件仍按已安装处理）；
2. 类文件真实存在——`app\` 开头的类按 PSR-4 反推路径后 `is_file()`；其余（框架自带的只读工具在
   `vendor/ymwl/think8-mcp` 包里）向自动加载器要映射路径（`ClassLoader::findFile()`）再 `is_file()`，
   取不到加载器实例时才退回 `class_exists()`。**判定全程不把类读进内存**：2026-12-01 之前这里写的是
   `class_exists()`，它带自动加载，会在「读配置文件」这一步就把清单里 25 个工具类文件（源码 187 KB）
   全部读入，实测每个请求多占约 900 KB；而 `app\` 分支先反推路径这一步，原本就是为了绕开
   `vendor/composer/autoload_classmap.php` 里残留的历史条目（插件卸载、文件搬走后直接 `class_exists`
   会去 include 不存在的文件并产生告警），新写法把这个问题一并解决了。

注册器只在配置加载阶段做目录扫描与文件判断：**不查数据库、不读插件缓存、不调 `app()`、不加载工具类**，
因为配置可能在任何服务就绪之前被加载。

装配结果交出去的是**类名字符串数组**，不是已加载好的对象。消费方
[`ServeCommand:123-142`](../../vendor/ymwl/think8-mcp/src/Commands/ServeCommand.php#L123-L142)（外部 MCP 客户端）与
站内助手的服务类（随插件安装写入宿主）各自还会 `class_exists()` 一次（不带 `false`），
到那时才把类读进来——所以延迟判定不影响功能。`ServeCommand` 另外保留了「类不存在就打印跳过」的
软失败分支，只是正常情况下注册器已经过滤过，走不到那条分支。

每个工具的参数、返回格式与两段式细节由它自己的 `getInputSchema()` / `execute()` 决定，写进它所在插件的 README，本章不逐一列举。

> 排查「工具少了一个」：先看 `addons/{插件}/info.json` 的 `install` 是否 1，再看 `addons/{插件}/mcp_tools.php`
> 是否申报、类文件装没装到 `app/mcp/`；都没问题再加 `--debug` 看 STDERR。
> MCP 客户端在装/卸插件后要**重连一次**才刷新工具清单。

## 六、两段式写操作：框架对 AI 写工具的统一要求

这是本项目所有 AI 写操作的统一协议，也是 `AGENTS.md` 「两段式写操作」工作方式的技术落地。某个工具具体返回哪些字段、按什么顺序校验、备份格式与表名黑名单怎么定，属于它所在插件的实现细节，写在那份插件目录的 `README.md` 里；本节只写任何工具都必须满足的框架要求。

1. **plan 不改任何东西**：只返回 `applied: false`、`plan_id`、影响范围（表 / 行数 / 文件 / diff）与写给 AI 的 `next` 指令；用户不点确认就不落盘；
2. **plan 一次性消费**：`plan_id` 由服务端签发并存进 Cache（带 TTL），apply 时取一次即作废，防同一计划被执行两次；只有到写盘 / 执行 DDL 前一步才取，预检阶段的拒绝不能消耗计划；
3. **apply 前必须过四关**：计划存在且未过期 → `action` 类型与当前工具一致（防跨工具串用 `plan_id`）→ 发起人一致（CLI / MCP 无会话时跳过）→ 执行前备份成功。任一不过就拒绝，不写盘；
4. **框架表永远不清空**：`admin`、`admin_group`、`auth_*`、`config`、`addon*` 这类关键表在任何工具里都应硬拒，比对的是剥掉表前缀后的表名；
5. **高危业务开关缺失时默认拒绝**：开关函数 / 配置在某些运行环境（例如纯 CLI 启动的 MCP Server）下可能取不到，这时必须按「关闭」处理。默认值写成 `1`（放开）是踩过的坑：防线会退化成只剩表名黑名单与备份。

## 七、工具类与服务类随插件安装，不属框架

建模、清表、代码编辑这类工具类（`app/mcp/`）与服务类（`app/service/`）都是**插件安装时写入宿主**的，插件目录不保留 `app/` 镜像（2026-11-13 起的约定，见 [插件开发手册](../../addons/README.md)），卸载时按 `file_map.json` 回收。由此得到三条框架级事实：

- 未装对应插件时这些文件不存在，注册器与 `class_exists` 都找不到，工具清单里自然没有，不报错也不告警；
- 装了一半（文件在、依赖缺）属于账本漏登，按插件 README 的「文件归属」自查；
- 各服务的循环上限、提示词口径、高危开关背后的配置命名空间都归该插件。**不同服务可能读不同的配置命名空间**，改配置前以插件 README 为准。

## 八、安全边界

| 风险面 | 包的防护 | 本项目要做的 |
|---|---|---|
| 全库读取 | `execute_sql` 只允许只读语句（`SELECT`/`SHOW`/`DESCRIBE`/`EXPLAIN`/`WITH CTE`/`VALUES`/`TABLE`），并拦 `INTO OUTFILE`、`LOAD_FILE`、多语句等；结果上限 100 行、单元格 40 字符 | 线上 `APP_DEV=0` 时自动关闭（开关值即 `is_dev_mode()`，无需手工改 `config/mcp.php`） |
| 程序改自己（改源码、建表、清表） | 写工具只在 `.env` 的 `APP_DEV=1` 时登记（`McpToolRegistry::WRITE_TOOLS`），各写服务另在 plan 阶段再拦一次（`is_dev_mode()`） | **生产站点 `APP_DEV` 必须为 0**；这是代码层总闸，不能代替部署层措施（生产不装建站期辅助插件、不启动 MCP 服务） |
| 任意代码执行 | `run_php` 只受 `security.allow_run_php` 约束（开关值即 `is_dev_mode()`） | `APP_DEV=0` 时自动 `false`；这是开发后门，不要靠上线时手工改配置——升级覆盖 `config/` 会把手工改动冲掉 |
| 危险 think 命令 | `CommandsTool` 内置默认黑名单 + `mcp.commands.forbidden` **合并**生效（精确匹配 + `:`/空格前缀匹配） | 需要禁 `min`、`curd` 之类就追加到配置里 |
| SSRF | `probe_http` 仅 http/https、仅 `GET`/`HEAD`/`POST`、host 白名单（回环与解析到回环的域名始终放行） | 本项目追加了 `fhx.laikephp.cn`（注意别与本站开发域名混淆） |
| 配置泄露 | `get_config` 对 `password`/`secret`/`key`/`token` 打码为 `***` | 不要把明文密钥写进自定义工具的返回里 |
| 站点被拖 | 服务只注册 console 命令，**不注册任何 HTTP 路由/中间件**，线上 web 请求零影响 | 别在 web 入口里自己包一层「执行 MCP 工具」的接口 |

## 九、新增一个 MCP 工具

```php
<?php
declare(strict_types=1);

namespace app\mcp;

use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

class MyTool implements ToolInterface
{
    public function __construct(private App $app) {}

    public function getName(): string        { return 'my_tool_name'; }        // snake_case，全局唯一
    public function getDescription(): string { return '做什么 + 何时用 + 参数语义'; }
    public function getInputSchema(): array  { return ['type' => 'object', 'properties' => [...], 'required' => [...]]; }
    public function execute(array $params): string
    {
        // 只 return 字符串；写操作走 plan/apply 两段式
        return json_encode(['applied' => false, /* … */ ], JSON_UNESCAPED_UNICODE);
    }
}
```

步骤：① 类放 `app/mcp/`（要随插件发就放插件的 `app/mcp/`）；② `php -l` 通过；
③ 在插件根目录 `mcp_tools.php` 的 `custom` 组申报类名（框架自带工具则加进 `McpToolRegistry::CUSTOM_HOST` 常量）；
④ `php think mcp:serve --debug` 看 STDERR 是否出现 `已加载自定义工具: my_tool_name`；⑤ 在 AI 客户端里确认工具可枚举。

检查清单：

- [ ] 工具内**绝不 `exit()` / `die()`**：Server 是常驻循环，一次 `exit` 直接把整个进程带走
      （顺带提醒：`Excel::exportData()`、`Excel::exportStream()` 下载分支、`Excel::exportCsvData()` 内部都有 `exit()`，
      **不能被 MCP 工具调用**，见 [Excel 导出](excel.md)）。
- [ ] 工具内**绝不 `echo`/`print`**：结果只能从 `execute()` 的返回值走；调试信息写 `fwrite(STDERR, …)`。
- [ ] 输出做体量控制：宁可返回聚合结果 + 「如何深挖」，不要把大文本整块吐出（协议消息会变大、AI 上下文会被挤爆）。
- [ ] 写操作一律两段式：plan 返回 `applied:false` + `plan_id` + 影响范围 + `next` 指令；
      apply 前强制备份、校验 `action` 类型与发起人。
- [ ] 高危动作额外加业务开关，并**确认函数/配置缺失时的默认值是「拒绝」而不是「放开」**（见第六节第 5 条）。
- [ ] 表名参数明确「不含前缀」并在描述里写清，但**前缀值不写死**：运行时从 `config('database.connections.mysql.prefix')` 取（换站点只改 `.env`，不改代码与提示词）；服务侧再兜一层剥离，只填前缀要直接报「table 必填」。
- [ ] 不改 `vendor/ymwl/think8-mcp` 任何文件；扩展只走 `config/mcp.php`（调用注册器）、`app/mcp/` 与插件的 `mcp_tools.php`。
