# 静态资源配置

本篇覆盖：模板里的路径常量、前端 JS 的加载链路、压缩命令、以及上传相关配置。

> 事实来源：[config/view.php](../../config/view.php)、[config/upload.php](../../config/upload.php)、
> [public/static/config-admin.js](../../public/static/config-admin.js)、[app/admin/command/Min.php](../../app/admin/command/Min.php)、
> [app/common/service/UploadService.php](../../app/common/service/UploadService.php)

## 一、目录布局

```
public/
├── static/
│   ├── admin/
│   │   ├── css/public.css / public.min.css      后台全局样式
│   │   ├── js/{模块}/{控制器}.js                 ★ 每个控制器的业务 JS
│   │   ├── images/  font/  …
│   ├── plugs/       layui-v2.9 / easy-admin / require-2.3.6 / webupload / ueditor依赖 / …
│   ├── fhx/fhx-ui.js                            前台声明式渲染
│   ├── img/  js/  user/  common/
│   ├── config-admin.js   / config-admin.min.js  RequireJS 主配置
└── upload/          上传落盘目录（见第四节）
```

## 二、路径常量 `__MY_PUBLIC__`

[config/view.php:5](../../config/view.php#L5)：

```php
define('__MY_PUBLIC__', defined('IS_ROOT_ACCESS') && IS_ROOT_ACCESS ? '/public' : '');
```

不只判「有没有定义」，还要判值——所有入口都会定义这个常量，区别只在值：

| 入口 | `IS_ROOT_ACCESS` | `__MY_PUBLIC__` | 静态资源实际路径 |
|---|---|---|---|
| `public/admin.php`、`public/index.php`、`public/api.php`、`public/install.php` | `false` | `''` | `/static/...` |
| 根目录 `admin.php`、`index.php`、`api.php`、`install.php`（开发直连） | `true` | `/public` | `/public/static/...` |

模板里**一律写 `__MY_PUBLIC__/static/...`**，不要写死 `/static` 或 `/public/static`，否则换入口就 404。
其它可用替换常量（同文件 `tpl_replace_string`）：`__ADMIN__`、`__LAYUI__`、`__HOME__`、`__MOBILE__`。

模板引擎设置要点：`auto_rule=1`（方法名转小写下划线，`editData` → `edit_data.html`）、
`view_suffix=html`、定界符 `{`/`}`、`tpl_cache=true`。
**改了 `.html` 不生效**：清 `runtime/admin/temp/*.php`，或临时把 `tpl_cache` 设为 `false`。

## 三、前端 JS 加载链路

后台布局 [app/admin/view/layout/default.html](../../app/admin/view/layout/default.html) 的顺序：

```html
<script>window.CONFIG = {:json_encode($config,320)};</script>   ← 后端 viewInit() 注入
<script src="__MY_PUBLIC__/static/plugs/layui-v2.9/layui.min.js"></script>
<script src="__MY_PUBLIC__/static/plugs/require-2.3.6/require.js"></script>
<script src="__MY_PUBLIC__/static/config-admin.min.js"></script>  ← 注意是 .min
```

`CONFIG` 的键由 [Common::viewInit()](../../app/admin/controller/Common.php#L113-L150) 决定，
与静态资源相关的有：

| 键 | 例子 | 作用 |
|---|---|---|
| `MODULE` / `CONTROLLER` / `ACTION` | `admin` / `crm.customer` / `index` | 拼路径、判断当前动作 |
| `JSPATH` | `crm/customer` | 语言包与控制器 JS 的相对路径 |
| `CONTROLLER_JS_PATH` | `admin/js/crm/customer.js` | **自动加载的入口** |
| `AUTOLOAD_JS` | `true` | 关掉就不加载控制器 JS |
| `VERSION` | `APP_DEBUG` 时为 `time()`，否则为 `config('version.version')` | 缓存穿透用的 `urlArgs` |
| `MODULEURL` / `MY_PUBLIC` | | 语言包 URL、站点根 |

### RequireJS 映射与「改了不生效」

`config-admin.js` 里 `paths` 全部指向 **`.min` 文件**：

```js
"easy-admin":   ["plugs/easy-admin/easy-admin.min"],
"layui":        ["plugs/layui-v2.9/layui.min"],
"layWebupload": ["plugs/webupload/layWebupload.min"],
"selectPage":   ["plugs/lay-module/selectPage/selectpage.min"],
…
```

也就是说：**直接改 `public/static/plugs/easy-admin/easy-admin.js` 不会生效**，
必须跑一次压缩（见第五节），或者临时把 `paths` 指向未压缩版本再改回来。
控制器 JS（`admin/js/...`）不在 `paths` 里，由 `require([BASE_URL + CONFIG.CONTROLLER_JS_PATH])` 直接按路径取，
**没有 `.min` 版本，改完刷新即可**（`urlArgs` 会带版本号）。

### 控制器 JS 的自动执行

[config-admin.js:42-48](../../public/static/config-admin.js#L42-L48)：

```js
require([BASE_URL + CONFIG.CONTROLLER_JS_PATH], function (Controller) {
    if (eval('Controller.' + CONFIG.ACTION)) {
        eval('Controller.' + CONFIG.ACTION + '()');
    }
});
```

约定：控制器 JS 必须导出 `{ init: {}, index: function(){…}, add: function(){…} }` 这种**以方法名命名的对象属性**，
当前 URL 的动作叫什么，就自动执行同名函数。`init` 只是放置 `table/init` 之类配置的容器，不会自动跑。

### 语言包

`paths.lang` 被映射为一个后端接口：

```
admin/ajax/lang?callback=define&controller={JSPATH}&lang={LANG}
```

返回 JSONP 包裹的语言数组，前端全局函数 `fy('Save successfully')` 取自它。
语言文件位置：`app/admin/lang/{zh-cn|en-us}/{模块路径}.php`；
公共语言 `app/lang/zh-cn.php`、`app/lang/en-us.php`。
非 `APP_DEBUG` 时该接口带 **30 天**缓存头（[Ajax.php:28-33](../../app/admin/controller/Ajax.php#L28-L33)），改文案后要么开调试、要么硬刷新。

## 四、上传配置 `config/upload.php`

| 键 | 默认值 | 说明 |
|---|---|---|
| `upload_type` | `local` | 存储驱动，可选 `local / alioss / qnoss / txcos`，需与 `upload_allow_type` 同时匹配 |
| `upload_allow_ext` | `doc,docx,gif,ico,icon,jpg,mp3,mp4,p12,pem,png,rar,jpeg,csv,xls,xlsx,zip,apk,txt,pdf,avif` | 后缀白名单 |
| `upload_allow_size` | `204800000`（约 195 MB） | 字节上限 |
| `upload_allow_mime` | 见文件第 3 行 | **浏览器自报** MIME 白名单（`type` 字段） |
| `upload_allow_realmime` | 上一行 + `application/octet-stream` 等 | `finfo` 内容探测的**真实** MIME 白名单 |
| `alioss_* / txcos_* / qnoss_*` | 全部为占位串「填你的」 | 用云存储前必须逐项填写 |

真实 MIME 校验存在的原因是：只信浏览器自报值等于没有校验。
要收緊某个入口，在调用 `UploadService::save()` 时传 `allow_ext` / `allow_size`（**只允许在系统白名单基础上收紧**）。

### 落盘路径

```
/upload/{来源}/images|attach/{Ymd}/{随机文件名}
```

- 来源：`admin`（后台）/ `index`（前台）/ 插件标识（如 `demo`），未指定回落 `common`；
- 二级目录按扩展名分流：图片进 `images`，其余进 `attach`；
- 分片上传的文件先进 `public/temp/`，合并后落到上述路径。

### 素材库与秒传

`ymwl_system_uploadfile` 记录 `md5 / file_ext / file_size / mime_type / url / file_path / admin_id / image_width…`：

- 后台直传开启秒传：命中**同 `md5` + 同 `file_ext`** 且物理文件存在 → 直接返回既有 URL，**不新增登记行**，归属仍是第一个上传者；
- `checkType=1` 查主表（整文件），`checkType=2` 查 `system_zone_uploadfile`（分片，按 `total_md5 + md5`）；
- UEditor 的四个上传动作（图片/涂鸦/视频/附件）已接入 `UploadService`，白名单、大小、登记、秒传与后台直传一致；`config` / 远程抓图仍走第三方原生体系，在线管理 / 在线附件 / 在线视频三个列表页已移除、接口返回空列表。

## 五、压缩命令

```
php think min -r js
php think min -r css      （all 同理）
```

| 选项 | 必填 | 说明 |
|---|---|---|
| `-r/--resource` | **是** | `js` / `css` / `all`，不传直接抛异常 |
| `-m/--module` | 否 | 参数保留了，但**当前实现没有使用它** |
| `-o/--optimize` | 否 | `uglify / closure / none`，同样未被使用 |
| `-d/--is_debug` | 否 | 未被使用 |

被硬编码的压缩清单（改这些文件后必须重新压缩）：

- JS：`plugs/easy-admin/easy-admin`、`plugs/webupload/layWebupload`、`plugs/lay-module/selectPage/selectpage`、
  `plugs/echarts/echarts-theme`、`plugs/xm-select/xm-select`、`plugs/lay-module/layuimini/miniAdmin|miniMenu|miniTab|miniTheme`、
  `plugs/lay-module/treetable-lay/treetable`、`plugs/lay-module/tableSelect/tableSelect`、
  `plugs/lay-module/iconPicker/iconPickerFa`、`plugs/lay-module/autocomplete/autocomplete`、
  `ueditor/ueditor.all`、`fhx/fhx-ui`、`config-admin`
- CSS：`admin/css/public`、`plugs/lay-module/layuimini/layuimini`、`plugs/lay-module/layuimini/themes/default`、
  `plugs/zTree/css/zTreeStyle`、`plugs/lay-module/selectPage/selectpage`

外部依赖（缺了会打印安装提示并**直接 return，后续 CSS 也不做**）：

```
npm install -g uglify-js      # JS
npm install -g csso-cli       # CSS（注意包名是 csso-cli，不是 csso）
```

> **执行前必知的副作用**：`php think min -r js` 是**全清单重建**，会从源码重新压缩并覆盖清单里**所有 16 个** `.min.js`，
> 不是只压你刚改的那个。另外请确认 `php -v` 满足项目要求（composer 的平台检查要求 PHP **8.2+**，`vendor/composer/platform_check.php` 判 `>= 8.2.0`）；
> 若默认 `php` 是 8.0.x 或 8.1.x，会直接抛 PlatformException，需显式用高版本可执行文件跑，例如
> `E:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe think min -r js`。

> **红线：不要把 `plugs/webupload/uploader/webuploader` 加回清单。**
> webuploader 内部依赖 mediator 的 `trigger('change')` 驱动 `'all'` 事件处理器，
> 经上面参数重压后这条链会**静默断开**：选中文件后无上传请求、无 JS 报错、无提示，
> 但 `input` 已被克隆替换。语法校验通过不代表功能正常。
> 目前 `webuploader.min.js` 里保持的是**未压缩源码内容**，不要“顺手重压”。
> 同理：行为复杂的第三方库，压缩产物必须跑一次真实浏览器上传链路冒烟。

JS 压缩固定带两个关键参数，**不要去掉**：

```
--compress arrows=false       禁止把函数优化成箭头函数，保证产物仍是 ES5
-O keep_quoted_props          保留 obj["class"] 这类引号属性，IE8 的 JScript 5.8 否则语法错误
```

这与我们对后台/插件 JS 的 ES5 红线是一体的，见 [ES5 / IE8 语法红线](../fhx/es5.md)。

## 六、下一节

- [压缩构建](../fhx/build.md)
- [必看基础信息](../frontend/basics.md)
- [上传组件](../frontend/upload.md)
