### ThinkPHP 8.0.0+ Addons Package

当前版本：`v1.2.7`

#### 更新日志

**v1.2.7**（2026-12-01）
- **停用/未安装的插件不再注册钩子监听器**：`Service::autoload()` 原先对 `addons/` 下所有含 `Plugin.php` 的目录一视同仁，插件停用或卸载后（代码已搬回插件目录）其 `Plugin.php` 里基类之外的方法仍被登记成同名事件监听器，宿主触发同名钩子时照样被调到——监听器指向的类可能已经半残，属于「停用了还在跑」。现在只登记 `info.json` 里 `install` 与 `status` 都非空的插件
- 状态来源不经过 `addons_list` 缓存，**直读各插件的 `info.json`**（新增私有方法 `activeAddonMap()`，每请求只算一次）：那个缓存被后台清空后，`get_addons_list()` 会走一遍全目录递归扫描（7 个插件 395 个文件实测 130 毫秒），而本方法在启动期被调用，替后台买单的会是下一个普通请求；7 个小文件直接读约几十微秒，也不存在缓存滞后误判

- **函数文件、路由文件、服务绑定、命令、控制台配置也按同一份启用名单过滤**（`loadFun()` / `loadRoutes()` / `loadService()` / `loadCommand()` / `loadConfig()`）：此前只有钩子看了启用状态，这五类仍对停用插件生效——插件带 `fun.php` 时，停用后里面的函数照样全局定义（与别的插件重名会致命报错）；`route.php` 的路由、`service.json` 的绑定、`command.php` 与 `console.php` 的命令同样照旧生效。现在停用一个插件，它的六类运行时挂载一起停
- **去掉 hooks 缓存**：`Service::loadEvent()` 不再读写 `Cache::get('hooks')` / `Cache::set('hooks')`。原缓存没有失效点，导致「启用/停用插件」「给 `Plugin.php` 新增或删除钩子方法」在非调试模式下长期不生效，只能手工清 `runtime/cache`；现在每请求直接取 `addons.hooks` 配置（该配置已由 `autoload()` 每请求按当前插件目录重建），少一次缓存文件读写，状态变更下一请求即生效
- 兼容性：`config/addons.php` 里 `autoload=false` 手工配置 hooks 的场景不受影响（仍按配置注册）；行为变化两处——停用插件不再触发自身钩子（`AddonsInit` 同样不再触发，属预期），停用插件目录里的 `fun.php` / `route.php` / `service.json` / `command.php` / `console.php` 也不再加载（因此插件的 `uninstall()` 不要依赖 `fun.php` 里定义的函数，需要在停用状态下卸载的场景请把用到的函数搬进 `Plugin.php` 或类里）；旧 `hooks` 缓存键此后无人读取，留着无害，清一次缓存即消失
- `Version::VERSION` 同步更新为 `1.2.7`（与 tag 同步）
**v1.2.6**（2026-12-01）
- **启动提速：`Service::getAddonsDirList()` 改轻量扫描，后台与前台每个请求省约 130 毫秒**：原实现调 `FileHelper::getFolder()`，会为插件目录下每个子目录递归遍历全部子文件计算体积，并采集 20 项元数据（体积、atime/mtime/ctime、可读可写、inode、owner 等）；而本类 6 处调用（`loadService`/`autoload`/`loadRoutes`/`loadCommand`/`loadFun`/`loadConfig`）实际只用到 `type` 与 `path_name` 两个字段。7 个插件、395 个文件的实测代价是每请求 130 毫秒，且属固定成本——插件越多越慢
- 新增私有方法 `scanAddonsDir()`：`realpath` + `scandir` 只取目录项，返回 `type`/`name`/`path_name` 三项，实测 1.3 毫秒；新旧实现返回的插件目录路径集合逐个比对完全一致
- 影响面仅限启动阶段的目录枚举：`helper.php` 的 `get_addons_list()`（后台插件列表页显示体积，带 `addons_list` 缓存）仍走 `FileHelper::getFolder()`，体积数据不变
- 一处可感知变化：插件枚举顺序由「按格式化体积降序」（文件大小一变顺序就漂）改为「按目录名」，钩子注册先后因此稳定可预期

**v1.2.5**（2026-11-14）
- **新增 `addon_rewrite_pattern()`：伪静态路由变量的匹配字符集改为全框架唯一来源（修复带横杠的参数值 404）**：此前地址生成端 `addon_rewrite_usable()` 自己写死 `[\w\.]+`，路由注册端沿用框架 `default_route_pattern`（同样不含横杠），两侧对「什么值能当路径段」各写各的。溯源码带连字符（老 UUID 码、企业自有码都可能有）时，`completeMatch(true)` 会让整条规则匹配失败，请求退回控制器解析并 404
- 统一字符集放宽为 `[\w.\-]+`（字母、数字、下划线、点、横杠）：`addon_rewrite_usable()` 与 `Service::boot()` 注册路由时都只读这一个函数，保证「能生成的地址」一定「能被匹配」，不再出现生成端放行、匹配端拦截
- `Service` 新增私有方法 `routeVarPattern()`：从规则模板中抓 `<name>` 变量名，按上述字符集生成 `->pattern()`，插件前台路由与域名路由两处注册均已挂上；`addon_rewrite_pattern()` 不存在时降级为字面量 `[\w.\-]+`
- **增强 `addon_url()` 第三个参数（无破坏性变更）**：传 `true` 时行为不变（取当前请求域名）；传字符串时直接用它作域名前缀（去尾部 `/` 后拼接），供命令行等没有请求上下文的场景显式传入站点域名（如 `config('app.app_host')`），避免无 Host 时退化成 `http:///...` 畸形地址
- `think\addons\Controller::__construct()` 参数改为显式可空 `?App $app = null`，消除 PHP 8.4 对隐式可空的废弃告警
- `Version::VERSION` 同步更新为 `1.2.5`（与 tag 同步）

**v1.2.4**（2026-09-28）
- **修复插件前台视图过滤器（`filter`）不生效，并统一视图对象语义（无破坏性变更）**：控制器基类 `think\addons\Controller` 的 `$this->view` 由「模板驱动实例」改为「视图管理器（`think\View` 外壳）」。原写法 `$this->view = View::engine('Think')` 持有的是 `think\view\driver\Think` 驱动，其 `fetch()` / `display()` 返回 `void` 且直接输出，绕过了 `think\View` 外壳的 `getContent()`——而 `getContent()` 既是视图 `filter` 的唯一执行点、又自带输出缓冲（v1.2.3 的 `display()` 修复正是为此在基类内自行兜底）
- 现基类改用与后台基类一致的 `$this->app->view`（视图外壳）：`fetch()` / `display()` 直接返回外壳处理后的字符串，注册在 `$this->view` 上的 `filter` 正常生效（如开发者模式下向页面注入「当前页面的模板文件是 XXX」注释，此前在插件前台完全不会出现）；`view_path` 仍按当前插件目录配置，插件模板解析不受影响
- 说明：`think\View` 是容器单例、`Manager::driver()` 亦缓存驱动实例，故 `View::engine('Think')` 与 `$this->app->view->engine()` 本就是同一对象——本改动不改变插件间的隔离现状，仅把视图语义统一到外壳（有需要的场景请自行 `clone` 驱动再 `config()`）
- 兼容性：`fetch()` / `display()` / `assign()` 对外签名与调用方式不变，`display()` 返回渲染字符串的语义与 v1.2.3 保持一致，基类内原先的 `ob_start` 兜底改由外壳统一承担
- `Version::VERSION` 同步更新为 `1.2.4`（与 tag 同步）

**v1.2.3**（2026-09-28）
- `Version::VERSION` 同步更新为 `1.2.3`（与 tag 同步）

**v1.2.2**（2026-09-26）
- **新增伪静态 301 规范化（SEO，无破坏性变更）**：插件配置了 `rewrite` 伪静态规则后，经原生插件路由（`/addons/...`）访问的 GET/HEAD 请求会 301 重定向到对应的伪静态地址，让搜索引擎只收录规范地址，避免同一内容因两份地址被判为重复内容
- 重定向目标由 `addon_rewrite_url()` 生成，与插件内部 `addon_url()` 的输出完全一致，且仅在规则已真实注册到框架路由表时采用，不会跳转到打不开的地址；目标与当前路径一致时跳过，杜绝循环重定向
- 仅 GET/HEAD 请求跳转，POST 等写操作保持原样（避免丢失请求体）；未配置伪静态、规则未命中或尚未同步到 `route` 的插件不受影响，行为与升级前完全一致
- 实现位于 `src/addons/Route.php`：`Route::execute()` 在控制器实例化前统一处理，插件无需做任何改动
- `Version::VERSION` 同步更新为 `1.2.2`（与 tag 同步）

**v1.2.1**（2026-09-22）
- 文档修正：v1.2.0 的兼容性说明由「无破坏性变更」限定为「本包内无破坏性变更」——升级 v1.2.0 仅影响自行重写 `display()` / `success()` / `error()` 等方法的第三方插件（比本包更窄的签名会与加宽后的基类冲突，需按本包签名对齐）；仅继承使用、未重写的插件不受影响
- `Version::VERSION` 同步更新为 `1.2.1`（与 tag 同步）

**v1.2.0**（2026-09-22）
- **控制器基类新增公共跳转/响应能力（本包内无破坏性变更）**：新增 trait `think\addons\traits\Jump`（`success` / `error` / `result` / `redirect` / `getResponseType`），由 `think\addons\Controller` 默认引入，行为与宿主应用 `app\BaseController` 对齐（统一 `code/msg/data/url/wait` 结构、HTML 渲染跳转模板、Ajax/JSON 直接输出 json 且 error 自动注入 token）
- 插件控制器不再需要自带一份跳转/报错方法；zhengshu 等插件可删除本地重复实现
- HTML 跳转模板：优先读取宿主项目 `config/jump.php` 的 `dispatch_success_tmpl` / `dispatch_error_tmpl`；未接入该配置的项目回退本包内置模板 `src/addons/tpl/dispatch_jump.tpl`（零外部资源依赖）
- `display()` 签名加宽为 `display($content, $vars, $config, $options)`：后两个参数兼容源项目 4 参数调用形式并忽略，兼容逻辑从插件上移至本包
- 新增版本标记类 `think\addons\Version`（`VERSION` 常量，发版时与 tag 同步更新），供宿主系统做运行时能力检测；手工同步 vendor 的部署方式下不依赖可能滞后的 composer 元数据
- `info.json` 兼容性声明新增可选字段 `require_framework`（由宿主项目检查，见下文说明）

**v1.1.5**（2026-09-22）
- 修正 README 的 `rewrite` 配置示例结构：原示例为列表 + `name` 字段（`[['name' => 'rewrite', ...]]`），而 `get_addons_config()` 读取的是关联结构（`$config['rewrite']['value']`），照抄会导致插件取不到 `rewrite`、伪静态不生效；现改为与真实配置一致的 `'rewrite' => [...]`
- 修正 README 示例中伪静态规则的键值方向：原示例为「键 = 控制器/操作、值 = 路径」，与实现及 `config/addons.php` 的 `route` 方向相反；现改为「键 = URL 规则模板（支持 `<name>` 必填段、`[<name>]` 可选段）、值 = 目标地址（`插件/控制器/操作`）」，并补充规则方向与 `addon_url()` 输出对应关系的说明
- 纯文档修正，`src/` 代码与 v1.1.4 完全一致

**v1.1.4**（2026-09-22）
- **增强 `addon_url()`（无破坏性变更）**：插件在自身 `config.php` 里配置了 `rewrite` 伪静态规则时，`addon_url()` 会按「插件/控制器/操作」反查规则并填充 `<name>` / `[<name>]` 占位符，直接生成伪静态地址；未配置规则、规则未命中、或规则尚未同步到 `config/addons.php` 的 `route` 时，回退原有原生路由拼接，输出与升级前一致
- 参数分配策略：能被规则占位符吃下的参数并入路径段（要求值匹配 `[\w\.]+`，与框架 `default_route_pattern` 一致），其余自动以查询串追加——如含逗号的值（`A,B,C`）不会进入路径段，避免被框架解析成多个键值对
- 新增内部辅助函数 `addon_rewrite_usable()`（参数值是否可用作路径段）、`addon_rewrite_fill()`（填充规则模板）、`addon_rewrite_registered()`（回查路由表）、`addon_rewrite_url()`（按插件 `rewrite` 反查并生成地址，结果按插件名缓存，避免模板高频调用时重复读配置与数据表）
- `addon_rewrite_registered()` 会在生成前回查 `config('addons.route')`，仅当「规则模板 + 目标地址」双匹配时才采用：多个插件映射同一路径时 `route` 表只保留一条生效，若不校验会为落败的插件生成指向其它插件的地址
- 插件不再需要自行维护地址生成类，插件内任意位置统一调用 `addon_url()` 即可，由本包决定输出伪静态还是原生路由

**v1.1.3**（2026-09-22）
- 修复插件前台「插件控制器 XXX 未找到」误报：控制器在构造/初始化期间抛出的 `HttpResponseException`（业务 `error()` / `success()` / `redirect()` 跳转）此前被实例化处的 `catch (\Exception)` 一并捕获并改写成 404；现于 `src/addons/Route.php` 中在该 catch 之前新增 `catch (HttpResponseException $e) { throw $e; }` 予以放行，由框架正常输出业务跳转响应

**v1.1.2**（2026-09-21）
- 新增 `addon_url()`：生成插件访问地址，插件名显式写在第一段（如 `addon_url('test/index/link')`），在后台、其它应用、插件自身模板等任意上下文均可正确生成
- `addon_url()` 参数以「键/值」逐段追加、不做 `rawurlencode`、不追加 URL 后缀；仅传插件名时返回插件目录（`/addons/test`），便于拼接插件内文件路径
- **移除 `addons_url()`（破坏性变更）**：其插件名只取自当前请求上下文（`$request->addon`），在后台/其它应用中会生成 `/addons//index/...` 一类错误地址，且第 3、4 个参数顺序与 `addon_url()` 相反、极易误用；仍在调用该函数的代码请改用 `addon_url()`
- 文档与示例统一改用 `addon_url()`；框架自带插件 `addons/wechat` 的示例模板 `view/info.html` 同步替换

**v1.1.1**（2026-08-26）
- 修复配置项删除后插件配置页渲染崩溃
- 补记：本次发布当时未同步更新本文件的版本号与更新日志，故于 v1.1.2 一并补录

**v1.1.0**（2026-07-31）
- 插件配置统一管理：新增「文件默认值 + `addon_config` 数据表存储」双层配置架构
- 扩展 `get_addons_config()`：数据库配置值自动覆盖文件默认值，新增 `$type=true` 返回简化键值映射
- 增强 `set_addons_config()`：写入 `config.php` 的同时将配置值同步到 `addon_config` 数据表
- 新增 `get_addons_db_config()`：读取数据表配置（带缓存，缓存键 `addon_config_{插件名}`）
- 新增 `get_addons_config_value()` / `set_addons_config_value()`：单个配置项便捷读写
- 完善降级兼容：`addon_config` 表未创建时自动回退纯文件模式，不影响已有插件运行
- 文档：`info.json` 新增版本兼容性声明字段说明（`require_php` / `require_crm` / `max_crm`，由宿主项目在安装/升级/启用时检查）

**v1.0.4**（2025-06-30）
- 多应用安全隔离：插件路由仅在 `index` 应用中注册和执行，防止 admin/install 等管理应用路由污染
- 路由注册前自动检查插件启用状态，已禁用插件的路由将被跳过
- 插件目录扫描增加缓存机制，减少重复 IO 提升性能
- 修复 `loadService()` 中 `json_decode` 错误解析文件路径而非文件内容的 Bug
- 插件路由参数校验提前至事件触发之前，增强安全性
- 移除 `getInfo()` 中自动附加 URL 的冗余逻辑

**v1.0.3**
- 新增 `get_addons_menu()` 获取插件菜单
- 新增 `get_addons_list()` 获取插件列表（含缓存）
- 完善插件安装/卸载生命周期

#### 环境

- php >=8.0.0
- ThinkPHP ^8.0.0（支持多应用模式）

#### 安装
```php
composer require ymwl/think8-addons
```

#### 配置

系统安装后会自动在 `config` 目录中生成 `addons.php` 的配置文件

#### 公共配置

```php
declare(strict_types=1);

return [
    // 是否自动读取取插件钩子配置信息
    'autoload' => false,
    // 当关闭自动获取配置时需要手动配置hooks信息
    'hooks' => [
        // 可以定义多个钩子
        'testhook' => 'test' // 键为钩子名称，用于在业务中自定义钩子处理，值为实现该钩子的插件，
        // 多个插件可以用数组也可以用逗号分割
    ],
    'route' => [],
    'service' => [],
];
```

或者在多应用中 `config` 目录中新建`addons.php`,内容为:

```php
<?php

declare(strict_types=1);

return [
    // 是否自动读取取插件钩子配置信息
    'autoload' => false,
    // 当关闭自动获取配置时需要手动配置hooks信息
    'hooks' => [
        // 可以定义多个钩子
        'testhook' => 'test' // 键为钩子名称，用于在业务中自定义钩子处理，值为实现该钩子的插件，
        // 多个插件可以用数组也可以用逗号分割
    ],
    'route' => [],
    'service' => [],
];

```

#### 创建插件
> 创建的插件可以在view视图中使用，也可以在php业务中使用

安装完成后访问系统时会在项目根目录生成名为`addons`的目录,在该目录中创建需要的插件.

下面写一个例子：

#### 创建`test`插件
> 在`addons`目录中创建`test`目录

#### 创建`钩子`实现类
> 在`test`目录中创建 `Plugin.php` 类文件.注意:类文件首字母需大写

#### 插件`info.json`文件基础信息

```shell
{
    "name": "test",
    "title": "插件测试",
    "description": "ThinkPHP8 插件测试",
    "website": "https://github.com/ymwl/think8-addons",
    "status": "0",
    "is_admin": "0",
    "is_index": "0",
    "install": "1",
    "author": "zx80com@163.com",
    "version": "1.0.0",
    "require_php": "8.0.0",
    "require_crm": "5.0.0",
    "max_crm": "6.0.0"
}
```

**版本兼容性声明字段（可选）**：

| 字段 | 说明 |
|------|------|
| `require_php` | 插件要求的最低 PHP 版本 |
| `require_crm` | 插件要求的最低宿主系统版本（对比宿主项目 `config/version.php` 的 `version`） |
| `max_crm` | 插件兼容的最高宿主系统版本 |
| `require_framework` | 插件要求的最低插件框架版本（对比本扩展包版本，v1.2.0+ 由宿主项目检查） |

> 四个字段均为可选，未声明时自动跳过对应检查项，老插件无需修改。
> 兼容性检查由宿主项目在插件**安装、升级、启用**时执行（符号象CRM 中为 `app/admin/service/AddonLifecycle.php` 的 `checkCompatibility()` 方法），本扩展包不包含该逻辑。其中 `require_framework` 的版本取值优先读本扩展包代码自带的 `think\addons\Version::VERSION`，不可用时回退 composer 元数据，手工同步 vendor 的部署方式下判断同样准确。

### 插件`Plugin.php`文件基础信息

```php
<?php
namespace addons\test;	// 注意命名空间规范

use think\Addons;

/**
 * 插件测试
 * @author zx80com@163.com
 */
class Plugin extends Addons	// 需继承think\Addons类
{
    /**
     * 插件安装方法
     * @return bool
     */
    public function install()
    {
        return true;
    }

    /**
     * 插件卸载方法
     * @return bool
     */
    public function uninstall()
    {
        return true;
    }

    /**
     * 实现的testhook钩子方法
     * @return mixed
     */
    public function testhook($param)
    {
        // 调用钩子时候的参数信息
        print_r($param);
        // 当前插件的配置信息，配置信息存在当前目录的config.php文件中，见下方
        print_r($this->getConfig());
        // 可以返回模板，模板文件默认读取的为插件目录中的文件。模板名不能为空！
        return $this->fetch('info');
    }

}
```

#### 创建插件配置文件

> 在test目录中创建`config.php`配置文件，插件配置文件可以省略。

```php
return [
    'rewrite' => [
        'title'  => '伪静态',
        'type'   => 'array',
        'value'  => [
            // 键 = URL 规则模板（ThinkPHP 路由语法，支持 <name> 必填段、[<name>] 可选段）
            // 值 = 目标地址「插件/控制器/操作」
            '/'          => 'test/index/index',
            '/link'      => 'test/index/link',
            '/link/<id>' => 'test/index/link',
        ],
        'rule'   => 'required',
        'msg'    => '',
        'tip'    => '',
        'ok'     => '',
        'extend' => '',
    ],
];
```

> 规则方向为「键 = URL 规则模板、值 = 目标地址（`插件/控制器/操作`）」，与 `config/addons.php` 中同步生成的 `route` 一致。上例中 `addon_url('test/index/link')` 生成 `/link`，`addon_url('test/index/link', ['id' => 1])` 命中 `/link/<id>` 生成 `/link/1`。
>
> 插件只需配好 `rewrite`，其内部（控制器、模板、后台等任意位置）生成地址时统一调用 `addon_url()` 即可：本扩展包会优先按 `rewrite` 输出伪静态地址，未命中时回退原生插件路由，**无需为插件单独编写地址生成类**（v1.1.4+）。
>
> `rewrite` 在保存配置或启用插件时由宿主系统同步进 `config/addons.php` 的 `route`；两者不一致时 `addon_url()` 回退原生路由，不会生成打不开的地址。
>
> 经原生插件路由地址（`/addons/...`）访问时，本扩展包会 301 重定向到对应的伪静态地址（v1.2.2+，仅 GET/HEAD），让搜索引擎只收录伪静态这一份规范地址，避免重复内容分散权重；伪静态地址直达不受影响，POST 等写操作不跳转。

#### 创建钩子`模板`文件
> 在test->view目录中创建info.html模板文件，钩子在使用fetch方法时对应的模板文件。

```html
<h1>hello tpl</h1>

如果插件中需要有链接或提交数据的业务，可以在插件中创建controller业务文件，
要访问插件中的controller时使用addon_url生成url链接。
如下：
<a href="{:addon_url('test/index/link')}">link test</a>
或
<a href="{:addon_url('test/index/link', ['id' => 1])}">link test</a>
格式为：
插件名为第一段，第二段为controller中的类名[多级控制器可以用.分割]，第三段为controller中的方法，其余为附加参数
```

#### 创建插件的`controller`文件
> 在test目录中创建controller目录，在controller目录中创建Index.php文件
> controller类的用法与tp6中的controller一致

```php
<?php
namespace addons\test\controller;

use think\addons\Controller;

class Index extends Controller
{
    public function link()
    {
        echo 'hello link';
    }
}
```

> v1.2.0 起建议继承 `think\addons\Controller`，即可直接使用下方「控制器公共方法」中的跳转/响应能力；不继承时也可单独 `use think\addons\traits\Jump;` 引入。

#### 控制器公共方法（v1.2.0+）

> 由 trait `think\addons\traits\Jump` 提供，`think\addons\Controller` 已默认引入，
> 行为与宿主应用 `app\BaseController` 保持一致，插件无需自带实现。

```php
// 操作成功跳转（HTML 请求渲染跳转页，Ajax/JSON 请求直接输出 json）
$this->success('操作成功', addon_url('test/index/res', ['id' => 1]), $data, 3);

// 操作失败跳转（Ajax 请求时自动向 data 注入 token）
$this->error('参数错误');

// 返回封装后的 API 数据（code/msg/time/data，不跳转）
$this->result($data);

// URL 重定向
$this->redirect(addon_url('test/index/index'));
```

规则说明：

- 返回结构统一为 `code` / `msg` / `data` / `url` / `wait`（`result()` 为 `code` / `msg` / `time` / `data`）；
- HTML 请求渲染跳转模板：优先读宿主项目 `config/jump.php` 的 `dispatch_success_tmpl` / `dispatch_error_tmpl`，未接入该配置的项目回退本包内置模板 `src/addons/tpl/dispatch_jump.tpl`；
- Ajax/JSON 请求（`isAjax()` / `isJson()`）直接输出 `json`，不渲染模板；
- 跳转类方法均通过 `HttpResponseException` 抛出响应，在 `initialize()`（控制器初始化）阶段同样可用。

> **兼容性提示**：插件删除本地跳转方法、依赖本能力时，应在 `info.json` 声明
> `"require_framework": "1.2.0"`，避免在不满足版本的老站点上安装后报“方法不存在”错误
> （需宿主项目支持该字段检查，符号象CRM 已支持）。
> 另：插件若自行重写 `display()` / `success()` / `error()` 等方法，签名不得比本包更窄
> （如 `display($content, $vars)`），否则在 v1.2.0+ 下会因签名不兼容产生致命错误，需按本包签名对齐。

#### 使用钩子
> 创建好插件后就可以在正常业务中使用该插件中的钩子了
> 使用钩子的时候第二个参数可以省略

#### 模板中使用钩子

```html
<div>{:hook('testhook', ['id'=>1])}</div>
```

#### php业务中使用
> 只要是 ThinkPHP 正常流程中的任意位置均可以使用

```php
hook('testhook', ['id'=>1])
```

#### 插件公共方法
```php
/**
 * 处理插件钩子
 * @param string $event 钩子名称
 * @param array|null $params 传入参数
 * @param bool $once 是否只返回一个结果
 * @return mixed
 */
function hook($event, $params = null, bool $once = false);

/**
 * 读取插件的基础信息
 * @param string $name 插件名
 * @return array
 */
function get_addons_info($name);

/**
 * 获取插件配置信息（文件默认值 + 数据库覆盖，详见下方「插件配置管理」章节）
 * @param string $name 插件名
 * @param bool $type false=返回完整配置结构（默认），true=返回简化的 键=>值 映射
 * @return mixed|array
 */
function get_addons_config($name, $type = false);

/**
 * 设置插件配置信息（写入 config.php 文件并同步到 addon_config 数据表）
 * @param string $name 插件名
 * @param array $array 完整配置结构数组
 * @return mixed|bool
 */
function set_addons_config($name = '', $array = []);

/**
 * 读取 addon_config 数据表中指定插件的配置值（带缓存）
 * @param string $name 插件名
 * @return array 配置键=>配置值 映射
 */
function get_addons_db_config($name);

/**
 * 读取插件单个配置项的值
 * @param string $name 插件名
 * @param string $field 配置键
 * @param mixed $default 配置不存在时的默认值
 * @return mixed
 */
function get_addons_config_value($name, $field, $default = null);

/**
 * 写入插件单个配置项的值（仅写数据表，不修改 config.php）
 * @param string $name 插件名
 * @param string $field 配置键
 * @param mixed $value 配置值（自动 JSON 序列化）
 * @return bool
 */
function set_addons_config_value($name, $field, $value);

/**
 * 获取插件Plugin的单例
 * @param string $name 插件名
 * @return mixed|null
 */
function get_addons_instance($name);

/**
 * 生成插件访问地址（插件名须显式写在第一段）
 *
 * 【优先伪静态】插件若在自身 config.php 中配置了 rewrite 伪静态规则（v1.1.4+），
 * 则先按「插件/控制器/操作」反查规则并填充占位符，命中时直接输出伪静态地址；
 * 未配置规则、规则未命中、或规则未同步到 config/addons.php 的 route 时，
 * 回退原生路由拼接，输出与未启用伪静态时一致。
 *
 * 插件名不取自当前请求上下文（$request->addon），
 * 在后台、其它应用、插件自身模板等任意上下文均可正确生成；
 * 参数以 键/值 逐段追加（不做 rawurlencode），也不追加 URL 后缀。
 *
 * @param string $url 形如 test/index/link；仅传插件名时返回插件目录（/addons/test）
 * @param array $params 附加参数
 * @param bool $domain 是否返回带域名的完整地址
 * @param bool $suffix 保留参数（兼容调用签名；当前不追加 url_html_suffix）
 * @return string
 */
function addon_url($url, $params = [], $domain = false, $suffix = false);

/**
 * 获取插件菜单
 * @param string $name 插件名
 * @return mixed|array
 */
function get_addons_menu($name);

/**
 * 获取插件列表（含缓存）
 * @return mixed|array
 */
function get_addons_list();

```

#### 插件配置管理（v1.1.0+）

> v1.1.0 起，插件配置采用「双层存储」架构：`config.php` 文件提供配置的**结构定义与默认值**，`addon_config` 数据表存储**用户修改后的实际值**，数据库值优先生效。

##### 一、两种存储方式的区别

| 维度 | `config.php` 文件 | `addon_config` 数据表 |
|------|------------------|----------------------|
| 角色 | 配置的结构定义 + 出厂默认值（“表单模板”） | 用户修改后的实际值（“用户数据”） |
| 内容 | 完整结构：`['rewrite'=>['type'=>'text','title'=>'伪静态','value'=>'0']]` | 扁平键值：`addon=test, field=rewrite, value="1"` |
| 来源 | 插件开发者随插件包发布 | 用户在后台配置页保存产生 |
| 生命周期 | 随插件文件分发、升级覆盖、删除 | 随数据库存在，升级不丢失 |
| 读取方式 | `require` PHP 文件（OPcache 加速） | SQL 查询 + 缓存（键 `addon_config_{插件名}`） |

##### 二、为什么需要数据表补充文件配置

1. **升级不丢配置**：`setConfig()` 保存配置时会覆写整个 `config.php`，插件升级时新版本自带的 `config.php` 会覆盖用户修改；配置值存入数据表后，升级只替换代码文件，用户值自动覆盖回来
2. **写入更安全**：避免生产环境插件目录只读导致写文件失败，以及并发写文件损坏、OPcache 旧值等问题
3. **卸载完整清理**：卸载插件时按 `WHERE addon='xxx'` 一次性清理配置，零残留
4. **可查询可审计**：表中含 `create_time`/`update_time`，可跨插件统一查看，随整库备份自动纳入备份策略

##### 三、数据表结构

> 建表脚本参见项目 `update/addon_config_table.sql`（表前缀按实际项目调整）

```sql
CREATE TABLE IF NOT EXISTS `ymwl_addon_config` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `addon` varchar(50) NOT NULL DEFAULT '' COMMENT '插件标识名',
  `field` varchar(100) NOT NULL DEFAULT '' COMMENT '配置键',
  `value` text COMMENT '配置值(JSON)',
  `create_time` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `update_time` int(11) NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_addon_field` (`addon`, `field`),
  KEY `idx_addon` (`addon`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='插件配置表';
```

未创建此表时所有函数自动降级为纯文件模式，不报错、不影响已有插件。

##### 四、get_addons_config() 使用详解

**函数签名**：`get_addons_config($name, $type = false)`

**参数说明**：

| 参数 | 类型 | 默认值 | 说明 |
|------|------|--------|------|
| `$name` | string | 无 | 插件名（addons 目录下的目录名） |
| `$type` | bool | `false` | `false`=返回完整配置结构（含 type/title/value 等字段定义，与历史行为一致）；`true`=返回简化的 配置键=>配置值 映射 |

**返回值**：插件不存在返回空数组 `[]`；否则返回合并后的配置数组。

**合并规则**：先读 `config.php` 作为基础，再用 `addon_config` 表中的值覆盖——若文件配置项是含 `value` 键的数组则仅覆盖其 `value`（保留 type/title 等结构），否则直接赋值。

```php
// 默认模式：完整结构（后台配置页渲染表单用）
$config = get_addons_config('test');
// ['rewrite' => ['type'=>'text', 'title'=>'伪静态', 'value'=>'1'], ...]
echo $config['rewrite']['value'];   // 数据库值优先，其次文件默认值

// 简化模式：键值映射（插件业务代码直接取值）
$values = get_addons_config('test', true);
// ['rewrite' => '1', ...]
```

##### 五、set_addons_config() 使用详解

**函数签名**：`set_addons_config($name = '', $array = [])`

**参数说明**：

| 参数 | 类型 | 说明 |
|------|------|------|
| `$name` | string | 插件名 |
| `$array` | array | 完整配置结构数组（与 get_addons_config 默认返回格式一致） |

**返回值**：插件不存在返回空数组 `[]`；写入成功返回写入字节数（`file_put_contents` 结果），失败返回 `false`。

**写入行为**：
1. 将完整结构写入插件目录 `config.php`（保持原有行为）
2. 提取各配置项的 `value`（无 value 键则取项本身），JSON 序列化后 upsert 到 `addon_config` 表
3. 自动清除 `addon_config_{插件名}` 缓存

```php
// 典型场景：后台插件配置页保存
$config = get_addons_config('test');          // 取完整结构
$config['rewrite']['value'] = '1';            // 修改值
set_addons_config('test', $config);           // 双写：文件 + 数据表
```

##### 六、单个配置项便捷读写

```php
// 读：优先数据表值，其次文件默认值，都没有则返回 $default
get_addons_config_value('test', 'rewrite', '0');

// 写：仅写 addon_config 表（不动 config.php），支持数组值自动 JSON 序列化
// 成功返回 true，表不存在时返回 false
set_addons_config_value('test', 'rewrite', '1');
set_addons_config_value('test', 'options', ['a' => 1, 'b' => '中文']);
```

##### 七、使用场景建议

| 场景 | 推荐方式 |
|------|----------|
| 插件开发者定义配置项结构与默认值 | 随插件包提供 `config.php` |
| 后台配置页整体保存 | `set_addons_config()`（双写） |
| 插件业务代码读取配置 | `get_addons_config($name, true)` 或 `get_addons_config_value()` |
| 插件运行时动态记录状态/开关 | `set_addons_config_value()`（仅写表，不碰文件） |
| 卸载插件清理配置 | 删除 `addon_config` 表中 `addon={插件名}` 的记录，并清除 `addon_config_{插件名}` 缓存 |

#### 多应用模式说明

> v1.0.4+ 版本针对 ThinkPHP 多应用模式做了安全隔离

在多应用项目中（如 admin、api、index、install 等），插件系统有以下限制：

1. **路由注册**：插件路由仅在 `index` 应用中注册，admin/api/install 等应用不会加载插件路由
2. **路由执行**：`Route::execute()` 仅允许在 `index` 应用上下文中执行，其他应用访问插件路由将返回 404
3. **禁用插件过滤**：配置中的自定义路由，如果对应插件已禁用或不存在，路由将被自动跳过

这意味着插件的前台页面功能仅在 `index` 应用中可用。如果需要在管理后台使用插件功能，应通过插件的服务绑定（`service.json`）或钩子机制来实现，而非直接访问插件控制器路由。

#### 插件目录结构
##### 最终生成的目录结构为

```html
www  WEB部署目录（或者子目录）
├─addons        插件目录
├─app           应用目录
│  ├─controller      控制器目录
│  ├─model           模型目录
│  ├─ ...            更多类库目录
│  │
│  ├─common.php         公共函数文件
│  └─event.php          事件定义文件
│
├─config        配置目录
│  ├─addons.php         插件配置
│  ├─app.php            应用配置
│  ├─cache.php          缓存配置
│  ├─console.php        控制台配置
│  ├─cookie.php         Cookie配置
│  ├─database.php       数据库配置
│  ├─filesystem.php     文件磁盘配置
│  ├─lang.php           多语言配置
│  ├─log.php            日志配置
│  ├─middleware.php     中间件配置
│  ├─route.php          URL和路由配置
│  ├─session.php        Session配置
│  ├─trace.php          Trace配置
│  └─view.php           视图配置
│
├─view           视图目录
├─route                 路由定义目录
│  ├─route.php          路由定义文件
│  └─ ...   
│
├─public        WEB目录(对外访问目录)
│  ├─index.php          入口文件
│  ├─router.php         快速测试文件
│  └─.htaccess          用于apache的重写
│
├─extend                扩展类库目录
├─runtime               应用的运行时目录(可写,可定制)
├─vendor                Composer类库目录
├─.example.env          环境变量示例文件
├─composer.json         composer 定义文件
├─README.md             README 文件
├─think                 命令行入口文件
```
