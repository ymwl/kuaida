# 前言

## 这本手册是什么

符号象快搭（仓库内代号 `fhx`）是一套基于 **ThinkPHP 8 多应用** 的建站 / 业务系统框架，后台界面沿用 EasyAdmin 的交互范式。本手册按 EasyAdmin 官方文档的目录骨架重排，但**内容一律以本仓库代码为准**——凡是与外部文档不一致的地方，以本手册为准，并在文中标注「事实来源」路径。

## 与既有文档的关系

| 文档 | 定位 | 是否可替代 |
|---|---|---|
| `docs/`（本手册） | 面向开发者的完整使用手册，按主题分册，可独立阅读、可静态站发布 | — |
| [WIKI.md](../WIKI.md) | 项目手册（框架级变更记录、重构决策、坑清单） | 保留，不删不改 |
| [addons/README.md](../addons/README.md) | 插件手册（框架级插件规则） | 保留，本手册的插件章节是其摘要 |
| [AGENTS.md](../AGENTS.md) | AI 协作约定（红线、工作方式） | 保留 |

本手册是**自包含**的：读它不需要同时打开上面三份文档。反过来，改行为时这四份文档都要按归属同步（项目级 → WIKI.md，插件框架级 → addons/README.md）。

## 阅读路线建议

| 你是谁 | 建议顺序 |
|---|---|
| 第一次部署 | [系统安装](intro/install.md) → [系统架构](intro/architecture.md) → [常见问题](faq.md) |
| 要加一个业务模块 | [数据库规范](intro/db-spec.md) → [CURD 命令大全](curd/command.md) → [字段注释规范](curd/table-spec.md) → [Table 数据表格](frontend/table.md) |
| 要改后台页面交互 | [必看基础信息](frontend/basics.md) → [内置监听事件](frontend/events.md) → 各控件章节 |
| 要配权限 | [权限与放行配置](config/auth-ignore.md) → [权限节点与注解](controller/annotation.md) → [前端 auth 权限验证](frontend/auth.md) |
| 要开发插件 | [插件开发](addons/dev.md) → [升级包与补丁](addons/upgrade.md) → [ES5 语法红线](fhx/es5.md) |
| 要给列表加导入/导出 | [Excel 导出](fhx/excel.md) → [CURD trait 提供的方法](controller/curd-trait.md) |
| 要让 AI 客户端接上项目 | [AI 助手与 MCP 工具](fhx/ai-mcp.md) |

## 标注约定

- **相对路径**一律从项目根开始写，例如 `app/admin/traits/Curd.php`；引用行号时写作 `app/admin/traits/Curd.php:46`。
- 章节末尾的「事实来源」是本次编写时逐个打开确认过的文件；若代码与手册冲突，以代码为准并请回来修订手册。
- 表名前缀：文档里写 `ymwl_` 是本仓库 `.env`/`config/database.php` 的默认值；实际部署可能是别的前缀，命令行与建表模板中**表名一律不含前缀**。

## 本文档未覆盖的内容

- 业务插件自身的业务规则、配置项与版本记录：写在各插件目录内的 `README.md` 与 `CHANGELOG.md`，本手册不收录。
- 未随框架提供的插件源码：`addons/` 下哪些插件在磁盘上会随安装 / 卸载变化，现场扫 `addons/*/info.json` 确认；不在磁盘上的插件包需另行获取，其文档随插件走。
