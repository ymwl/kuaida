# 错误页面与调试开关

> 本篇原在项目手册 `WIKI.md`，按「一件事一篇」并入 `docs/`，正文逐条保留；改行为时以代码为准。


## 核心结论

`APP_DEBUG` 只决定「给不给访客看内部细节」，不决定状态码。状态码由异常本身决定（控制器不存在 404、代码报错 500），两项分开。

| 场景 | `APP_DEBUG=0`（交付版） | `APP_DEBUG=1`（开发） |
|---|---|---|
| 页面请求：控制器/方法不存在 | 404 + 「页面不存在」页 | 404 + 框架详细报错页（堆栈、文件行号） |
| 页面请求：代码抛异常 | 500 + 「服务器出了点小问题」页 | 500 + 框架详细报错页 |
| 后台异步请求、接口应用 | 对应状态码 + JSON（`code=0`） | 框架详细报错页（HTML） |

处理入口是 [app/ExceptionHandle.php](../../app/ExceptionHandle.php) 的 `render()`：

1. 业务异常（`BusinessException` / `ValidationException` / `AuthenticationException`）先按原样处理，不受调试开关影响；
2. `HttpResponseException`（redirect、带响应的 abort）直接放行，不当错误；
3. 非调试模式：404 与其他异常统一走 `renderFriendlyError()`；
4. 调试模式：交回框架，照旧输出详细错误。

## 页面文案

| 页面 | 标题 | 说明文字 | 按钮 |
|---|---|---|---|
| 404 | 页面不存在 | 你要找的页面可能已经被删除，或者地址输错了。回到首页再找找看。 | 返回首页 |
| 500 | 服务器出了点小问题 | 刚才的操作没有完成。稍等片刻再试一次；如果一直这样，请联系系统管理员。 | 返回首页 / 刷新重试 |

两页都不出现堆栈、文件名、SQL、框架名称与版本号；站点名称取后台「基础配置 → 网站名称」，读不到回退「系统」。页面是 PHP heredoc 直出的静态 HTML，不经过模板引擎——异常发生时可能正是模板或数据库出问题。

## 为什么不用 http_exception_template

框架原生支持按状态码配模板（`config/app.php` 的 `http_exception_template`），但它走 view 驱动，模板路径按当前应用解析：admin、index、api 各要放一份，插件里还要另算。统一在 Handle 里出页面，一份代码覆盖所有入口。

## 异步与接口的判定

满足任一条件即回 JSON：请求头带 `X-Requested-With`（后台表格、弹窗）、请求体是 JSON、`Accept` 以 `application/json` 开头，或当前应用是 `api`。失败响应统一 `code=0`，与后台「1 成功、0 失败」的口径一致；后台表格会直接弹出 `msg`，不会把整页 HTML 当数据解析。

> 交付版下管理员看不到具体报错，排查一律看 `runtime/log/`：`report()` 已记录请求方法、完整地址、控制器/操作、异常文件行号与脱敏后的 GET/POST。
> 另有一层全局脱敏：`app\service\LogMask.php` 挂在框架 `think\event\LogWrite` 事件上，日志落盘前把密码/令牌/密钥类字段与 `Bearer`、`sk-` 开头的值打码（含 SQL 日志与堆栈），上面那份逐字段脱敏仍保留。

<a id="field-render"></a>
