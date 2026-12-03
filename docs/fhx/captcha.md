# 验证码统一出口 /captcha

> 事实来源：[vendor/topthink/think-captcha/src/CaptchaService.php](../../vendor/topthink/think-captcha/src/CaptchaService.php)、
> [vendor/topthink/think-captcha/src/Captcha.php](../../vendor/topthink/think-captcha/src/Captcha.php)、
> [vendor/topthink/think-captcha/src/helper.php](../../vendor/topthink/think-captcha/src/helper.php)、
> [config/captcha.php](../../config/captcha.php)、
> [app/admin/view/login/index.html](../../app/admin/view/login/index.html)、
> [app/admin/model/Admin.php](../../app/admin/model/Admin.php)、
> [app/admin/controller/Login.php](../../app/admin/controller/Login.php)、
> [app/api/controller/Yzm.php](../../app/api/controller/Yzm.php)、
> [app/common/functions/security.php](../../app/common/functions/security.php)、
> [app/install/data/web.sql](../../app/install/data/web.sql)

框架里验证码**只有一个出口**：`think-captcha` 注册的全局路由 `GET /captcha`。
插件**不要再自建 `verify` / `captcha` 动作**，统一走这条出口。

## 一、先分清两条通道

| | 通道 A：Session 通道（默认） | 通道 B：`sid` 无状态通道 |
|---|---|---|
| 生成 | `GET /captcha/[:config]` → `CaptchaController@index` | `GET api/yzm?sid=xxx`（[app/api/controller/Yzm.php](../../app/api/controller/Yzm.php)） |
| 存放 | Session `captcha.key`（bcrypt hash） | 同一份 hash 另写 `Cache::key.cap.{sid}`，TTL **600 秒** |
| 校验 | `captcha_check($code)` / 验证器规则 `captcha` | `checkCaptcha($sid, $code)` |
| 依赖 | 必须有 Session + Cookie 能带上 | **不依赖 Cookie**，天然支持跨域 iframe / 纯接口 |
| 典型场景 | 后台登录页 | H5 填表页、嵌入脚本、小程序/APP 提交 |

选哪条只看一件事：**提交方能不能带上本站 Cookie**。能带就用 A（简单），
跨域嵌入或走接口就用 B（必须显式回传 `sid`）。

## 二、通道 A：路由与三个函数

`think-captcha` 的 Service 在 `boot()` 里做两件事
（[CaptchaService.php:11-22](../../vendor/topthink/think-captcha/src/CaptchaService.php#L11-L22)）：

```php
Validate::maker(function ($validate) {          // 给验证器注册一条 captcha 规则
    $validate->extend('captcha', function ($value) { return captcha_check($value); }, ':attribute错误!');
});

$this->registerRoutes(function (Route $route) { // 全局路由（不区分应用）
    $route->get('captcha/[:config]', "\\think\\captcha\\CaptchaController@index");
});
```

三个全局helper（[helper.php](../../vendor/topthink/think-captcha/src/helper.php)）：

| 函数 | 行为 | 位置 |
|---|---|---|
| `captcha($config=null)` | 直接产出图片 Response（`Captcha::create`） | [20 行](../../vendor/topthink/think-captcha/src/helper.php#L20) |
| `captcha_src($config=null)` | 拼 URL：`Route::buildUrl('/captcha' . ($config ? "/{$config}" : ''))` | [29-32 行](../../vendor/topthink/think-captcha/src/helper.php#L29-L32) |
| `captcha_check($value)` | `Captcha::check($value)`，**读 Session** | [51-54 行](../../vendor/topthink/think-captcha/src/helper.php#L51-L54) |

### 后台登录页就是标准范例

[app/admin/view/login/index.html:76-83](../../app/admin/view/login/index.html#L76-L83)：

```html
{if $system['code']}
    <input type="text" name="vercode" class="layui-input" lay-verify="required" />
    <img id="captchaImg" src="{:captcha_src()}" onclick="this.src=this.src+'?id='+Math.random()" />
{/if}
```

三个要点：**开关包一层 `{if}`**、`name` 必须是 `vercode`、点击换图靠给 `src` 拼随机数（绕过浏览器缓存）。

服务端校验链路：
[Login.php:69](../../app/admin/controller/Login.php#L69) 把系统配置 `code` 当参数传进去 →
[Admin.php:9-14](../../app/admin/model/Admin.php#L9-L14) 判断后调 `captcha_check()`，
失败返回 `['code'=>0,'msg'=>'Login verification code error']`（**这条文案没有走 `fy()`，前端直接显示英文原文**）。

开关本身是「系统配置 → 基础配置」里的 `code` 项（`radio`，`0:关闭,1:开启`，`issystem=1`），
建表数据见 [app/install/data/web.sql:325](../../app/install/data/web.sql#L325)。后台改完即生效，无需清缓存。

## 三、通道 B：`sid` 流程（跨域/接口场景）

```text
1) 前端先取 sid：      GET api/yzm            → 不传 sid 时返回当前会话 ID（{sid: "..."}）
2) 拉验证码图片：      GET api/yzm?sid=xxx    → 该 sid 作为 Session ID 生成图片，
                                                并把 hash 同时写入 Cache::key.cap.{sid}（600s）
3) 提交时回传：        POST 业务接口  带 sid + 验证码字段
4) 服务端校验：        checkCaptcha($sid, $code)  → 只查 Cache，不碰 Cookie
```

生成端代码：[Yzm.php:25-41](../../app/api/controller/Yzm.php#L25-L41)——
`sid` 缺省时返回 `app('session')->getId()`，有则 `setId($sid)`，随后 `ob_clean()` + `captcha()`，
从 Session 取出 `captcha.key` 再 `Cache::set('key.cap.'.$sid, $key, 600)`。

校验端 `checkCaptcha()`：[app/common/functions/security.php](../../app/common/functions/security.php) 里的 `checkCaptcha`（只引函数名不引行号——行号会随该文件增删漂移，看着仍在总行数范围内却可能已指到别的方法；要定位就 `grep -n 'function checkCaptcha' app/common/functions/security.php`）

| 规则 | 实现 |
|---|---|
| `sid` 必须是 **32 位十六进制** | `preg_match('/^[a-f0-9]{32}$/', $sid)`，不合规直接 false（防止被当任意缓存 key 探测） |
| 缓存不存在 → false | `Cache::has('key.cap.'.$sid)` |
| 比对 | `mb_strtolower($code)` 后 `password_verify()`，**大小写不敏感** |
| 一次性 | 校验成功后立刻 `Cache::delete()`，同一个码**不能用两次** |

> **注释与实现不一致**：`security.php` 里 `checkCaptcha` 的块注释写的是
> 「`key.cap.{sid}`，TTL 300s」，而生成端实际是 `Cache::set(..., $key, 600)`
> （[Yzm.php:38](../../app/api/controller/Yzm.php#L38)）。**以代码为准：10 分钟**。
> 要改有效期就改 `Yzm.php` 的 600，并把注释一起改。此条已收录进 [常见问题](../faq.md)。

> `checkCaptcha` 是**全局函数**（放在 `app/common/functions/security.php`，
> 不在 api 应用里），后台、前台、插件都能直接调；
> [app/api/common.php:7-11](../../app/api/common.php#L7-L11) 的注释记录了这次下沉的原因。

## 四、配置项：能改的就两项

[config/captcha.php](../../config/captcha.php) 全文只有：

```php
return ['fontSize' => 60, 'length' => 4];
```

其余参数（`codeSet`、`useZh`、`math`、`imageW/H`、`bg`、`alpha` 等）都用
[Captcha.php](../../vendor/topthink/think-captcha/src/Captcha.php) 的**类属性默认值**
（`length=5`、`fontSize=25`、`useCurve/useNoise=true`、`codeSet` 去掉了易混字符，见
[36-66 行](../../vendor/topthink/think-captcha/src/Captcha.php#L36-L66)），
`configure()` 只把**同名属性**逐个赋值（[98-102 行](../../vendor/topthink/think-captcha/src/Captcha.php#L98-L102)），
写错键名不会报错、只会静默忽略。

> 包里还有一份 [vendor/topthink/think-captcha/src/config.php](../../vendor/topthink/think-captcha/src/config.php)，
> 但 `CaptchaService` **没有 `register()` 去合并它**，`think\Service` 基类也不自动合并——
> 所以那份文件在当前工程里**不生效**，`config('captcha')` 就是宿主 `config/captcha.php` 那两个键。

### `captcha_src('xxx')` 的参数语义（最容易误解）

路由是 `captcha/[:config]`，但 `$config` **不是任意字符串**，而是**配置子键名**：

```php
$config = is_null($config) ? $this->config->get('captcha', [])
                            : $this->config->get('captcha.' . $config, []);   // 注意是二级键
```

所以 `captcha_src('math')` 在当前配置下取到空数组（`config('captcha.math')` 不存在）
→ 两个覆盖键全部失效，**落到类默认值：`length` 变回 5、`fontSize` 变回 25**（比宿主配置少一位、小一号）。
要真用多套样式，先在 `config/captcha.php` 里加二级键：

```php
return [
    'fontSize' => 60,
    'length'   => 4,
    'math'     => ['math' => true],   // ← /captcha/math 才有意义
];
```

> 改 `config/` 属于红线操作（见 [AGENTS.md](../../AGENTS.md)），需要人工确认后再动。

## 五、校验行为的四个特性

`Captcha::check()`（[155-170 行](../../vendor/topthink/think-captcha/src/Captcha.php#L155-L170)）与
`generate()`（[110-147 行](../../vendor/topthink/think-captcha/src/Captcha.php#L110-L147)）决定了：

1. **存储是 bcrypt hash**（`PASSWORD_BCRYPT, cost=10`），不是明文，缓存/会话被读也不直接泄露答案。
2. **大小写不敏感**：比对前 `mb_strtolower($code,'UTF-8')`。
3. **一次性**：`check` 成功即 `session->delete('captcha')`；通道 B 同理删缓存。
   所以「提交表单失败后重提，提示验证码错误」是正常行为，前端要在失败回调里**主动刷新图片**。
4. **Session 里没有 `captcha` 就直接 false**（不报「已过期」之类区分），
   与 Session 未启动是同一个表现——排障时先看 Cookie 有没有带上（`config/cookie.php` 与
   `samesite=Lax` 的影响见 [系统架构](../intro/architecture.md)）。
5. **`expire` 是个不起作用的装饰**：类属性与包配置里都有 `expire=1800`，但
   `check()` 从头到尾没读过它（全工程仅 [Captcha.php:38](../../vendor/topthink/think-captcha/src/Captcha.php#L38)
   与包内 config 两处出现）。**通道 A 的实际有效期 = Session 有效期**（`config/session.php`）；
   只有通道 B 有真正独立的 600 秒 TTL。

## 六、中间件现状（为什么通道 B 必须存在）

| 应用 | `SessionInit` | 文件 |
|---|---|---|
| `admin` | ✅ 启用 | [app/admin/middleware.php:9](../../app/admin/middleware.php#L9) |
| `index` | ✅ 启用 | [app/index/middleware.php:9](../../app/index/middleware.php#L9) |
| `api` | ❌ **注释掉了** | [app/api/middleware.php:12](../../app/api/middleware.php#L12) |
| 全局 | ❌ 注释掉（启用了自定义 `LoadLangPack`） | [app/middleware.php:8-10](../../app/middleware.php#L8-L10) |

`api` 应用没开 Session 中间件，`Session` 只在本请求内当临时容器用（生成 hash 后立刻转写进 Cache），
这正是通道 B 用 `Cache + sid` 而不是 `Session + Cookie` 的原因。
**别在 `api` 里用 `captcha_check()`**——它读的是 Session，跨请求根本对不上。

## 七、二开检查清单

- [ ] 需要验证码的页面复用 `/captcha`，插件不自建 `verify`/`captcha` 动作。
- [ ] 后台/前台同域页：`{if $system['code']}` + `name="vercode"` + `captcha_check()`。
- [ ] 跨域嵌入/接口：`api/yzm` 拿 `sid` → 提交回传 `sid` → `checkCaptcha($sid,$code)`。
- [ ] 校验失败一定要重新拉图（一次性），并确认图片 `src` 带随机数。
- [ ] 想加新样式：先加 `config/captcha.php` 的二级键，再写 `captcha_src('键名')`。
- [ ] 不改 `vendor/topthink/think-captcha/**`（红线）；需要额外能力就在宿主写自己的控制器/函数。
