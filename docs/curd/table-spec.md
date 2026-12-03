# 表结构与字段注释规范

CURD 生成器不读配置、不读注解，**只读数据库表本身的元信息**。因此「表怎么建」直接决定「代码长什么样」。

> 事实来源：[app/admin/command/Curd/BuildCurd.php](../../app/admin/command/Curd/BuildCurd.php)、
> [app/admin/command/Curd/templates/](../../app/admin/command/Curd/templates/)

## 一、生成器从表里读什么

| 读取内容 | SQL | 用途 |
|---|---|---|
| 列类型 / 注释 / 是否可空 / 默认值 | `SHOW FULL COLUMNS FROM 前缀+表名` | 表单类型、必填、默认值、列标题 |
| 表注释 | `information_schema.TABLES.table_comment` | 控制器注解文案与菜单标题；为空则回退表名 |
| 是否存在 `delete_time` 列 | 遍历列名 | 模型 `$deleteTime = 'delete_time'`（软删除） |
| 表名下划线分段 | 表名本身 | 第 1 段=控制器目录，其余=控制器名（`crm_customer` → `controller/crm/Customer.php`） |

列注释为空时，标题回退为**字段名本身**，所以每个业务字段都必须写注释。

`Null = NO` → 表单加 `lay-verify="required"`；`Default` → 表单 `value` 与 `radio/checkbox/select` 的默认选中项。

## 二、字段注释的元信息语法

```
注释文字{formType}(define)
```

解析规则（[BuildCurd::buildColum](../../app/admin/command/Curd/BuildCurd.php#L668-L714)）：

1. 用 `/{[\s\S]*?}/` 取**第一个** `{}`，内容若命中 12 种 `formType` 之一则采用，并从注释里删除；
2. 用 `/\([\s\S]*?\)/` 取**第一个** `()`，同样从注释里删除；
3. 用 `/\[[\s\S]*?\]/` 取**第一个** `[]`（字段管理写入的 `[list:1,edit:1,search:0]` 等登记项），直接删除、不进标题（2026-11-21 起；此前生成的页面标题会带着这串开关，需重新生成）；
4. `()` 的内容只有在 `formType` ∈ `images, files, select, switch, radio, checkbox, date` 时才变成 `define`。

可写的 12 种 `formType`：

```
text  image  images  file  files  select  switch  date  editor  textarea  checkbox  radio
```

`define` 的含义随类型变化：

| formType | `()` 里写什么 | 例子 |
|---|---|---|
| `select` `radio` `checkbox` | `值:标签,值:标签` | `{select}(1:待处理,2:已完成)` |
| `switch` | `开值:开文案,关值:关文案` | `{switch}(1:启用,0:禁用)` |
| `date` | `year\|month\|date\|time\|datetime` 之一；不写或写了非法值时按列类型取（`DATE`→`date`、`DATETIME`/`TIMESTAMP`→`datetime`、`TIME`→`time`、`YEAR`→`year`，非日期列回落 `datetime`） | `{date}(date)` |
| `images` `files` | 多值**分隔符**，不写则为 `|` | `{images}(,)` |
| 其余类型 | 被丢弃 | — |

### 四条容易踩的注释规则

- **`()` 必须配 `{}` 才生效**。只写 `状态(1:启用,0:禁用)` 而不写 `{select}`，`()` 不会被消费，会原样留在标题里，且不生成选项。
- **`{sort}` 不是合法 formType**（12 种里没有）。排序字段靠**列名叫 `sort`** 自动识别（见下节）。
- 一个字段注释里只有**第一对 `{}`、第一对 `()` 与第一对 `[]`** 有效，多余内容当普通文字；`[]` 是字段管理的登记项，生成页面时自动剥掉。
- 注释里出现 `}` `)` 之类的半角括号会截断正则，写中文括号或换说法。

## 三、不写注释时的自动推断

`{formType}` 优先级最高；没声明时按下面顺序推断（[renderData](../../app/admin/command/Curd/BuildCurd.php#L935-L1104)）：

| 顺序 | 条件 | 结果 |
|---|---|---|
| 0 | 字段在 `ignoreFields`（默认 `update_time`、`delete_time`，可用 `--ignoreFields` 追加） | 整列丢弃，不生成表单与列表列 |
| 1 | 注释已声明 formType | 直接采用 |
| 2 | 字段以 `image` `logo` `photo` `icon` **开头** | `image` |
| 3 | 以 `images` `photos` `icons` 开头 | `images` |
| 4 | 以 `file` 开头 | `file` |
| 5 | 以 `files` 开头 | `files` |
| 6 | 以 `time` `date` 开头 | `date`（精度按列类型，见上表） |
| 7 | 列类型是 `date` / `datetime` / `timestamp` / `time` / `year` | `date`（列类型优先，不管字段名怎么写） |
| 8 | 在 `switchFields`（默认 `status`） | `switch`；但注释里能读出三个以上选项（如「0没跟 1在跟 2成交」）时改判 `select`，选项直接取自注释 |
| 9 | 列名为 `describe` `content` `details` | `editor` |
| 10 | 列名为 `sort` | `sort`（表单为文本框，列表 `edit:'text'`） |
| 11 | 在 `--selectFileds` 列表中 | `select` |
| 12 | 以上都不命中 | `text` |

> **陷阱：参数叫 `Suffix`，实现是前缀匹配。**
> [checkContain()](../../app/admin/command/Curd/BuildCurd.php#L1581-L1589) 用的是 `substr($field, 0, strlen($token)) === $token`。
> 所以 `logo_url` 会被识别成图片，`avatar_image`、`cover` 不会；`pay_time` 这类结尾带 time 的字段名也命不中。
> 日期有第 7 条的列类型兜底，`pay_time` 只要是 `datetime` / `timestamp` 列照样生成日期控件；
> 图片没有兜底，要么前缀命名，要么在注释里写 `{image}`（注释优先于一切推断）。

## 四、各类型生成的表单与列表列

| formType | add/edit 表单控件 | index 列表列 |
|---|---|---|
| `text` | `input[type=text]` + `placeholder="请输入…"` | `{field, title}` |
| `textarea` / 列名 `remark` | `textarea`（edit 用 `|raw` 输出） | `remark` 用 `ea.table.text` |
| `image` | `data-upload-{field}` `data-upload-number="one"` `data-upload-exts="png,jpg,ico,jpeg"` | `ea.table.image` |
| `images` | 同上但 `data-upload-number="more"`，`define` 落到 `data-upload-sign`（分隔符，默认 `\|`） | **不生成列**（避免列表撑爆） |
| `file` | `data-upload-number="one"` `data-upload-exts="*"` `data-upload-icon="file"` | `ea.table.url` |
| `files` | `data-upload-number="more"` + `data-upload-sign` | **不生成列** |
| `editor` | `<textarea class="editor">`（edit 用 `|raw` 回填） | **不生成列** |
| `date` | `data-date="" data-date-type="…"`；整型秒值列（新表 `bigint(20)`）另在模型里生成 `get/setXxxAttr()` 双向转换 | `{field, title}`（无模板） |
| `select` | `<select>` + `{volist}` 选项 | `search:'select', selectList:{…}` |
| `radio` / `checkbox` | 单选/多选组 | `search:'select', selectList:{…}` |
| `switch` | `input[type=checkbox]` + `lay-skin="switch"`，前面跟一个 `input[type=hidden] value="0"`，勾选提交 `1`、不勾提交 `0`；两态文案取注释里的 `define`（如「开启|关闭」） | `ea.table["switch"]` + `search:'select'`；注释里写了 `{select}` 等多选项标记时按下拉显示 |
| `sort` | 文本框 | `edit:'text'`（可行内编辑） |
| `id` | 不出现在表单 | `width: 80` |
| `create_time` | 不出现在表单 | 普通列 |

`select` / `switch` / `radio` / `checkbox` 且带 `define` 时，会**同时**在模型里生成 `getXxxList()`、在控制器 `__construct` 里生成 `$this->assign('getXxxList', ...)`（模型侧 [L1184-L1188](../../app/admin/command/Curd/BuildCurd.php#L1184-L1188)、控制器侧 [L1130-L1134](../../app/admin/command/Curd/BuildCurd.php#L1130-L1134)），视图里的 `{foreach $getXxxList}` 因此有值。

**开关字段不再需要手工补刀**（2026-11-21 起）：生成器已带 `templates/view/module/switch.code`，开关字段直接生成
`<input type="hidden" name="status" value="0"><input type="checkbox" name="status" value="1" lay-skin="switch" lay-text="开启|关闭">`，
提交的仍是 `0/1`，不用再改模板。此前已生成的页面不在此范围内，需重新生成或手工替换。

**多态 `status` 的自动降级**：`status` 命中开关默认名单，但注释里能读出三个以上「值 + 文字」（如 `0没跟 1在跟 2成交`）时，
改判成 `select` 并直接用这些文字做选项（模型 `getStatusList()`、视图 `<select>`、列表 `selectList` 一并产出）。
这是从自然语言里猜的，能写 `{select}(0:没跟,1:在跟,2:成交)` 就显式写上，避免以后改注释改坏了判断。

**富文本模板的小瑕疵**：`view/module/editor.code` 第 5 行写的是 `class="editor" {{comment}}`，
生成后会把注释文字（如 `客户描述`）当成裸属性输出。HTML 仍能解析，但建议手工改成 `{{required}}` 或直接删掉。

## 五、推荐的建表注释示例

```sql
CREATE TABLE `ymwl_crm_customer` (
  `id`          bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `name`        varchar(100) NOT NULL DEFAULT '' COMMENT '客户名称',
  `logo`        varchar(255) NOT NULL DEFAULT '' COMMENT '客户LOGO',
  `images`      text COMMENT '客户图集{images}(,)',
  `contract_file` varchar(255) NOT NULL DEFAULT '' COMMENT '合同附件',
  `source`      tinyint(1) NOT NULL DEFAULT 0 COMMENT '客户来源{select}(1:线上,2:转介绍,3:展会)',
  `level`       tinyint(1) NOT NULL DEFAULT 1 COMMENT '客户等级{radio}(1:A,2:B,3:C)',
  `tags`        varchar(255) NOT NULL DEFAULT '' COMMENT '客户标签{checkbox}(1:重点,2:潜在,3:流失)',
  `birthday`    bigint(20) NOT NULL DEFAULT 0 COMMENT '客户生日{date}(date)',
  `next_follow_time` bigint(20) NOT NULL DEFAULT 0 COMMENT '下次跟进时间{date}(datetime)',
  `describe`    text COMMENT '客户描述',
  `sort`        int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status`      tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态{switch}(1:启用,0:禁用)',
  `admin_id`    bigint(20) UNSIGNED NOT NULL DEFAULT 0 COMMENT '所属员工',
  `create_time` bigint(20) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `update_time` bigint(20) NOT NULL DEFAULT 0 COMMENT '更新时间',
  `delete_time` bigint(20) NULL DEFAULT NULL COMMENT '删除时间',
  PRIMARY KEY (`id`),
  KEY `idx_admin_id` (`admin_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  ROW_FORMAT=DYNAMIC COMMENT='CRM客户';
```

要点：

- `next_follow_time` 存的是 `bigint(20)` 秒值（别用 `int`，32 位整型到 2038 年会溢出），列类型不是日期，生成器不会自动配控件；要日期控件得显式写 `{date}(datetime)`。写了之后模型会补一对 `get/setNextFollowTimeAttr()`（秒值 ↔ 日期字符串双向转换，见 [日期控件](../frontend/date.md) 3.2），表单提交 `2026-11-28 12:30:00`、列表直接显示日期，不用再手写转换。
- `logo` / `images` / `contract_file` 里，只有 `logo`、`images` 能被前缀规则命中；`contract_file` 命中不了 `file` 前缀，需要写 `{file}`。
- 表注释 `CRM客户` 会成为菜单名与控制器注解文案。
- 长期型时间戳统一用 `bigint(20)` 存秒，**不要用 `int`**：`int` 最大只到 2038-01-19，本项目按「百年程序」标准一律 `bigint`；前端用 `ea.table.datetime` 渲染（参见 [Table 数据表格](../frontend/table.md)）。

## 六、命名与结构约束

| 约定 | 原因 |
|---|---|
| 表名不带 `ymwl_` 前缀写进命令 | 前缀由 `config/database.php` 注入，生成器自己拼 |
| 主键统一 `id`（`bigint unsigned`） | 生成器按 `id` 处理列表列与 `edit($id)` |
| 时间字段统一 `bigint(20)` 存秒值 | 框架模型 `TimeModel` 与 `ea.table.datetime` 都按秒解释；`int` 到 2038 年溢出，新表禁用 |
| 软删除字段必须叫 `delete_time` 且可为 NULL | 只有这个名字会触发 `$deleteTime` |
| 关键字分段用下划线 | 第一段决定控制器目录，避免全部堆在根目录 |
| `CHARSET=utf8mb4` + `ROW_FORMAT=DYNAMIC` + `ENGINE=InnoDB` | 全库统一口径，见 [数据库规范](../intro/db-spec.md) |

## 七、下一节

- 命令参数完整清单与配方：[CURD 命令大全](command.md)
- 生成后如何手工调整：[控制器属性](../controller/properties.md)、[Table 数据表格](../frontend/table.md)
