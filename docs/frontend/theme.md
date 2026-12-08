# 后台视觉主题与手机端适配

> 本篇原在项目手册 `WIKI.md`。管的是后台配色主题（三层结构 + 按钮强调色）与手机端列表卡片化，改 CSS 前先读完。


> 适用文件：[public.css](../../public/static/admin/css/public.css)（末尾「现代主题覆盖层」段落）、
> [table-card.js](../../public/static/admin/js/table-card.js)（窄屏列表卡片化）、
> [ie-notice.js](../../public/static/admin/js/ie-notice.js)

## 三层结构与改动落点

| 层 | 由谁决定外观 | 本项目的改法 |
|---|---|---|
| 外壳（头部、左侧菜单、多标签栏） | `plugs/lay-module/layuimini/layuimini.css` + `themes/default.css` | 在 `public.css` 覆盖，不改第三方文件 |
| 内容页（列表、表单、弹层） | `plugs/layui-v2.9` 默认外观 + `public.css` | 同上，覆盖式追加 |
| 登录页 | [login/index.html](../../app/admin/view/login/index.html) 模板内联 `<style>` | 直接改模板（它不引 `public.css`）；2026-11-22 改版已按用户要求回退，现为原样 |

主题规则全部集中写在 `public.css` 末尾、由 `现代主题覆盖层 BEGIN/END` 两条注释夹住，**删除该段即回到原始外观**（删完需重压产物）。

## 为什么选择器要加 body 前缀

页面加载顺序是 `public.min.css`（开发模式下为 `public.css`）→ `layuimini.min.css` → `themes/default.min.css`，
第三份里大量 `!important`（头部、侧边栏、菜单选中态都在这）。同优先级时后加载者胜出，
所以覆盖规则统一写成 `body .xxx`，靠多一个类型选择器压过去，而不是靠 `!important` 加码。

## 两条不能碰的红线

1. **不改表格单元格高度**。layui 的固定列（左侧固定、右侧操作列）按单元格高度推算偏移，
   用 CSS 改 `.layui-table-cell` 高度会让固定列错位。要“表格更松”只能改内边距与边框颜色，
   或接受重排（见下文手机端列表卡片化）。
2. **`config/version.php` 只按发版流程改，不要手改**。框架本体的功能或行为有变化时，
   由维护者随同一次提交递增 `version` 并把 `build` 更新为当次完成时间（`Y-m-d H:i:s`，
   取服务器时间）；纯文档、纯注释、插件内部改动不动。`no` / `id` / `name` 三个标识不动——
   `no` 与 `build` 会随升级请求上报云端（`app/admin/controller/Cloud.php`），客户站不要手改。
   指纹在 `APP_DEBUG=1` 时由 `time()` 生成（自动失效缓存），生产环境取该版本号。

## 产物重压

非开发模式（`.env` 的 `APP_DEV` 未开）下模板只引 `.min.css`，改完源文件必须重压，否则页面没有变化。

开发模式（`.env` 的 `APP_DEV=1`，判定统一走 `is_dev_mode()`）下，
[后台首页](../../app/admin/view/index/index.html) 与内页布局 [layout/default.html](../../app/admin/view/layout/default.html)
都在模板内直接判断并改引未压缩的 `public.css`，改完普通刷新即见效，不必重压；非开发模式仍引 `public.min.css`。

| 场景 | 命令 | 影响面 |
|---|---|---|
| 只改了 `public.css` | `csso -i public/static/admin/css/public.css -o public/static/admin/css/public.min.css` | 只动这一份产物 |
| 走项目标准命令 | `php think min -r css` | 会连带重压 layuimini / zTree / selectPage 等 5 份第三方产物 |

两者压缩算法相同（都是 csso），日常只改主题层用第一条，避免无谓改写第三方产物。

样式地址的指纹除了版本号，还带上产物的文件修改时间
（[layout/default.html](../../app/admin/view/layout/default.html)、[index/index.html](../../app/admin/view/index/index.html) 两处）。
**为什么要带**：生产环境 `APP_DEBUG=0` 时 `$config.VERSION` 取版本号，只有发版才变——改样式通常不升版本，
重压产物后地址不变，浏览器一直用旧缓存，改完还得逐个教用户 Ctrl+F5，手机上更指望不上。
带上 `filemtime` 后，重压一次地址就变，普通刷新即可拿到新版，不必为了刷缓存去动 `config/version.php`。

## 手机端适配口径

断点两档：`≤768px`（平板竖屏、手机横屏、桌面窄窗）与 `≤480px`（手机竖屏）。

| 项目 | 桌面 | ≤768px |
|---|---|---|
| 表单标签 | 左侧固定宽 label | 移到控件上方，整行左对齐 |
| 输入框高度 | 38px（layui 默认） | 42px，字号 15px（兼顾手指点击与 iOS 聚焦不缩放） |
| 一行多列（`.layui-inline`） | 并排 | 拆成整行 |
| 区间筛选（`.between` 两个输入框） | 各占 46% | 上下两行、各占 100% |
| 表格 | 正常列宽 | 一行变一张卡片：表头隐去做成单元格前的字段名，空字段不占行（见下「手机端列表卡片化」） |
| 弹层（编辑页） | 居中浮层 | 铺满全屏（只作用于 `layui-layer-page` / `layui-layer-iframe`，`layer.msg`、`layer.alert` 不受影响） |

**不做的事**：不改 `easy-admin.js` 的表格配置、不动 `plugs/layui-v2.9`；卡片化靠主题层 CSS 加一个只管写标签的小脚本完成（见下节）。

## 几个容易做错的细节（都是实测回来的）

| 现象 | 根因 | 做法 |
|---|---|---|
| 按钮文字看着偏下 | 中文字形墨迹在字体框里天然偏低：12px 字在 22px 按钮里实测距顶 7px、距底 4px | 按钮行高按“高度 − 4px”写（38→34、30→26、22→18、44→40），等于把字上提 2px；改完 xs 实测 5px / 6px |
| 输入框与“上传”按钮之间有白缝 | 上传按钮原本 `position:absolute` 压在输入框右侧，两边各带圆角，手机上按钮还比 42px 输入框矮 4px | `.layuimini-upload` 改 `flex`：输入框右侧改直角、按钮 `position:static` 并左移 1px 盖住输入框右边线，高度跟着输入框走（38 / 手机 42） |
| 侧边栏选中项不要胶囊 | —— | 选中态 `dd` 与内部 `a` 同色 `#1878cf`，圆角与外边距归零，底色顶到菜单两边 |
| 弹层标题的深色规则不生效 | `easy-admin.js` 里 `layer.config({skin:'layui-layer-easy'})` 是**被注释掉的**，弹层实际只有 `.layui-layer` | 弹层底部按钮的圆角 / 主色 / 行高已改挂到 `.layui-layer`；标题那条仍写着 `.layui-layer-easy`，等于没有生效，要改先恢复 skin 配置 |
| 纯 CSS 做不出卡片的字段名 | layui 渲染的 `td` 只带 `data-field`（英文字段名），中文表头在另一份 `th` 里，CSS 选择器读不到 | 用 [table-card.js](../../public/static/admin/js/table-card.js) 按 `data-key` 把 `th` 文案写进 `td` 的 `data-label`，CSS 再 `td::before{content:attr(data-label)}`；脚本不跑时自动降级为只显示值 |
| iframe 弹层只显示顶上一条、右边多一条滚动条 | `.layui-layer-content` 的高度是 auto，往里写 `iframe{height:100%}` 解析不出来，iframe 掉回浏览器默认的 150px（layer 自己写的像素高度被 `!important` 盖掉了） | 把 `.layui-layer` 改成纵向 flex：`.layui-layer-title` 固定高、`.layui-layer-content` 用 `flex:1 1 auto;min-height:0` 吃满剩余，iframe 才写 `height:100%`；同时给 layer 补 `box-sizing:border-box`，宽 100% 时不再被 2px 边框顶出横向滚动条 |

## 旧版 IE 的处理

后台在 IE 里本来就打不开：`layui.min.js` 内含箭头函数等新语法，IE 内核在解析阶段即报错，
与样式无关（详见 [ES5 / IE8 语法红线](../fhx/es5.md)）。因此：

| 项 | 做法 |
|---|---|
| 样式 | 不写 IE 降级代码，主题层直接使用现代 CSS |
| 提示 | [ie-notice.js](../../public/static/admin/js/ie-notice.js) 用 `document.documentMode` 判定 IE8~11，插入一条固定提示引导换 Chrome / Edge / 极速模式 |
| 引入位置 | [layout/default.html](../../app/admin/view/layout/default.html)、[index/index.html](../../app/admin/view/index/index.html)、[login/index.html](../../app/admin/view/login/index.html) 三处 `<head>` 末尾（登录页只加这一行脚本，样式保持原样） |

## 手机端列表卡片化（已实施）

窄屏（≤768px）下列表从「一行多列」变成「一行一张卡片」，每格前面带中文字段名。

| 环节 | 做法 |
|---|---|
| 字段名从哪来 | layui 渲染的 `td` 只带 `data-field`（英文字段名），中文表头在另一份 `th` 里；两者都带 `data-key`（形如 `1-0-3`）且一一对应 |
| 谁负责搬运 | [table-card.js](../../public/static/admin/js/table-card.js)：按 `data-key` 把 `th` 文案写进 `td` 的 `data-label`，只在窄屏执行，桌面端一行不碰 |
| 卡片怎么画 | `public.css` 窄屏段：隐掉表头与固定列克隆层（`.layui-table-fixed` 只是右固定列副本，留着会重复），`tr` 改 12px 圆角白底卡片 |
| 名片结构 | 每行先挑一格当标题（跳过自增 ID、时间、含控件或图片的格子），左侧 34px 首字方块 + 16px 加粗；其余每格一行「字段名：值」；勾选框与单选圈浮在卡片右上角（可点范围向左/下撑到 26×32）；操作按钮沉到卡片右下并加一条浅分隔线；自增主键（表头就是 ID）不占行 |
| 字段名怎么排 | 一行一项、`标签：值` 同一行，标签宽度跟着文字走（**不做定宽列**，所以长表头不会被截成省略号）；表头冒号后的选项说明会被去掉（「客户来源：1电话 2微信 3上门」→「客户来源」） |
| 空字段 | 脚本给「既无文字也无控件」的格子打 `data-empty`，窄屏整行隐掉；带开关 / 图片 / 按钮的格子不算空 |
| 分页、搜索、排序 | layui 重绘 tbody 后由 `MutationObserver` 补标签，不依赖任何 `done` 回调 |
| 降级 | 脚本没跑（JS 被禁用）只是不显示字段名，卡片本身照样能用 |

**和「客户列表那种卡片」的关系**：crm 客户、角色、插件、字段建模等页面自己调了 `ea.booksTemplet()`，
它在 `ea.checkMobile()` 为真时把 `.layui-table-box` 直接 `hide()` 掉，另拼一套 `.book-box .layui-card` 卡片。
那套是老的按行拼接（「选择：☐」「id：1」…），本方案不动它；两边字段名同源（都取 `th` 文案），排法不同。
要让这些页面也走新卡片，把那几处 `ea.booksTemplet()` 调用去掉即可（未做，等用户定）。

代价与边界：标签不再定宽，所以各行「值」的起始位置不齐（与客户列表卡片一致，读起来像通讯录）。
这里没做「每页只保留几个字段」的裁剪——**有值的字段全显示**，只是空值不占行；
真嫌长的页面再按字段加一条隐藏规则（如 `body .layui-table-view td[data-field="remark"] { display: none !important; }`）。

范围：所有走 `table.render` 的列表（宿主后台 + 插件页面），调用过 `ea.booksTemplet()` 的页面除外。不走表格的页面（纯表单、详情页）不受影响。
