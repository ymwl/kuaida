# 项目简介

## 一句话定位

符号象快搭是一套「**ThinkPHP 8 多应用 + EasyAdmin 风格后台 + 声明式前端 + 插件市场 + 站内 AI 助手**」的 PHP 建站 / 内部业务系统框架：一张业务表通过一条命令行就能生成后台增删改查页面，一个插件目录就能把功能发布到别的站点。

## 版本与标识

| 项 | 值 | 来源 |
|---|---|---|
| 产品名称 | `符号象快搭`（2026-11-14 由「符号象 Think」更名） | `config/version.php` |
| 产品版本 | 以 `config/version.php` 的 `version` 与 `build` 为准（现场读该文件，文档不抄具体数字） | `config/version.php` |
| 软件标识 | `id = fhxthink`、`no = jfkfriFJ` | `config/version.php` |
| 授权密钥 | 已移除：`secret` 键不在 `config/version.php`，全仓（含 `vendor/`）无代码读取 `VERSION_SECRET` / `version.secret`。升级请求体是 `domain`/`license`/`build`/`php`/`email`/`no`，授权校验是 `k`/`h`/`v`/`t`/`email` 且响应走 openssl 公钥验签（不是 HMAC） | `config/version.php`、`app/admin/controller/Cloud.php`、`app/admin/service/LicenseService.php` |
| 仓库代号 | `fhx`（静态资源目录 `public/static/fhx/`、配置 `config/fhx.php`、函数 `fy()` 等） | 全仓 |

> `config/version.php` 顶部注释写明「请不要修改下面的内容，否则会影响自动升级功能」——`no`/`id` 是云端对账的固定标识，二开不要动；`version`/`build` 由维护者按发版流程更新（框架本体的功能或行为有变化时递增版本号、把 `build` 写成当次完成时间），客户站不要自行改版本号影响升级判断。
>
> **命名分两层**：对客户的产品名是中文「符号象快搭」（只写在 `name`，改动它不影响升级）；`id = fhxthink`、`no`、仓库代号 `fhx` 是云端对账与代码寻址用的固定标识，**不随产品名变化而改**。旧名「符号象 Think」与 `vendor/ymwl/think8-addons/README.md` 里的「符号象CRM」叫法属上游包与历史文档，按 `vendor/` 零改动原则保持原样。

## 技术栈

| 层 | 选型 | 说明 |
|---|---|---|
| 语言 | PHP（`composer.json` 声明 `>=8.0`，但依赖汇总后的硬门槛是 `>=8.2.0`，推荐 8.2 ~ 8.4） | 开发模式由环境变量 `APP_DEV` 决定，判定函数 `is_dev_mode()`（`app/common/functions/system.php`） |
| 框架 | `topthink/framework:^8.0` + `think-multi-app:^1.1` | 多应用：`admin` / `index` / `api` / `install` |
| ORM | `topthink/think-orm:^3.0` | 表前缀 `ymwl_`，`fields_cache=true` |
| 模板 | `topthink/think-view:^2.0` | `{ }` 定界符，布局 `app/admin/view/layout/default.html` |
| 前端 | layui 2.9 + RequireJS 2.3.6 + jQuery 3.4.1 + Font Awesome 4.7 | 均本地化在 `public/static/plugs/`，不走 CDN |
| 表格导出 | `phpoffice/phpspreadsheet:^1.23`、`openspout/spout:^4.13` | 两种模式见 [Excel 导出](../fhx/excel.md) |
| 验证码 | `topthink/think-captcha:^3.0` | 统一出口 `/captcha.html`，见 [验证码](../fhx/captcha.md) |
| 登录态 / 接口 | `firebase/php-jwt:^7.0`、`endroid/qr-code:6.0.9` | 接口令牌与二维码。微信 / 公众号、短信、支付、图片处理库均**不内置**（相关依赖已从 `composer.json` 移除），需要时自行引入 |
| 插件框架 | `ymwl/think8-addons:^1.0` | 生命周期在宿主 `app/admin/service/AddonLifecycle.php` |
| AI / 工具 | `ymwl/think8-mcp:@dev` | MCP 工具集，见 [AI 助手与 MCP](../fhx/ai-mcp.md) |

自动加载：`composer.json` 中 PSR-4 `app\ → app/`，PSR-0 `extend/`（因此 `extend/fhx/Tree.php` 对应 `\fhx\Tree`，`extend/tools/excel/Excel.php` 对应 `\tools\excel\Excel`）。

## 能力清单

| 能力 | 入口 | 章节 |
|---|---|---|
| 后台管理 | `public/admin.php` | 全部后台章节 |
| 一键 CRUD | `php think curd -t 表名` | [CURD 命令大全](../curd/command.md) |
| 数据权限 | `ymwl_auth_rule` / `auth_group` / `auth_role` | [权限节点与注解](../controller/annotation.md) |
| 自定义字段（无代码建模） | 后台「系统 → 模型 / 字段」 | [FieldRenderService](../fhx/fields.md) |
| 前台页面 | `public/index.php`（绑定 `index` 应用） | [前台 fhx.listen()](../fhx/front-ui.md) |
| 插件 | `addons/{name}/`，后台「插件管理」 | [插件开发](../addons/dev.md) |
| 站内 AI 助手 | 以插件形态提供（后台对话页 + MCP 工具集） | [AI 助手与 MCP](../fhx/ai-mcp.md) |
| 资源压缩 | `php think min -r js`（css、all 同理） | [压缩构建](../fhx/build.md) |

## 目录速览

```text
app/
├── admin/          后台应用（控制器 / 模型 / 服务 / 视图 / JS 语言包 / 命令行）
│   ├── command/    curd、min 等命令行；Curd/ 下是生成模板 templates/*.code
│   ├── controller/ Common.php（登录+权限+视图初始化）→ 各业务控制器
│   ├── traits/Curd.php   后台 CRUD 六件套（index/add/edit/delete/export/modify）
│   ├── view/       后台模板（layout/default.html 为主布局）
│   └── lang/       后台多语言（zh-cn / en-us，按控制器路径分文件）
├── common/
│   ├── controller/AdminController.php  业务控制器基类
│   ├── functions/  9 个助手函数文件（全局自动加载）
│   ├── middleware/LoadLangPack.php     全局唯一中间件
│   └── model/      TimeModel 等公共模型
├── index/          前台应用
├── api/            接口应用（SessionInit 被注释，无 session）
├── install/        安装向导
├── service/        业务服务（子目录随已装插件变化）
├── mcp/            MCP 工具注册器（宿主常驻）；具体工具类随插件安装写入
└── route/route.php 全局路由（基本为空，靠多应用自动解析）
addons/             插件目录（插件包 + 账本 file_map.json / db_map.json）
config/             框架与站点配置；install.lock 表示已安装
extend/             fhx\ 与 tools\ 命名空间的工具类
public/             Web 根目录（入口脚本 + static/ + upload/）
runtime/            日志 / 缓存 / session / 模板编译产物
```

## 事实来源

`composer.json`、`config/version.php`、`config/app.php`、`config/database.php`、`public/admin.php`、`public/index.php`、`app/admin/controller/Common.php`、`app/common/controller/AdminController.php`
