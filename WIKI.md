# 符号象快搭 · 项目手册

<a id="doc-info"></a>
## 文档信息

| 项 | 内容 |
|---|---|
| 适用仓库 | 本仓库（ThinkPHP 8 多应用，后台 EasyAdmin 风格） |
| 读者 | 本项目的开发者、运维人员、AI 协作代理 |
| 正文在哪 | [docs/](docs/README.md)：按主题分册的开发手册，细节一律在那里 |
| 插件手册 | [addons/README.md](addons/README.md)（索引 + 常见坑）、`docs/addons/` 三篇（开发 / 升级打包 / 后台操作） |
| 项目约定 | 本文件 + [AGENTS.md](AGENTS.md) |
| 维护规则 | **本文件只放地图与跨领域硬事实，不写细节**：每个主题只在一处维护，细节写进 `docs/` 对应篇，这里只留一句指向。只写当下成立的客观事实：用法、参数、入口、契约、坑与判据；不写日期、版本号与变更流水 |
| 改动历史 | 不写进文档（原「变更记录」一节已停用，原文归档在站点 `runtime/backup/docs/`）。某处为什么这么改，看 git 提交说明——那里写清「为什么改、定下什么判据」 |
| 最后更新 | 2026-12-04 |

<a id="toc"></a>
## 一、改哪块代码看哪一篇

> 本文件原先的 13 节正文已按「一件事一篇」并入 `docs/`。同一个主题只在一处维护，改行为就改那一篇。

### 后台页面与控件

| 要做什么 | 看哪篇 |
|---|---|
| 后台加控件（日期、上传、富文本、省市区、评分、可拖拽字段组、下拉分页、弹窗表格选）、`ea.listen()` 怎么工作、属性速查表、控制器 JS 守则 | [必看基础信息](docs/frontend/basics.md)、[Form 表单](docs/frontend/form.md)、[Table 数据表格](docs/frontend/table.md)、[内置监听事件](docs/frontend/events.md) |
| 上传（落盘、来源分目录、秒传、分片） | [上传组件](docs/frontend/upload.md) |
| 下拉选择器的选型与坑（selectPage / tableSelect / select） | [动态生成下拉选择](docs/frontend/select.md) |
| 时间控件、富文本编辑器 | [时间控件](docs/frontend/date.md)、[富文本编辑器](docs/frontend/editor.md) |
| 按钮 / 菜单的权限显隐 | [前端 auth 权限验证](docs/frontend/auth.md)、[权限与放行配置](docs/config/auth-ignore.md) |
| 后台配色主题、手机端列表卡片化 | [后台视觉主题与手机端适配](docs/frontend/theme.md) |

### 前台页面

| 要做什么 | 看哪篇 |
|---|---|
| 前台加控件（`fhx.listen()` 声明式渲染、五个控件、上传分片、取值只认 `fhx.value`） | [前台声明式渲染 fhx.listen()](docs/fhx/front-ui.md) |
| 站点根地址显示什么、什么时候被插件占用 | 同上篇末尾「站点首页与根地址归属」 |

### 数据与页面生成

| 要做什么 | 看哪篇 |
|---|---|
| 一行命令生成 CRUD 页面 | [CURD 命令大全](docs/curd/command.md) |
| 后台「模型管理」点按钮生成页面（薄壳机制、字段核对、菜单登记） | [快搭：模型管理生成页面](docs/fhx/model-builder.md) |
| 建表规范、字段注释、存储引擎、备份与还原 | [表结构与字段注释规范](docs/curd/table-spec.md)、[数据库规范](docs/intro/db-spec.md) |
| 自定义字段渲染（`system_field` → 页面控件） | [自定义字段渲染 FieldRenderService](docs/fhx/fields.md) |
| 导出 Excel | [Excel 导出](docs/fhx/excel.md) |

### 错误、安全与其它

| 要做什么 | 看哪篇 |
|---|---|
| 出错时用户看到什么页面、调试开关怎么开 | [错误页面与调试开关](docs/intro/error-page.md) |
| 验证码 | [验证码统一出口 /captcha](docs/fhx/captcha.md) |
| 上线前要关 / 要改什么 | [上线安全手册](docs/intro/launch-safety.md) |
| 让 AI 客户端接上项目（MCP：给 AI 客户端用的工具协议，见 [AI 助手与 MCP 工具](docs/fhx/ai-mcp.md)） | 同左 |
| 后台 JS 压缩、ES5 写法、压缩产物 | [压缩构建](docs/fhx/build.md)、[ES5 / IE8 语法红线](docs/fhx/es5.md) |
| 插件怎么装、怎么卸载、怎么升级打包 | [插件使用](docs/addons/use.md)、[插件开发](docs/addons/dev.md)、[升级包与补丁](docs/addons/upgrade.md)、[插件手册索引](addons/README.md) |
| 系统安装、架构、配置项 | [系统安装](docs/intro/install.md)、[系统架构](docs/intro/architecture.md)、[系统配置](docs/config/system.md) |
| 常见问题（含「文档说错了」的清单） | [常见问题](docs/faq.md) |

## 二、跨领域的硬事实（每处都成立）

- **表前缀**：真实前缀按 `.env` / `config/database.php`，本仓库默认 `ymwl_`；命令行、建表模板、建模器里**表名一律不含前缀**（写 `crm_customer`，落库为 `ymwl_crm_customer`）。
- **多应用结构**：`app/admin`（后台）、`app/index`（前台）、`app/api`（接口）、`app/install`（安装），各一套 controller / view / middleware。
- **后台 JS 必须 ES5**：禁尾逗号、禁 `let` / `const` / 箭头函数 / 模板字符串，保留字属性写 `obj["class"]`；改压缩清单内的文件后必须 `php think min` 重压。
- **代码只有宿主一份**：插件代码装在 `app/…`、`public/…`，卸载时由框架搬回 `addons/{name}/`——引用这类路径时不给链接，写成纯文本 + 两态说明。`vendor/` 下的包一律只读运行副本，要改行为写在宿主。
- **文档与代码同步**：改行为必须同步对应文档，改完任何 `.md` 跑 `php think doc:check`，硬错误必须归零（见 [文档体检](docs/tools/doc-check.md)）。

## 三、动手前先确认三件事

1. 改的是哪一层：宿主代码（`app/`、`extend/`、`config/`）还是插件（`addons/{name}/` 是源，装完在宿主）。两者规则不同，别混着改。
2. 插件相关先查该插件目录的 `README.md`（它的业务口径）与 `docs/addons/`（框架级规则）；**判安装状态现场查**：`ymwl_addon` 只是投影表，权威源是 `addons/{name}/info.json`（`version` 非空 = 本地有包，`install=1` = 已安装，`status` 只表示启用 / 停用）。
3. 表结构、字段、索引以数据库现场为准（`install.sql` 只看怎么写、不当现状）；`admin`、`auth_*`、`config`、`addon*` 是框架表，禁止清空。
