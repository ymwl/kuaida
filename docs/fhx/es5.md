# ES5 / IE8 语法红线

> 事实来源：[WIKI.md 第十五节](../../WIKI.md)、[app/admin/command/Min.php:125-138](../../app/admin/command/Min.php#L125-L138)、
> [app/admin/command/Curd/templates/static/js.code](../../app/admin/command/Curd/templates/static/js.code)、
> [app/admin/command/Curd/BuildCurd.php:1455-1460](../../app/admin/command/Curd/BuildCurd.php#L1455-L1460)、
> [public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js#L826-L843)、
> 以及本手册编写期间在**本机 cscript（JScript 5.8 引擎）**上逐条复现的实测结果。
>
> 本篇所有违规行号都是**当前磁盘上的真实位置**，照抄去改不会错；但改完后请重新扫描，别拿本清单当基线。

## 一、这条红线到底在约束什么

约定原文在两处：[WIKI.md 第十五节](../../WIKI.md)（2026-11-10 起标题为「语法约定（建议检查，不是必过闸门）」），
以及 [Min.php:125-133](../../app/admin/command/Min.php#L125-L133) 的压缩参数注释。三条禁令：
**尾逗号**、**保留字做属性名**、**ES6 语法**。

先做一次现实校准，避免把它当成「IE8 兼容承诺」：

| 证据 | 位置 | 说明 |
|---|---|---|
| 后台加载 `jquery-3.4.1` | [config-admin.js:8](../../public/static/config-admin.js#L8) | jQuery 3.x 主线官方已不支持 IE8/9 |
| 后台加载 `layui-v2.9` | [config-admin.js:12](../../public/static/config-admin.js#L12) | layui 2.x 后期版本同样不承诺 IE8 |
| 组件注释「是否允许多文件上传，**不支持 ie8-9**」 | [layui upload.js:90](../../public/static/plugs/layui-v2.9/modules/upload.js#L90) | 仓库里自己就写着 IE8 不支持 |
| `<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">` + `renderer=webkit` | [layout/default.html:6](../../app/admin/view/layout/default.html#L6)、[index/index.html:7](../../app/admin/view/index/index.html#L7) | 目标是「双核浏览器走极速内核」，不是「跑 IE8」 |
| **`layui.min.js` 本体过不了 JScript 5.8 语法闸门**（实测） | [plugs/layui-v2.9/layui.min.js](../../public/static/plugs/layui-v2.9/layui.min.js) | 报 `(1, 4) 编译错误: 语法错误`，`exit=1`；文件内有 29 处 ES6 箭头函数。**后台必加载的框架本体已是 ES6** |
| 对照：`easy-admin.min.js`、`jquery-3.4.1.min.js` 语法层均通过（实测只报运行期错误） | [easy-admin.min.js](../../public/static/plugs/easy-admin/easy-admin.min.js) | 说明“语法 ES5”确实做得到，但做到也带不来旧浏览器可用（被上一行堵死） |

### 1.1 优先级口径：新浏览器是硬要求，旧浏览器只是尽量

口径（2026-11-10 确认）：**现代浏览器（Chrome / Edge / 新版 Firefox，以及国产浏览器的极速内核）
必须完全可用**，这是验收条件；PC 端的 IE 同代旧内核**只是尽量兼容**，不作为验收条件。

按这个口径读这条红线，三个结论都有实测支撑：

| 问题 | 回答 | 依据 |
|---|---|---|
| 满足红线**会不会伤到新浏览器**？ | **不会，零行为差异** | 删尾逗号与 `obj.switch` → `obj["switch"]` 都是等价改写：V8 实测 `o.switch === o["switch"]` 为 `true`；`JSON.stringify({a:1,b:2,})` 与不带逗号者一致；压缩参数 `arrows=false` / `keep_quoted_props` 只改产物形态不改语义 |
| 只做红线**能不能让旧浏览器跑起来**？ | **不能** | 上表最后一行：`layui.min.js` 在 JScript 5.8 里**连解析都过不了**，这与我们自己的 JS 写不写 ES5 无关。真要用旧内核，得先换依赖库版本 |
| 那这条约定剩下什么价值？ | **源码风格自律 + 静态检查抓手**，以及「压缩链路不要把 ES5 写成 ES6」的护栏 | 收益见 1.2；违规的失败方式仍然是整文件挂掉，对自研代码是真实风险 |

> **因此写法上的边界是**：保持 ES5 **语法**（成本几乎为零，uglify 链路本来就按 ES5 跑），
> 但**不要为了旧引擎去削现代能力**（把 `Promise` / `fetch` / `querySelector` 一类浏览器接口
> 退回回调与老式写法）——那是纯增加成本、且换不来任何旧浏览器可用性的交易。
> 另注：`document.querySelectorAll` 在 IE8 就存在（只支持 CSS2.1 选择器子集），
> 它不是本条红线的约束对象，本红线只管**语法**，不管接口。

### 1.2 那还要不要守？——两个与新浏览器无关、但真实存在的收益

1. **违规的失败方式是整文件挂掉**，不是局部降级。一旦真的遇到旧内核环境（政企现场、
   嵌在旧宿主程序里的 WebView），JScript 编译期报错即中止，后面哪怕只有一行有问题也不会执行——
   一个尾逗号能让整个控制器 JS 失效，页面表现为「表格不渲染 / 按钮无响应」，
   而且报错**不带可定位的行号**。
2. `public/static/admin/js/**` 这些**业务控制器 JS 不经过压缩**（见
   [压缩构建](build.md) 第 2.3 节），源文件就是线上执行的文件，
   没有任何环节会替你顺手抹掉违规写法。

## 二、三类违规写法与改写

以下报错文案全部是**本机 JScript 5.8 实测输出**，不是推测。

### 2.1 尾逗号

**三种形态在 JScript 5.8 下的实测结果并不相同**（本机 `cscript` 与 `node`（V8）**两边对测**，不是推测）：

| 形态 | 样本 | JScript 5.8（旧引擎） | 现代引擎（V8） |
|---|---|---|---|
| 对象字面量尾逗号 | `var o = {a: 1,};` | ✗ `编译错误: 缺少标识符、字符串或数字`，`exit=1` | 合法，属性个数不变 |
| 函数调用实参尾逗号 | `f(1, 2,);` | ✗ `编译错误: 语法错误`（报在右括号行，列号指向 `)`），`exit=1` | 合法 |
| 数组字面量尾逗号 | `var a = [1, 2,];` | ⚠️ 不报语法错，但 `a.length === 3` | 合法，`a.length === 2`（规范值） |

拆开说：

- **只有「对象字面量」与「实参列表」两类是编译期致命**（旧引擎整文件中止，页面全挂）；
- **数组尾逗号不是语法错误，而是一处真实的跨引擎行为差异**：按规范（以及所有现代浏览器）
  尾部逗号**不产生元素**（`[1,2,].length === 2`），JScript 5.8 却把它当成一个空洞元素得到 `3`。
  中间省略的写法 `[1,,2]` 两边都是 `3`，可见差异只在最后那一个逗号上。
- 所以数组尾逗号该清的理由**不是**「它会挂页面」，而是「同一份代码在两种引擎下长度不同」——
  任何依赖 `.length` 的循环都可能多出一个 `undefined` 项。

> 本手册早期版本把这一条写成「不报错且长度与 ES5 一致」，那是**只跑了旧引擎、没跟现代引擎对测**
> 得出的错误结论，已于 2026-11-10 用 `node` 对测更正。
> 吸取的教训：**判兼容性必须两边都测，只测一边必然得出偏方向的结论。**

这条区分不是学术细节——CURD 生成器的 `cols: [[ … ]]` 最后一行天然带数组尾逗号
（[BuildCurd.php:1506](../../app/admin/command/Curd/BuildCurd.php#L1506) 追加的操作列以 `},` 结尾），
如果你以为「生成物里看到尾逗号就一定会挂页面」，就会把大量不致命的数组尾逗号当成故障去改。

> **本项目口径**：三类尾逗号**一律清掉**——前两类是硬要求，第三类是为了消除上述跨引擎差异，
> 也让机械检查不必区分（正则只能匹配「`,` 紧跟 `]`/`}`」，同时命中两类）。
> 判定「是否致命」以本手册第三节闸门实测为准。

ES5 起允许尾逗号，所以现代浏览器对三类形态**都不报错**——这正是它难被发现的原因。

> **反向不存在风险**：删尾逗号、把 `obj.switch` 改成 `obj["switch"]`，在现代浏览器里是
> **完全等价**的改写（实测 `o.switch === o["switch"]` 为 `true`；`JSON.stringify({a:1,b:2,})`
> 与不带逗号者一致）。**遵守这条红线不会让新浏览器出现任何行为差异。**

**改写**：删掉最后一个元素后面的逗号。

> **报错行号会偏后一行**（对象字面量形态）：JScript 把错误报在**闭合括号**所在行，而不是尾逗号所在行。
> 实测：`config-admin.js` 的尾逗号在 29 行，报错位置是 `ca.js(30, 5)`；
> `models.js` 尾逗号在 18 行，报错在 `models.js(19, 5)`。定位时按「报错行往上找第一个 `,`」即可。

### 2.2 保留字做属性名

JScript 5.8 是 ES3 引擎，ES3 里保留字**不能**出现在 `.` 后面，也**不能**不加引号做对象键名。实测：

```javascript
var o = {a: 1}; var v = o.switch;    // ✗ 编译错误: 缺少标识符      （(1, 27) 精确到列）
var o = {a: 1}; var v = o["switch"]; // ✓ 无报错
var o = {a: 1}; var v = "switch" in o; // ✓ 无报错
```

三种合法替代：

| 场景 | 违规写法 | 改写 |
|---|---|---|
| 读取属性 | `obj.class` / `obj.switch` | `obj["class"]` / `obj["switch"]` |
| 对象字面量键 | `class: 'x'` / `switch: function(){}` | `"class": 'x'` / `"switch": function(){}` |
| 传递「模板函数标识」 | —— | 很多场合内核同时接受**字符串**形式，见 2.4 |

高危保留字（实际项目里最容易撞上的）：
`class`、`switch`、`default`、`const`、`enum`、`export`、`extends`、`import`、`super`、
`catch`、`finally`、`await`、`yield`、`let`、`static`、`package`。

> jQuery 场景最常见的就是 `attr("class", ...)` 这种写法必须加引号，不要写成 `attr('class')` 的
> 点号近亲 `elem.class`。

### 2.3 ES6 语法

`let` / `const` / 箭头函数 / 模板字符串 / `class` / 解构 / 默认参数 —— 一律退回
`var` / `function` / 字符串拼接。JScript 5.8 的报错同样是「缺少标识符、字符串或数字」这类
**不带语义的**编译错误。

> 实测结论：`public/static/admin/js/**` 与 `public/static/fhx/**` 目前 **0 处 ES6 语法命中**
> （唯一一处反引号出现在注释里：[auth/group.js:35](../../public/static/admin/js/auth/group.js#L35)，注释不参与解析，安全）。
> 这一条是全项目守得最好的红线——因为 ESLint/编辑器的默认提示也能抓到它。

### 2.4 `templet: ea.table.switch` —— 本项目最集中的一类违规

先看内核自己怎么写（**全部是安全形式**）：

```javascript
// easy-admin.js:1056  定义处：加引号的键名
"switch": function (data) { ... }

// easy-admin.js:826-827  formatCols 的字符串分支：比较字符串，取属性用方括号
} else if (val.templet === 'ea.table.switch') {
    cols[i][index]['templet'] = this["switch"];

// easy-admin.js:843  函数引用分支：方括号取属性
if (val.templet === admin.table["switch"] && val.filter === undefined) {
```

也就是说，业务 JS 里的 `templet: ea.table.switch`（点号）虽然能用（现代浏览器允许），
但**同时违反 2.2**，而且是全项目数量最多的一类。两种改法都可行，任选其一：

```javascript
// 改法 A：点号换方括号（最小改动，语义完全不变）
{field: 'status', title: '状态', templet: ea.table["switch"]}

// 改法 B：换成字符串形式，走 easy-admin.js:826 的识别分支
{field: 'status', title: '状态', templet: 'ea.table.switch'}
```

在模板函数体内转调时同理：

```javascript
// 违规
return ea.table.switch(data, option);
// 改写
return ea.table["switch"](data, option);
```

> **两种形式的行为差异要留意**：改法 B 交给 `ea.table.formatCols()` 在运行时替换成函数，
> 只有经过 `formatCols` 处理的列才会生效；改法 A 是直接拿到函数引用，任何路径都成立。
> 不确定就选 **A**。详细列配置见 [Table 数据表格](../frontend/table.md)。
>
> **2026-11-10 起 CURD 生成器输出的就是改法 A**（见 5.4）；存量业务 JS 里的 15 处点号写法仍待清理（见 5.2）。

## 三、闸门：用 cscript 直接调 JScript 5.8

### 3.1 先说现状：`es5check.js` **不在这个仓库里**

历史上两处文档都指挥你去跑一个不存在的脚本，**这两处指引已于 2026-11-10 改成本节的 cscript 三步法**：

| 引用点 | 原内容 | 实际状态 |
|---|---|---|
| [Min.php:131](../../app/admin/command/Min.php#L131) 注释 | 原写「语法层用 `.tmp_verify/es5check.js` 验证」 | 文件不存在；注释已改指向本篇第三节，并明写「不要再按那条命令执行」 |
| [WIKI.md 第十五节](../../WIKI.md) | 原 `cscript //nologo //E:JScript .tmp_verify\es5check.js xxx.js` | 直接跑会报「找不到脚本」；该段已换成 3.2 的三步法 |
| `.tmp_verify/` 目录本身 | —— | **不存在**（全盘含隐藏项检索 `es5check*` 命中 0），且仓库根目录不是版本库，无从回退 |

结论：**直接照下面这套不依赖任何外部文件的做法走**——它做的正是原闸门做的事，
而且本手册编写时已逐条跑通。

### 3.2 三步闸门（PowerShell，可直接复制）

```powershell
# ① 转 UTF-16LE 副本：必须用 .NET API 显式指定两边编码
$src  = "public\static\config-admin.js"
$dst  = "runtime\temp\es5.js"
$utf8 = New-Object System.Text.UTF8Encoding($false)
[IO.File]::WriteAllText("$PWD\$dst", [IO.File]::ReadAllText("$PWD\$src", $utf8), [Text.Encoding]::Unicode)

# ② 交给 JScript 5.8 编译并执行
cscript //nologo //E:JScript $dst

# ③ 判读输出（见 3.3），确认后删除副本
Remove-Item $dst
```

> **编码这一脚最容易踩**。PowerShell 5.1 的 `Get-Content -Raw x.js | Set-Content -Encoding Unicode y.js`
> **不能**用来做这一步：管道入口已按系统 ANSI（GBK）解码 UTF-8 源文件，中文变成乱码后再写 UTF-16，
> 奇数字节会吞掉收尾引号，报出**假**的「未结束的字符串常量」。
> 本手册编写时实测踩过：`fhx-ui.js` 用管道法转码后报 `ok.js(226, 48) 未结束的字符串常量`，
> 改用上面的 `[IO.File]` 显式编码后同一文件干净通过。
> 这正是 [WIKI.md 第十五节](../../WIKI.md) 要求「先转 UTF-16LE」的同一个原理的上半段。

### 3.3 判读规则（实测）

| cscript 输出 | 退出码 | 结论 |
|---|---|---|
| `xxx.js(行, 列) Microsoft JScript 编译错误: …` | `1` | ❌ **语法违规**，行列号可信 |
| `xxx.js(行, 列) Microsoft JScript 运行时错误: 'window' 未定义` 等 | `0` | ✅ 语法通过（能跑到执行期，说明解析全过了） |
| 无任何输出 | `0` | ✅ 语法通过 |

> **判据是「编译错误」这四个字，不是退出码**。运行时错误（缺少 `define` / `window` / `require` 是必然的，
> 因为 cscript 里没有浏览器环境）退出码同样是 `0`，但内容里带着红色报错——只看 `$LASTEXITCODE` 会误判方向，
> 只看有没有输出也会误判。
> 实测样例：`fhx-ui.js` → `运行时错误: 'window' 未定义`，`exit=0` ⇒ 判 PASS。

还有一条必须知道的限制：**cscript 一次只报第一个编译错误**，编译中止后不再继续。
所以闸门是「修一处、跑一次」的循环，不是一次列出全部问题；批量定位请配合第四节的正则扫描。

### 3.4 实测记录（本手册编写时，同一台机器同一引擎）

| 目标 | cscript 输出 | 对应真实违规 |
|---|---|---|
| `config-admin.js` | `ca.js(30, 5) 编译错误: 缺少标识符、字符串或数字` | [29 行](../../public/static/config-admin.js#L29) `"qrcode": [...],` 尾逗号（报在 30 行的 `},`） |
| `admin/js/auth/role.js` | `role.js(12, 5) 编译错误: 缺少标识符、字符串或数字` | [11 行](../../public/static/admin/js/auth/role.js#L11) `modify_url: '…',` 尾逗号 |
| `admin/js/system/models.js` | `models.js(19, 5) 编译错误: 缺少标识符、字符串或数字` | [18 行](../../public/static/admin/js/system/models.js#L18) 尾逗号 |
| `fhx/fhx-ui.js` | `fhx-ui.js(58, 1) 运行时错误: 'window' 未定义`（`exit=0`） | 无语法违规 ⇒ PASS |
| 合成样本 `o.switch` | `(1, 27) 编译错误: 缺少标识符` | 保留字点号访问 |
| `admin/js/admin.js` | `admin.js(12, 5) 编译错误: 缺少标识符、字符串或数字`（2026-11-15 实测；清掉后 `exit=0` 无编译错误） | 11 行 `modify_url: '',` 对象尾逗号（报在 12 行的 `};`）；同类另有 27 行对象尾逗号与 `class:` 未加引号 |
| `admin/js/auth/rule.js` | 无输出（`exit=0`）（2026-11-15 实测） | 菜单规则页新建脚本，按 ES5 书写 ⇒ PASS |
| 合成样本 `o["switch"]` / `"switch" in o` | 无输出（`exit=0`） | 合法 |
| 合成样本 `var a = [1, 2,];` | `len=3`（`exit=0`） | **数组尾逗号不报语法错**，但长度与 V8（`len=2`）不同 ⇒ 见 2.1 |
| 合成样本 `f(1, 2,);` | `(2, 29) 编译错误: 语法错误` | 实参列表尾逗号，**致命** |
| CURD 生成物模拟（改后模板） | `运行时错误: 缺少对象`（`exit=0`） | 语法层通过 ⇒ 见 5.4 |

注意 `role.js` 那一条：它**同时**有尾逗号（11 行）和 `ea.table.switch`（24 行），
但闸门只报了 12 行——修掉尾逗号再跑，才会暴露 24 行的问题。这就是「整文件编译中止」的具体样子。

### 3.5 批量跑（附两个实测踩过的坑）

一个文件一个文件手敲太慢，写成循环脚本时会被两个问题坑到**全部误判为通过**：

1. **`powershell -File gate.ps1` 读不懂无 BOM 的 UTF-8 脚本**：PowerShell 5.1 会按系统 ANSI（GBK）
   解析脚本里的中文字面量，`-match '编译错误'` 永远不成立，于是一批全报 PASS。
   做法：要么把脚本存为**带 BOM 的 UTF-8 / UTF-16**，要么根本不写中文——用码点拼关键词：
   `$kw = [string][char]0x7F16 + [char]0x8BD1 + [char]0x9519 + [char]0x8BEF`，再用 `$out.IndexOf($kw)` 判定。
2. **`cscript` 的报错走 stderr，直接重定向会被吞**：`& cscript … 2>&1 | Out-String` 与
   `$(cscript … 2>&1)` 都可能拿到空串（同样是全 PASS 的假象）。改经 `cmd` 兜住：
   `$out = cmd /c "cscript //nologo //E:JScript `"$tmp`" 2>&1" | Out-String`。

另外，枚举文件建议用 `[IO.Directory]::GetFiles($dir,'*.js','AllDirectories')`；
`Get-ChildItem -Recurse -Filter *.js -File` 在某些版本的管道组合下会漏目。

> **无论怎么写，都要先拿一个已知不过的文件（如 `auth/role.js`）跑一遍做正例对照**，
> 确认脚本真的能报 FAIL，再相信批量结果。本手册 5.1 的「21 个文件 / 11 不过」就是按这条路跑出来的。

## 四、不装任何东西的快速自查

三个判据互补：**正则扫描列全量（有假阳性）→ cscript 逐文件判决（无假阳性但只报首个错）**。

### 4.1 尾逗号候选（node 一行式，输出行号）

```bash
node -e "var s=require('fs').readFileSync(process.argv[1],'utf8');var m,r=/,[ \t]*(?:(?:\/\/[^\n]*)?\r?\n[ \t]*)*[ \t]*[\]}]/g;while(m=r.exec(s))console.log(s.slice(0,m.index).split(/\r?\n/).length)" public/static/admin/js/auth/role.js
```

它是**纯文本启发式**：跨行、中间夹注释的尾逗号都能命中，但也会把注释里 / 字符串里的
`…,\n}` 当成命中，所以输出叫「候选」，最终以 cscript 判决为准。

批量扫目录（跳过 `.min`）时把 `readFileSync` 换成递归遍历即可；本文第五节的存量就是这么来的。

### 4.2 保留字点号访问（ripgrep）

```bash
rg -n --glob "!*.min.js" "\.(class|switch|const|enum|export|extends|import|super|catch|finally|await|yield|static|let|package|default)\b" public/static/admin/js public/static/fhx
```

已知假阳性两类，看到先排除：注释里的（如 `// … ea.table.switch …`）、字符串字面量里的
（如内核 [easy-admin.js:826](../../public/static/plugs/easy-admin/easy-admin.js#L826) 的 `'ea.table.switch'`）。

### 4.3 对象字面量里的裸保留字键

```bash
rg -n --glob "!*.min.js" "^\s*(class|switch|default|const|enum|export|extends|import|super|catch|finally|await|yield|static|let)\s*:" public/static/admin/js public/static/fhx
```

### 4.4 ES6 语法

```bash
rg -n --glob "!*.min.js" "\b(let|const)\s+[A-Za-z_$]|=>|\bclass\s+[A-Za-z_$][A-Za-z0-9_$]*\s*\{" public/static/admin/js public/static/fhx
```

> 反引号（模板字符串）不好直接写进命令行，用字符类绕开：
> `rg -n --glob "!*.min.js" "[\x60]" 目标目录`，再人工确认命中处是否在注释里。

## 五、当前存量（2026-11-09 正则首测，2026-11-10 补 cscript 闸门实测与致命性拆分，2026-11-15 复核业务控制器 JS 一侧）

### 5.1 尾逗号候选

`public/static` 下非 `.min` 的 JS 共命中 **70 个文件 / 289 处候选**，绝大多数在第三方库源码里
（`ueditor/third-party/**`、`art-template/test/**`、`webuploader.*.js` 等非线上引用文件）。
**按处置优先级分类如下。**

> **先分清「致命」与「无害」**。上表的 289 是**候选**（正则只匹配「行尾逗号 + 随后是闭合符」）。
> 按下一非空行的闭合符细分（同一批目录，共 248 个 `.js`）：
>
> | 紧随的闭合符 | 形态 | 处数 | 按 2.1 实测结论 |
> |---|---|---|---|
> | `}` | 对象字面量 | **105** | ✗ 编译期中止，**真违规** |
> | `]` | 数组字面量 | **8** | ⚠️ 不报语法错，**不致命**，但 `length` 与旧引擎不同（见 2.1） |
> | `)` | 实参列表 | **0** | —— |
>
> 所以真正会挂页面的只有 **105 处**，其中**业务控制器 JS 43 处 + `config-admin.js` 2 处**；
> 其余在 layuimini（22）与第三方库源码（38，不管）。
>
> 上面这组数字是 **2026-11-09 全量扫描值**，本次未重算。变动在业务 JS 一侧：2026-11-15 清掉
> `admin/js/auth.js` 的 3 处候选（随员工管理归位重写该文件，原 11 / 27 / 227 行）后，A 表从 13 个文件 / 54 处降为 12 个 / 51 处；
> 同日稍后菜单规则页归位，`auth.js` 再被重写成空模块、新增 `admin/js/auth/rule.js`，两者都过闸门且无尾逗号 / 裸保留字；当天再往后 `auth.js` 随 `Auth` 控制器一起删除；
> 同日 `admin/js/auth/group.js` 清掉 7 处对象尾逗号与 4 处 `class:` 裸键后过闸门，A 表已去掉该行（12 个文件 / 51 处 → 11 个文件 / 44 处）；
> 2026-11-30 `admin/js/module.js` 随旧建模页面（`Module` / `Field` 控制器与其模板）一并删除，A 表再去掉一行（11 个文件 / 44 处 → 10 个文件 / 39 处）；
> `105` / `43` 这两个总数仍含被清掉的那几处，下次全量扫描时一并重算。

**A. 业务控制器 JS —— 不经压缩，源文件即线上文件（10 个文件 / 39 处）**

| 文件 | 行数 | 候选尾逗号所在行 |
|---|---|---|
| `admin/js/system/models.js` | 9 | 18, 36, 48, 64, 72, 80, 81, 87, 116 |
| `admin/js/addon.js` | 6 | 78, 112, 200, 221, 253, 281 |
| `admin/js/admin/log.js` | 4 | 11, 33, 34, 49 |
| `admin/js/auth/role.js` | 3 | 11, 27, 48 |
| `admin/js/login/log.js` | 3 | 11, 47, 65 |
| `admin/js/system/config.js` | 3 | 10, 41, 84 |
| `admin/js/system/config_group.js` | 3 | 11, 27, 45 |
| `admin/js/index.js` | 2 | 14, 29 |
| `admin/js/system/fields.js` | 2 | 25, 148 |
| `admin/js/system/uploadfile.js` | 2 | 11, 30 |

路径均相对 `public/static/`。**6 个文件的第一处命中在 10~11 行**（按上表数得出来），那是 `var init = {…};` 的最后一项
——见 5.4，这不是巧合。

**B. 在 `php think min` 清单内（改了必须重压，产物才生效）**

| 文件 | 候选数 |
|---|---|
| `plugs/lay-module/layuimini/miniTheme.js` | 13 |
| `ueditor/ueditor.all.js` | 10 |
| `plugs/lay-module/layuimini/miniTab.js` | 6 |
| `plugs/lay-module/layuimini/miniMenu.js` | 3 |
| `config-admin.js` | 2（29、39 行，**已 cscript 判决确认**） |
| `plugs/lay-module/layuimini/miniAdmin.js` | 1 |
| `plugs/webupload/layWebupload.js` | 1 |

清单里干净的文件：`easy-admin.js`、`selectpage.js`、`echarts-theme.js`、`xm-select.js`、
`treetable.js`、`tableSelect.js`、`iconPickerFa.js`、`autocomplete.js`、`fhx-ui.js`（均 0 命中）。

**C. 第三方库源码**（`plugs/layui-v2.9/modules/*`、`plugs/city-picker/citypicker.js`、
`plugs/art-template/**`、`plugs/webupload/uploader/*`、`plugs/xm-select/static/*`、
`static/js/*`、`ueditor/**` 等）——**不要在它们身上花时间**：要么线上加载的是库自带的 `.min`，
要么根本不被引用；改这些文件违反「修改 `public/static/plugs/` 下第三方库前先确认无封装层替代方案」的约定。

**闸门实测判定（一等 JS 全量 21 个文件：`admin/js/**` 18 + `fhx/**` 2 + `config-admin.js`）**

正则只是初筛，真正的结论要看 cscript。按第三节流程逐个跑一遍，结果是 **11 个不过 / 10 个通过**（原为 13/10：`auth/group.js` 已清尾逗号转通过，`auth.js` 已随 `Auth` 控制器删除，`module.js` 已随旧建模页面删除）：

| 不过的文件（相对 `public/static/`） | cscript 报的第一个错 |
|---|---|
| `admin/js/addon.js` | `(79, 5)` 缺少标识符、字符串或数字 |
| `admin/js/admin/log.js` | `(12, 5)` 同上 |
| `admin/js/auth/role.js` | `(12, 5)` 同上 |
| `admin/js/index.js` | `(15, 13)` 同上 |
| `admin/js/login/log.js` | `(12, 5)` 同上 |
| `admin/js/system/config.js` | `(11, 5)` 同上 |
| `admin/js/system/config_group.js` | `(12, 5)` 同上 |
| `admin/js/system/fields.js` | `(26, 5)` 同上 |
| `admin/js/system/models.js` | `(19, 5)` 同上 |
| `admin/js/system/uploadfile.js` | `(12, 5)` 同上 |
| `config-admin.js` | `(30, 5)` 同上 |

通过的是 `admin/js/` 里的 `admin.js` / `auth/group.js` / `common.js` / `html5.js` / `login.js` / `navbar.js` / `rAF.js` / `tab.js`
与 `fhx/fhx-ui.js`、`fhx/fhx-ui.min.js`（共 10 个；`auth.js` 已删除，名额由转通过的 `auth/group.js` 补上）。

> 记住一个文件只报**第一个**错：上表的行号是「改完这一个才会暴露下一个」的起点，不是违规总数。
> 多个文件的第一错集中在 `(11~12, 5)` —— 即 `var init = {…}` 的尾逗号，正是 5.4 的生成器遗留。

### 5.2 保留字点号访问：14 处生效违规

全部是 `ea.table.switch`，全部在**不压缩**的业务控制器 JS 里：

| 文件（相对 `public/static/`） | 行号 | 形态 |
|---|---|---|
| `admin/js/system/fields.js` | 44, 51, 57, 64, 71, 83, 93, 99 | `return ea.table.switch(data, option);` |
| `admin/js/system/models.js` | 49, 50 | `templet: ea.table.switch` |
| `admin/js/addon.js` | 122 | `return ea.table.switch(data);` |
| `admin/js/auth/role.js` | 24 | `templet: ea.table.switch` |
| `admin/js/system/config.js` | 35 | `return ea.table.switch(res);` |
| `admin/js/system/config_group.js` | 25 | `templet: ea.table.switch` |

另有 **2 处假阳性**不要改：[auth/group.js:42](../../public/static/admin/js/auth/group.js#L42) 在 `//` 注释里、
[easy-admin.js:826](../../public/static/plugs/easy-admin/easy-admin.js#L826) 是字符串常量。

内核自身（`easy-admin.js`）**一处违规都没有**，全用 `"switch":` / `this["switch"]` / `admin.table["switch"]`
的安全写法——违规集中在业务侧调用方。

### 5.3 ES6 语法：0 处

`admin/js/**` 与 `fhx/**` 全量扫描，`let` / `const` / `=>` / `class X {` 均 0 命中；
反引号唯一命中在注释（[auth/group.js:35](../../public/static/admin/js/auth/group.js#L35)）。

### 5.4 违规是从哪里来的：CURD 生成模板（已于 2026-11-10 修复）

这一节决定了「修完会不会再长回来」。生成器自己就在产违规代码，**三处源头已改完**：

| 源头 | 位置 | 改前产出 | 现状 |
|---|---|---|---|
| JS 模板 | [templates/static/js.code:11](../../app/admin/command/Curd/templates/static/js.code#L11) | `modify_url: '…',` 紧跟 `};` ⇒ 每个生成文件 1 处尾逗号 | 已删逗号 |
| JS 模板 | [templates/static/js.code:41](../../app/admin/command/Curd/templates/static/js.code#L41) | `edit` 方法后的 `},` 紧跟 `};` ⇒ 第 2 处尾逗号 | 已删逗号 |
| 列生成 | [BuildCurd.php:1455 / 1457 / 1460](../../app/admin/command/Curd/BuildCurd.php#L1455-L1460) | `templet: ea.table.switch` ⇒ 每个开关字段 1 处保留字点号 | 已改为方括号形式 |

**验证方式**（不碰真实表，不写任何项目文件）：用一个临时脚本复刻 `renderJs()` 的列拼接逻辑
（每行 `formatColsRow("{$templateValue},\r")`，末尾追加操作列），把改后的 `js.code` 渲染成一份
「假想生成物」，再走第三节的 cscript 闸门：

| 样本 | 结果 |
|---|---|
| 改后生成物 | `运行时错误: 缺少对象`（`define` 未定义）、`exit=0` ⇒ **语法层通过** |
| 同一份内容把方括号形式还原成点号形式 | `(25, 113) 编译错误: 缺少标识符`、`exit=1` ⇒ **确认修改确实有效** |

两个补充结论：

1. `formatColsRow()`（[BuildCurd.php:1620-1623](../../app/admin/command/Curd/BuildCurd.php#L1620-L1623)）**只加缩进，
   不会去掉最后一行的逗号**，所以 `cols: [[ … ]],` 的最后一行永远带尾逗号。但那是**数组**尾逗号，
   按 2.1 实测不致命（生成物整体闸门也因此能过），**无需改** 1506 行。
   真要改干净也可以，但请把它归到「消除跨引擎 `length` 差异」而不是「修 bug」。
2. `ea.table.image` / `.url` / `.text` / `.tool` / `.datetime` 都不是保留字，
   **只有 `.switch` 需要改**；生成物里的方括号写法在 `define(['jquery','easy-admin'], …)`
   回调里执行，那会儿内核已加载，能正常拿到函数。

> 改的是**模板与生成器**，所以只影响**后续** `php think curd` / `php think menu` 的输出；
> **已生成的文件不会自动回改**（5.1 A 表里那 13 个文件依旧带着历史违规）。
> 同理，如果你手工改过生成的 JS，本次修复不会覆盖你的改动。

### 5.5 源违规 ≠ 产物违规（但别指望这层保护）

对 6 个 `.min` 产物跑同一套扫描：`config-admin.min.js`、`easy-admin.min.js`、
`miniTheme.min.js`、`miniTab.min.js`、`layWebupload.min.js`、`fhx-ui.min.js` ——
**尾逗号候选全部为 0**，而它们对应的源文件合计有 20+ 处。原因很朴素：
uglify 从 AST 重新打印代码，不会在最后一个属性后面补逗号。

两个不能依赖它的理由：

1. `public/static/admin/js/**` **不在压缩清单里**（5.1 A 表 + 5.2 的 15 处全在这里），
   没有任何环节会替它们「洗白」；
2. 压缩参数只保 `keep_quoted_props`（保住源码里**已有**的引号属性），
   **不会**把 `obj.switch` 变安全——它压根不产生方括号访问。
   完整参数说明见 [压缩构建](build.md) 第 1.2 节。

### 5.6 要不要现在清？——按「新浏览器优先」口径给结论

已确认的口径（见 1.1）：**新浏览器必须可用是硬验收，PC 端旧内核只是尽量兼容**。
按这个口径，下面三档都不存在「守了红线就害了新浏览器」的风险——两边对测已证明这些改写是等价的。

| 前提 | 建议动作 |
|---|---|
| 旧内核彻底不管（符合当前口径的默认选择） | ✅ **文档口径已同步（2026-11-10）**：[WIKI.md 第十五节](../../WIKI.md) 已从「es5check 必过」降级为「建议检查，不是必过闸门」并补上优先级口径；[Min.php:131](../../app/admin/command/Min.php#L131) 指向不存在脚本的注释已改指向本篇第三节。存量可以不动——`layui.min.js` 已经先把旧内核堵死了，清与不清都不可能在旧内核跑起来。`keep_quoted_props` / `arrows=false` 保留（成本为零、对新浏览器无影响） |
| 想恢复闸门（为了旧 WebView 环境兼容下限） | 生成器源头已修（见 5.4），**增量已止住** → 再把 5.2 的 15 处机械替换成方括号形式 → 最后按 5.1 A 表逐文件删**对象**尾逗号；**每改一个文件跑一次 cscript**，直到输出变成「运行时错误」。注意：这只能保证**自研 JS** 语法干净，**不代表后台能在 IE8 打开** |
| 只想要「不再变差」 | ✅ **已完成**（2026-11-10）：只改生成器（`js.code` 两行 + `BuildCurd.php` 三行），存量维持现状，新代码从此干净 |

> **无论选哪一档，都不得做的事**：为了「兼容」把现代浏览器接口（`Promise` / `fetch` 等）
> 退回老式写法。那不会让旧浏览器能用（卡在依赖库的 ES6 上），只会让新浏览器代码变差。

## 六、提交前检查清单

- [ ] **验收以现代浏览器（Chrome / Edge）为准**：下面的约定不得以牺牲现代接口为代价。
- [ ] 新写/改动的 JS 里没有**对象字面量**尾逗号（数组尾逗号实测不致命，但存在跨引擎 `length` 差异，一并清掉为好）—— CURD 生成器的源头已于 2026-11-10 修复，见 5.4；历史生成的文件仍带，需手工确认。
- [ ] 没有 `obj.class` / `obj.switch` 这类保留字点号访问；`templet` 用 `ea.table["switch"]`（推荐）或字符串 `'ea.table.switch'`。
- [ ] 没有 `let` / `const` / 箭头函数 / 模板字符串 / `class`。
- [ ] 动态取属性名的地方用 `obj[key]`，不要用 `eval` 拼点号。
- [ ] 动过 `public/static/plugs/**` 或 `config-admin.js`（16 JS / 5 CSS 清单内）：开发机重跑 `php think min -r all`，
      并确认 `uglifyjs` 带 `--compress arrows=false` 与 `-O keep_quoted_props`（[Min.php:130-134](../../app/admin/command/Min.php#L130-L134) 已内置，**不要删**）。
- [ ] 改过的**每个** JS 文件都单独跑过一次第三节闸门，判读结果是「无输出」或「运行时错误」（不是「编译错误」）。
- [ ] 浏览器控制台**不能**当作本红线的验证手段：它跑的是现代引擎，ES5/ES6 混写一律不报错。
- [ ] 若修改了 CURD 模板：同步更新 [CURD 命令大全](../curd/command.md) 里的生成示例。
