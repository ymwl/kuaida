# Excel 导出与导入

> 事实来源：[extend/tools/excel/Excel.php](../../extend/tools/excel/Excel.php)（443 行，`tools\excel\Excel`）、
> [extend/tools/excel/README.md](../../extend/tools/excel/README.md)、
> [app/admin/traits/Curd.php](../../app/admin/traits/Curd.php)（`export()` 与三个 `buildExport*` 方法）、
> [app/common/controller/AdminController.php](../../app/common/controller/AdminController.php)、
> [composer.json](../../composer.json)（`phpoffice/phpspreadsheet:^1.23`、`openspout/openspout:^4.13`）

同一个 `Excel` 类里并存**两套导出实现**（PhpSpreadsheet 全内存 vs OpenSpout 流式）和一个导入方法，
选错就是在几千行数据上把 PHP 进程撑爆。

## 一、四个入口

| 方法 | 位置 | 引擎 | 数据入参 | 内存 | 结束方式 |
|---|---|---|---|---|---|
| `exportData($list,$header,$filename,$suffix='xlsx',$path='')` | [37 行](../../extend/tools/excel/Excel.php#L37) | PhpSpreadsheet | **数组**（全量已在内存） | 随行数线性增长 | 下载分支 `exit()`；**给 `$path` 也 `exit()`** |
| `exportStream($rows,$header,$filename,$path='',$style=[])` | [163 行](../../extend/tools/excel/Excel.php#L163) | OpenSpout | **iterable**（数组或生成器） | 不随行数增长 | `$path` 非空 → `return true`；下载 → `exit()` |
| `exportCsvData($list,$header,$filename)` | [259 行](../../extend/tools/excel/Excel.php#L259) | 手工拼串 | 数组 | 全量拼一个大字符串 | `echo` + `exit()`（**没有** `$path` 参数） |
| `import($filePath,$startRow=1)` | [318 行](../../extend/tools/excel/Excel.php#L318) | PhpSpreadsheet Reader | 文件路径 | 整本载入 | 返回数组 |

选型只有一条规则：**行数未知或可能上千行，一律 `exportStream` + `cursor()`**；
`exportData` 留给「几十上百行、还要 xls/csv/html 格式」的场景（`exportStream` 只能出 xlsx）。
`exportCsvData` 的文档注释自己写着「不建议使用」，别用。

## 二、表头规则：两者完全一致的三段式/四段式

`$header` 是「每列一个数组」的列表，每个元素按位置解析：

```php
$header = [
    0 => ['客户编号', 'customer_sn'],                        // [标题, 字段表达式] → 类型默认 text
    1 => ['状态',     'status',    'selectd',  [0=>'禁用', 1=>'启用']],
    2 => ['创建时间', 'create_time','date',     'Y-m-d H:i:s'],
    3 => ['负责人',   null,        'function', fn($row) => $row['admin']['username'] ?? ''],
];
```

| 段 | 含义 |
|---|---|
| `[0]` | 表头文字（第 1 行） |
| `[1]` | 字段表达式：`field` 或 `a.b.c` 多级；`function` 类型可以给 `null`/`''` |
| `[2]` | 类型：`text`（缺省）\| `date` \| `selectd` \| `function`（**注意拼写是 selectd**） |
| `[3]` | 参数：`date` 的格式串、`selectd` 的映射数组、`function` 的回调 |

解析在 `formatting()`（[383 行](../../extend/tools/excel/Excel.php#L383)）与 `formattingField()`（[421 行](../../extend/tools/excel/Excel.php#L421)），四个必须知道的细节：

1. **`date` 走 `date($array[3], $value)`**：值必须是**秒级时间戳**，且 `empty($value)` 时返回 `null`
   （所以 `0` / `'0000-00-00'` 会导出成空格，不是报错）。
2. **`selectd` 映射不到就 `null`**（`$array[3][$value] ?? null`）——**历史脏数据会被导出成空单元格**。
   想「映射不到就原样保留」，用 `function` 类型自己判断（后台导出列的 `map` 写法就是这么做的，见第五节）。
3. **`function` 用 `call_user_func($array[3], $row)`**：回调收到的是**整行**，不是当前字段值。
4. **多级字段表达式取到数组就返回 `false`**（[441 行](../../extend/tools/excel/Excel.php#L441)）：
   `is_array($row) ? false : $row`——即「`get' . xxx . 'field'` 这类关联对象整体」会被写成**空值**，
   必须把表达式写到叶子键（`get_adminfield.username`）。中途断链（键不存在）同样落到这个 `break` → `false`。

## 三、exportData：三防与两个硬约束

写入用 `setCellValueExplicit(..., DataType::TYPE_STRING)`（[72 行](../../extend/tools/excel/Excel.php#L72)），
一次解决三个经典问题：**长数字变科学计数法**、**前导零丢失**、**以 `=` 开头被当公式执行**。

但要注意它的实现细节：

- **`$list` 必须已经是完整数组**。里面的「500 行一批」（[61-63 行](../../extend/tools/excel/Excel.php#L61-L63)）
  只是每批 `unset($buffer[$k])` 提前释放切片，**不减少总内存**，别误当成流式。
- **无条件 `exit()`**：四个 `case`（xlsx / xls / csv / html）分支结尾都有 `exit()`
  （[94、107、120、133 行](../../extend/tools/excel/Excel.php#L94)），**传了 `$path` 也一样退出**。
  所以它**不能被嵌在更大的流程里调用**（后面还有代码就不会执行）；`return true` 只在
  `$suffix` 落不到四个 case 时发生（此时什么都没写）。
- **`$suffix` 只认 `xlsx|xls|csv|html`**，写错就是静默什么都不做 + `return true`。
- 开头 `ob_end_clean(); ob_start();`（[44-45 行](../../extend/tools/excel/Excel.php#L44-L45)）**不判断缓冲区是否存在**，
  无缓冲场景（CLI、部分 SAPI）会抛出 notice。

## 四、exportStream：大列表的正确姿势

关键实现（[163-226 行](../../extend/tools/excel/Excel.php#L163-L226)）：

| 行为 | 细节 |
|---|---|
| 取数 | `foreach ($rows as $row)` 逐行写；传 `->cursor()` 时**任意时刻内存里只有当前一行** |
| 输出缓冲 | **先判 `ob_get_level() > 0` 再 `ob_end_clean()`**（[172 行](../../extend/tools/excel/Excel.php#L172)），比 `exportData` 安全 |
| 表头样式 | `$style['header_bg']` 存在才建样式对象（底色），否则 `null` |
| 字体 | `font_name` / `font_size` 设的是**默认行样式**（全表生效） |
| 列宽 | `width` 是**像素**，按 `round(($px - 5) / 7, 1)` 换算成字符宽（[188 行](../../extend/tools/excel/Excel.php#L188)），够用但不是像素级一致 |
| 结束 | 写文件：`return true` 交回控制权（方便命令行核对）；下载：`openToBrowser()` + `exit()` |
| 单元格 | 每格过 `cellText()`（[234 行](../../extend/tools/excel/Excel.php#L234)）：`DateTimeInterface` → `Y-m-d H:i:s`；**超 32767 字符截断**（Excel 硬限制，先比字节数再比字符数省开销） |

`$style` 支持的四个键：`width`（`[列序从1开始 => 像素]`）、`font_name`、`font_size`、`header_bg`。

```php
$rows = SomeModel::where($where)->order($sort)->cursor();   // 生成器
Excel::exportStream($rows, $header, '客户台账_' . date('YmdHis'), '', [
    'font_name' => 'Microsoft Yahei',
    'header_bg' => 'CDF79E',
    'width'     => [1 => 120, 2 => 90],
]);
```

> **`cellText()` 的返回类型是 `string`**，所以流式导出的**每一个单元格都是文本型**：
> 不会出现科学计数法、也不会把 `=` 开头的值当公式执行（和 `exportData` 的 `TYPE_STRING` 异曲同工）。
> 代价是**数字在 Excel 里是文本**（单元格左上角提示、不能直接求和）；
> 需要真数字时得改 `cellText` 的调用方（影响面大，建改前先跑一遍现有导出对拍）。

## 五、后台列表导出：`Curd::export()` 全链路

这是项目里**唯一真正在被调用**的导出路径（`Excel::exportData` / `exportCsvData` / `import`
在 `app/` 下目前零调用方，只有 [extend/tools/excel/README.md](../../extend/tools/excel/README.md) 里留着示例）。

### 5.1 前端：按钮怎么来、点了发生什么

| 环节 | 位置 | 行为 |
|---|---|---|
| 工具栏默认项 | [easy-admin.js:460](../../public/static/plugs/easy-admin/easy-admin.js#L460) | `options.toolbar` 缺省为 `['refresh','add','delete','export']` |
| 按钮渲染条件 | [easy-admin.js:537-539](../../public/static/plugs/easy-admin/easy-admin.js#L537-L539) | **`admin.checkAuth('export')` 通过 且 `init.export_url` 非空**才出现 |
| 点击处理 | [easy-admin.js:1719-1792](../../public/static/plugs/easy-admin/easy-admin.js#L1719-L1792) | 弹「选中项(N条) / 本页(N条) / 全部页」三选 |
| 参数拼装 | [easy-admin.js:1767-1790](../../public/static/plugs/easy-admin/easy-admin.js#L1767-L1790) | 搜索表单值 → `filter`/`op`；选中与本页额外塞 `filter['id']='1,2,3'` + `op['id']='in'`；`init.where` 原样并入 |
| 发起下载 | 同上 1789 行 | `window.open(url + '?' + query, '_blank')` |

三个必须知道的前端约束：

1. **「选中项 / 本页」不是走 ids 参数**，而是伪装成一条 `id in (...)` 筛选条件，
   最终仍由后端 `buildTableParames()` 解析。所以**表格数据必须带 `id` 字段**，
   否则 `item[field]` 为 `undefined`，选中项条数显示 0。
2. 下载靠 `window.open` 新窗口 → **浏览器拦截弹窗时表现就是「点导出没反应」**；
   而选中大量行时 id 列表被拼进 GET 的 `filter` JSON，URL 会很长（服务器/代理对请求头长度有上限，
   几千条 id 有可能请求失败）——**要么走「全部页」，要么自己改成 POST**。
3. `export_url` 由 JS 的 `init` 声明（例：[login/log.js:10](../../public/static/admin/js/login/log.js#L10)
   写 `export_url: 'login.log/export'`）。**只加按钮不加节点权限，按钮不显示；
   只加权限不加 `export_url`，同样不显示。**

### 5.2 后端：五步固定骨架

[`Curd::export()`](../../app/admin/traits/Curd.php#L152-L184)（带 `@NodeAnotation(title="导出")`，
所以它本身是一个**需要授权访问的节点**）：

```php
@ini_set('max_execution_time', '0');                     // ① 不限时
@ini_set('memory_limit', $this->exportMemoryLimit);      //    默认 512M（Curd.php:43）
list(, , $where, $sort) = $this->buildTableParames();    // ② 复用列表的筛选与排序
$header = []; $widths = [];
foreach ($this->buildExportColumns() as $i => $column) { // ③ 列配置 → 表头规则
    $header[] = [$column['title'], $column['field'], $column['type'], $column['arg']];
    if ($column['width'] > 0) $widths[$i + 1] = $column['width'];
}
if (empty($header)) $this->error('没有可导出的列');
return \tools\excel\Excel::exportStream(
    $this->buildExportQuery($where, $sort)->cursor(),     // ④ 只构造查询，cursor 逐行取
    $header,
    $this->buildExportFilename(),                        // ⑤ 文件名前缀 + _YmdHis
    '',
    ['width' => $widths, 'font_name' => 'Microsoft Yahei', 'header_bg' => 'CDF79E']
);
```

| 属性 / 钩子 | 定义位置 | 作用 |
|---|---|---|
| `$exportName` | [Curd.php:23](../../app/admin/traits/Curd.php#L23) | 文件名前缀，留空用模型名转下划线 |
| `$exportFields` | [Curd.php:38](../../app/admin/traits/Curd.php#L38) | 列配置；**留空 = 按数据表结构导全字段** |
| `$exportMemoryLimit` | [Curd.php:43](../../app/admin/traits/Curd.php#L43) | `'512M'`，子类里覆盖字符串即可调大 |
| `$noExportFields` | [AdminController.php:52](../../app/common/controller/AdminController.php#L52) | 默认 `['delete_time','update_time']`，仅在「按表结构导出」时生效 |
| `buildExportColumns()` | [Curd.php:193](../../app/admin/traits/Curd.php#L193) | 列配置归一化 |
| `buildExportColumnsFromTable()` | [Curd.php:243](../../app/admin/traits/Curd.php#L243) | `show full columns`，**表头优先取字段注释** |
| `buildExportQuery()` | [Curd.php:275](../../app/admin/traits/Curd.php#L275) | 加数据权限、改取值方式的重写点 |
| `buildExportFilename()` | [Curd.php:285](../../app/admin/traits/Curd.php#L285) | 文件名生成点 |

> `Curd` trait 里的 `$noExportFields` 是**在 `AdminController` 上定义的**（`ApiController` 也有一份），
> 所以使用该 trait 的控制器必须继承这两个基类之一；自己另起基类时要补这个属性，否则 PHP 报未定义属性。

### 5.3 `$exportFields` 的四种写法

```php
protected $exportFields = [
    'customer_sn',                                  // ① 简写：表头=字段名，类型 text
    ['field' => 'create_time', 'title' => '创建时间', 'type' => 'date', 'arg' => 'Y-m-d H:i:s'],
    ['field' => 'status', 'title' => '状态', 'map' => [0 => '禁用', 1 => '启用']],   // ② 下拉翻译
    ['title' => '负责人', 'formatter' => fn($row) => $row['admin']['username'] ?? ''], // ③ 计算列
    ['field' => 'amount', 'title' => '金额', 'width' => 120],                     // ④ 带列宽（像素）
];
```

`map` 与 `formatter` 都会被折算成 `type='function'`（[Curd.php:211-224](../../app/admin/traits/Curd.php#L211-L224)）：

- `map` 生成的回调**映射不到就原样返回原值**（对比 `selectd` 的「映射不到给 `null`」，这是特意做的差异，
  目的是不把历史脏数据导成空）；判断用 `is_scalar` + `array_key_exists`，所以 `0`/`'0'` 能正确命中。
- 同一列**同时给 `map` 和 `formatter`，`formatter` 后执行、会覆盖 `map`**；
  同一列同时给 `type`/`arg` 和 `map`，也是 `map`（→ `function`）赢。
- `formatter` 拿到的是**整行**，不是当前字段值；`field` 可以省略（`formattingField` 对 `null`/`''`
  直接返回 `null`，[Excel.php:424](../../extend/tools/excel/Excel.php#L424)）。

### 5.4 导出字段的排除清单

导出列由控制器继承的 `app/admin/traits/Curd.php` 在运行时按数据表结构生成：表头取字段注释，
跳过 `$noExportFields` 里的字段（[Curd.php:239-260](../../app/admin/traits/Curd.php#L239-L260)）。
基类默认只排除 `delete_time`、`update_time`
（[AdminController.php:52](../../app/common/controller/AdminController.php#L52)），
其他不想导出的列要在具体控制器里手工追加。

「系统字段」表单里的「导入导出」开关（[_form.html:174](../../app/admin/view/system/fields/_form.html#L174)）
只影响这一列在后台表格里的展示（`status` 含 `hide_export` 时显示 `-`，
[fields.js:67-71](../../public/static/admin/js/system/fields.js#L67-L71)），**不会自动写进控制器的
`$noExportFields`**——历史上做这件事的是建模生成器 `MyCurd`，该生成器已于 2026-11-18 移除。

**结论：不手改控制器的话，导出永远是「按表结构导全字段（减去 `noExportFields`）」，
字段注释就是表头文字；`$exportFields` 也没有生成器写，需要自定义列时手工写。**

### 5.5 五个真实踩坑点

1. **导出不受列表分页限制**：`buildTableParames()` 的 `page`/`limit` 被 `list(, , ...)` 丢掉，
   「全部页」= 满足筛选条件的**全部数据**。大表直接点全部页前先估行数。
2. **`cursor()` 会长时间独占一个数据库连接**：边读边写文件，客户端慢（下载速度低）时
    MySQL 连接与未缓冲结果集会一直挂着；高并发导出的场景应改为「生成文件 + 给下载链接」。
3. **`show full columns` 依赖模型名 → 表名的推导**：`Hs::humpToLine(lcfirst($this->model->getName()))`
   加上 `config('database.connections.mysql.prefix')`。模型用了 `protected $table` 显式指定表名、
   或者表名和类名对不上时，**这里会查错表甚至 SQL 报错**——这种情况必须自己重写
   `buildExportColumns()` 而不是依赖表结构推导。
4. **关联列默认取不到值**：`buildExportQuery()` 缺省不带 `with()`，
   表头写 `get_adminfield.username` 时 `formattingField` 断链 → 返回 `false` → 单元格空。
   要导关联数据，重写 `buildExportQuery()` 加 `with()`（或改用 `formatter` 里手动查）。
5. **失败与成功走的是不同响应形态**：列配置为空时 `$this->error(...)` 返回 JSON/跳转页，
   正常时是文件流 + `exit()`。用 `window.open` 的新窗口里看到一段 JSON 文本，就是这个原因。

## 六、exportCsvData：读代码可以，别调用

[Excel.php:259-306](../../extend/tools/excel/Excel.php#L259-L306)。它自己的注释写着「导出的另外一种形式(不建议使用)」，
实测理由有四条：

- **产物不是标准 CSV**：分隔符是 `"\t ,"`（制表符 + 逗号，[273、294 行](../../extend/tools/excel/Excel.php#L273)），
  任何值里含逗号/换行/引号都不做转义，只有 `str_replace(PHP_EOL, '', $realData)` 去掉换行；
  Excel 能勉强打开，别的工具链（Python csv、数据库导入）解析结果会错位。
- **全量字符串在内存里攒**（`$html .= implode(...)`），行数一多比 `exportData` 更早炸，且**没有 `$path` 参数**，
  只能 `echo` + `exit()`（[302-305 行](../../extend/tools/excel/Excel.php#L302-L305)）。
- **和另外两个导出比，它少了一层 `(string)`**：第 290 行是
  `trim(self::formattingField($row, $value[1]))`，而 `exportData:70` 与 `exportStream:212`
  都是 `trim((string) self::formattingField(...))`。字段值为 `null` 时这里会触发
  PHP 8.1+ 的 `trim(): Argument #1 ($string) must be of type string, null given` 废弃告警，
  值为数组时直接 `TypeError` 致命错误。
- 开头同样是**不判层级的 `ob_end_clean(); ob_start();`**（[266-267 行](../../extend/tools/excel/Excel.php#L266-L267)）。

要 CSV 就用 `exportData($list, $header, $name, 'csv')`（走 PhpSpreadsheet 的 Csv writer，
转义由库负责）；要大数据量就导 xlsx 流式。

## 七、import：四条读法约定

[Excel.php:318-375](../../extend/tools/excel/Excel.php#L318-L375)。

| 规则 | 细节 |
|---|---|
| 支持的格式 | **先试 Xlsx reader，`canRead()` 失败再试 Xls，都失败抛 `Exception('不能读取Excel')`**（[320-330 行](../../extend/tools/excel/Excel.php#L320-L330)）。**CSV 读不了**（两个 reader 都不认纯文本），需要 CSV 请自己解析 |
| 只返回第一个 sheet | 循环会把**所有** sheet 都读进 `$excleDatas`（[338-367 行](../../extend/tools/excel/Excel.php#L338-L367)），最后 `array_shift` 只取第一个（[370 行](../../extend/tools/excel/Excel.php#L370)）——多 sheet 文件等于白付一份内存 |
| 空行保护实际不生效 | 注释说「连续 50 空行不再读取」（[354-363 行](../../extend/tools/excel/Excel.php#L354-L363)），但计数条件是 `empty($arr[$currentRow])`；每行都会按最大列号 `push` 若干个空串，数组永远非空，**这个 break 正常情况触发不了**，真正决定循环次数的是 `getHighestRow()` |
| 只读值、不读格式 | `setReadDataOnly(true)`（[321 行](../../extend/tools/excel/Excel.php#L321)）→ **日期单元格拿到的是数字序列**（如 `45000.5`）而不是日期，需要自己用 `\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject()` 换算 |

返回值形状（这是二开最容易踩的地方）：

```php
$data = Excel::import($file, 2);
// [ 行号 => [第1列, 第2列, ...], ... ]，键是 Excel 里的原始行号，可能不连续
```

- **`$startRow` 默认 `1`，即表头行也被当数据读进来**。业务上通常传 `2`。
- 每列的值都过了 `trim($val)`（[349 行](../../extend/tools/excel/Excel.php#L349)），
  而**空单元格的 `getValue()` 返回 `null`** ⇒ 又一次 `trim(null)` 的 PHP 8.1+ 废弃告警。
  读一张几千行、列很多、空格不少的文件，可能一次产生几万条日志（`runtime/log` 会被刷爆），
  但数据本身是对的（`null` 被 trim 成 `''`）。
- 行号键不连续 + 里层是索引数组 ⇒ **入库前记得 `array_values()` 并按列序对齐**，别按业务主键直接用。

导入的完整落地形态建议（`Excel::import` 目前在 `app/` 下**零调用方**，还没有任何业务导入实现，
下面四条是落地时必须补上的）：

1. 落盘前先做后缀 + MIME + 大小校验，路径来自上传接口返回，**不要直接拼接用户传入的路径**；
2. 读回后**先全量校验再事务写入**（`Db::transaction()`），单批 500～1000 行；
3. 行级错误累积成「第 N 行：原因」列表返回给用户，而不是遇错即 `throw`（否则用户要反复上传同一个文件）；
4. 超大文件不要走这个同步接口——先存文件、建导入任务、后台命令分批处理。

## 八、检查清单

- [ ] 新控制器要导出：`export_url` 已在对应 JS 的 `init` 里声明，且 `export` 节点已在权限节点里存在（否则按钮不显示）。
- [ ] 需要「只导部分列 / 改表头 / 加计算列」：只改 `$exportFields`，不要改 `export()`；要改取数就重写 `buildExportQuery()`。
- [ ] 表名与模型名对不上（显式 `$table`、分表、插件表）：必须重写 `buildExportColumns()`，别让 `show full columns` 去推导。
- [ ] 要导关联字段：`buildExportQuery()` 里补 `with()`，或者用 `formatter` 自己取值。
- [ ] 字段是状态/类型这类枚举：用 `map`（映射不到保留原值），不要用 `selectd`（映射不到给空）。
- [ ] 表头/类型段写的是 `selectd`（不是 `selected`）——写错会落到 `default` 分支返回 `null`，整列变空。
- [ ] 流式导出对不上数字格式（数字是文本）属于预期；确需真数字，改 `cellText()` 前先对拍现有导出。
- [ ] 大数据量：不要在前端点「全部页」直接同步导，先看行数；导入不要走 `exportData`/`exportCsvData`。
- [ ] 导入用 `Excel::import($path, 2)`（显式跳过表头），并自己处理日期序列值与 `trim(null)` 告警。
      （顺带提醒：旧模型管理模板 `app/admin/view/model/index.html` 里那两个 `btn-import-file` / `btn-export-file`
      按钮**没有任何 JS 绑定**，对应控制器里也没有 `import()` / `export()` 方法；该模板与配套控制器已于 2026-11-30 清理删除，
      这条结论保留下来，别照这个思路做导入导出。）
