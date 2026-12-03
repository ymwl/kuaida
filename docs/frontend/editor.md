# 富文本编辑器（UEditor）

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)（`api.editor:2163-2256`）、
> [public/static/ueditor/ueditor.config.js](../../public/static/ueditor/ueditor.config.js)、
> [public/static/ueditor/ueditor.all.js](../../public/static/ueditor/ueditor.all.js)（高度/`setHeight` 行为）、
> [public/static/ueditor/php/controller.php](../../public/static/ueditor/php/controller.php)、
> [public/static/ueditor/php/config.json](../../public/static/ueditor/php/config.json)、
> [public/static/ueditor/php/Uploader.class.php](../../public/static/ueditor/php/Uploader.class.php)、
> [app/admin/controller/Ajax.php](../../app/admin/controller/Ajax.php)
>
> `public/static/ueditor/**` 与 `public/static/plugs/**` 一样属于第三方清单文件，**原则上零改动**；
> 确实要改必须遵守 [ES5 / IE8 语法红线](../fhx/es5.md) 与 [压缩构建](../fhx/build.md)。

一句话结构：**一个 `class="editor"` 的 `<textarea>`**，`ea.listen()` 时由 UEditor 就地替换成编辑器，
内容靠 `contentChange` 事件回写进这个 textarea，表单提交序列化的是 textarea。

## 一、绑定条件与最小 HTML

```html
<div class="layui-form">
    <div class="layui-form-item">
        <textarea name="content" class="editor" style="height:500px"
                  placeholder="请输入内容">{$row.content|raw|default=''}</textarea>
    </div>
</div>
```

| 条件 | 说明 |
|---|---|
| 选择器 | `$(container).find(".editor")`，`container` 缺省 `'.layui-form'`（[2165-2166 行](../../public/static/plugs/easy-admin/easy-admin.js#L2165-L2166)）；编辑器不在 `.layui-form` 里就自己传：`ea.api.editor('#content-box')` |
| `name` | **建议必填**。缺失时框架用 `ue_{idx}` 兜底（[2216 行](../../public/static/plugs/easy-admin/easy-admin.js#L2216)），而回写用的是 `textarea[name="ue_0"]` 这种选择器 → 兜底名和真实元素对不上，等于**内容不会同步进表单**（没 name 本来也不提交，所以表现为「编辑器里写了、保存后是空的」） |
| 触发时机 | `ea.listen()` 内部自动调 `admin.api.editor()`（[1436 行](../../public/static/plugs/easy-admin/easy-admin.js#L1436)） |
| 模板输出 | 回显必须 `|raw`（`FieldRenderService` 生成的 editor 是 `<textarea ...>{$rowValue}</textarea>`，动态模型模板拼的是 `{$row.field|raw}`）。正文里若真出现 `</textarea>` 会截断标签，属已知边界 |

## 二、初始化时序

```
ea.api.editor(container)
  └─ find('.editor') 有元素才继续
      └─ require([ueditor.config.min.js, ZeroClipboard.min.js, ueditor.all.min.js])   // 路径 = CONFIG.MY_PUBLIC + '/static/ueditor/'
          └─ window.ZeroClipboard = ZeroClipboard
              └─ 每个元素：
                   id = 元素已有 id || 'ueid_' + name + '_' + idx     // 会写回 DOM
                   UE.delEditor(id)                                   // 已存在先销毁 → 重复调用安全
                   opt = $.extend(true, {}, editorOption)            // 深拷贝，防 toolbars 互相污染
                   元素有 data-toolbars → opt.toolbars = 该值；没配/解析失败 → 用默认 defaultToolbars
                   editor = UE.getEditor(id, opt)
                   window.UE_STORE[id] = editor                      // 全局实例表，key 是 id 不是 name
                   editor.addListener('contentChange', → textarea.val(getContent()))
                   textarea.on('input', → editor.ready(→ setContent(value)))   // 控制台会打「编辑器input触发」
```

- 三个 JS 都是 **min 文件**，本地改 `ueditor.config.js` / `ueditor.all.js` 不会生效，必须重新压缩（见 [压缩构建](../fhx/build.md)）。
- `UE.delEditor(id)` 使「重复调用 `ea.api.editor()`」不会叠层，但会**把编辑区重置回 textarea 当前值**，
  未同步过的临时内容会丢；DOM 重建后请先把内容写进 textarea 再调。

## 三、配置项

### 3.1 框架硬注入的 option（[2182-2210 行](../../public/static/plugs/easy-admin/easy-admin.js#L2182-L2210)）

| 键 | 值 | 影响 |
|---|---|---|
| `UEDITOR_HOME_URL` / `UEDITOR_ROOT_URL` | `CONFIG.MY_PUBLIC + "/static/ueditor/"` | 主题、语言、图表等静态资源根 |
| `serverUrl` | `CONFIG.MODULEURL + '/ajax/uploadUeditor'` | **唯一的服务端出口**，见第七节 |
| `lang` | `CONFIG.LANG=='zh-cn' ? 'zh-cn' : 'en'` | 与时间控件的判断方向相反，见 3.3 |
| `initialFrameWidth` | `"100%"` | 占满容器 |
| `initialFrameHeight` | `"200"` | **textarea 上的 `style="height:500px"` 会被忽略**：ueditor 只在 `initialFrameHeight` 为空时才读容器高度，并且会显式清空 `holder.style.height`（[ueditor.all.js:29479-29491](../../public/static/ueditor/ueditor.all.js#L29479-L29491)）。想加高只能初始化后调 `setHeight()`，见第五节 |
| `toolbars` | `defaultToolbars`（默认工具栏，三行） | 元素没配 `data-toolbars` 时用这一套：常规排版 + 有序/无序列表、四种对齐、图片居中、单图/多图上传、视频 + 表格（插入/删除行列表格、合并拆分单元格）。不再走 `ueditor.config.js` 的全集（那套还含 `help` 跳外站、`charts`、`drafts`、`wordimage`、`snapscreen`、`scrawl`、浏览/打印）。见 3.2 |
| `filterMode: false`、`disabledInputFilter: true`、`filterRules: {}`、`removeEmptyTags: false`、`autoClearEmptyNode: false`、`allowDivTransToP: false`、`autoTransWordToList: false` | —— | **XSS/标签过滤全部关闭**，粘贴什么就存什么。安全结论见第八节 |
| `disabledTableFilter: true`、`disabledTableInTable: false` | —— | 允许表格嵌套 |
| `autoFloatEnabled: false`、`autoHeightEnabled: false` | —— | 工具栏不跟随滚动、高度不自增 |
| `wordCount: false`、`pasteplain: false`、`retainOnlyLabelPasted: false`、`autoClearinitialContent: false`、`initialContent: ""`、`pageBreakTag: "_ueditor_page_break_tag_"`、`charset: "utf-8"` | —— | 常规 |

### 3.2 工具栏：默认一套，`data-toolbars` 覆盖

先在 textarea 上写 `data-toolbars`，**写了就整份替换默认（不合并）**，没写就用 3.1 的 `defaultToolbars`；
jQuery `.data('toolbars')` 会自动把合法 JSON 解析成数组，所以属性值直接写 JSON（**外层用单引号**）；
解析失败的当没配，同样回落默认，不会把编辑器初始化坏。

```html
<textarea name="content" class="editor"
          data-toolbars='[["source","undo","redo","|","bold","italic","underline","forecolor","backcolor","|","link","unlink","imagecenter","simpleupload","insertimage","insertvideo","|","insertorderedlist","insertunorderedlist","justifyleft","justifycenter"]]'>
</textarea>
```

- 结构是**二维数组**（每个子数组一行工具栏），按钮名必须在 `ueditor.config.js.jsUIItems` / lang 清单里存在，否则该位置渲染空白；
- 只覆盖 `toolbars`，其它 option 仍是 3.1 那份；
- 默认那套已经砍掉了用不上的：`help`（跳第三方文档）、`charts`（依赖 third-party 图表包）、`wordimage`/`snapscreen`/`scrawl`（依赖服务端对应 action）、`drafts`（草稿存 localStorage，多标签页会互相覆盖）；
- 要**加回**默认里没有的按钮（`attachment` 附件、`anchor` 锚点、`horizontal` 分隔线、`date`/`time` 日期时间、`insertframe` 内嵌页面、`insertcode` 代码块等），必须把整份列表写全，属性里不写就等于删掉。

### 3.3 语言的两种判断口径（别混）

| 组件 | 判断式 | 结果 |
|---|---|---|
| 时间控件 `ea.api.date()` | `CONFIG.LANG=="en-us"` → `'en'`，否则 `'cn'` | 未知语言回落**中文** |
| 富文本 `ea.api.editor()` | `CONFIG.LANG=='zh-cn'` → `'zh-cn'`，否则 `'en'` | 未知语言回落**英文** |

`CONFIG.LANG` 来自 `Lang::getLangSet()`（本项目只有 `zh-cn` / `en-us`，见
[app/admin/controller/Common.php:133](../../app/admin/controller/Common.php#L133)），所以正常使用不会露馅；
但**别在页面里自己声明全局变量 `lang`** —— `api.editor` 里的 `lang = ...` 没有 `var`，是直接写全局的。

## 四、内容与提交

| 方向 | 机制 | 注意 |
|---|---|---|
| 编辑器 → textarea | `editor.addListener('contentChange', ...)` → `$('textarea[name="'+name+'"]').val(this.getContent())` | 只有 `contentChange` 真的触发才会同步；程序化 `setContent()` 后若没触发该事件，提交的仍是旧值 —— **保存前显式取一次**：`$('textarea[name="content"]').val(UE_STORE[id].getContent())` |
| textarea → 编辑器 | `textarea.on('input')` → `editor.ready(...setContent(this.value))` | 用 JS 改 textarea 值必须 `.val(v).trigger('input')`；每次触发控制台都会打一行「编辑器input触发」 |
| 表单校验 | layui 的 `lay-verify` 作用在 textarea 上 | 必填校验只对 textarea 生效，若内容为空但编辑器里有 `<p><br></p>` 这类空标签，`getContent()` 非空 → 校验会放行，需要自己判空 |
| 隐藏容器（tab / 折叠面板） | UEditor 在 `display:none` 下初始化会拿到 0 宽高度 | 等面板显示后再调 `ea.api.editor('#该容器')` |

## 五、编程式 API

```js
// 实例表按「元素 id」索引，不是 name
var id = 'ueid_content_0';            // 元素本来有 id 就用它自己的 id
var ed = window.UE_STORE[id];
ed.getContent();                      // 取 HTML
ed.setContent('<p>hi</p>');
ed.setHeight(500);                    // 唯一可靠的加高方式（纯数值，不带单位）
ed.addListener('contentChange', fn);
UE.delEditor(id);                     // 销毁；下次 ea.api.editor() 会重建
```

## 六、服务端出口：`ajax/uploadUeditor`

[app/admin/controller/Ajax.php:178-180](../../app/admin/controller/Ajax.php#L178-L180) 只有一行：
`require $this->app->getRootPath().'public/static/ueditor/php/controller.php';`
由 [controller.php](../../public/static/ueditor/php/controller.php) 按 `$_GET['action']` 分发：

| action | 处理 | 落盘目录（config.json） | 大小 / 后缀 |
|---|---|---|---|
| `config` | 返回去掉注释的 config.json | —— | —— |
| `uploadimage` / `uploadscrawl` | `action_upload.php`（字段名固定 `upfile`，涂鸦走 base64） | `/upload/ueditor/image/{yyyy}{mm}{dd}/{time}{rand:6}.{ext}` | 2048000B（2MB），`.png .jpg .jpeg .gif .bmp` |
| `uploadvideo` | 同上 | `/upload/ueditor/video/...` | 102400000B，17 种音视频后缀 |
| `uploadfile` | 同上（默认分支） | `/upload/ueditor/file/...` | 51200000B，40 余种后缀 |
| `listimage` / `listfile` | `action_list.php`，分页列目录 | 列 `/upload/ueditor/image/`、`/upload/ueditor/file/` | 每次 20 条 |
| `catchimage` | `action_crawler.php`（远程抓图） | `/upload/ueditor/image/...` | 见第八节 |
| 其它 | `{"state":"请求地址出错"}` | —— | —— |

返回体里的 `url` 会再加一次 `__MY_PUBLIC__` 前缀（[controller.php:44-46](../../public/static/ueditor/php/controller.php#L44-L46)）。

**与框架上传体系完全隔离**（对照 [上传组件](upload.md)）：

| 项 | 框架 `ajax/upload` | UEditor `ajax/uploadUeditor` |
|---|---|---|
| 落盘路径基准 | `UploadService` + `config/upload.php` | `$_SERVER['DOCUMENT_ROOT'] + pathFormat`（[Uploader.class.php:358-368](../../public/static/ueditor/php/Uploader.class.php#L358-L368)） |
| 白名单/大小 | `upload_allow_ext` / `upload_allow_size` | `config.json` 里另一套 |
| 秒传 / 分片 / 断点续传 | 有 | **无** |
| 登记 `system_uploadfile` | 有 | **无** → 富文本里传的图片在附件库看不到、也删不掉 |
| 需要登录 | 是 | 是（`Ajax` 未声明免登录；`uploadUeditor` 不在严格鉴权动作清单里，非超管无需单独权限节点，见 [权限与放行配置](../config/auth-ignore.md)） |

> 因为路径基准是 `DOCUMENT_ROOT`，**web root 必须指向 `public/`**；
> 若把站点根设成项目根，文件会写到 `项目根/upload/ueditor/...`，URL 访问 404。

### ⚠ 已知缺陷：`public/admin.php` 入口下整条 UEditor 服务端链路不可用

[controller.php:2](../../public/static/ueditor/php/controller.php#L2) 第一行是

```php
defined('IS_ROOT_ACCESS') OR exit('No direct script access allowed');
```

而该常量**只有根目录入口**（`admin.php` / `index.php` / `api.php` / `install.php`）会 `define`，
`public/admin.php` 不定义（`public/api.php` 显式 `define(..., false)`，语义是「已定义」）。
仓库自带的 nginx 样例又把站点根指到 `public`，于是典型部署下访问 `ajax/uploadUeditor`
拿到的是纯文本 `No direct script access allowed`，编辑器的 `action=config`、图片/附件上传、
文件列表、远程抓图**全部失败**。两种处置（都需要人工确认，不改代码的前提下先按缺陷记录）：

1. 用**根目录入口**部署（此时 `__MY_PUBLIC__='/public'`，静态资源与上传 URL 前缀会一起变，
   影响面见 [静态资源配置](../config/static.md)）；
2. 在 `Ajax::uploadUeditor()` 里 `require` 之前补一句
   `if (!defined('IS_ROOT_ACCESS')) define('IS_ROOT_ACCESS', true);`
   —— `__MY_PUBLIC__` 在 `config/view.php` 加载时就已算好（此时常量还不存在，值为 `''`），
   所以返回的 URL 仍是 `/upload/ueditor/...`，与 public 站点根匹配。**这属于改宿主代码，需要先确认再动手。**

## 七、XSS 与内容安全

- 编辑端过滤**默认全关**：`ueditor.config.js` 的
  `xssFilterRules:false`、`inputXssFilter:false`、`outputXssFilter:false`（[359-363 行](../../public/static/ueditor/ueditor.config.js#L359-L363)），
  easy-admin 又显式传了 `filterMode:false`、`disabledInputFilter:true`；
- 传输端也不转义：`config/app.php` 的 `default_filter` 是 `trim`（[46 行](../../config/app.php#L46)）；
  自定义字段保存链路里 editor 类型还会做一次 `htmlspecialchars_decode`
  （[PublicUse.php:95-98](../../app/admin/model/publicuse/PublicUse.php#L95-L98)）；
- 展示端模板用 `|raw` 输出。

结论：**富文本入库的就是原始 HTML，任何人能编辑富文本就等于能写脚本**。
因此：富文本字段只开放给可信管理员角色；内容来自外部（用户投稿、导入）时，
输出前必须自己做标签属性白名单过滤，别指望编辑器。

## 八、上传文件的内容检测与抓图防护

- `upFile()` 会把临时文件整份读进内存做 `strpos($content,'<?php')` 检查，
  命中则拒绝并返回「含有非法脚本」，同时往**当前工作目录**（public 部署下即 `public/upload_error.txt`）
  追加一行「时间 + 上传来源 IP」的明文记录，**没有轮转也没有开关** → 磁盘与隐私注意；
  该检查对大文件是纯开销，且 `\<?= ` / `.phtml` / `.phar` 之类写法它拦不住，
  **真正兜底的是「上传目录里的文件不许被当成脚本执行」**：仓库自带
  [public/upload/.htaccess](../../public/upload/.htaccess) 只对 `*.php` 做了 `deny from all`（**仅 Apache 生效**），
  nginx / IIS 必须在站点配置里另行禁止 `upload` 目录解析 PHP，否则后缀伪装成功就是 WebShell。
- `catchimage`（远程抓图）已做加固（[Uploader.class.php:196-258、419-443](../../public/static/ueditor/php/Uploader.class.php#L196-L258)）：
  协议限 `http/https`；解析主机全部 A/AAAA 记录并逐个过 `isPublicIp()`
  （`FILTER_FLAG_NO_PRIV_RANGE|NO_RES_RANGE`，IPv4-mapped 先归一化，另手工排除 `100.64.0.0/10` 与 `224.0.0.0/4`）；
  用 cURL `CURLOPT_RESOLVE` 把域名固定到已校验 IP、`FOLLOWLOCATION=false`（不跟随跳转，消 DNS rebinding）；
  扩展名取 URL 的 path（不被查询串伪造），`Content-Type` 必须含 `image`。
- 涂鸦 `uploadscrawl` 走 base64 分支，`upBase64()` **只校验大小（2MB），不校验后缀**；
  另 `config.json` 里没有 `scrawlAllowFiles` 键，`action_upload.php` 读它会产生一次未定义索引告警（取到的值没被使用，功能不受影响）。

## 九、速查

| 现象 | 原因 | 处理 |
|---|---|---|
| 编辑区固定很矮 | `initialFrameHeight:"200"` 硬注入，textarea 的 `style="height:500px"` 无效 | 初始化后 `UE_STORE[id].setHeight(500)` |
| 保存后内容是空的 | textarea 没 `name`，或 `contentChange` 没触发 | 补 `name`；保存前显式 `val(getContent())` |
| 工具栏缺想要的按钮（附件/锚点/分隔线…） | 默认 `defaultToolbars` 不含 UEditor 全集那批 | 用 `data-toolbars` 整份覆盖，见 3.2 |
| 图片上传报「请求地址出错」/ 直接白屏文本 | 走了 `public/admin.php` 入口（`IS_ROOT_ACCESS` 未定义）或 `action` 参数丢失 | 见第六节缺陷 |
| 附件库里找不到富文本传的图 | UEditor 不登记 `system_uploadfile` | 设计如此；需要统一请改造出口并同步文档 |
| tab 里编辑器错位/宽度 0 | 在 `display:none` 下初始化 | 面板显示后再 `ea.api.editor('#容器')` |
| 控制台反复打「编辑器input触发」 | textarea 的 `input` 回调是硬编码的 `console.log` | 无害；要去掉得改 plugs 清单文件并重新压缩 |
