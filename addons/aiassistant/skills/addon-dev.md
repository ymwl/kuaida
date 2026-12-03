---
title: 插件开发与文件账本
keywords: 插件,addon,账本,file_map,安装,卸载,打包,发版,升级
---

# 插件开发与文件账本

动手前先读 `addons/README.md`（框架级规则，以此为准）和 `docs/addons/dev.md`。

要点：

- 代码只维护宿主一份：真文件在 `app/`、`public/`；`addons/{插件}/` 只放元数据
  （`info.json`、`Plugin.php`、`menu.php`、`install.sql`、`uninstall.sql`、`mcp_tools.php`）
  与打包素材，不保留 `app/`、`public/` 镜像。
- 新增或删除文件要同步 `file_map.json`：加文件补条目，删文件连条目一起删。
  二开不走安装流程，账本不会自动更新，漏登会导致卸载后留垃圾文件。
- 新增表必须改 `install.sql`，同时补 `uninstall.sql` 与 `db_map.json` 的表名清单；
  表名只允许 `addon_{插件}` 或 `addon_{插件}_*`，否则安装时会被前缀校验拦下。
- 菜单以插件 `menu.php` 为准；库里 `auth_rule` 只是安装那一刻的投影。
  改 `menu.php` 不重装不生效，升级也不会回填节点，需要时执行 `php think auth:check --sync`。
- 升级脚本放 `update/{版本}.sql`，只写增量，不要把建表语句重复一遍。
- 卸载要能收干净：账本登记的文件由系统删，数据库表按 `uninstall.sql` 删。
  卸载前先提醒用户备份，别默认「卸载不可怕」。

交付时把改动清单、升级方式、风险点一起说明，不要只说「已完成」。

## 前台页面与伪静态

- 插件前台页面放插件自己的目录：控制器 `addons/{插件}/controller/{控制器}.php`（命名空间 `addons\{插件}\controller`），
  模板 `addons/{插件}/view/{控制器}/{动作}.html`。**不要放 `app/index/`**——伪静态短地址只指向插件自己的前台控制器。
- 要短地址：在 `addons/{插件}/config.php` 的 `rewrite` 里加一行，键=对外地址（可用 `<参数名>` 占位），
  值=`插件/控制器/操作` 三段。宿主默认模板自 2026-11-29 起已能渲染 `array`（键值对、可增删行），
  不写 `config.html` 也能改；自带一份是为了换成「对外地址 / 控制器操作」表头并附上规则说明与地址冲突提示
  （可照 `addons/source/config.html`）。
- 用生成器最省事：`modeling_generate_crud` 传 `front_pages`（键=对外地址，值=`控制器/操作`），
  会一并生成 `config.php` + `config.html` 并预填规则；已存在的配置文件不会被覆盖。
- 生效时机：保存插件设置或启用插件时才写进 `config/addons.php` 的 route。交付时告诉用户
  「到插件管理 → 设置保存一次」，否则短地址不存在、站内链接会自动回退 `/addons/...` 长地址。
- 插件内跳转用 `addon_url('插件/控制器/操作')`，不要手拼短地址。
