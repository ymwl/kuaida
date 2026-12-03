---
name: symbol-build-module
description: 在符号象框架中按对话式建模流程新建一个业务模块（建表→生成插件形态 CRUD→后台安装）
---

> 本文件随 aiassistant 插件走（`addons/aiassistant/prompts/`），未安装该插件时不存在。
> 原先放在 `.ai/prompts/symbol-build-module.md`，2026-11-28 按「插件内容归插件目录」迁到这里。

请按以下流程在符号象框架中新建业务模块，**每个写操作必须先 plan 并把预览贴给我确认，我同意后才 apply**：

> 默认产出**插件形态**：产物落在 `addons/{plugin}/`，可直接在后台「插件管理」一键安装 / 卸载。

1. 侦察：先调用 `get_database_schema` 确认目标表是否已存在，避免重名。
2. 定插件名：为业务起一个小写英文插件标识（如 `crm`），并给出中文名（如「客户管理」）。
3. 建表：调用 `modeling_create_table`（plan 模式），表名命名为 `addon_{plugin}_{业务名}`（如 `addon_crm_contract`），字段带中文 `comment`；把返回的 DDL 展示给我确认。我确认后，以 `apply=true` 和 `plan_id` 再次调用执行。
4. 生成 CRUD（插件模式）：调用 `modeling_generate_crud`（plan 模式），传入 `plugin`（如 `crm`）与 `plugin_title`（中文名），产物将写入 `addons/{plugin}/`（含 `info.json`、`Plugin.php`、`menu.php`、`install.sql`、`uninstall.sql`）。列出将写入的文件清单给我确认；确认后 apply。
5. 列表数据范围（生成器已自动处理，只需核对）：`BuildCurd` 会在 `setTable()` 阶段按 `addons/aiassistant/guidelines/data-scope.md` 自动判定——表里有 `owner_admin_id` 就生成「我的 / 团队的 / 全部」页签与 scope 条件，只有 `admin_id` 就只做服务端范围限制，两列都有以 `owner_admin_id` 为准（不再叠 `admin_id`）。核对生成物里有没有 `buildDataScopeWhere()`、`index.html` 有没有页签、`add()` 有没有补负责人；缺了才按该文档手改，不要另写一份。
6. 收尾提示：告知我到后台「插件管理」中安装该插件（菜单与建表随安装生效，卸载可回收全部文件）。**插件模式下不要调用 `modeling_register_menu`**。

约束：表名/字段名小写、表前缀不要手写；生成的 JS 须 ES5 兼容；若某步 apply 报「文件已存在」或「表已存在」，停下向我说明，不要自行 force 覆盖。