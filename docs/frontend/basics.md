# 必看基础信息

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)、
> [public/static/config-admin.js](../../public/static/config-admin.js)、
> [public/static/admin/js/](../../public/static/admin/js/)

后台前端只有一个全局对象：**`window.admin`**（在控制器 JS 里习惯写作 `ea`）。
它由 `easy-admin.js` 这个 RequireJS 模块返回，并在末尾把 `admin.fy` 挂成全局 `window.fy`。

## 一、一个页面是怎么跑起来的

```
layout/default.html
  ├─ <script>window.CONFIG = {...}</script>        后端 viewInit() 注入
  ├─ layui.js / jquery.js
  └─ config-admin.min.js                            ← RequireJS 主配置
        └─ require([BASE_URL + CONFIG.CONTROLLER_JS_PATH])   加载控制器 JS
              └─ eval('Controller.' + CONFIG.ACTION + '()')  按当前动作名执行
```

所以**每个后台动作都要在对应 JS 文件里有同名方法**，否则什么都不执行（页面空白但不报错）。

控制器 JS 的固定骨架（[templates/static/js.code](../../app/admin/command/Curd/templates/static/js.code)）：

```js
define(["jquery", "easy-admin"], function ($, ea) {

    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'crm.customer/index',
        add_url: 'crm.customer/add',
        edit_url: 'crm.customer/edit',
        delete_url: 'crm.customer/delete',
        export_url: 'crm.customer/export',
        modify_url: 'crm.customer/modify',
    };

    var Controller = {
        index: function () {
            ea.table.render({init: init, limit: CONFIG.ADMINPAGESIZE, cols: [[...]],
                done: function (res, curr, count) {
                    if (count === undefined && res.msg && res.url) {
                        ea.msg.tips(res.msg, 1, function () { window.top.location.href = res.url; });
                    }
                    if (ea.checkMobile()) { ea.booksTemplet(); }
                }
            });
            ea.listen();                    // ← 每个动作都要调
        },
        add: function () { ea.listen(); },
        edit: function () { ea.listen(); },
    };
    return Controller;
});
```

`CONFIG.MODULE / CONTROLLER / ACTION / JSPATH / CONTROLLER_JS_PATH` 等键的含义见
[静态资源配置](../config/static.md)。

## 二、`init` 常量（可被 `options.init` 覆盖）

`easy-admin.js` 顶部有一份默认 `init`（[11-16 行](../../public/static/plugs/easy-admin/easy-admin.js#L11-L16)）：

| 键 | 默认值 | 用途 |
|---|---|---|
| `table_elem` | `#currentTable` | 表格 DOM 选择器，同时是 `checkAuth` 的 `elem` |
| `table_render_id` | `currentTableRenderId` | layui table 实例 id，`lay-filter` 会被自动设为 `id + '_LayFilter'` |
| `upload_url` | `ajax/upload` | 上传默认地址（实际渲染时被 `CONFIG.MODULEURL + '/ajax/upload'` 覆盖） |
| `upload_exts` | `doc,gif,ico,icon,jpg,mp3,mp4,p12,pem,png,rar,jpeg,csv,xls,xlsx,pdf` | 默认允许后缀 |

`ea.table.render({init: {...}})` 会把传入的键**合并进全局 `init`**（不是局部副本），
`index_url` / `add_url` / `edit_url` / `delete_url` / `export_url` / `modify_url` 都由这里补充。

> **副作用提醒**：`init` 是模块级单例，同一帧里渲染两个表格时后一个会覆盖前一个的 `*_url`。
> 需要多表格请给每个 `render` 传完整 `init`，并且用不同 `table_render_id`。

## 三、最常用的工具方法

| 方法 | 行为 |
|---|---|
| `ea.url(url)` | 相对地址 → `CONFIG.MODULEURL + '/' + url`；`http(s)://` 开头或以 `/` 开头**原样返回** |
| `ea.attrUrl(url)` | 以 `/` 开头的静态路径 → 前缀 `CONFIG.MY_PUBLIC`；其它原样返回（给图片 src 用） |
| `ea.headers()` | 返回 `{'X-CSRF-TOKEN': CONFIG.CSRF_TOKEN}`，`ea` 自己发出的 ajax 与上传都带它；模块加载时另注册了 `$.ajaxPrefilter`，页面里直接写的 `$.post` / `$.ajax` 也会被自动补上同一个头（跨域请求不补） |
| `ea.fy(text, ...)` | 前端翻译，键**自动转小写**后查 `Lang`；支持 `%s` / `%d` 占位；查不到就返回原文 |
| `ea.empty(v)` | js 版 `empty()`：`undefined/null/false/0/''/'0'` 以及**空对象**都算空 |
| `ea.parseParams(obj)` | JSON → `a=1&b=2`（值做 `encodeURIComponent`） |
| `ea.getFormWhere(dataField)` | 把搜索表单字段拼成 `{filter:'{json}', op:'{json}'}`，op 取 `#c-{field}` 的 `data-search-op`，默认 `%*%` |
| `ea.randomChar(l)` | 生成长度 `l` 的随机串 |
| `ea.strToArray(str)` | 去空格后按逗号切数组（**注意：分隔符只有半角逗号**） |
| `ea.isNumericString(str)` | `/^[+-]?\d+(\.\d+)?$/` |
| `ea.lineToHump` / `ea.humpToLine` | 下划线 / 驼峰互转（`humpToLine` 会把大写字母换成 `_小写`） |
| `ea.loadStyle(url)` | 动态插入 `<link>`，同一 url 只插一次 |
| `ea.checkMobile()` | UA 命中 `Android/iPhone/SymbianOS/Windows Phone/iPad/iPod` **或** `screen.width < 600` |
| `ea.computeNumber(a, op, b)` | 精确四则运算，`op` ∈ `+ - * /`；返回 `{result, next(type, value)}` 可链式 |
| `ea.daterange(key)` | `last7Days` / `last30Days` / `lastMonth` / `thisMonth` → `'Y-m-d H:i:s - Y-m-d H:i:s'`，正好是后端 `range` 的格式 |

> **跨站令牌**：`CONFIG.CSRF_TOKEN` 是会话级固定值（后台 `csrf_token()` 生成，刷新页面不换），服务端由 `app/admin/middleware/CsrfCheck.php` 只校验「已登录的写请求」。不走 jQuery 的请求（如自己写的原生 XHR、第三方插件里不经过 `$.post` 的控件）不会过钩子，需要自行带上：表单 POST 可加 `__token__` 字段，或把令牌拼在网址参数 `token` 上。框架自带的几个上传控件已经补好，不必重复处理：富文本编辑器拼的是 `serverUrl` 后面的 `?token=`，后台文件上传控件（`layWebupload` 分片）在 `uploadBeforeSend` 里补请求头，系统设置与个人资料两处原生 `layui.upload` 走 `headers` 选项。

### `ea.msg`

`success / error / alert / confirm / tips / loading / close`：
成功 2 秒、失败 4 秒，都带 `shade`（`admin.config.shade = [0.02,'#000']`）且可点遮罩关闭。

### `ea.request`

```js
ea.request.post(option, ok, no, ex);   // option: {url, data, prefix, statusName, statusCode}
```

| 默认项 | 值 |
|---|---|
| `statusName` / `statusCode` | `'code'` / `1`（与后端 `success()` 的 `code=1` 对齐） |
| `prefix` | `false`——**默认不拼模块前缀**，要拼显式写 `prefix: true` |
| `timeout` | `60000000` |
| `contentType` | `application/x-www-form-urlencoded; charset=UTF-8` |
| `code === -200` | **`window.top.location.href = res.url`**，整帧跳登录（后端未登录异常就是这么回的） |
| 失败分支 | 默认把 `input[name='__token__']` 替换成 `res.data.token`（后端 `error()` 在 AJAX 下会附带新令牌） |

> 后端 `success()` 的 `code` 恒为 `1`、`error()` 恒为 `0`，
> 而 `code=-200` 只用于「需要重新登录」。签名细节见 [控制器属性](../controller/properties.md)。

## 四、RequireJS 模块别名

[config-admin.js:3-35](../../public/static/config-admin.js#L3-L35) 注册了这些别名（全部指向 `.min` 版本）：

```
lang  jquery  citypicker  layWebupload  webuploader  layui  easy-admin
jquery-particleground  echarts  echarts-theme  selectPage  xm-select
miniAdmin  miniMenu  miniTab  miniTheme  treetable  tableSelect
iconPickerFa  autocomplete  treeGrid  vue  qrcode
```

用到 `qrcode` 时必须 `require(['qrcode'], function (QRCode) {...})`——它是非 AMD 全局脚本，
靠 `shim.exports = "QRCode"` 导出。

## 五、三条硬性约束

1. **语法必须 ES5**：后台 JS（含插件 JS）会被 `php think min` 用 uglify 重压，
   且要兼容 IE8 时代的写法约束。禁用 `let/const`、箭头函数、模板字符串、对象/数组尾逗号；
   保留字属性用 `obj["class"]`。详见 [ES5 语法红线](../fhx/es5.md)。
2. **改 `easy-admin.js` / `layui` / `miniTab` 等清单内文件后必须重新压缩**，
   因为页面加载的是 `.min`；控制器 JS 没有 `.min` 版，改完即生效。
   压缩命令与副作用见 [静态资源配置](../config/static.md)。
3. **模板里写 `{:auth('xxx/yyy')}` 输出 `data-auth-*`**，节点 URI 必须与
   `auth_rule.href` 完全一致，否则按钮直接被隐藏。见 [前端 auth 权限验证](auth.md)。
4. **状态切换只切修饰类，不删基础类**：按钮外观（圆角、内边距、配色、描边）全部挂在基础类
   `.layui-btn` 上，`layui-btn-primary` 只是「描边」这一种配色变体。做页签 / 分段按钮的选中态时，
   只许 `addClass('layui-btn-primary')` / `removeClass('layui-btn-primary')`：

   ```js
   // 对：基础类始终保留，只切换描边
   $('[data-xxx-panel]').addClass('layui-btn-primary');
   $(this).removeClass('layui-btn-primary');

   // 错：顺手把 layui-btn 一起 remove 了，按钮立刻掉回浏览器原生方角灰底，且语法检查、业务体检都查不出来
   $('[data-xxx-panel]').removeClass('layui-btn').addClass('layui-btn-primary');
   ```

   同理不要删 `.layui-input`、`.layui-form-select` 等基础类。这类写法只有真正点一下页面才暴露，
   改完必须实际打开那个页面点一遍（能跑浏览器自检就跑一遍，但它不替代人工确认）。
