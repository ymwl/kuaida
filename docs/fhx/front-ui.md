# 前台声明式渲染 fhx.listen()

> 事实来源：[public/static/fhx/fhx-ui.js](../../public/static/fhx/fhx-ui.js)（内核，1010 行，`VERSION='1.2.0'`）、
> [public/static/fhx/fhx-ui.min.js](../../public/static/fhx/fhx-ui.min.js)（页面实际引用的产物）、
> [app/admin/command/Min.php](../../app/admin/command/Min.php)、
> [WIKI.md 的「前台渲染」章](../../WIKI.md)

`fhx.listen()` 是后台 `ea.listen()` 的**前台同构版**：页面只引一行脚本，控件全靠 HTML 属性声明，
调用后自动扫描 DOM 并**按需异步加载**第三方库完成渲染。
属性名与后台保持一致——后台会写的 `data-date` / `data-toggle` / `data-upload`，前台直接照抄即可。

## 一、三要素与边界

| 认识 | 结论 |
|---|---|
| 统一挂载 | `<script src="__MY_PUBLIC__/static/fhx/fhx-ui.min.js"></script>` 一行（引 **min**，不是源码） |
| 声明式书写 | 只认属性，不认类名；属性表见第三节 |
| 按需加载 | `fhx.listen()` 才去探测/加载 layui、xm-select、citypicker、webuploader、jQuery |
| 无 PHP 侧资源声明 | **不存在** `fhx_assets([...])` 这类写法；渲染体系是纯 JS/CSS 交付物 |
| 适用范围 | 前台页面（`app/index`）、插件 H5 页、嵌入脚本；**不依赖插件框架**，任何模块平等引用 |
| 与后台的关系 | 后台继续用 `ea.listen()`（`easy-admin.js`）；两者属性同名同义，但**实现是两份代码**，改一边不会同步另一边 |

> **现状怎么查（本册不留快照）**：`fhx-ui.js` 是否已被页面引用、`addons/` 下此刻有哪些插件包，都随安装 / 卸载随时变化，**一律现场扫**：
> 在仓库根检索 `fhx-ui` 看宿主模板（`app/index/view/**`、`app/admin/view/**`）引了没有，插件侧先扫 `addons/*/info.json`；
> 判本地有没有包看 `ymwl_addon.version` 是否非空，判装没装看 `ymwl_addon.install`（安装完成写 1），`status` 只表示启用 / 停用、**不能当安装判据**。
> 它的主要消费者是带前台页面的业务插件（H5 填表页、嵌入脚本这类页面由插件自己携带，路径与接入方式看该插件目录的 `README.md`）；
> 插件包不在磁盘上时，**内核可用但仓库里没有现成例子**，接入要自己写页面。

## 二、引入：路径推导与三个可覆盖点

内核不需要你告诉它库在哪，全部从**自身脚本 URL 反推**（[66-79 行](../../public/static/fhx/fhx-ui.js#L66-L79)）：

```text
BASE  = 本脚本所在目录（.../static/fhx/）
LIB   = BASE 命中 /fhx/ 时替换为 /static/plugs/   ← 第三方库根
PUBLIC_ORIGIN = BASE 去掉 /static/fhx/ 的剩余部分  ← 用来补 /upload/... 这类站点绝对路径
```

三个覆盖点，优先级 **配置 > 脚本属性 > 自动推导**：

| 想改什么 | 写法 |
|---|---|
| 库前缀（换 CDN / 换目录） | `<script src=… data-libs="/static/plugs/">` 或 `window.FHX_CONFIG = {libs:'/static/plugs/'}` |
| 语言（日期/文案） | `FHX_CONFIG.lang = 'en-us'`（`laydate` 走 `lang:'en'`，其余 `cn`，见 [327 行](../../public/static/fhx/fhx-ui.js#L327)） |
| 脚本目录不在 `/static/fhx/` | `FHX_CONFIG.base = '/your/path/'` |

`FHX_CONFIG` 的完整可用键（[39-41 行](../../public/static/fhx/fhx-ui.js#L39-L41)）：

```text
libs / lang / base
upload_exts          后缀白名单缺省表
upload_max_size_mb   单文件上限缺省值（MB）
upload_num_limit     队列文件数上限（代码兜底 200）
upload_chunk_size    分片阈值（字节，兜底 2097152 = 2MB）
upload_icon_base     预览图标目录（兜底把 LIB 的 /plugs/ 换成 /admin/images/upload-icons/）
notify               提示出口函数（缺省只 console.warn，页面可接自己的 toast）
```

`FHX_CONFIG` **必须在引脚本之前**赋值（内核在 IIFE 顶部一次性读取，见 [65 行](../../public/static/fhx/fhx-ui.js#L65)）。

### 自动初始化

给脚本标签加 `data-auto`，DOM 就绪后自动跑一次 `fhx.listen()`（[1005-1008 行](../../public/static/fhx/fhx-ui.js#L1005-L1008)）：

```html
<script src="/static/fhx/fhx-ui.min.js" data-auto></script>
```

不加就自己调：

```js
fhx.listen();                    // 整页
fhx.listen(document.getElementById('form-box'));   // 只渲染某容器
fhx.reload(box);                 // 动态插入 DOM 后重扫（listen 别名）
```

## 三、五个控件的声明属性

| 控件 | 触发属性 | 可选属性 |
|---|---|---|
| 下拉 | `data-toggle="select"`（原生 `select` 被重建为 xm-select） | `data-search="0"` 关搜索 |
| 日期时间 | `data-date="yyyy-MM-dd"`（值即 `format`） | `data-date-type="date\|datetime\|year\|month\|time"`（缺省 `datetime`）、`data-date-range="-"`（`false` 关闭）、`data-date-min` |
| 评分 | `data-toggle="rate"` + `data-field="同容器 hidden 的 name"` | `lay-options="{length:5,text:false,half:false,theme:'#FFB800'}"` |
| 省市区 | `data-toggle="city-picker"` | `data-level="district"`（缺省 district）、`data-simple="0"` |
| 上传 | `data-upload="字段 name"` | `data-upload-url`（**必填**）、`data-upload-exts`、`data-upload-number="one\|more"`、`data-upload-sign="\|"`、`data-upload-icon="file"`、`data-upload-size="10"`、`data-upload-field`、`data-upload-type`、`data-upload-check-url` / `data-upload-merge-url` |

与后台的对应关系和差异，逐项见 [上传组件](../frontend/upload.md)、[时间控件](../frontend/date.md)、
[Form 表单](../frontend/form.md)；**评分的 `rate` 前台是 `div[data-toggle=rate]` + hidden 回写**，
和 `FieldRenderService` 给后台生成的结构一致（见 [自定义字段渲染](fields.md)）。

## 四、渲染顺序为什么长这样

`fhx.listen()` 是**回调式串行**（[966-977 行](../../public/static/fhx/fhx-ui.js#L966-L977)）：

```text
renderSelects  → renderDates → renderRates → renderCityPicker → renderUploads
（xm-select）    （laydate）   （layui rate）  （citypicker）     （webuploader）
```

顺序是刻意排的：

1. **先 xm-select**：`xm-select.min.js` 的 UMD 包装在「页面已有 layui」时会走 `layui.define` 分支注册，
   此时 `window.xmSelect` 不一定出现，内核做了回捞（[186-188 行](../../public/static/fhx/fhx-ui.js#L186-L188)）——
   先跑它可避开这种分支差异。
2. **再 layui**：后面三类都靠 layui 模块系统。
3. **citypicker 之后 jQuery 已就绪**：`ensureJquery()` 优先复用 **layui 内置的 jQuery 1.12**，
   其次页面上的 `window.jQuery`，都没有才加载 `jquery-3.4.1`（[194-200 行](../../public/static/fhx/fhx-ui.js#L194-L200)）。
4. **uploads 收尾**：webuploader 的 jQuery 依赖复用同一份。

`citypicker` 本身是 layui 模块（`layui.define(['jquery'], …)`）；页面没有 layui 时内核会临时装一个
`window.layui = {jquery, define}` **垫片**把工厂函数直接执行（[206-213 行](../../public/static/fhx/fhx-ui.js#L206-L213)）。
**别在自己的代码里假设 `window.layui` 是官方对象**，它可能是垫片。


## 五、对外 API 与统一取值

内核只挂四个成员（[955-1003 行](../../public/static/fhx/fhx-ui.js#L955-L1003)）：

| 成员 | 作用 |
|---|---|
| `fhx.listen(root?)` | 扫描并渲染（串行回调，见第四节） |
| `fhx.reload(root?)` | `listen` 别名，语义化用于「动态插 DOM 后重扫」 |
| `fhx.value(el)` | **统一读值**：`xm-select` 优先取组件值（多选拼成逗号串），`rate` 取回写值，其余取原生 `value` |
| `fhx.version` | 内核版本（当前 `1.2.0`） |

提交表单时**不要自己判断元素类型取值**，一律 `fhx.value(el)`：

```js
var score = fhx.value(document.querySelector('[data-toggle="rate"]'));   // 取 hidden 回写值
var tags  = fhx.value(document.querySelector('[data-toggle="select"]')); // 多选 → "1,2,3"
```

> 没有 `fhx.config` 之外的内部方法对外暴露，`window.fhx` 就是全部接口。
> 想加载库、想重渲染都走 `listen/reload`，**不要自己 `require` 插件或 `loadStyle`**
> （这条与后台规范一致，见 [前端必看基础信息](../frontend/basics.md)）。

## 六、每个控件都有降级（这是硬性设计）

内核的原则是「**渲染失败也要让页面可用**」，四类降级各有写法：

| 控件 | 降级动作 | 位置 |
|---|---|---|
| 日期 | `removeAttribute('readonly')` + 按 `data-date-type` 填示例 placeholder（可手填） | [344-355 行](../../public/static/fhx/fhx-ui.js#L344-L355) |
| 评分 | 把 `div` 整个换成 `<input type=number min=1 max=length>`，**保留 `data-toggle`/`data-field`/`data-required`**，页面原有取值校验逻辑不用改 | [411-429 行](../../public/static/fhx/fhx-ui.js#L411-L429) |
| 省市区 | 放开只读 + placeholder「请输入省/市/区」 | [463-467 行](../../public/static/fhx/fhx-ui.js#L463-L467) |
| 上传 | 元素原样保留，加 `fhx-upload-disabled` 类（页面可自接原生 `input[type=file]` 兜底） | [923-926 行](../../public/static/fhx/fhx-ui.js#L923-L926) |
| 下拉 | 加载失败**什么都不动**，保留原生 `select`（只 `warn`） | [224-229 行](../../public/static/fhx/fhx-ui.js#L224-L229) |

两条排障要点：

1. **日期渲染有 8 秒兜底超时**（[302 行](../../public/static/fhx/fhx-ui.js#L302)）：
   `layui.use('laydate')` 的回调若不触发（模块缺失很常见），到点自动降级并放行后续控件，
   所以「日期变成手填」不一定是你写错了，先 `console` 里找 `[fhx-ui]` 前缀的警告。
2. **降级与已渲染互斥**：所有降级函数开头都判 `isMarked(el)`（`data-fhx-on="1"`，
   [112-113 行](../../public/static/fhx/fhx-ui.js#L112-L113)），已经渲染成功的元素**不会被降级覆盖**；
   反过来，你自己重渲染前先清掉这个标记，否则 `listen()` 会跳过它。

提示统一出口是 `notify()`：优先 `FHX_CONFIG.notify(msg)`，异常被吞掉后回落 `console.warn('[fhx-ui] …')`
（[481-486 行](../../public/static/fhx/fhx-ui.js#L481-L486)）。**没配 `notify` 时用户什么都看不见**，
接入 H5 页务必配一个 toast。

## 七、上传：属性、默认值与分片协议

### 7.1 必填与默认

`data-upload`（字段 name）与 `data-upload-url`（接收端点）**缺一就不渲染**，
内核 `warn` 后直接 `mark`（[789-794 行](../../public/static/fhx/fhx-ui.js#L789-L794)）。

| 项 | 声明属性 | 缺省值（代码实测） |
|---|---|---|
| 后缀白名单 | `data-upload-exts` | `CFG.upload_exts`，否则 `doc,docx,pdf,xls,xlsx,ppt,pptx,gif,jpg,jpeg,bmp,png,rar,zip` |
| 单文件上限 | `data-upload-size`（MB） | `CFG.upload_max_size_mb`，否则 **2048MB（兜底极大，实际靠服务端拦）** |
| 队列文件数 | —（仅配置） | `CFG.upload_num_limit`，否则 200 |
| 分片阈值 | —（仅配置） | `CFG.upload_chunk_size`，否则 2097152（2MB） |
| 多值分隔 | `data-upload-sign` | `\|` |
| 覆盖/追加 | `data-upload-number` | `one` |

> **前台的 2048MB 兜底不等于允许 2GB**：服务端仍按 [config/upload.php](../../config/upload.php)
> 与 `Ajax::upload` 校验（见 [静态资源配置](../config/static.md)）。别把前台默认当权限。

### 7.2 端点协议（后端要对上这四条）

| 事件 | 内核行为 | 位置 |
|---|---|---|
| 直传成功判定 | 响应 `code===1`（或 `'1'`）才算成功，否则把 `msg` 存起来报错 | [879-883 行](../../public/static/fhx/fhx-ui.js#L879-L883) |
| 回写 URL | 兼容 `{code:1,data:{url}}`（后台统一格式）**和** `{code:1,url}`（老插件 / 部分插件现状） | [498-503 行](../../public/static/fhx/fhx-ui.js#L498-L503) |
| 分片参数 | 仅当 `size > chunkSize` 时追加 `zoneTotalMd5`/`zoneMd5`/`zoneTotalCount`/`zoneNowIndex`；小文件**不带** zone 参数 | [866-872 行](../../public/static/fhx/fhx-ui.js#L866-L872) |
| 秒传/合并 | **同时**声明 `data-upload-check-url` 与 `data-upload-merge-url` 才启用分片协议（`chunk` 标志） | [808 行](../../public/static/fhx/fhx-ui.js#L808) |

webuploader 的 `chunked:true` 是**常开**的（[827 行](../../public/static/fhx/fhx-ui.js#L827)），
小文件走单块直传；后端要用「`zoneTotalCount` 是否存在」区分分片与直传两个分支。

预览列表由 input 值变化驱动：监听 `input/change/propertychange`，**300ms 防抖**重建
（后台是 1s，[911-915 行](../../public/static/fhx/fhx-ui.js#L911-L915)）。
所以 JS 程序化 `input.value = '/upload/a.png'` 之后，预览会在 0.3 秒后自己出现，不需要手动调用渲染。

## 八、兼容下限与 ES5

内核文件头把兼容性写成硬约束（[43-48 行](../../public/static/fhx/fhx-ui.js#L43-L48)）：

- 语法/API 只用 **ES3 保守子集**：不用 `Promise` / 箭头函数 / `let`·`const` / `forEach` 等数组方法 /
  `classList` / `String.trim` / `URLSearchParams`；事件绑定与资源加载都带旧 IE 兜底
  （`readyState` 轮询、`propertychange` 等）。
- **兼容下限不是「换个 layui 版本」就能改**：本仓库现装的 `public/static/plugs/layui-v2.9/layui.min.js` 本体含 ES6 箭头函数，同目录 `modules/*.js` 亦非 ES5，2026-11-10 本机用 cscript（JScript 5.8）实测直接报 `(1, 4) 编译错误: 语法错误`——**把自研 JS 写成 ES5 也换不来旧内核可用**，本节的 ES5 约定只是语法层的保守约定，不构成任何旧内核兼容承诺。
  > 订正（以本条为准）：该位置早前写的「官方 2.9.x 兼容 IE8，2.10+ 最低 IE9+；将来要换下限只需替换 `layui-v2.9/` 下的发行文件」**不成立**——该说法未经官方文档核实，且与本仓库现装包的实测结果相反。真要下沉到旧内核，必须先把**全部第三方依赖**（layui / xm-select / citypicker / webuploader / jQuery）换成确证的 ES5 产物，改动面远超内核自身。实测表见 [ES5 / IE8 语法红线](es5.md) 第一节。
- 改完必须过语法闸门，产物必须重新压缩（`fhx/fhx-ui` 已在压缩清单里，
  见 [app/admin/command/Min.php:92](../../app/admin/command/Min.php#L92)）。

完整红线清单与自查命令见 [ES5 / IE8 语法红线](es5.md)，压缩链路见 [压缩构建](build.md)。

## 九、接入检查清单

- [ ] 页面引的是 `fhx-ui.min.js`；改源码后已 `php think min -r js` 重压（否则线上仍是旧版）。
- [ ] 需要自定义配置时，`window.FHX_CONFIG = {...}` 写在**引脚本之前**。
- [ ] 配了 `FHX_CONFIG.notify`，让降级/上传失败能真的提示给用户。
- [ ] 上传控件都写了 `data-upload` + `data-upload-url`；对接秒传/分片时两个 URL 成对声明。
- [ ] 取值统一走 `fhx.value(el)`；重渲染前清 `data-fhx-on`。
- [ ] 站点 web 根不指向 `public/` 时，页面注入 `window.CONFIG.MY_PUBLIC`，
      否则 `/upload/...` 这类绝对路径的预览图会 404（[82-92 行](../../public/static/fhx/fhx-ui.js#L82-L92)）。
- [ ] 没有自认为「前台该复用后台 `ea`」的假设：`ea.*` 只在后台页面存在。

## 十、下拉组件化后的错误标红位置（容易做错）

内核把原生 `<select>` 隐藏，在其后插入 `class="fhx-select"` 容器用 xm-select 重绘：页面若需错误标红，样式必须挂到相邻的 `.fhx-select` 容器上（挂在原生 select 上看不见）；`formcollect` 表单脚本的 `errorTarget()` 就是这么做的（该脚本随插件包走，不在磁盘时以上述容器结构为准）。

空值 `option`（`value=""`）的文本自动成为占位提示（xm-select 的 `tips`）；带 `multiple` 的 select 自动切多选。其余属性（`data-toggle="select"` / `data-search="0"`）与降级行为见本篇第三、六节。

## 十一、编写前台页面 / 插件的守则

1. 页面**只引一行** `fhx-ui.min.js`（控件全用属性声明，不在业务 JS 里手写 `layui.use` / `laydate.render`）；源码 `fhx-ui.js` 改动后必须 `php think min -r js` 重新生成压缩版，页面不得直接引源码。动态拼接的 DOM 用 `fhx.reload(container)` 重扫。
2. 语法层的保守写法与兼容下限见本篇第八节；需要旧内核自检时按 [ES5 / IE8 语法红线](es5.md) 第三节的 cscript 三步法（原 `.tmp_verify\es5check.js` 已不在仓库，不要再去跑它）。
3. 取值只认 `fhx.value(el)`：select 优先取组件值（多选拼逗号串），rate 取回写值，其余取原生 value。**不要自己判断元素类型取值**；对外只有 `fhx.listen` / `fhx.reload` / `fhx.value` / `fhx.version` 四个成员，见本篇第五节。

## 十二、站点首页与根地址归属

框架自带一个前台首页，纯净安装（没有插件占用根地址）时，打开站点根地址看到的就是它。

| 项 | 内容 |
|---|---|
| 入口 | `app/index/controller/Index.php::index()` + `app/index/view/index/index.html` |
| 标题与品牌 | 后台「系统设置 → 基础配置」的网站名称、网站图标 |
| 公告 | 同页「公告」；留空则整块不渲染 |
| 页脚 | 同页「Copyright」；另支持一条 `field=icp` 的配置项显示备案号（不建就一直不显示） |
| 安全边界 | 不输出任何后台地址，也不放「进入后台」按钮：后台入口 `/admin.php` 只由管理员告知 |
| 样式 | 全部内联在模板里，不引 layui / fhx-ui；手机端单列 |

同一份模板两种身份：站点名还是默认的「符号象快搭系统」时它就是产品首页；客户把网站名称改成自家系统名，它就是客户自己的首页。文案不出现产品名，避免客户站点替框架打广告。

**根地址归属先到先得**：插件在后台「伪静态」里把 `/` 指向插件动作后，根地址归该插件，本首页只在没被占用时生效；此时 `/index` 或 `/index/index/index` 仍可打开框架首页。要让框架首页回到根地址，到后台把该插件的 `/` 规则改到别的路径并保存——规则以 `config/addons.php` 的投影为准，直接改插件 `config.php` 不生效。某个插件出厂把哪些路径挂到自己的页面上，写在该插件目录的 `README.md` 里，本篇不记（现场以 `config/addons.php` 的 `route` 为准，不要拿文档里的一句话当判据）。

> 相关文件：`app/index/controller/Index.php`、`app/index/view/index/index.html`、`public/static/fhx/fhx-ui.js`、`public/static/fhx/fhx-ui.min.js`
