# 时间控件（laydate）

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)
> （`api.date:2267-2301`、`renderSearch:617-680`、`table.date/month/datetime:1103-1135`、`formatCols:816-823`、`daterange:118-162`）、
> [public/static/plugs/layui-v2.9/modules/laydate.js](../../public/static/plugs/layui-v2.9/modules/laydate.js)（**禁止改源码**）、
> [app/service/FieldRenderService.php](../../app/service/FieldRenderService.php)、
> [app/admin/command/Curd/BuildCurd.php](../../app/admin/command/Curd/BuildCurd.php)、
> [app/common/controller/AdminController.php](../../app/common/controller/AdminController.php)

一句话结构：**同一个「时间」在三处由三套机制各自渲染**——表单输入框看 `data-date` 属性，
表格搜索区看列的 `search:'range'|'time'`，表格单元格看列的 `templet`。三者互不复用，改一处不影响另一处。

## 一、四个入口

| 场景 | 谁在渲染 | 声明方式 | 何时触发 |
|---|---|---|---|
| 表单输入框 | `ea.api.date()` → `layui.laydate.render` | 元素上的 `data-date` 属性族 | `ea.listen()` 内自动调用（[1439 行](../../public/static/plugs/easy-admin/easy-admin.js#L1439)） |
| 表格搜索区 | `admin.table.renderSearch` 末尾的 `laydate.render` | 列定义里的 `search:'range'` / `search:'time'` | 表格渲染时（[669-680 行](../../public/static/plugs/easy-admin/easy-admin.js#L669-L680)） |
| 表格单元格 | `ea.table.date / month / datetime` | 列定义里的 `templet` | 每次重绘单元格（[1103-1135 行](../../public/static/plugs/easy-admin/easy-admin.js#L1103-L1135)） |
| 后端算区间 | 无内置类（原 `HerTime` 已移出） | PHP 静态方法 | 见第八节，用时从备份取回 |

> 搜索区**完全不读 `data-date`**（搜索框是 `renderSearch` 现拼的 HTML），
> 表单也**不看列定义**。所以「表单能选日历、搜索区不能选」或反之都是正常的。

## 二、表单：`data-date` 属性族

```html
<input type="text" name="begin_date" class="layui-input" autocomplete="off"
       data-date="yyyy-MM-dd" data-date-type="date"
       data-date-range=" - " data-date-min="2026-01-01" value="">
```

| 属性 | 映射到 laydate | 语义（当前实现） |
|---|---|---|
| `data-date` | `format` | **值为空串时不传** `format`（[2285-2287 行](../../public/static/plugs/easy-admin/easy-admin.js#L2285-L2287)），交给 laydate 按 `type` 推导默认格式；属性不存在则元素根本不会被扫到 |
| `data-date-type` | `type` | `undefined` / `''` / `null` 一律补成 `'datetime'`；合法值只有 `year / month / date / time / datetime`，非法值 laydate 会 `console.error` 并回落成 `date`（[laydate.js:314-317](../../public/static/plugs/layui-v2.9/modules/laydate.js#L314-L317)） |
| `data-date-range` | `range` | 属性**不存在** → 不启用区间；`""` → `'-'`；字符串 `"false"` → 关闭；其它字符串 → 作为自定义分隔符（[2288-2294 行](../../public/static/plugs/easy-admin/easy-admin.js#L2288-L2294)） |
| `data-date-min` | `min` | 非空才传。想限制最大值 `max` 目前**没有对应属性**，只能自己调 `layui.laydate.render()` |
| —— | `lang` | `CONFIG.LANG=="en-us"` → `'en'`，否则 `'cn'`（`CONFIG.LANG` 来自 `Lang::getLangSet()`，见 [必看基础信息](basics.md)） |
| —— | `trigger` | 固定 `'click'`（点输入框即弹，不需要额外的触发按钮） |

三条必须知道的实现细节：

1. **选择器是全局的**：`document.querySelectorAll("[data-date]")`，`ea.api.date()` **没有 container 参数**。
   页面上任何位置（包括 iframe 子页、弹层）带 `data-date` 的元素都会被绑定；DOM 重建后再调一次即可。
2. `data-date` 与 `data-date-type` **不能只写其一期望「自动配套」**：
   laydate 只在 `format` 恰好等于默认值 `'yyyy-MM-dd'` 时才按 `type` 重算格式
   （[laydate.js:320-322](../../public/static/plugs/layui-v2.9/modules/laydate.js#L320-L322)）。
   所以 `data-date="yyyy-MM-dd" data-date-type="datetime"` 会被**改回** `yyyy-MM-dd HH:mm:ss`；
   反过来 `data-date="yyyy年MM月dd日" data-date-type="datetime"` 则原样保留自定义格式。
3. type → 默认格式对照（laydate 内置）：
   `year:yyyy`、`month:yyyy-MM`、`date:yyyy-MM-dd`、`time:HH:mm:ss`、`datetime:yyyy-MM-dd HH:mm:ss`。

## 三、服务端生成的 `data-date`（三条不同链路）

### 3.1 自定义字段（[FieldRenderService.php:550-589](../../app/service/FieldRenderService.php#L550-L589)）

| `formtype` | 生成属性 | 编辑态取值 |
|---|---|---|
| `datetime` | `data-date="yyyy-MM-dd HH:mm:ss"`（不写 type，走缺省 `datetime`） | `self::dateAttr($rowValue,'Y-m-d H:i:s')` |
| `date` | `data-date="yyyy-MM-dd" data-date-type="date"` | `self::dateAttr($rowValue,'Y-m-d')` |
| `month` | `data-date="yyyy-MM" data-date-type="month"` | `self::dateAttr($rowValue,'Y-m')` |
| `year` | `data-date="yyyy" data-date-type="year"` | **直接输出原值**（不走 dateAttr） |
| `time` | `data-date="HH:mm:ss" data-date-type="time"` | **直接输出原值**（不走 dateAttr） |

`dateAttr()`（[658-664 行](../../app/service/FieldRenderService.php#L658-L664)）只做一件事：
值是数字就当**秒级时间戳**用 `mydate($format,$value)` 格式化，否则原样输出。
所以 `year` / `time` 这两类库里必须存可读文本（`2026`、`12:30:00`），存 int 时间戳不会报错但回显是乱码数字。

### 3.2 CURD 命令行（[BuildCurd.php:1249-1423](../../app/admin/command/Curd/BuildCurd.php#L1249-L1423)、模板 [date.code](../../app/admin/command/Curd/templates/view/module/date.code)）

- 字段名推断：`$dateFieldSuffix = ['time','date']`，判定函数 `checkContain()` 用的是
  **`substr` 前缀比较**（[1581-1589 行](../../app/admin/command/Curd/BuildCurd.php#L1581-L1589)）——
  也就是说 `date_of_birth`、`time_limit` 会被识别成日期，
  而 `create_time`、`end_date`、`sign_time` 这类**结尾带 date / time 的都不会**；
- **按列类型兜底**：列类型是 `date` / `datetime` / `timestamp` / `time` / `year` 的，不管字段名和注释怎么写都按日期控件生成
  （[1591-1613 行](../../app/admin/command/Curd/BuildCurd.php#L1591-L1613) `dateDefineByType()`；主表与关联表都走这条），
  `start_date`、`end_date` 这类常见命名因此不会退化成文本框；
- 控件精度（`define`）：注释里显式写的 `{date}(year|month|date|time|datetime)` 优先；
  没写或写了非法值才**按列类型**取——`DATE` → `date`（只选日期）、`DATETIME` / `TIMESTAMP` → `datetime`、
  `TIME` → `time`、`YEAR` → `year`；列类型不是日期（varchar / int 靠字段名或注释认成日期的）回退 `datetime`；
- 生成的 HTML 是 `data-date="" data-date-type="{define}"`（空 format + 明确 type，最稳的写法）；
- **整型存秒值的列会在模型里补一对访问器 / 修改器**（[757-824 行](../../app/admin/command/Curd/BuildCurd.php#L757-L824)
  `buildDateTransformModel()`）：时间戳列一律 `bigint(20)`，`int` 存到 2038 年会溢出（本项目按百年程序标准，新表不再用 `int`）。
  这类列配了日期控件后，表单提交的是 `2026-11-28` 字符串，
  直接入库会报 `Incorrect integer value` 或被截成 `2026`，回显时又把 `1795795200` 原样塞进控件。
  生成器给这类列成对生成 `getXxxAttr()`（秒值 → 按控件精度格式化，空值返回 `''`）与
  `setXxxAttr()`（日期字符串 → 秒值；已经是 10 位以上时间戳则直通；空值按列可空性给 `0` / `NULL`），
  所以老表里「`birthday int(11) COMMENT '生日{date}(date)'`」这种写法也能正常存取，列表里直接显示 `2026-11-28`。
  生成时整个整型家族都认（`tinyint` / `smallint` / `mediumint` / `int` / `bigint`，为兼容历史表）：
  `varchar` 存的是日期文本、`DATE` / `DATETIME` 列本来就能存日期字符串，转了反而错；
- `update_time` / `delete_time` 在 `$ignoreFields` 里，`id` / `create_time` 在 add / edit 视图里被单独跳过
  （[1265](../../app/admin/command/Curd/BuildCurd.php#L1265)、[1346 行](../../app/admin/command/Curd/BuildCurd.php#L1346)），**这四类都不生成表单项**；
- 生成的**表格列不带时间处理**：`renderJs()`（[1429-1516 行](../../app/admin/command/Curd/BuildCurd.php#L1429-L1516)）
  对 date 字段没有分支，落到默认的 `{field, title}` → 列里显示字段值（整型秒值列经上面那对方法转换后是 `2026-11-28`，
  `DATE` 列本来就是日期文本）、搜索是 `%*%` LIKE（对秒值列基本搜不到，属已知限制）。
  想要区间搜索与格式化必须自己改成第五、六节写法。

### 3.3 旧建模生成器（已移除，仅存历史）

后台「模型管理 → 生成页面」旧版走 `app/admin/model/publicuse/MyCurd.php`，它生成的 datetime/date
输入框只有 `class="layui-input datetime"`、**没有 `data-date`**。而 `class` 在 easy-admin 里**不是**
时间控件的绑定条件（只认 `[data-date]`），所以那套页面上的日期字段点不出日历、只能手输。

该生成器已于 2026-11-18 删除（备份在 `runtime/backup/MyCurd_20261118.php`，模板在
`runtime/backup/publicuse_src_20261118/`）。现行后台生成页面由 `app/admin/service/CrudPageService.php`
出薄壳视图、`app/service/FieldRenderService.php` 运行时渲染控件；日期控件应按下文第四节写法给 `data-date`。

## 四、搜索区区间（`search:'range'` / `search:'time'`）

列定义写法与生成物（[596-644 行](../../public/static/plugs/easy-admin/easy-admin.js#L596-L644)）：

| `search` | 生成的控件 | 提交时的 `op` | laydate |
|---|---|---|---|
| `'range'` | 一个文本框 `name="{fieldAlias}"` | 强制 `'range'` | `laydate.render({range:true, type:timeType})` |
| `'time'` | 一个文本框 | 强制 `'='` | `laydate.render({type:timeType})`（**等值匹配**，几乎只用于 `H:i:s` 这类字符串列） |
| `'between'` | **两个文本框** `name="{field}[0]"`、`{field}[1]` | `'between'` | **不渲染日历**（要日历得自己加 `data-date`，但搜索区 HTML 是 JS 现拼的，加不进去） |

- `timeType` 默认 `'datetime'`（[574 行](../../public/static/plugs/easy-admin/easy-admin.js#L574)），
  CURD 生成器**不会**写它；想只选日期就在列里补 `timeType:'date'`。
- 分隔符：laydate 的 `rangeStr` 在 `range:true` 时是 `'-'`，
  拼接/解析统一用 `' ' + rangeStr + ' '`（[laydate.js:286-288、853](../../public/static/plugs/layui-v2.9/modules/laydate.js#L286-L288)）
  → 输入框里最终是 `2026-11-01 00:00:00 - 2026-11-09 23:59:59`。
- 后端解析（[AdminController.php:244-248](../../app/common/controller/AdminController.php#L244-L248)）：

```php
case 'range':
    [$beginTime, $endTime] = explode(' - ', $val);
    $where[] = [$key, '>=', strtotime($beginTime)];
    $where[] = [$key, '<=', strtotime($endTime)];
```

由此得出两条硬约束：

1. **只认 `' - '`（空格-连字符-空格）**。给搜索框配自定义分隔符（`range:'至'` 之类）
   会让 `explode` 只返回 1 个元素，PHP 8 直接 `Undefined array key 1`，条件也随之失效；
2. **只对 `int/bigint` 时间戳列有效**。`strtotime` 的结果拿去和 MySQL `datetime` 列比较是
   「整数 vs 日期」的隐式转换，结果不可预期。`datetime` 列的区间筛选请改用 `search:'between'`
   （值是字符串，后端 `transformArray` 后走 `[$key,'>=',$val[0]]` 原样比较，见
   [207-213 行](../../app/common/controller/AdminController.php#L207-L213)），或者把列改回 int 时间戳。

> 另：搜索框上的 `data-search-op` 是 `getFormWhere()` 取 op 的唯一来源
> （[191-212 行](../../public/static/plugs/easy-admin/easy-admin.js#L191-L212)，缺省 `%*%`）。
> 别手改这个属性，否则区间搜索立刻退化成 LIKE。

## 五、表格单元格的时间列

```js
{field: 'ship_time', title: '发货时间', templet: 'ea.table.datetime', format: 'yyyy-MM-dd HH:mm'},
{field: 'birthday',  title: '生日',   templet: ea.table.month,      format: 'yyyy年MM月'},
```

- `ea.table.date` / `datetime` / `month`（[1103-1135 行](../../public/static/plugs/easy-admin/easy-admin.js#L1103-L1135)）
  共同逻辑：`value > 0` 才 `util.toDateString(value * 1000, option.format || 默认格式)`；
  `null` / `0` / `''` 显示空串；**非数字字符串既不 `>0` 也不 `==0`，会原样输出**。
- 字符串形式的 `templet`（`'ea.table.date'`、`'ea.table.datetime'`）会在 `formatCols` 里被换成真函数
  并**强制 `sort:true`**（[816-823 行](../../public/static/plugs/easy-admin/easy-admin.js#L816-L823)）；
  **`ea.table.month` 不在这份替换清单里**，写成字符串会被 laytpl 当模板处理 → 必须传函数引用 `templet: ea.table.month`。
- 时区：`util.toDateString` 用**浏览器本地时区**，后端 `date()` 用 `Asia/Shanghai`
  （[config/app.php:42](../../config/app.php#L42)）。跨时区客户端看到的 `create_time` 与库里不一致属正常现象。
- 单位：`value * 1000` 假定值是**秒级**时间戳。存毫秒的列别用这几个 templet（会显示到几万年后），
  请在后端格式化。

## 六、库里到底存什么（最容易踩的一节）

| 列类型 | 表单提交值 | 标准保存路径实际入库 | 读取回显 |
|---|---|---|---|
| MySQL `datetime` / `date` / `timestamp` | `yyyy-MM-dd HH:mm:ss` 字符串 | **原样存字符串**，无需任何转换 ✅ | 字符串 → `dateAttr`/templet 走「原样」分支 |
| 整型秒值时间戳（新表 `bigint(20)`，老表可能还是 `int`） | 同上字符串 | **框架不转 `strtotime`**，字符串进整型列（非严格模式会被截成 `2026`，严格模式直接报错）❌ | 配了 `{date}` 的列由模型里的 `getXxxAttr()` 转成日期文本，其它地方只有走 `dateAttr`/模板 `is_numeric` 判断的能正确显示 |

为什么「看起来会转」的那几处其实不生效（**别把它们当依赖**）：

- `post_convert()` 已于 2026-12-03 整体删除：它确实对 `datetime|month|date` 做「非数字就 `strtotime`、空就置 `null`」，
  但全仓库 0 调用方，且内部引用了未定义的 `$scene`，属遗留工具；
- `PublicUse::Conversion()`（[PublicUse.php:44-114](../../app/admin/model/publicuse/PublicUse.php#L44-L114)）
  只在保存 **`system_models` / `system_fields` 这两张配置表自身**时被调用
  （[Models.php:86/123](../../app/admin/controller/system/Models.php#L86)、
  [Fields.php:103/190](../../app/admin/controller/system/Fields.php#L103)），
  且 datetime 只在字段 `type=='int'` 才 `strtotime`；
- 旧 `EmptyController::checkfield()` 属遗留演示控制器代码，该控制器已整体删除，不参与正式流程。

所以：**日期列要么建成 `datetime/date`（推荐，零配置），要么在自己的模型/控制器里显式 `strtotime`**。
等价的显式声明方式是给模型加类型：

```php
protected $type = ['birthday' => 'date:Y-m-d', 'ship_time' => 'timestamp'];
```

（写入侧 `timestamp` 会 `strtotime`，读取侧按 `dateFormat` 格式化，
见 [think-orm Attribute.php:510-521、695-701](../../vendor/topthink/think-orm/src/model/concern/Attribute.php#L510-L521)。）

例外：`create_time` / `update_time` 由 CURD 生成的模型统一继承
[TimeModel](../../app/common/model/TimeModel.php)（`$autoWriteTimestamp = true`、软删除默认关闭），
框架自动写入，读取时**仅这两个字段**会被 `getTimestampValue()` 格式化成
`config/database.php` 里的 `datetime_format`（`Y-m-d H:i:s`）
（[Attribute.php:593-594](../../vendor/topthink/think-orm/src/model/concern/Attribute.php#L593-L594)）。
所以列表 JSON 里的 `create_time` 已经是字符串——
**给 `create_time` 配 `templet: ea.table.datetime` 是多余的**（结果靠「非数字原样输出」侥幸正确，且格式化参数完全不生效）。

因此 PHP 侧输出时间统一写 `is_numeric($x) ? date('Y-m-d H:i', $x) : $x`（数字秒值才格式化，字符串原样输出）；
**不要**再取 `(int)` 秒值、卡 10 位区间自己 `date()`——模型值已格式化，数字分支永远走不到，页面会显示成「时间未记录」。

## 七、`ea.daterange()`：前端现成区间

[easy-admin.js:118-162](../../public/static/plugs/easy-admin/easy-admin.js#L118-L162)，返回**含时分秒**的
`'Y-m-d H:i:s - Y-m-d H:i:s'`，正好是第四节后端 `range` 要的格式：

| key | 含义 |
|---|---|
| `last7Days` | 7 天前此刻 → 此刻 |
| `last30Days` | 30 天前此刻 → 此刻 |
| `lastMonth` | 上月 1 日 00:00:00 → 上月末 23:59:59 附近（按 `Date(y,m,0)` 取上月最后一天） |
| `thisMonth` | 本月 1 日 → 本月最后一天 |
| 其它 | 返回 `undefined`（**不报错，直接塞进输入框会变成字符串 `"undefined"`**） |

> 当前**没有任何页面调用它**（全仓库仅定义处命中），要用得自己写：
>
> ```js
> $("input[name='create_time']").val(ea.daterange('thisMonth'));
> // 再触发表格查询：ea.table.search 或直接提交搜索表单（搜索表单 lay-filter 必须是 {tableId}_form）
> ```

## 八、后端区间辅助（`HerTime`，已移出代码库）

这个类 2026-11-18 前位于 `app/admin/model/publicuse/HerTime.php`，全仓零调用，已移到
`runtime/backup/HerTime_20261118.php`；要用时把它移回 `app/admin/model/publicuse/` 就能直接用，
命名空间不用改。下面是它原来的口径，全部返回 `[起始秒, 结束秒]`（除 `getWeek`），参数 `$time` 为空取 `time()`：

| 方法 | 区间 | 备注 |
|---|---|---|
| `today($time='')` | 当天 `00:00:00` → `+86399` | |
| `yesterday($time='')` | 前一天同一日 00:00 → +86399 | |
| `week($time='')` | **周一**为首日 → 周日晚 | `$first=1`，周日算本周最后一天 |
| `lastWeek($time='')` | 上周一 00:00 → 上周日 23:59:59 | 由 `week()` 减 7 天 |
| `month($time='')` | 当月 1 日 00:00:00 → 当月最后一秒 | 用 `date('t')` 算天数，闰年安全 |
| `lastMonth($time='')` | 上月整月 | 实现是「本月起始 - 3 秒」再取所在月，1 月跨年正确 |
| `year($time='')` | 1 月 1 日 → 12 月末 | |
| `getWeek($time,$type='int')` | `$type=='int'` 返回 `date('w')`（**0=周日**）；否则返回中文 `一…日` | |

```php
// 从备份移回后可照此调用
use app\admin\model\publicuse\HerTime;
[$s, $e] = HerTime::month();
$list = $this->model->whereBetween('ship_time', [$s, $e])->select();
```

## 九、速查：报错/异常对照

| 现象 | 原因 | 处理 |
|---|---|---|
| 输入框点不出日历 | 没有 `data-date`（动态模型表单、手工拼的 `<input>`） | 手补 `data-date="" data-date-type="date"` |
| 选了日期存进去变成 `2026` 或报 `Incorrect integer value` | 列是整型秒值（`bigint(20)`，老表可能还是 `int`），但页面不在 CURD 自动转换范围内（手工拼的表单、老页面没重新生成） | 重新生成页面（模型会自带 `get/setXxxAttr()`）；不重生成就把列改 `datetime`，或在模型里自己补一对访问器 / 修改器 |
| 区间搜索无效 / 日志报 `Undefined array key 1` | 分隔符不是 `' - '`，或列不是整型秒值 | 用默认 `range:true`；datetime 列改 `search:'between'` |
| 时间列显示成 `1762xxxxxx` 裸数字 | 列是整型秒值但没配 `templet`（CURD 生成的日期字段已由模型转换，不会再出现） | 加 `templet: ea.table.datetime` |
| 时间列显示 `NaN` 或怪年份 | 值是毫秒时间戳，被 `*1000` | 去掉 templet 或后端格式化 |
| 后台语言切成英文，日历仍中文 | `data-date-type` 写错导致 laydate 回落 | 用第五节合法值；`lang` 只认 `CONFIG.LANG=="en-us"` |
| 富文本里图片时间/内容显示异常 | 与本节无关 | 见 [富文本编辑器](editor.md) |
