# 文档体检：php think doc:check

> 本篇原在项目手册 `WIKI.md`。改完任何 `.md` 都跑一次，硬错误必须归零。


> 适用文件：[app/common/command/DocCheck.php](../../app/common/command/DocCheck.php)（命令实现）、
> [config/console.php](../../config/console.php#L6-L10)（命令注册）
> 定位：把「手册里的话是否还成立」变成一条可随时重跑的只读检查，替代人工逐条翻。

**为什么需要它**：手册里写死的目录清单、记录条数、“某个包在不在磁盘上”会随安装 / 卸载 / 新增而失效，
而失效的句子仍会被当成权威事实读。本命令只负责**把可疑处指出来**，判断与修正仍由人做；
它也是 [AGENTS.md](../../AGENTS.md)「范围外发现」那条规则的取证工具。

## 用法

```bash
php think doc:check                            # 全量体检
php think doc:check --only=section             # 只跑某一类：link|line|anchor|section|snapshot|plugin
php think doc:check -p docs/addons -p WIKI.md   # 限定范围，可重复
```

默认扫描范围：`WIKI.md`、`AGENTS.md`、`docs/`、`addons/`；遍历时跳过 `vendor`、`runtime`、`node_modules`、`_dist` 等目录。

## 六类检查

| 类型 | 查什么 | 级别 | 计入退出码 |
|---|---|---|---|
| `link` | Markdown 链接指向的文件或目录是否存在（网址、邮箱、`data:`、协议相对地址跳过） | 错误 | 是 |
| `line` | `#L123`、`#L12-L34` 是否超出目标文件实际行数 | 错误 | 是 |
| `anchor` | `#锚点` 在目标手册里是否存在（显式 `<a id>` 或标题生成的锚点；纯锚点查本文件） | 错误 | 是 |
| `section` | 正文里的「见第 X 节」：目标手册里到底有没有第 X 节；同一句带了 `#锚点` 时，锚点所在地必须就是第 X 节 | 错误 | 是 |
| `snapshot` | 易变断言：目录清单、数量快照、安装状态快照、“本副本”存在性断言、带日期的实测结论 | **仅提示** | 否 <!-- doccheck:ignore --> |
| `plugin` | 链接指向的文件属于某个插件（装/卸会让它在插件目录与项目根之间搬动）：按「文件还在插件包里」「已被搬到项目根」两个方向报出实际位置 | **仅提示** | 否 |

退出码：有错误类命中返回 `1`，否则 `0`（提示不影响退出码）。**本命令不写任何文件、不连数据库、不访问网络。**

## 防误报的三条豁免

| 豁免 | 规则 | 原因 |
|---|---|---|
| 围栏代码块 | 以三个反引号或三个波浪号开头的行之间整段跳过 | 里面是示例，不是正文断言 |
| 变更记录数据行 | 以 `| 20xx-xx-xx |` 开头的行跳过 `snapshot` | 历史正文按约定不改写，旧说法保留作反面引用 |
| 单行标记 | 行内写 `<!-- doccheck:ignore -->` 整行跳过 | 确需保留的特殊写法 |

**已知限制**：围栏代码块会整段跳过，但**行内代码（单反引号）不豁免**——把链接写法当示例写在行内代码里，
`link` 仍会把它当真链接去查目标是否存在，从而报一条假错误。写示例时改用文字描述，或在该行加单行豁免标记。

`section` 只防得住两类错：引了目标手册里不存在的节号、锚点与节号对不上。**防不住「节号存在但内容指错另一节」**
（编号在范围内，内容该看的是别的节）——要么人工核对内容，要么把跨手册引用改成带锚点的写法（节号 + 目标手册里的锚点），
让锚点与节号的比对兜住。为了让检查保持「报了就对」，两种情形主动放过：一行里出现两本以上手册且不靠锚点定位时，
不判越界（无从知道说的是哪本）；引用号跑到本文节号范围上下 5 之外时也跳过（几乎肯定指的是配对的另一本，如 README 与 CHANGELOG）。

## 怎么自测它真的能报出问题

“0 命中”可能是真干净，也可能是正则没匹配上，所以改完检查逻辑必须自测：
在 `runtime/temp/` 放一个临时手册，故意埋坏链接、越界行号、跨文件缺失锚点、本文件缺失锚点、越界节号、锚点与节号错配、易变断言各一处，
再写正常链接、正常锚点、正常行号、正常节号、网址、单行豁免、变更记录行、代码块坏链接各一处；
跑 `php think doc:check -p runtime/temp/xxx.md`，应恰好报出前七处（链接 1 + 行号 1 + 锚点 2 + 节号 2 + 易变断言 1）、后八处全部放过，退出码 `1`；跑完删除临时文件。

## 插件产物为什么不给链接

`plugin` 这一类就是为它设的：插件装/卸是「插件目录 ↔ 项目根」的移动，同一条路径只在一种状态下存在，写成链接必然时好时坏。遇到这类提示不要逐次改链接，改成纯文本 + 两态说明，例：`app/service/ai/AiAgent.php`（随 `aiassistant` 插件安装写入，未装插件时不存在）；约定见 [AGENTS.md](../../AGENTS.md) 「引用插件产物文件时不给路径链接」。

## 注册新命令为何必须改 config

[Console::loadCommands()](../../vendor/topthink/framework/src/think/Console.php#L212-L218) 只读 `config('console.commands')`，
所以 [app/command.php](../../app/command.php#L12) 那个 `return []` 在 ThinkPHP 8 里根本不生效，往里面加类没用。
新增命令只有两条路：改 [config/console.php](../../config/console.php)（属红线，需用户明确授权），
或做成插件走 `addons/{name}/console.php`（由 think8-addons 的 Service 自动注册）。
命令类本身放 `app/` 下即可被自动加载：[composer.json](../../composer.json#L41-L48) 是 `psr-4: app\ → app`，
且 `vendor/composer/autoload_real.php` 未开 `classMapAuthoritative`，**不需要跑任何 composer 命令**，vendor 零改动。

---

<a id="admin-theme"></a>
