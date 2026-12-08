# 数据库规范

## 基本口径

| 项 | 规定 | 依据 |
|---|---|---|
| 表前缀 | 实际落库带前缀（本仓库默认 `ymwl_`）；**建模工具、命令行、代码里写的表名一律不含前缀** | `config/database.php` 的 `prefix`；`php think curd -t crm_customer` |
| 存储引擎 | 所有表显式写 `ENGINE=InnoDB` | 服务端默认引擎可能是 MyISAM，漏写就掉回去 |
| 行格式 | `ROW_FORMAT=DYNAMIC`（InnoDB 只支持 REDUNDANT/COMPACT/DYNAMIC/COMPRESSED，写 `FIXED` 报 1478） | `app/install/data/web.sql` 全部建表语句 |
| 字符集 / 排序 | `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` | 同上 |
| 时间字段 | `bigint(20)`（存 Unix 时间戳），配 `auto_timestamp=true`、`datetime_format='Y-m-d H:i:s'`。**不用 `int`**：32 位 `int` 最大到 2038-01-19 就溢出，本项目按「百年程序」标准一律 `bigint` | `config/database.php` |
| 表 / 列注释 | 表必须有 `COMMENT`；参与渲染的列必须有 `COMMENT`，注释里带控件声明（见 [字段注释规范](../curd/table-spec.md)） | CURD 生成器与字段渲染都靠注释 |

示例（业务表标准骨架）：

```sql
DROP TABLE IF EXISTS `ymwl_crm_customer`;
CREATE TABLE `ymwl_crm_customer` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '客户名称{input}',
  `mobile` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '手机号{input}',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态{radio}(1:启用,0:禁用)',
  `sort` int(10) NOT NULL DEFAULT '100' COMMENT '排序{input}',
  `create_time` bigint(20) DEFAULT NULL COMMENT '创建时间{datetime}',
  `update_time` bigint(20) DEFAULT NULL COMMENT '更新时间{datetime}',
  `delete_time` bigint(20) DEFAULT NULL COMMENT '删除时间{datetime}',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `status` (`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='客户表';
```

## 字段命名约定

框架的渲染链、CURD 生成器都会**按字段名做智能判断**，命名不是随便起的：

| 约定 | 效果 |
|---|---|
| `id` 主键、自增 | 表格列默认参与排序；`edit`/`delete`/`modify` 的默认主键名 |
| `status` | 表单默认渲染为 `switch` 开关；列表默认渲染为可点击切换的开关列 |
| `sort` | 列表默认可排序列 |
| 字段名以下列词**开头**：`image` / `logo` / `photo` / `icon` | CURD 生成单图 `image` 控件（注意是前缀匹配，见下） |
| 开头：`images` / `photos` / `icons` | 多图 `images` 控件 |
| 开头：`file` / `files` | 单文件 `file` / 多文件 `files` 控件 |
| 开头：`time` / `date` | 日期 `date` 控件 |
| 列类型是 `date` / `datetime` / `timestamp` / `time` / `year` | 日期 `date` 控件（自动，与字段名无关，精度也按列类型：`DATE` 只选日期） |
| 列类型是 `bigint(20)`（存秒值）且注释写了 `{date}` | 日期 `date` 控件 + 模型里自动补一对 `get/setXxxAttr()`（秒值 ↔ 日期字符串双向转换，空值按列可空性给 `0` / `NULL`）；老表的 `int` 秒值列同样适用，但新表一律 `bigint` |
| `describe` / `content` / `details`（全等） | 生成富文本 `editor` 控件 |
| `delete_time` 存在 | CURD 生成的模型自动开启软删除（`$deleteTime = 'delete_time'`） |
| `update_time` / `delete_time` | 默认列入「忽略字段」（`ignoreFields`），不出现在表单里；`create_time` **不在默认忽略名单**，要它进表单就写注释，不想看到它就加 `--ignoreFields create_time`（add / edit 视图还会另行跳过 `id` / `create_time`） |

> 陷阱：命令选项叫 `imageFieldSuffix` / `dateFieldSuffix`（后缀），但实现 `BuildCurd::checkContain()` 用的是 `substr($field, 0, strlen($token)) === $token`，**实为前缀匹配**。
> 所以 `image_thumb` 会被识别成图片，而 `thumb_image` 不会；`end_date` 这类结尾带 date 的也命不中。
> 结论：日期有**列类型兜底**（`datetime` / `date` 列不管叫什么名字都配日期控件），图片类没有兜底——要么按前缀命名，要么在注释里写 `{image}`（注释优先于命名推断）。

## 长整型与索引注意

- utf8mb4 下一个字符 4 字节：`varchar(200)` 建索引 = 800 字节。老环境（COMPACT 行格式或 MySQL 5.6 `innodb_large_prefix=OFF`）上限 767 字节会报 1071；保持 `DYNAMIC`（上限 3072）即可，必要时用前缀索引。
- 布尔/状态用 `tinyint(1)`；ID 类用 `int unsigned` / `mediumint unsigned`；大表主键可用 `bigint unsigned`。
- 字符串列一律 `NOT NULL DEFAULT ''`（除业务确需 NULL），避免 `NULL` 与空串两套值把查询条件拆成两条。

## 框架自带表清单（安装 SQL 共 16 张）

| 表 | 用途 | 备注 |
|---|---|---|
| `addon` | 插件账本（名称、版本、状态、安装标记） | 禁止清空 |
| `admin` | 后台管理员 | 主键是 `admin_id`；密码只存 bcrypt 哈希（`password_hash`）；`remember_token` 存令牌 hash |
| `admin_log` | 后台操作日志 | POST 且命中权限节点时写入 |
| `auth_group` | 管理员分组 | `rules` 存逗号分隔的 `auth_rule.id` |
| `auth_role` | 角色（数据权限维度） | `type` 决定可见数据范围 |
| `auth_rule` | 权限节点 + 菜单树 | 字段 `href/title/type/status/authopen/icon/condition/plugin/pid/sort/menustatus/target` |
| `category` | 栏目 / 分类树 | 前台内容模型用 |
| `config` | 通用配置 | 框架表，禁止清空 |
| `login_log` | 登录日志 | 含成功/失败与 IP |
| `region` | 行政区划 | 省市区联动数据源 |
| `system_config` | 站点配置项（`install_id`、`license_key` 等存这里） | 缓存键 `System` |
| `system_config_group` | 配置分组（`identification` 是分组标识） | 配置页按分组 Tab 渲染 |
| `system_field` | 自定义字段元数据（无代码建模的核心表） | 注释里带 `[show/edit/search/total/sort/export]` 元数据串 |
| `system_model` | 数据模型元数据（表名、引擎、是否分页等） | `engine` 默认 InnoDB |
| `system_uploadfile` | 上传文件表（素材库：md5 / 大小 / mime / 尺寸 / 上传者） | 分片与秒传接口按 md5 查这张表 |
| `system_zone_uploadfile` | 分区附件关联 | |

> `admin`、`auth_*`、`config`、`addon*` 属于框架表：**禁止清空**，需要还原请从安装 SQL 逐表比对。
>
> 历史遗留例外：`system_uploadfile` 在安装 SQL 里是 `ROW_FORMAT=COMPACT`。新建表一律用 `DYNAMIC`，不要拿它当范例。

## 插件表命名

- 插件建表必须是 `addon_{name}` 或以 `addon_{name}_` 开头（插件 `demo` → `addon_demo`、`addon_demo_item`），否则安装时被命名检查拦下。规范对所有插件一律强制，没有豁免名单。
- 插件包内的 SQL 仍写 `` `ymwl_` `` 作占位前缀，安装时替换为站点真实前缀。
- 详见 [插件开发](../addons/dev.md)。

## 变更流程（两段式，必须遵守）

1. **先看现状**：`mcp__think8__get_database_schema` 取目标表结构，确认列是否已存在、索引是否与预期一致。
2. **先备份**：`mcp__think8__db_backup` 备份目标表（结构 + 数据）。
3. **给方案**：展示 DDL 与影响行数即可；**回滚由用户手工执行，不写进方案**（第 2 步的备份照常做）。
4. **确认后执行**，执行后立即验证并汇报。
5. **刷表结构缓存**：`think-orm` 把表结构缓存在 `runtime/cache`，`getTableFields()` 不接受 `force` 参数。在框架外（手工 / MCP）执行过 `ALTER TABLE` 必须刷新，否则写入新列时报 `fields not exists`：

```php
// 一次性刷新（也可删缓存后 php think clear）
\think\facade\Db::connect()->getSchemaInfo('ymwl_crm_customer', true);
```

> MySQL 的 DDL 会隐式提交：事务只能回滚 DML。脚本失败后必须人工核对残留表 / 残留列。

## 存储引擎与行格式

**约定：站内所有表一律 InnoDB，任何建表语句都必须显式写 `ENGINE=InnoDB`。**

| 要点 | 说明 |
|---|---|
| 为什么不用 MyISAM | ① 它不参与事务（“要么全成、要么全撤销”那套机制对它无效），`Db::startTrans()` 罩不住：插件安装 / 卸载写 `auth_rule`、新建查询表写 `system_field` 时报错回滚不掉，会留下半截数据；② 写入锁整张表；③ 异常断电容易出现“表已损坏需要 repair”。而项目没用到 MyISAM 的任何独有能力（全库无 `FULLTEXT` 全文索引、无空间索引、无 `REPAIR TABLE`），InnoDB 从 MySQL 5.6 起支持全文索引、5.7 支持空间索引，MySQL 8.0 起官方系统表也已全部转成 InnoDB。 |
| 为什么必须显式写引擎 | 部分环境的服务端默认引擎不是 InnoDB（实测开发机 MySQL 5.7.26 的 `default_storage_engine` 就是 MyISAM），漏写就自动掉回 MyISAM。 |
| 行格式 | 统一 `ROW_FORMAT=DYNAMIC`。InnoDB 只支持 REDUNDANT / COMPACT / DYNAMIC / COMPRESSED，写 `FIXED` 会报 1478。 |
| 长索引注意 | utf8mb4 下 `varchar(200)` 的索引要 800 字节，老的 COMPACT 行格式或 MySQL 5.6（`innodb_large_prefix=OFF`）上限 767 字节会报 1071；保持 DYNAMIC 即可（上限 3072），必要时改用前缀索引。 |
| 建模器 | `system_model.engine` 列默认值与新模型默认都是 InnoDB；下拉里保留 MyISAM 仅供老库手工回退，不要当默认选。 |
| 存量站点升级 | **不提供独立 SQL 文件**（早前文档引用的 `docs/sql/upgrade-engine-innodb.sql` 已不存在）。要转存量库时按本节口径现场生成并执行：预览 → 生成 `ALTER TABLE ... ENGINE=InnoDB, ROW_FORMAT=DYNAMIC` → 元数据校正（`system_model.engine`）→ 验收；表名全部从 `information_schema` 反推，不依赖表前缀，执行前必须备份目标表。 |

适用文件：`app/install/data/web.sql`、后台建模器 `app/admin/model/traits/ModelHandle.php`、插件动态建表（如 `addons/dchaxun/fun.php`——该路径随 `dchaxun` 插件走，插件未安装时不存在；`addons/` 下有哪些目录随安装卸载变化，引用前先扫目录）。

## 备份与还原

> 定位：宿主**没有任何备份 / 还原功能**，后台也没有相关按钮。唯一那套表级备份工具 `db_backup` 属开发工具集 `ymwl/think8-mcp`，客户现场拿同一份源码是找不到它的。因此对外说明与实施培训一律按下面几种外部做法讲，不要让客户以为后台能备份。

| 怎么做 | 操作 | 适用 |
|---|---|---|
| 宝塔面板 | 「数据库」→ 目标库「备份」；还原在同一位置「导入」 | 有面板的服务器；可挂计划任务做定时备份 |
| phpMyAdmin | 选中库 →「导出」→ 格式选 SQL → 执行 | 没有面板、只装了数据库管理工具；只备单表就在库里勾选那张表再导出 |
| 命令行 | 整库：`mysqldump -u 用户名 -p 库名 > 库名.sql`；单表：把库名换成「库名 表名」；导入：`mysql -u 用户名 -p 库名 < 库名.sql` | 无面板的 Linux 服务器，可写进 crontab 定时执行 |
| 客户端工具 | Navicat / DBeaver 右键库或表 → 转储 SQL 文件 | 运维人员本机操作 |

三条口径：

1. **动数据前先备份**，尤其是建表、加字段、批量改数据。建表与改结构属 DDL，会隐式提交，出错不能靠事务回滚，只能靠备份恢复。
2. **备份文件含全站数据**（含管理员密码哈希），不要放在 `public/` 下，也不要随代码包或截图发给外部。
3. 表前缀是 `ymwl_`，`mysqldump` 导出的是带前缀的真实表名，迁移到新库不需要额外改名。

## 事实来源

`app/install/data/web.sql`、`config/database.php`、`app/admin/command/Curd/BuildCurd.php`、`app/service/FieldRenderService.php`、`app/common/model/TimeModel.php`、`addons/README.md`
