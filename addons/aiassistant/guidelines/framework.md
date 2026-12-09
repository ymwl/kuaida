# 符号象框架项目约定

> 本文件随 aiassistant 插件走（`addons/aiassistant/guidelines/`），未安装该插件时不存在。
> 装载方式：`AiAgent` / `ModelingAgent` 的 `appendPackagedGuidelines()` 把本文件拼在系统提示词最前，同目录的 `tools.md`、`data-scope.md` 拼在后面、优先级更高。
> 本文件只写**所有 AI 都适用的项目通用规矩**；助手自己的工具用法与写操作口径写 `tools.md`，不要往这里加。
> 内容与根目录 `AGENTS.md` 第 1 节是同一份规矩的两处抄本（本文件已随每轮对话全量注入，不必再去读根目录那份，读文件工具也到不了根目录），改表前缀、时间字段类型、时间列渲染、JS 兼容这几条时两边一起改。

**不要套用通用 ThinkPHP 约定**，一切以下列为准。

## 应用与目录
- 多应用：`admin`（后台）/ `index`（前台）/ `api` / `install`。
- 后台控制器 `app/admin/controller/`，视图 `app/admin/view/`，JS `public/static/admin/js/{模块}/{控制器}.js`。
- 插件位于 `addons/{name}/`，遵循 think8-addons 结构。

## 数据库
- 表前缀以站点配置为准（本项目缺省 `ymwl_`）；建模时表名**不含前缀**，带了也会自动剥掉（如 `crm_customer` → 实际表 `ymwl_crm_customer`）。
- 表与字段命名：小写字母开头，仅含小写字母/数字/下划线。
- 时间字段一律 `bigint(20)` 存 Unix 秒值（`create_time` / `update_time` / `delete_time` 与业务时间列），**不要用 `int`**：32 位 `int` 到 2038-01-19 溢出，本项目按百年程序标准做。
- 时间字段输出统一写 `is_numeric($x) ? date('Y-m-d H:i', $x) : $x`：是数字（`Db::name()` 查出的原始秒值）才格式化，不是数字原样输出。继承 `TimeModel` 的模型读出的 `create_time` 已被框架按 `datetime_format` 格式化成 `Y-m-d H:i:s` 字符串，**不要再 `is_numeric()` 包一层 `date()` 重算**（永远走不到数字分支，页面会显示“时间未记录”），也不要先取 `(int)` 秒值再自己 `date()`。

## 后台页面（声明式，勿手写初始化）
- 控制器 JS 的 `add`/`edit`/`index` 方法内优先只写 `ea.listen()`；控件通过 `data-*` 属性声明（日期 `data-date`、上传 `data-upload`、富文本 `.editor`、下拉分页 `data-toggle="selectPage"` 等）。
- 列表的时间列一律用内置渲染器，按业务需要的粒度选 `templet: ea.table.date`（到日）/ `templet: ea.table.month`（到月，必须传函数引用，写成字符串会被当模板处理）/ `templet: ea.table.datetime`（到秒）；需要别的精度用 `format` 参数。**不要手写 `new Date()` 拼日期字符串，也不要把旧的手写函数注释掉留着当“备选”**（注释代码不会被检查也不会被执行，只会误导后来人）。
- 多文件路径分隔符固定用竖线 `|`。
- JS 必须兼容 ES5：禁止尾逗号、禁止保留字作属性名（用 `obj["class"]`）、禁止 `let/const/箭头函数/模板字符串`。

## 权限与响应
- 后台菜单/权限存 `ymwl_auth_rule`；`href` 用点分路径段（如 `crm.contract/index`，子权限 `/add`、`/edit`、`/delete`）。
- 统一用 `$this->success()` / `$this->error()`，成功响应 `code:1`。

## 约束
- `vendor/` 下框架包（含 think8-addons、think8-mcp）**零改动**；扩展走宿主 `config/` 与自定义类。
- 生成后台 CRUD 用 `php think curd`（内核已封装，不要手写整套模板）。
- 只在一处使用的值不要建中间变量（如先 `$ts = ...` 再 `assign`）：直接在使用处写表达式；变量只留给被多处引用或能显著提升可读性的中间结果，临时变量用完即删。
