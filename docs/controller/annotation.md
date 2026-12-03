# 权限节点与注解

后台的权限不是靠注解自动生效的——**注解只是给人和工具看的文档**，真正起作用的是数据库 `auth_rule` 表里的节点。
这一页说清楚两者怎么对上。

> 事实来源：[app/admin/traits/Curd.php](../../app/admin/traits/Curd.php)、
> [app/admin/command/Curd.php](../../app/admin/command/Curd.php)、
> [app/admin/model/AuthRule.php](../../app/admin/model/AuthRule.php)

## 一、两种注解写法

```php
/**
 * @ControllerAnnotation(title="客户管理")
 * Class Customer
 */
class Customer extends AdminController
{
    /**
     * @NodeAnotation(title="列表")
     */
    public function index() { … }

    /**
     * @NodeAnotation(title="导出")
     */
    public function export() { … }
}
```

| 注解 | 位置 | 现状 |
|---|---|---|
| `@ControllerAnnotation(title="…")` | 类 docblock | **框架运行期不读取**，只作为菜单名的约定；CURD 生成时菜单标题取自**表注释**而不是它 |
| `@NodeAnotation(title="…")` | 方法 docblock | 同上，纯文档（旧 `Menu` 命令曾反射读取，该命令已删除） |
| `@icon` / `@remark` / `@internal` | 类 docblock | 同样只是约定；旧 `Menu` 命令曾认出 `@internal` 并跳过建菜单 |

结论：**注解写错不会报错，但不写会让维护的人找不到节点对应哪个方法**。
仓库惯例是 trait 的 `index/add/edit/delete/export/modify` 都带 `@NodeAnotation`，
覆写这些方法时请**把注解一起抄过去**。

## 二、`href` 的生成规则

节点的 `href` = `控制器/操作`，其中控制器部分用**点号分层**、全部小写：

| 控制器类 | URL / href 前缀 | 例 |
|---|---|---|
| `app\admin\controller\Index` | `index` | `index/index` |
| `app\admin\controller\crm\Customer` | `crm.customer` | `crm.customer/edit` |
| `app\admin\controller\system\Config` | `system.config` | `system.config/config` |

操作名用 `parse_name()` 后的形式：方法 `editData()` → `edit_data`。

后端鉴权用的是 `strtolower($request->controller()) . '/' . strtolower($request->action())`
（见 [Common.php](../../app/admin/controller/Common.php) 的 `initialize()`），
所以 **`href` 大小写、分隔符任何一处写错，就等于节点不存在 → 非超管被拒**（没登记节点就是拒绝）。

## 三、创建节点的三条路

### 1）后台界面（推荐）

「权限管理 → 菜单/权限」手工新增，能控制 `pid / icon / target / sort / menustatus / authopen`。

### 2）`php think curd --menu`

生成 CRUD 时顺手建 4 条节点（[Curd.php:150-185](../../app/admin/command/Curd.php#L150-L185)）：

| `href` | `title` | `pid` | `menustatus` |
|---|---|---|---|
| `{controllerUrl}/index` | 表注释 | `0` | **1**（这条就是菜单入口） |
| `{controllerUrl}/add` | 添加 | ↑ 的 id | 0 |
| `{controllerUrl}/edit` | 编辑 | ↑ 的 id | 0 |
| `{controllerUrl}/delete` | 删除 | ↑ 的 id | 0 |

固定写入 `type=1, status=1, authopen=1`。
**已知限制**：

- 不创建 `export` 节点 —— 后台是「没登记节点就拒绝」，所以导出必须**手工补节点**，否则非超管用不了；
- 若 `{controllerUrl}/index` 已存在，整段菜单生成被跳过（不会补 add/edit/delete）；
- 建在 `pid=0` 下，多级导航需要事后在界面里拖。

### 3）SQL（两段式确认后执行）

```sql
INSERT INTO `ymwl_auth_rule` (`href`,`title`,`pid`,`type`,`status`,`authopen`,`icon`,`menustatus`,`sort`,`create_time`)
VALUES ('crm.customer/export','导出', (SELECT id FROM (SELECT id FROM `ymwl_auth_rule` WHERE href='crm.customer/index') t), 1, 1, 1, '', 0, 0, UNIX_TIMESTAMP());
```

回滚：`DELETE FROM ymwl_auth_rule WHERE href='crm.customer/export';`

插完记得刷权限缓存（见 [权限与放行配置](../config/auth-ignore.md) 的排查清单）。

## 四、`Menu` 命令：已删除

`php think menu -c 控制器` 会反射控制器 docblock 批量建菜单，原代码在 `app/admin/command/Menu.php`，
已于 2026-11-30 随后台死代码清理删除（它从未在 `config/console.php` 注册）。删除的理由是本项目里它根本跑不通：

| 问题 | 证据 |
|---|---|
| 命令未注册 | [config/console.php](../../config/console.php) 里没有它，`php think menu` 会报「command not found」 |
| 写入的列不存在 | 它 insert 的是 `name / route / remark / ismenu / status='normal'`，而本项目 `auth_rule` 的列是 `href / menustatus / plugin / status=1` |
| 会生成临时类文件 | `importRule()` 把控制器源码改名写到 `app/admin/command/` 下再反射，异常中断路径下可能残留 |

需要批量建菜单时，请用 `curd --menu` 或界面；
若确实要复活它，先从提交历史取回代码，再把字段映射改成本项目 `auth_rule` 的结构。

## 五、菜单渲染链路

```
浏览器 → admin/ajax/initAdmin
        ├─ 取 auth_rule：menustatus=1 且 status=1（非超管再按 rules 过滤）
        ├─ getMenu() 以 pid 组树，href 经 myurl() 生成真实 URL，title 过 fy() 翻译
        └─ homeInfo 用 system_config.fixedpage 指向的节点标题
     → miniAdmin 渲染左侧菜单 / miniTab 做多标签
```

- 结果按 `initAdmin_{admin_id}{lang}` 缓存，**改菜单后不刷新就在界面里随便保存一次权限**，或清 `runtime/cache/fhx_`；
- `system_config` 里的 `fixedpage`（后台固定页）决定登录后首页；该值必须是一个**已存在的节点 `href`**——节点不在（插件卸载、出厂包没预置）时 [Ajax.php](../../app/admin/controller/Ajax.php#L61-L65) 回退到内置欢迎页 `index/main`，不会给个 404；出厂默认值就是 `index/main`；
- 节点的 `target` 支持 `_self` / `_blank`，外链直接把 `href` 写成 `https://…`。
- **页面自己(iframe 里)跳去另一个功能页，不要写普通 `href`**：那会把当前 iframe 顶掉，标签名还停在原处。写成 `<a href="javascript:;" layuimini-content-href="地址" data-title="标题">`，由 miniTab 在顶层开标签（已开的会直接切换），后台欢迎页 `index/main` 的快捷入口就是这么写的。

## 六、数据权限（比节点更细一层）

`auth_rule` 只控制「能不能进这个方法」。控制「能看到哪些行」要靠代码：

| 手段 | 用法 |
|---|---|
| `$selectWhere` / 自己拼 `where` | 在覆写的 `index()` 里加 `admin_id` 条件 |
| `Curd::modifyPermissions($adminId)` | 校验被操作者是否在当前管理员可见范围内 |
| `Curd::modifyPermissionsByName($name)` / `modifyPermissionsByIds($ids)` | 同上，入参形式不同 |

这三个 `modifyPermissions*` 方法依赖 `Admin::getViewAdminIds()` / `getViewAdminName()`，
返回 `'ALL'` 表示不受限。调用位置放在**写操作之前**，不要只放在列表查询里。

## 七、下一节

- [CURD trait 提供的方法](curd-trait.md)
- [前端 auth 权限验证](../frontend/auth.md)
