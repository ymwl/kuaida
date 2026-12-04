# 符号象快搭 · 项目手册

<a id="doc-info"></a>
## 文档信息

| 项 | 内容 |
|---|---|
| 适用仓库 | 本仓库（ThinkPHP 8 多应用，后台 EasyAdmin 风格） |
| 读者 | 本项目的开发者、运维人员、AI 协作代理 |
| 配套手册 | [插件开发手册](addons/README.md) |
| 项目约定 | 本文件 + [AGENTS.md](AGENTS.md) |
| AI 协作 | [AGENTS.md](AGENTS.md)（原指向 `.ai/guidelines/` 与 `.dsh/skills/` 的引用已于 2026-11-10 整体移除：这两个目录不随源码副本保留，开发约定与工作流程统一以本文件 + `docs/` 手册为准） |
| 维护规则 | 代码或配置变更必须同步本手册；事实以源码为准；新增内容按模块追加，不另起散落文档 |
| 最后更新 | 2026-12-03 |

<a id="toc"></a>
## 目录

1. [后台前端：ea.listen() 声明式渲染](#admin-ui)
2. [前台渲染：fhx.listen() 声明式渲染](#front-ui)
3. [验证码统一出口：/captcha 全局路由](#captcha)
4. [错误页面与调试开关](#error-page)
5. [自定义字段渲染：FieldRenderService](#field-render)
6. [快搭：模型管理 → 生成页面（薄壳）](#quick-crud)
7. [Excel 导出：两种写入模式](#excel-export)
8. [后台权限：默认拒绝 + 公共动作白名单](#admin-auth)
9. [AI 助手：手册在插件目录](#ai-assistant)
10. [数据库：存储引擎统一 InnoDB](#db-engine)
11. [数据库备份：程序不自带，用外部工具导出](#db-backup)
12. [文档体检命令：doc:check](#doc-check)
13. [后台视觉主题与手机端适配](#admin-theme)
14. [变更记录](#changelog)

> 文档约定：H1 唯一标题；H2 章；H3 节；代码块必须标注语言；字段/属性一律用表格；
> 跨文档引用用锚点，不写“见第 X 章”。插件打包与生命周期细节见 [插件开发手册](addons/README.md)，本文不重复。

---

<a id="admin-ui"></a>
## 后台前端：ea.listen() 声明式渲染

> 适用文件：`public/static/plugs/easy-admin/easy-admin.js`（框架层，第三方维护需谨慎修改）
> 控制器 JS：`public/static/admin/js/{模块}/{控制器}.js` 的 Controller 同名方法

### 核心结论

后台页面（add/edit/design 等）在控制器 JS 方法里调用 `ea.listen()` 后，框架会自动扫描
DOM 上的**声明式属性/类名**并完成组件渲染。**只要按规范写好 HTML 属性，就无需在
控制器 JS 里手写 `layui.use(['laydate'], ...)`、`laydate.render()` 等初始化代码。**

只有在需要框架未覆盖的定制行为（如联动禁用、动态新建的 DOM）时，才在控制器 JS
的对应方法里补充初始化逻辑。

`ea.listen()` 内部依次调用（源码 easy-admin.js 约 1421-1440 行）：

```text
formRequired → formSubmit → upload → editor → date → rate → form.render → cityPicker → fieldList → selectPage → tableSelect
```

### 一、时间日期选择器（date）

触发选择器：`[data-date]`，由 `admin.api.date()` 渲染。唯一要记的坑：`type` 缺省是 `datetime`，纯日期必须显式写 `data-date-type="date"`。

属性族逐项语义、`data-date` 与 `data-date-type` 的格式重算规则、以及服务端三条生成链路（自定义字段 / 命令行生成 / 表格搜索区）见 [时间控件](docs/frontend/date.md) 第一至三节，本文不重复。

### 二、必填项星号标记（formRequired）

触发选择器：`[lay-verify]` 且值包含 `required`。框架自动给相邻 label 加 `required` 类
（红色星号由 CSS `.layui-form-label.required` 呈现）。

```html
<label class="layui-form-label required">表单名称</label>
<input type="text" name="name" class="layui-input" lay-verify="required">
```

label 上的 `required` 类也可以手写，两者并存不冲突；提交拦截由 layui 的
`lay-verify` 校验机制完成。

### 三、表单提交自动处理（formSubmit）

触发选择器：`[lay-submit]` 的按钮。框架自动绑定提交：序列化表单 →
请求 `lay-submit` 属性值作为 URL（为空则用 form 的 action）→ 统一成功/失败提示。

| 属性 | 作用 |
|------|------|
| `lay-submit` | 提交按钮标记，值可作为提交地址（留空走默认） |
| `lay-filter` | layui 表单过滤名 |
| `data-type` | 成功后行为（如 `reload` 刷新表格） |
| `data-refresh` | 是否刷新列表 |

> **兜底约定（必读）**：编辑类表单必须显式写 `method="post"`，并带主键隐藏域
> `<input type="hidden" name="id" value="{$row.id|default=''}">`（写法等价于 `{$id}`）。
> `ea.listen()` 依赖 easy-admin 与控制器 JS 正常加载；一旦脚本没就绪（网络慢、`ajax/lang` 500、
> 调试模式下资源不走缓存等），浏览器会按原生表单语义提交：不写 `method` 就是 GET，
> 且原有查询串会被表单字段整体替换，`?id=` 随之丢失，控制器 `edit($id)` 就会抛「方法参数错误:id」。
> 显式 POST + 隐藏主键能保证脚本失效时仍然提交到正确的主键上。
>
> **自动生成的模板已内置此规则（2026-11-14 起）**，新增或修改生成器时不要把这层删掉：
> - 命令行 `php think curd` 生成：`app/admin/command/Curd/templates/view/form.code` 统一带 `method="post"`，
>   并留出 `{{primaryKeyInput}}` 占位；`BuildCurd::renderView()` 在编辑页传入隐藏主键、新增页传空。
> - 开关字段（字段名命中 `status` 或注释写 `{switch}(0:关闭,1:开启)`）：表单模板 `templates/view/module/switch.code`
>   生成隐藏 `0` + `lay-skin="switch"` 勾选框 `1`，提交值始终是 `0/1`（2026-11-21 起；此前生成的页面需重新生成）。
>   不要手写裸 checkbox——不勾时不会提交，勾上时提交 `on`，tinyint 列会写入失败或落成 0。
>   多态的 `status`（注释里能读出三个以上选项）会自动改判下拉，细节见 [建表规范](docs/curd/table-spec.md)。
> - 列表数据范围（2026-11-29 起）：`BuildCurd::detectDataScope()` 在 `setTable()` 阶段判定——表里有 `owner_admin_id`
>   就生成「我的 / 团队的 / 全部」页签（`templates/view/index.code` 的 `{{dataScopeTab}}`）与 `buildDataScopeWhere()`
>   （`templates/controller/indexMethod.code` 的 `{{dataScopeCode}}`、`controller.code` 的 `{{dataScopeMethod}}`），
>   同时生成 `add()` 默认负责人、`edit` / `delete` 越权校验、`buildExportQuery()` 同源；只有 `admin_id` 时不出页签，
>   只按 `group_id > 1` 加 `admin_id in`（`getViewAdminIds($admin, true)` 含本人）。两列并存以 `owner_admin_id` 为准，
>   不再叠 `admin_id`。取不到可见人用 `['字段', '<', 0]` 恒假兜底，**不要改成返回全量**。口径全文见
>   [aiassistant 的 data-scope.md](addons/aiassistant/guidelines/data-scope.md)。
>
> 后台「模型管理 → 生成页面」不产出整页 HTML：`app/admin/service/CrudPageService.php` 只写薄壳视图，
> 表单控件由 `app/service/FieldRenderService.php` 每次请求按字段配置实时渲染，POST 与主键由渲染器负责。
> 旧的后台整页生成器 `MyCurd`（含 `src/view/edit.txt` 模板、`create_edit()` 注入 `{{PrimaryKey}}`）
> 已于 2026-11-18 移除，备份在 `runtime/backup/MyCurd_20261118.php` 与 `runtime/backup/publicuse_src_20261118/`。
>
> 手工新建模板同样遵守本条；历史上已生成但没带这两项的老模板不在生成器覆盖范围内，需要单独补。

### 四、文件/图片上传（upload，基于 layWebupload）

触发选择器：`.layui-form` 容器内 `[data-upload]` 的按钮（容器外的要自己传 `ea.api.upload('#容器')`）。
多图排序复用内置 `jquery.dragsort`，无需自行初始化；多文件路径一律用竖线 `|` 拼接（`data-upload-sign` 默认值），后端拆分时连接符必须与它一致。

**属性表以 [上传组件](docs/frontend/upload.md) 第二节为唯一出处，本文不再重复**（该册逐个属性对着源码核过，比本文早前版本准：`data-upload-accept` 与 `data-upload-mimetype` 是**读了却没传给插件的死属性**，写了不生效；`data-upload-icon` 是「图片加载失败时回落的图标名」，不是「展示类型」。要放宽后缀以服务端 `upload_allow_ext` 为准，改前端数字没用）。

#### 后端统一上传服务（UploadService）

全站文件接收统一收敛到 `app/common/service/UploadService.php`（`save` / `saveChunk` / `md5Check` / `merge`）。UEditor 的图片、涂鸦、视频、附件四个上传动作（`Ajax::uploadUeditor`）也已接入本服务，仍留在第三方原生体系的只有 config 与远程抓图（「在线管理 / 在线附件 / 在线视频」三个列表页已移除，接口返回空列表）。三条落库路径与秒传时序见 [上传组件](docs/frontend/upload.md) 第四、六节；这里只留该册没写的三条归属口径：

1. **登记规范**：上传成功的文件一律写入 `ymwl_system_uploadfile`（original_name / mime_type / file_ext / file_size / md5 / url / file_path / create_time / admin_id），供后台文件管理（`system/Uploadfile`）统一查看与删除（删除时同步清理物理文件）。后台上传的 admin_id 为当前管理员；插件公开入口（如 `formcollect Index::upload`）登记 admin_id=0。
2. **来源分目录**：存储路径 `/upload/{来源}/images|attach/{Ymd}/{随机名}.{扩展名}`。来源 = `admin`（后台）/ `index`（前台模块）/ 插件名（如 `formcollect`），未指定回落 `common`；图片（gif/jpeg/png/bmp/jpg）入 `images/`，其余入 `attach/`。分片合并产物与分片同目录（从分片记录存储路径反解，旧格式回落 common）。来源标识按 `^[a-z0-9_]{1,30}$` 白名单校验，防目录注入。
3. **秒传（instant）**：直传带 `instant` 选项时，校验通过后按 md5 查文件表同 md5+同扩展名的既有记录，物理文件存在则直接返回既有 URL（响应带 `exist=1`），不重复落盘/登记；**文件归属保持第一个新增者的记录（admin_id 不变）**。分片链路的秒传由前端 `md5Check`（checkType=1 整文件 / =2 分片）+ `merge` 完成。

### 五、富文本编辑器（editor，UEditor）

触发选择器：`.layui-form` 容器内 `class="editor"` 的 textarea，框架自动加载 UEditor 并按 `CONFIG.LANG` 切换语言。要改工具栏就在 textarea 上写 `data-toolbars='[["bold","italic"]]'`（写了整份替换默认）；完整配置项、上传与接口接入见 [富文本编辑器](docs/frontend/editor.md)。

### 六、评分组件（rate，基于 layui rate）

触发选择器：`[data-toggle="rate"]`，源码 `admin.api.rate()`（easy-admin.js）。

| 属性 | 作用 | 默认值 |
|------|------|--------|
| `data-toggle="rate"` | 声明评分容器 | — |
| `data-field` | 关联的同容器 hidden 输入 name（提交/回显载体） | 必填 |
| `lay-options` | layui rate 选项（layui 原生解析）：`length`（星数）/ `half`（半星）/ `text`（分值文字）/ `theme`（主题色） | `{length:5}` |

标准用法（值存同容器 hidden 输入，选择评分时实时同步；system_field 的 `option` 以 JSON 配置上述选项，经 `FieldRenderService::rateLayOptions()` 白名单转换后输出）：

```html
<div data-toggle="rate" data-field="score" lay-options='{"length":5,"text":true,"half":true,"theme":"#FF8000"}'></div>
<input type="hidden" name="score" value="3">
```

### 七、省市区三级联动（cityPicker）

触发选择器：`[data-toggle="city-picker"]`，自动加载 `citypicker.min.js`。
框架后台已有该字段类型，新增省市区位直接用此属性，不要手写三个 select。

### 八、可拖拽字段列表 fieldlist（fieldList）

触发选择器：`class="fieldlist"` 的容器（通常为 `table.layui-table`）。

| 属性/配置 | 作用 |
|------|------|
| `data-name` | 对应隐藏 textarea 的 name，序列化结果写入该 textarea |
| `data-template` | 行模板 id（`<script type="text/html">` art-template 模板） |
| 行内按钮 | `.btn-remove` 删除行、`.btn-dragsort` 拖拽排序（内置 dragsort） |

参考 `app/admin/view/addon/config.html` 的用法。新增行/删除行/排序后框架自动
回写 textarea，提交时后端拿到 JSON 即可，无需前端手工拼接。

### 九、下拉分页选择器 selectPage

触发选择器：`[data-toggle="selectPage"]`，自动加载 selectpage.css/js（第三方插件，**不要修改 selectpage.js 源码**，扩展走 data 属性或 easy-admin.js 封装层）。

常用属性（`data-source` / `data-field` / `data-format-item` / `data-multiple` / `data-primary-key`）的逐项语义、多选取值与面板回收的坑，统一见 [动态生成下拉选择](docs/frontend/select.md) 第二、三节（含表单设计器实例）。本文不重复，只记一条选型：只选一个名字用 selectPage，要弹带搜索与分页的表格用下面第十节 tableSelect。

### 十、弹窗表格选择 tableSelect

触发选择器：`[data-toggle="tableSelect"]`。输入框只读，点一下弹出带搜索框与分页的表格，选一行回填——商品、企业这类上千行的表用它；需要自己写筛选页的用 open-select（见 [动态生成下拉选择](docs/frontend/select.md) 第五节）。

三条必须记住的行为（完整属性表、回显写法、手机端贴底面板与 `data-ts-ready` 去重细节见同一册第四节）：

1. **提交的是主键**：组件把原 input 的 `name` 摘到同名隐藏域，可见框只显示文本，后端验证器 / 模型 / `input('字段名')` 拿到的仍是主键；回显要 `value="主键"` + `data-value-text="名称"` 一起写，只写 value 框里是空的。
2. **后端零新增**：`data-source` 直接指向已有列表接口（过 `admin.url()`），`response:{statusCode:1}` 已内置；前提是当前管理员有该列表的权限节点。
3. **动态重建 DOM 只调 `ea.api.tableSelect()`**，不要重跑 `ea.listen()`。

### 十一、远程下拉数据源（select）

触发选择器：`[data-select="接口url"]`，框架发 GET 请求并把返回列表渲染成 `<option>`；配套 `data-fields="key字段,文本字段"`（必须两个）与 `data-value="当前值"`，逐项语义见 [动态生成下拉选择](docs/frontend/select.md)。

> 注意：`ea.api.select()` **没有被 `ea.listen()` 调用**，用到它的页面必须自己调一次。

### 十二、ea.api 单点触发清单（DOM 动态重建时用）

`ea.listen()` 内部就是一串 `admin.api.xxx()` 的组合（见 easy-admin.js 的 listen 方法）。
所以 JS 动态重建了部分 DOM（典型如表单设计器的属性面板）需要重新渲染时，
**直接调对应的 `ea.api.xxx()` 就行**，不要自己 `require` 插件、自己 `ea.loadStyle`
加载 css、或复制 easy-admin 内部的事件绑定：

| 方法 | 触发的声明属性 | 是否在 ea.listen() 中默认调用 |
|------|----------------|------------------------------|
| `ea.api.formRequired()` | label `.required` | 是 |
| `ea.api.formSubmit()` | button `lay-submit` | 是 |
| `ea.api.upload()` | `data-upload` 系列 | 是 |
| `ea.api.editor()` | textarea `.editor` | 是 |
| `ea.api.date()` | `data-date` 系列 | 是 |
| `ea.api.rate()` | `data-toggle="rate"` | 是 |
| `ea.api.cityPicker()` | `data-toggle="city-picker"` | 是 |
| `ea.api.fieldList()` | table `.fieldlist` | 是 |
| `ea.api.selectPage()` | `data-toggle="selectPage"` | 是 |
| `ea.api.tableSelect()` | `data-toggle="tableSelect"` | 是 |
| `ea.api.select()` | `data-select` | **否，需显式调用** |
| `ea.api.refreshTable()` / `ea.api.closeCurrentOpen()` | 表格刷新 / 收起当前展开 | 辅助方法 |

### 十三、表格与按钮自动行为（index 页）

- `ea.table.render()`（form.js index 方法）自动完成表格渲染、列搜索、
  `edit:'text'` 单元格点击调用 `modify` 接口；
- 按钮/链接上的 `data-open`、`open-select`、`data-request`、`data-target-url`、`url` + `method`
  等由 `ea.listen()` 后半段与 easy-admin 事件委托统一接管（弹窗、AJ 请求、确认框、页面跳转）。

工具栏 `toolbar`（按钮）与操作列 `operat`（链接）里的 `method` 取值：

| `method` | 生成的属性 | 行为 |
|---|---|---|
| `open`（默认） | `data-open` | 弹层打开；配 `data-checkbox` 可把勾选行 ids 拼进地址 |
| `none` | `data-url` | 只输出地址，不绑事件，配合 `extend` 自己写监听（框架未覆盖的定制场景才用） |
| `target` | `data-target-url` | 直接打开页面；跳转方式由 `extend` 里的 `target` 属性决定，不写默认 `_blank` 新窗口，写 `_self` 当前窗口 |
| 其他（如 `get` / `post`） | `data-request` | 确认框确认后发 AJAX 请求，成功后刷新表格 |

要打开另一个页面（如后台列表跳到前台 H5 页），直接写 `method: 'target'` 即可，不用再在控制器 JS 里写 `$('body').on('click', ...)`：

```js
{
    text: '登录页',
    url: CONFIG.login_url,  // 由控制器 assignconfig() 注入，addon_url() 动态生成
    method: 'target',
    auth: 'index',
    "class": 'layui-btn layui-btn-primary layui-btn-sm',
    extend: 'target="_blank"'
}
```

> 地址规则：`CONFIG` 里的 URL 由控制器调用 `addon_url()` 生成——配了伪静态返回伪静态路径（如 `/h5/login`），未配伪静态回退原生路由（如 `/addons/dchaxun/verifier/login`）。JS 里不要写死路径，避免环境差异导致 404。

### 十四、编写控制器 JS 的守则

1. `add` / `edit` / `design` 等方法内**优先只写 `ea.listen()`**；页面控件全部通过
   上述 data 属性声明，不在 JS 里重复初始化（laydate/上传/编辑器等双重初始化会
   导致事件重复触发）。
2. 改动后台页面前先翻本章速查表：easy-admin 已有的渲染一律直接复用，
   确认没有现成实现才写定制代码（并在代码里注明原因）。
3. 页面确有定制逻辑（字段联动等）才补 `layui.use(...)`，且必须放在 `ea.listen()`
   之后执行；JS 动态重建 DOM 后重新渲染控件，按上面「十二、ea.api 单点触发清单」
   调对应方法，不要自己 require 插件 / 自己 loadStyle / 复制框架内部事件绑定。
4. 内联脚本必须归属到控制器 JS 同名方法（项目规范，不写在模板里）。
5. 修改 `public/static/plugs/` 下第三方库（selectpage.js、layWebupload 等）前
   先确认无封装层替代方案。
6. 非 CURD 生成页（如 `general/profile` 个人资料）要接入统一后台外壳，四处配合：
   控制器声明 `protected $layout = 'layout/default';` 并在 `initialize()` 里
   `$this->app->view->engine()->layout($this->layout)`；模板写成不带 head/foot 的片段
   （`layuimini-container` + `#app-form` + 底部带 `lay-submit` 的确认/重置按钮）；
   新建 `public/static/admin/js/{控制器}.js`，同名方法里调 `ea.listen()`；
   入口从主框架页用 `data-open` + `data-title` 打开弹窗（easy-admin 统一接管）。
   弹窗内提交沿用 ea 默认成功回调（提示后关闭弹窗）；父页没有表格时给按钮加
   `data-refresh="false"` 跳过表格刷新。
   - 父页列表是 treetable / treeGrid（如 `auth.group`、`auth.rule`）时，默认成功回调里的
     `parent.layui.table.reload('currentTableRenderId')` 找不到表（树表 id 另有其名），
     回调要自己关弹窗再点父页的 `[data-treetable-refresh]` 重载。
   - 依赖全局 jQuery 的第三方插件（zTree）要等 require 的 jquery 模块就绪后再用
     `$.getScript` 加载插件脚本（布局本身不加载 jquery，静态 script 标签会先于它执行）；
     页面数据用 `<script type="text/html" id="xxx">JSON</script>` 传给控制器 JS 解析。
   - layui 扩展模块（如图标选择器 `iconPickerFa`）要在片段里先引
     `__MY_PUBLIC__/static/plugs/layui-v2.9/lay-config.min.js`（布局不带这份配置），
     再 `layui.use(['form', 'iconPickerFa'], ...)` 渲染。
   - 提交地址统一用「当前方法」：按钮只写 `lay-submit`（不带值），框架取
     `window.location.href` 提交；不要写 `lay-submit="xxx/setaccess"` 这类固定地址，
     让方法自己用 `$this->request->isPost()` 分流（GET 渲染、POST 保存），与 CURD
     生成页同构。注意 `lay-submit` **属性本身不能省**：easy-admin 是按 `[lay-submit]`
     选择器绑提交事件的，省掉会退回浏览器原生整页提交（还有可能进 404）。

### 十五、IE8 / JScript 5.8 语法约定（建议检查，不是必过闸门）

> **优先级口径（2026-11-10 确认）**：**现代浏览器（Chrome / Edge / 新版 Firefox / 国产浏览器极速内核）
> 必须完全可用**，这是验收条件；PC 端 IE 同代旧内核**只是尽量兼容**，不作为验收条件。
> 本节写法是「尽量兼容」的手段，不是对 IE8 的兼容承诺。
>
> 现实校准：后台必加载的 `public/static/plugs/layui-v2.9/layui.min.js` 本体已含 ES6 箭头函数，
> 在 JScript 5.8 下报 `(1, 4) 编译错误: 语法错误`——**把自己的 JS 写成 ES5 也换不来 IE8 能打开页面**。
> 因此**禁止反向过度兼容**（为了旧引擎把 `Promise` / `fetch` / `querySelector` 退回老式写法），
> 那只会增加成本、不会带来任何旧浏览器可用性。

以下写法在 IE8 同代引擎（JScript 5.8）下会出问题（syntax 1028/1010），三条禁令：尾逗号、保留字做属性名、ES6 语法。这些改写对现代浏览器**完全等价**（实测 `o.switch === o["switch"]` 为 `true`；删尾逗号后属性个数与顺序不变），零行为差异：

| 违规写法 | 改写为 |
|---------|--------|
| 对象字面量尾逗号 `{a:1,}`、实参列表尾逗号 `f(1,2,)` | 删掉末尾逗号（这两类在旧引擎是**编译期致命**，整文件中止） |
| 数组字面量尾逗号 `[1,2,]` | 同样建议删掉，但它**不报语法错**：JScript 5.8 会当成一个空洞元素（`length` = 3），现代引擎按规范不产生元素（= 2），属于**跨引擎行为差异** |
| 保留字做属性名：`obj.class`、`obj.switch`、`{class: ...}`、`switch: function(){}` | `obj["class"]`、`obj["switch"]`、`"class": ...`、`"switch": function(){}` |
| `let` / `const` / 箭头函数 / 模板字符串 / `class` 语法 | 用 `var` / `function` / 字符串拼接 |

**压缩构建**：uglify 保留 `-O keep_quoted_props` 与 `--compress arrows=false`（Min.php 已内置）；前者防止压缩器把 `obj["class"]` 还原成 `obj.class`，后者防止把函数优化成 ES6 箭头函数——两个参数只改产物形态、不改语义，无论是否追求旧内核兼容都建议保留。

校验方法（**只在需要旧内核兼容时才跑的建议检查，不进验收流程**；日常改动以现代浏览器实测为准）：原 `.tmp_verify/es5check.js` **已不在本仓库**，可直接复现的 cscript 三步法（UTF-16LE 转码 → `cscript //E:JScript` 直接编译 → 按「编译错误/运行时错误」判读）、为何必须转码、按行二分定位与尾逗号快速自查，全部见 [ES5 / IE8 语法红线](docs/fhx/es5.md) 第三节；批量闸门踩过的坑与存量清单见同一册。

### 附：速查表

| 想要的控件 | HTML 声明 | JS 是否需要写代码 |
|-----------|-----------|------------------|
| 日期/时间选择 | `data-date` (+ `data-date-type/range/min`) | 否 |
| 必填星号+校验 | label `.required` + input `lay-verify="required"` | 否 |
| 表单提交 | button `lay-submit` | 否 |
| 上传按钮 | a `data-upload="字段name"` + 扩展属性 | 否 |
| 富文本 | textarea `.editor` | 否 |
| 省市区联动 | `data-toggle="city-picker"` | 否 |
| 可拖拽字段组 | table `.fieldlist` + `data-name/data-template` | 否 |
| 下拉分页选择 | `data-toggle="selectPage"` + data-source 等 | 否 |
| 弹窗表格选择 | `data-toggle="tableSelect"` + data-source/data-field/data-primary-key/data-cols | 否 |
| 远程下拉数据 | select `data-select` + `data-fields` + `data-value` | 需自己调 `ea.api.select()` |
| 评分组件 | 容器 `data-toggle="rate" data-field="字段name"` + `lay-options`（配同容器 hidden 输入） | 否 |
| DOM 重建后重渲染 | 同上述声明 | 只调对应的 `ea.api.xxx()` |

> 相关文件：`public/static/plugs/easy-admin/easy-admin.js`、`public/static/admin/js/{模块}/{控制器}.js`、`app/admin/command/Min.php`

---

<a id="front-ui"></a>
## 前台渲染：fhx.listen() 声明式渲染

> 适用文件：`public/static/fhx/fhx-ui.js`（框架层，源码）；页面统一引入压缩版 `fhx-ui.min.js`
> 生成方式：`php think min -r js`（已把 `fhx/fhx-ui` 纳入压缩清单，见 `app/admin/command/Min.php`；
> 压缩固定 `--compress arrows=false`，避免 uglify 把函数转成箭头函数，保持 ES5 产物）

### 核心结论

`fhx.listen()` 是后台 `ea.listen()` 的**前台同构版**：页面只引一行脚本、控件全靠 HTML 属性声明（属性名与后台同名同义）、调用后自动扫描 DOM 并按缺失的控件类型异步加载第三方库（layui/laydate、xm-select、citypicker、webuploader、jQuery）。**没有 PHP 侧资源声明**（不存在 `fhx_assets([...])` 这种写法），渲染体系是纯 JS/CSS 交付物，放在框架层供 `app/index` 等主应用模块和所有插件平等引用，不依赖 think8-addons 插件框架。

**五个控件的属性表、渲染顺序与理由、各类降级写法、上传分片协议、`FHX_CONFIG` 全部可用键与接入检查清单，一律以 [前台声明式渲染 fhx.listen()](docs/fhx/front-ui.md) 为唯一出处，本文不再重复**（该册逐行对内核源码核过，并区分了内核已支持上传而本文早前版本漏写的部分）。下面只留该册没写的三条。

### 一、下拉组件化后的错误标红位置（容易做错）

内核把原生 `<select>` 隐藏，在其后插入 `class="fhx-select"` 容器用 xm-select 重绘：页面若需错误标红，样式必须挂到相邻的 `.fhx-select` 容器上（挂在原生 select 上看不见）；`formcollect` 表单脚本的 `errorTarget()` 就是这么做的（该脚本随插件包走，不在磁盘时以上述容器结构为准）。

空值 `option`（`value=""`）的文本自动成为占位提示（xm-select 的 `tips`）；`multiple` 的 select 自动切多选。其余属性（`data-toggle="select"` / `data-search="0"`）与降级行为见 [前台声明式渲染](docs/fhx/front-ui.md) 第三、六节。

### 二、取值只认 `fhx.value(el)`

统一读控件值：select 优先取组件值（多选拼逗号串），rate 取回写值，其余取原生 value。**不要自己判断元素类型取值**；对外只有 `fhx.listen` / `fhx.reload` / `fhx.value` / `fhx.version` 四个成员，见 [前台声明式渲染](docs/fhx/front-ui.md) 第五节。

### 三、编写前台页面/插件的守则

1. 页面**只引一行** `fhx-ui.min.js`（控件全用属性声明，不在业务 JS 里手写 `layui.use`/`laydate.render`）；源码 `fhx-ui.js` 改动后必须 `php think min -r js` 重新生成压缩版，页面不得直接引源码。动态拼接的 DOM 用 `fhx.reload(container)` 重扫。
2. **兼容性保守写法（仅限语法层）**：前台内核与消费脚本（form.js/embed.js）保持 ES5 语法与 API 子集——不用 Promise / 箭头函数 / let·const / forEach 等数组 ES5 方法 / classList / trim / textContent / URLSearchParams；对象字面量不加尾随逗号，保留字键名（class/default/new/delete/catch 等）必须加引号。需要旧内核自检时按第十五节的 cscript 三步法（原 `.tmp_verify\es5check.js` **已不在仓库**，不要再去跑它）。
   > **2026-11-10 两处更正**：① 原句「将来客户端需要 IE8 时，仅替换 layui 为官方 2.9.x 发行包即可」**不成立**——
   > 现装的 `public/static/plugs/layui-v2.9/layui.min.js` 本体已含 ES6 箭头函数，在 JScript 5.8 下
   > `(1, 4) 编译错误: 语法错误`，连解析都过不去；真要支持旧内核必须先把依赖库换成 ES5 版本。
   > ② 验收以**现代浏览器**为准（见第十四节口径）；本条里「不用 Promise / classList / trim / textContent / URLSearchParams」
   > 属于**接口层**的保守约定，与「不得反向过度兼容」的新口径存在冲突，是否放宽**尚未确认**，
   > 在确认前仍按原约定执行，但不要把它当成可以牺牲新浏览器体验的理由。

### 四、站点首页（站点根地址）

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

**根地址归属先到先得**：插件在后台「伪静态」里把 `/` 指向插件动作后（source 溯源插件的出厂规则就是 `/` → `source/index/query`），根地址归插件，本首页只在没被占用时生效；此时 `/index` 或 `/index/index/index` 仍可打开框架首页。要让框架首页回到根地址，到后台把该插件的 `/` 规则改到别的路径并保存——规则以 `config/addons.php` 的投影为准，直接改插件 `config.php` 不生效。

> 相关文件：`public/static/fhx/fhx-ui.js`、`public/static/fhx/fhx-ui.min.js`、`app/admin/command/Min.php`

<a id="captcha"></a>
## 验证码统一出口：/captcha 全局路由

### 核心结论

框架里验证码**只有一个出口**：`vendor/topthink/think-captcha/src/CaptchaService.php` 在服务 boot 时注册的全局路由 `GET captcha/[:config] → \think\captcha\CaptchaController@index`（安装即存在，无需项目代码）。插件**不再自建 `verify()` 方法**，也**不再配 `/verify` 伪静态规则**。

两条通道（Session 通道 / `sid` 无状态通道）的选择依据、`captcha()` · `captcha_src()` · `captcha_check()` 三个 helper 的行为、通道 B 的 `api/yzm` + `checkCaptcha($sid, $code)` 流程、`config/captcha.php` 实际只有 `fontSize`/`length` 两个生效键（`captcha_src('xxx')` 传的是**配置二级键名**，键不存在就静默落到类默认值）、以及校验的五个特性（bcrypt 存码、大小写不敏感、**一次一码**、无 Session 直接 false、`expire=1800` 不起作用），一律以 [验证码统一出口](docs/fhx/captcha.md) 为唯一出处，本文不重复。

### 为什么全局路由也有 session（易误判点）

`app/middleware.php` 里的 `SessionInit` 是注释状态，容易误认为不隶属任何应用目录的
`/captcha` 拿不到 session，因而给每个插件各写一个 verify。实际机制是：

```php
// public/index.php
$response = $http->name('index')->run();
```

入口文件**显式绑定 index 应用**，`think-multi-app` 的 `MultiApp::parseMultiApp()` 在 appName
已存在时直接走 `setApp('index')` 分支，导入 `app/index/middleware.php`（含 `SessionInit`）到
`app` 管线，并对**所有请求**（含全局路由）执行该管线 → session 全程可用。

> 判断某条路由有无 session，必须先看入口文件是否 `name()` 绑定应用、以及对应应用的
> `middleware.php`，不能只看全局 `app/middleware.php`。
> 实证方法：`curl` 看响应有无 `Set-Cookie: FHX_SESSID=...`，再核对
> `runtime/session/sess_<id>` 文件是否写入预期数据。

### 新插件接入清单（零 PHP 接口代码）

1. 控制器把地址赋给模板变量（沿用 `verify_url` 命名，便于多模板共用）：`$this->assign('verify_url', captcha_src());`
2. 模板输出图片，点击换一张（刷新参数随意取 `?r=` / `?id=`，目的是绕过浏览器缓存）：`<img src="{$verify_url}" alt="验证码" onclick="this.src='{$verify_url}?r='+Math.random()">`
3. 提交接口内校验（图形码开关由业务配置决定）：`if ($needCaptcha && !captcha_check((string)$this->request->post('captcha', ''))) { return json(['code' => 0, 'msg' => '验证码错误', 'refresh' => 1]); }`

**不要**做的事：不要在插件控制器里写 `verify()` / `Captcha::create()`，不要在插件
`config.php` 的 `rewrite` 里加 `/verify` 之类规则。带不上本站 Cookie 的场景改走通道 B（见下）。

### 嵌入与接口场景：换通道，不是「做不了」

`FHX_SESSID` 是 `SameSite=Lax`，跨站子资源与请求不带该 Cookie，所以第三方站点 iframe 嵌入、小程序 / API 提交**拿不到通道 A 的 session**（收敛前后行为一致，不是收敛引入的）。仓库里已有对应的无状态通道：`GET api/yzm` 取 `sid` → 提交时回传 `sid` → 服务端 `checkCaptcha($sid, $code)`。**不要另造一套 token，也不要在 `api` 应用里调 `captcha_check()`**（该应用未启用 `SessionInit`，它读的 Session 跨请求对不上）。流程、`sid` 的 32 位十六进制约束与 600 秒 TTL 见 [验证码统一出口](docs/fhx/captcha.md) 第三、六节。

### 现状

`app/admin` 后台登录走通道 A（模板 `{:captcha_src()}` + `Admin::check()` 内 `captcha_check()`，无自建 verify 方法）；`app/index` 前台模块无验证码出口，历史 `Index::verify` 已删除；`addons/formcollect`、`addons/dchaxun` 的自建 verify 与 `/xxx/verify` 规则已清理，模板侧仍读 `{$verify_url}`，只改了控制器赋值来源。

> 相关文件：`vendor/topthink/think-captcha`、`config/captcha.php`、`app/index/middleware.php`、`public/index.php`

---

<a id="error-page"></a>
## 错误页面与调试开关

### 核心结论

`APP_DEBUG` 只决定「给不给访客看内部细节」，不决定状态码。状态码由异常本身决定（控制器不存在 404、代码报错 500），两项分开。

| 场景 | `APP_DEBUG=0`（交付版） | `APP_DEBUG=1`（开发） |
|---|---|---|
| 页面请求：控制器/方法不存在 | 404 + 「页面不存在」页 | 404 + 框架详细报错页（堆栈、文件行号） |
| 页面请求：代码抛异常 | 500 + 「服务器出了点小问题」页 | 500 + 框架详细报错页 |
| 后台异步请求、接口应用 | 对应状态码 + JSON（`code=0`） | 框架详细报错页（HTML） |

处理入口是 [app/ExceptionHandle.php](app/ExceptionHandle.php) 的 `render()`：

1. 业务异常（`BusinessException` / `ValidationException` / `AuthenticationException`）先按原样处理，不受调试开关影响；
2. `HttpResponseException`（redirect、带响应的 abort）直接放行，不当错误；
3. 非调试模式：404 与其他异常统一走 `renderFriendlyError()`；
4. 调试模式：交回框架，照旧输出详细错误。

### 页面文案

| 页面 | 标题 | 说明文字 | 按钮 |
|---|---|---|---|
| 404 | 页面不存在 | 你要找的页面可能已经被删除，或者地址输错了。回到首页再找找看。 | 返回首页 |
| 500 | 服务器出了点小问题 | 刚才的操作没有完成。稍等片刻再试一次；如果一直这样，请联系系统管理员。 | 返回首页 / 刷新重试 |

两页都不出现堆栈、文件名、SQL、框架名称与版本号；站点名称取后台「基础配置 → 网站名称」，读不到回退「系统」。页面是 PHP heredoc 直出的静态 HTML，不经过模板引擎——异常发生时可能正是模板或数据库出问题。

### 为什么不用 http_exception_template

框架原生支持按状态码配模板（`config/app.php` 的 `http_exception_template`），但它走 view 驱动，模板路径按当前应用解析：admin、index、api 各要放一份，插件里还要另算。统一在 Handle 里出页面，一份代码覆盖所有入口。

### 异步与接口的判定

满足任一条件即回 JSON：请求头带 `X-Requested-With`（后台表格、弹窗）、请求体是 JSON、`Accept` 以 `application/json` 开头，或当前应用是 `api`。失败响应统一 `code=0`，与后台「1 成功、0 失败」的口径一致；后台表格会直接弹出 `msg`，不会把整页 HTML 当数据解析。

> 交付版下管理员看不到具体报错，排查一律看 `runtime/log/`：`report()` 已记录请求方法、完整地址、控制器/操作、异常文件行号与脱敏后的 GET/POST。
> 另有一层全局脱敏：`app\service\LogMask.php` 挂在框架 `think\event\LogWrite` 事件上，日志落盘前把密码/令牌/密钥类字段与 `Bearer`、`sk-` 开头的值打码（含 SQL 日志与堆栈），上面那份逐字段脱敏仍保留。

<a id="field-render"></a>
## 自定义字段渲染：FieldRenderService

### 核心结论

系统全部「动态字段」（`system_field` 元数据）的表单/列表渲染，统一由 `app/service/FieldRenderService.php` **实时生成**：`form()` / `formHtml()` 出表单控件（单入口合并 add/edit），`column()` / `columns()` 出列表列定义（直接返回数组，供 assignconfig）。

四个 API 的签名与行号、`$mode` 写错会**静默按新增态渲染**、`is_key` 与 `formtype=none` 的两条提前返回、formtype 支持矩阵（内核有分支 vs 字段管理下拉的两个不一致）、`option` 的三种写法与关联取值优先走公共函数、`column()` 的基础列白名单、以及「给 CURD 生成的页面加自定义字段不会自动出现」这条边界，一律以 [自定义字段渲染](docs/fhx/fields.md) 为唯一出处，本文不重复。

原「保存时预生成 HTML 字符串存库（addinput / editinput / jscol）、渲染时 `display()` 二次编译 + `str_replace` 修补」的旧机制**已彻底移除**：`TablHandle::create_add_input / create_edit_input / create_js_col`（共 754 行，含随机色辅助方法）已删；`system_field` 三列与 `system_config.input` 不再读写（列与历史数据保留，删列属独立决策）。

### 设计要点

1. **直接产出最终 HTML**：`fy()` 翻译、`build_option_input()` / `build_checkbox_input()` / `build_select_list()`（`app/admin/common.php`）当场调用，不再有"模板标记字符串"这个中间态；
2. **$vars 约定**：`['row' => 数据行(数组/Model)]` + 关联视图变量（如 popup_selection 的 `{$关联表名驼峰}`）；add/edit 的六处差异见 [自定义字段渲染](docs/fhx/fields.md) 第四节；
3. **字段有效性判断统一**：消费端查询由「`addinput/editinput/jscol is not null`」改为元数据条件（`form=1`、`list=1`）。

### 消费端接入位置

| 位置 | 用法 | 怎么核实它在不在 |
|------|------|------|
| `system\Config`（配置页 / input_list） | `formHtml($rows, 'edit', ['row' => 值映射])` | 宿主代码，检索 `FieldRenderService` 即可 |
| `TablHandle` 表字段同步（4 组写库点） | 仅写元数据，不再生成字符串 | 宿主代码，同上 |
| `formcollect\Index`（列表/添加/编辑/审核）、`dchaxun` admin `Index` | `columns()` / `formHtml()`（当时 9 处） | **切换当时的记录**：这两个路径随插件包走，`addons/` 下此刻有哪些包会随安装 / 卸载变化——引用前先扫 `addons/*/info.json`，或查 `ymwl_addon`（本地有无包看 `version` 非空、装没装看 `install`，`status` 不能当安装判据） |

### 字段管理界面（fields）结构

1. **视图**：`add.html` / `edit.html` 均为一行 `{include file="system/fields/_form"/}`，唯一表单主体为 `_form.html`（含 formtype 联动显隐、自定义正则、验证消息、selectPage 规则多选）；
2. **控制器变量契约**（`Fields::assignFormCommon()` + add/edit 各自 assign）：

| 变量 | 说明 |
|------|------|
| `is_edit` | 编辑态（field 输入框只读） |
| `formSwitchName` / `formSwitchChecked` | "表单"开关的列名与状态（**fhx 映射 `edit` 列、call 映射 `form` 列，历史差异原样保留**） |
| `has_icon` | 字段表含 icon 列时显示图标选择器 |
| `is_dev` / `formtypeOptions` | 开发环境才可选的高级控件类型（原模板内 PHP 判断已收敛到控制器） |
| `ruleSelected` | selectPage 规则回显（仅可管理规则名；`in:`/`between:` 等参数化规则由 field_rule_merge 保留） |

3. **规则体系**收敛在 `app/common/functions/field.php`：`field_rule_parse / name / has / toggle / validate / merge / options / names_csv / set_regex / regex`；分隔符为 `|`（兼容历史 `,` 写法），正则含逗号（如 `{1,3}`）不误拆；
4. **fields.js**：`common()`（iconPickerFa + formtype 联动显隐）、`auto_pinyin()`（名称自动转拼音填充字段名）。

### 字段缓存：改表结构后只刷新当前表

`config/database.php` 的 `fields_cache` 为 `true`，字段信息由 think-orm 写进**应用缓存池**（键为 `主机_端口|库名.表名`，含 `ymwl_` 前缀），不是 `runtime/schema/`。`app/common/functions/cache.php` 的 `clear_table_fields_cache($table)` 按表精确刷新，调用点覆盖「字段管理」的新增/编辑/删除与「模型管理」的五个改表入口；删表时回源必然失败，会改为调用 `forget_table_fields_cache()` 按同一条键规则删残留键（否则日后重建同名表会读到旧列结构）。机制全貌、表更新的差集同步口径与排序读法见 [自定义字段渲染](docs/fhx/fields.md) 第九节；这里只留一句结论：**后台「清除缓存」是整池清，手动点一次一定有效；直接用 SQL 或外部工具改表结构没有调用点，仍需手动清一次。**

### 有意差异清单（相对旧机制）

| # | 差异 | 说明 |
|---|------|------|
| 1 | `select`（新增态）选项引号 | 旧输出多一个引号（`value="x"">`，坏 HTML），新已修正 |
| 2 | config 漏生成字段 | 旧机制下"有元数据但 input 为 null"的配置项被静默隐藏，新机制正常渲染 |
| 3 | lradio / selectgroup 分支 | 旧机制依赖动态场景缺失的 `$alldata` 而失效，新机制查关联表渲染 |

### 验证方式

重构期采用「旧 create_* + display 输出 vs 新内核输出」的全量渲染对照（已收敛为零实质差异，仅上述有意差异）+ 消费链路冒烟 + 浏览器页面回归（字段管理/系统配置/formcollect 已过）。对照命令随旧代码一并清理；移植到其它站点时，可用目标站点现存的旧代码临建一次性对照命令对账。

> 相关文件：`app/service/FieldRenderService.php`、`app/admin/service/TablHandle.php`、`app/common/functions/field.php`

<a id="quick-crud"></a>
## 快搭：模型管理 → 生成页面（薄壳）

### 核心结论

后台「模型管理」每行有「生成页面」按钮：选表 → 核对字段（列表 / 表单 / 搜索三个勾）→ 点确定，一次产出 6 个文件，并把菜单节点与权限节点一并登记好。生成的 add/edit 是**薄壳**——视图里只有一个表单容器，控件由 `FieldRenderService` 在每次请求时按「字段管理」现场渲染；列表列定义同样每次请求现算。所以：

- 加字段、改显示名、换控件、调列宽、开搜索 → 只改「字段管理」，页面不重新生成、不清缓存、不改代码；
- 要复杂业务（多表联查、自定义按钮、特殊保存）→ 直接改生成的控制器与 JS，重新生成时**不勾「覆盖」**就绝不会冲掉手改的内容；
- 对应实现：[CrudPageService.php](app/admin/service/CrudPageService.php)（生成 + 登记菜单）、[ThinCurd.php](app/admin/traits/ThinCurd.php)（薄壳增删改查）。

> **仅在开发模式可用（2026-11-19 起）**：`.env` 的 `APP_DEV` 不为 1 时，列表里的「生成页面」按钮不显示，`system.models/page_plan` 与 `generate_page` 也直接返回「仅在开发模式开放」——生成器写的是服务器上的源码文件，生产站点不应能用。判定与三道闸门见 [addons/aiassistant/README.md](addons/aiassistant/README.md#tools) 的「开发模式总闸」，项目级影响面见 [系统配置](docs/config/system.md) 的 `APP_DEV` 小节。

### 产出文件（目录与命名跟命令行 `php think curd` 一致，以表 `system_zone_uploadfile` 为例）

| 文件 | 说明 |
|---|---|
| `app/admin/controller/system/ZoneUploadfile.php` | `use ThinCurd`，只声明模型，没有一行字段代码 |
| `app/admin/model/SystemZoneUploadfile.php` | 平铺在 `model/` 根目录，只声明 `$name`；表里有 `delete_time` 才写 `$deleteTime` |
| `app/admin/view/system/zone_uploadfile/index.html` | 空表格 + `window.PAGE_COLS` |
| `app/admin/view/system/zone_uploadfile/add.html` / `edit.html` | 只有 `{$formHtml}` 容器（两份内容相同，框架按动作名找模板） |
| `public/static/admin/js/system/zone_uploadfile.js` | 勾选框 + 操作列 + 开关列绑定 |

### 命名与路径约定（改生成器前必看）

规则抄自命令行生成器 [BuildCurd.php](app/admin/command/Curd/BuildCurd.php)（`setTable()` 的默认控制器名 + `buildViewJsUrl()`），实现见 `CrudPageService::resolveNaming()`：

- **表名第一段当控制器目录，其余拼驼峰类名**：`system_zone_uploadfile` → `controller/system/ZoneUploadfile.php`；只有一段的表（如 `category`）直接放控制器根目录 `Category.php`，页面地址不带点；
- 页面地址、视图目录、JS 文件名都取地址那一段：`system.zone_uploadfile` → `view/system/zone_uploadfile/`、`admin/js/system/zone_uploadfile.js`（JS 路径由 `Common::viewInit()` 按控制器名算，视图由框架按 `.` 拆目录）；
- **模型平铺**在 `app/admin/model/`，类名是整张表转驼峰（`SystemZoneUploadfile`），与仓库里现成的 `SystemUploadfile.php` 一致；
- **只有一个例外：插件表** `addon_{插件}_{业务}` 按插件惯例落进插件自己的目录——`addon_source_goods` → `controller/source/Goods.php` + `model/source/Goods.php`。不这么做文件就归不到 `addons/{name}/file_map.json` 的账上，打插件包会漏文件；
- 权限节点 href 与页面地址同口径（`system.zone_uploadfile/{index|add|edit|delete|export|modify}`），与 [后台权限](#admin-auth) 的「没登记就拒绝」一致。

**为什么不会冲掉手写页面**：路径按上面的规则算，会落进 `system/`、`auth/` 这些已有手写控制器的目录（如 `system_config_group` → `system/ConfigGroup.php` 就是现成功能）。所以落盘前逐个文件认归属标记「由「模型管理 → 生成页面」生成」：带标记的（本工具生成过）勾「覆盖已生成文件」才重写；不带标记的一律拒绝落盘，核对弹窗里标红为「手写文件」并提前提示——要改那种页面请直接改原文件，别指望生成器。

### ThinCurd 做了什么

在 `Curd` trait 之上只加三件事：

1. `index/add/edit` 先按 `system_field` 现算列定义与表单 HTML，再交给父类做原来的增删改查；
2. `modify()` 把本表里配置成 `switch` 控件的字段临时加进 `allowModifyFields`——不这么做，列表里的开关点了会报「该字段不允许修改」（父类白名单是写死的）；
3. 列表与表单字段除 `delete_time` 外一律按「字段管理」的 `list` / `form` 开关走，页面上不再有第二处字段清单。

### 字段核对会写回「字段管理」

核对弹窗里改的三个勾（列表 / 表单 / 搜索）在生成时写回 `system_field` 的同名列，所以「核对」这一步是有效果的，不只影响这一次生成。关联类控件（`lselect` / `aselect` / `popup_selection` 等）的「列表」默认禁勾并给提示：列表要显示名称得手工加关联查询，本次生成只把它们放进表单。

### 菜单与权限节点

生成成功后按页面 href **幂等 upsert**：菜单节点 `{页面地址}/index`（如 `system.zone_uploadfile/index`，默认挂到一级菜单「业务管理」，没有就建，`href=business`），另加 add / edit / delete / export / modify 五个节点（`menustatus=0`，只做权限判定），最后清一次权限缓存。要挂到别的菜单就在弹窗下拉里选父级。

### 模型管理页本身怎么进（2026-11-18 打通）

「模型管理」是建表工具，属管理员专属。原先 `auth_rule` 里没有它的任何节点，所以后台左侧看不到，只能超管直接敲地址 `…/system.models/index`。现已登记菜单节点「模型管理」（挂在「网站配置」下，`menustatus=1`、`authopen=1`），超管登录后侧栏可见；非超管不勾这个节点仍会被拒，口径与 [后台权限](#admin-auth) 的默认拒绝一致。

页面里两处挡流程的缺陷一并修掉：

| 位置 | 原现象 | 现行为 |
|---|---|---|
| 列表工具栏「表更新」（`system/models/index.html` + `models.js`） | 只在开发模式（`.env` 里 `APP_DEV=1`）可见；即便看见，请求地址缺控制器前缀会打到 `/admin.php/get_tables`，弹窗里没有任何表可勾 | 改为按 `system.models/update_select_table` 节点判定可见性（超管恒可见，非超管没节点即隐藏）；请求地址改为 `system.models/get_tables` |
| `ModelHandle::createTable()` | 回写分页与表类型时带了 `where('databases', …)`，而 `system_model` 表没有该列，新建表必报「未知列」 | 去掉该条件，按表名回写；`is_page` 未提交按 0 处理（开关关掉也能存进去） |

建第一张模型的顺序：模型管理 →「表更新」勾选要纳入的表 → 确定（写入 `system_model` 与 `system_field`）→ 回到列表点「生成页面」。

### 与两个生成器的关系

| 场景 | 用哪个 |
|---|---|
| 一张表 + 常规字段，要长期「改字段不用改代码」 | 模型管理 → 生成页面（本节薄壳） |
| 要联表、要自定义按钮、要特殊保存逻辑 | 先薄壳生成再改，或直接手写控制器 |
| 需要整份静态代码、不依赖 `system_field` | 命令行 `php think curd`（`app/admin/command/Curd/BuildCurd.php`） |

旧的整页生成器 `app/admin/model/publicuse/MyCurd.php`（1559 行、全仓零调用）已于 2026-11-18 移除，备份在 `runtime/backup/MyCurd_20261118.php`，配套模板在 `runtime/backup/publicuse_src_20261118/`（见「变更记录」2026-11-18 条）。

<a id="excel-export"></a>
## Excel 导出：两种写入模式

共用工具类 `extend/tools/excel/Excel.php`（PSR-0 映射，命名空间 `tools\excel`）。表头规则（每列 `[标题, 字段名, 类型, 参数]`，类型 `text` / `date` / `selectd` / `function`，字段名支持 `a.b` 点式取值）、`exportData` 的三防与两个硬约束（无条件 `exit()`、`$suffix` 只认四种扩展名）、`exportStream` 的四个样式键与列宽换算、`Curd::export()` 的属性与钩子清单、`map` 与 `selectd` 的差异、以及五个真实踩坑点，一律以 [Excel 导出与导入](docs/fhx/excel.md) 为唯一出处，本文不重复。

### 只有实测才知道的三条

- **内存峰值实测**：`exportData`（PhpSpreadsheet，整本表建在内存里）跑 3 万行×9 列峰值 **246MB**，随行数线性上涨；`exportStream`（openspout 流式写盘）跑 1 万 / 10 万 / 30 万行峰值均为恒定 **4MB**。选型不要凭行数“感觉”：造一份 `yield` 生成器分别跑两个方法，用 `memory_get_peak_usage(true)` 对比即可。
- **`cursor()` 生成器是基于克隆连接执行的**：遍历过程中不要在同一条连接上再跑别的查询。
- **`date` 类型只对秒值做格式化**（`is_numeric($value) ? date($array[3], (int)$value) : (string)$value`）：取到的值已经是日期文字（如模型访问器把 `bigint` 转成了 `2026-11-29 21:50:16`）时原样输出、不再传给 `date()`——PHP 8 给 `date()` 传非数字字符串会抛 `TypeError`，整个导出直接白屏。

### 口径

- 行数未知或可能上万，一律 `exportStream` + `cursor()`；`exportData` 留给「量确定不大（几千行以内）或需要 xls/csv/html」。
- 导出接口不要再用 `ini_set('memory_limit', '-1')` 兜底，设一个明确上限（当前核销台账导出为 512M）即可，无限放开会让单次导出吃掉整台机器的内存。

### 后台通用导出：Curd::export()

后台所有继承 `AdminController` 的控制器都带这个 `export()`（`app/admin/traits/Curd.php`）。默认什么都不用配：按数据表结构导出全部字段（表头取字段注释、跳过 `$noExportFields`）、跟随列表的筛选与排序、`cursor()` 流式写出。要改行为只声明属性或重写钩子（`$exportName` / `$exportFields` / `$exportMemoryLimit` 与 `buildExportColumns()` / `buildExportQuery()` / `buildExportFilename()`），**不要复制方法体**；属性含义与定义行号见 [Excel 导出与导入](docs/fhx/excel.md) 5.2 节。

本文只留一条历史遗留：旧属性名 `$export_fields` **已废弃**（历史上没有任何控制器赋过值），现名 `$exportFields`。

<a id="admin-auth"></a>
## 后台权限：默认拒绝 + 公共动作白名单

后台权限的拦截点是 `app/admin/controller/Common.php::initialize()`：按 `控制器/动作`（小写、多层控制器用点号）去 `ymwl_auth_rule` 找节点。**没登记节点就拒绝**——「后台没勾选就不能访问」落到代码上就是这一条，只有超管、白名单、`authopen=0` 三种例外。

判定分五支（判定实现只有一处 `AuthService::evaluate()`：后端拦截 `Common::initialize()` 调 `resolve()`，`AuthService::checkPermission()` 与模板 `auth()` 都调 `can()`）：

| 情况 | 结果 |
|---|---|
| 超管 `group_id=1` | 放行，不受节点缺失影响（否则漏配节点时管理员自己也进不去） |
| 动作在 `AuthService::PUBLIC_ACTIONS`（15 条页面自带的框架接口：上传、地区、拼音、首屏、退出等） | 放行 |
| 没登记节点 | **拒绝**，提示「该操作未配置权限节点」（非超管） |
| 有节点，`authopen=0`（管理员明确设成不校验） | 放行 |
| 有节点，`authopen=1` | 比用户组 `rules`，不在就拒绝「您没有该操作权限」 |
| 会话里的账号已被删除或停用（`is_open` 不为 1） | 清 session + 免密 cookie，按未登录处理（页面 302 回登录页，AJAX 返回 code -200） |

补充：

| 项 | 说明 |
|---|---|
| `AuthService::resolve()` / `can()` / `evaluate()` | 判定唯一实现。`resolve()` 一次返回结论 + 节点 + 已勾选规则，`Common` 用它同时完成拦截与操作日志记账，不多查一遍缓存；`can()` 供 `checkPermission()` 等调用；`evaluate()` 是真正的五支判断。公共动作白名单、行内 `modify` 跟随 `edit` 属于后台入口规则，仍在 `Common` 里 |
| `AuthService::PUBLIC_ACTIONS` | 全项目**唯一一份**白名单，`Common::$publicActions` 与 `app/common/command/AuthCheck.php` 都直接引用它，加一条只改常量这一处；只写精确的「控制器/动作」，**不用通配符**（否则同控制器以后新增的危险方法会被顺带放行） |
| `CacheService::getAuthRuleInfo()` | 返回节点的 `id` + `authopen`（未登记返回 `null`）；与 `getAuthRuleId()` 的区别是后者不返回 `authopen=0` 的节点，只看它会把「不校验」误判成「未登记」。比对时两边去掉下划线（`config_group` 与 `ConfigGroup` 是同一个控制器） |
| `auth($uri, $strict = true)` | 视图里的按钮显隐，内部调 `AuthService::can()`，与后端拦截同一套判定：没节点/没勾选都返回 `0`，按钮隐藏；写 `false` 是历史用法，新代码不要用 |
| 行内 `modify` 跟随 `edit` | 列表的状态开关、行内排序发的是 `控制器/modify`；没单独登记时按同控制器 `edit` 节点判定（`Common` 把 `控制器/edit` 作为备用路径传给 `resolve()`，主路径查不到节点才用备用），不单独建节点 |
| 每个请求回查账号 | `Common::initialize()` 每次按主键查一次 `admin_id` + `is_open`（直查库、不走权限缓存）：删号或停用的旧会话在下一次请求就失效，不依赖会话过期，也不依赖删除时有没有清缓存 |
| 日志自动清理 | 在登录身份确认之后由 `Common::initialize()` 调 `autoClearLogs()`：按 `config('app.auto_clear_logs')`（天，0 不清理）删 `admin_log` / `login_log` 的过期行，用「当天缓存标记」保证每自然日只跑一次。两张表的 `create_time` 都没索引，不节流会变成每个后台请求全表扫描；不要放回欢迎页（欢迎页不是必经页面，且每次进都会扫一遍） |
| 权限管理操作的管辖范围 | 组列表（`auth.group/index`）非超管只列自己所在组与下级组；打开授权页 `auth.group/access`（`Group::access`）与保存同口径（只能看下级组）。非超管只能操作自己组的下级组（不含本组：改本组规则等于自我提权、删本组会把自己弄成孤儿账号）：建组 `auth.group/add` 与授权 `auth.group/setaccess` 的父级/目标都要在自己分支内，授权所勾节点不能超出自己拥有的（祖先节点与 `authopen=0` 的节点除外）；改组 `auth.group/edit`、删组 `auth.group/delete` 只能动下级组，有下级组或组内还有管理员的组不能删；节点配置（`Rule::add/edit/order/state/tz/delete/clear`，控制器 `auth/Rule.php`）只允许超管 |
| `php think auth:check` | 体检：列出「网址能命中但没登记」的动作（带文件来源）与「代码里已没有」的残留节点 |
| `php think auth:check --sync` | 按插件 `menu.php` 递归补齐插件节点（只插不覆盖，写完刷权限缓存）。不走 `AddonService::addAddonMenu()`：它对已存在的父节点直接 `continue`，子节点永远补不上，这是插件升级后动作级节点长期缺失的根因 |

缓存与失效：

- `auth_rule_href_*` / `auth_rule_info_*` 用「普通键 + 版本号」（见 `CacheService::clearAuthCache()`），权限管理保存时换版本号即整体失效，新节点立即生效；不挂标签是因为文件驱动的标签索引是「整数组读出再整体重写」，而这两个键每个后台请求都要读，并发下会写坏索引（框架报 `only array cache can be push`）。
- 权限菜单（`authRuleList` / `addAuthRuleList`）与 `auth()` 里的两处查询缓存统一打 `auth` 标签，保存权限时清该标签；系统配置、模块、字段等公用缓存仍挂 `system` 标签，互不牵连。
- 管理员权限快照 `admin_perm_{管理员ID}` 按人（改管理员）或按组（改用户组规则）精准删除，不用再等一小时过期。
- 插件安装/卸载/升级、启用/禁用、插件节点补齐命令写 `auth_rule` 后会调一次 `CacheService::clearAuthCache()`，新菜单与新节点对已登录管理员即时生效；后台日志标题缓存（`auth_rule_{节点ID}`）也挂在 `auth` 标签下，节点改名后不会拿旧名。

新增动作时三处都要做：补 `auth_rule` 节点 → 模板补 `data-auth-xxx`（或 `{if auth('...')}`）→ 控制器按需做数据范围限制。旧版本「没登记节点 = 默认放行」的约定已废除，`Common::$strictAuthActions` 已删除。

<a id="ai-assistant"></a>
## AI 快搭助手与 AI客服：插件手册在插件目录

`aiassistant`（AI快搭助手）与 `aicustomer`（AI客服）的功能手册与版本记录**只维护在各自插件目录**，本文不重复：

- AI快搭助手当前口径（组成与注入点、后台注入的钩子写法、接口契约、数据表、工具与开发模式总闸、配置项、权限与安全、文件归属）→ [addons/aiassistant/README.md](addons/aiassistant/README.md)
- AI快搭助手版本过程记录（1.3.1 ~ 2.1.0 每版改了什么、怎么验证）→ [addons/aiassistant/CHANGELOG.md](addons/aiassistant/CHANGELOG.md)
- AI客服当前口径（知识库表结构、切片与向量、试检索、配置项、权限、1.0.0 边界）→ [addons/aicustomer/README.md](addons/aicustomer/README.md)
- AI客服版本记录 → [addons/aicustomer/CHANGELOG.md](addons/aicustomer/CHANGELOG.md)
- 框架侧 MCP Server、`config/mcp.php`、工具注册器 → [docs/fhx/ai-mcp.md](docs/fhx/ai-mcp.md)

> 2026-11-27 拆分：企业知识库（RAG）与白名单业务查询（`business_query`）已从 AI快搭助手 搬到 AI客服；两个插件不再共用知识库，AI快搭助手的对话不读公司资料。

> 归属约定：插件自身的业务规则与版本记录一律写在该插件目录内（`README.md` + `CHANGELOG.md`），WIKI 只留索引；见 [addons/README.md](addons/README.md) 的「文档分层」。

<a id="db-engine"></a>
## 数据库：存储引擎统一 InnoDB

> 适用文件：`app/install/data/web.sql`、后台建模器 `app/admin/model/traits/ModelHandle.php`、
> 插件动态建表（如 `addons/dchaxun/fun.php`——**该路径随 `dchaxun` 插件走，插件未安装时不存在**；
> `addons/` 下此刻有哪些插件目录会随安装卸载变化，引用前先扫目录确认，不要当作框架常驻文件去校验）

**约定：站内所有表一律 InnoDB，任何建表语句都必须显式写 `ENGINE=InnoDB`。**

| 要点 | 说明 |
|---|---|
| 为什么不用 MyISAM | ① 它不参与事务（“要么全成、要么全撤销”那套机制对它无效），`Db::startTrans()` 罩不住它：插件安装/卸载写 `auth_rule`、新建查询表写 `system_field` 时报错回滚不掉，会留下半截数据；② 写入锁整张表；③ 异常断电容易出现“表已损坏需要 repair”。而项目没用到 MyISAM 的任何独有能力（全库无 `FULLTEXT` 全文索引、无空间索引、无 `REPAIR TABLE`），InnoDB 从 MySQL 5.6 起支持全文索引、5.7 支持空间索引，MySQL 8.0 起官方系统表也已全部转成 InnoDB。 |
| 为什么必须显式写引擎 | 部分环境的服务端默认引擎不是 InnoDB（实测开发机 MySQL 5.7.26 的 `default_storage_engine` 就是 MyISAM），漏写就自动掉回 MyISAM。 |
| 行格式 | 统一 `ROW_FORMAT=DYNAMIC`。InnoDB 只支持 REDUNDANT/COMPACT/DYNAMIC/COMPRESSED，写 `FIXED` 会报 1478。 |
| 长索引注意 | utf8mb4 下 `varchar(200)` 的索引要 800 字节，老的 COMPACT 行格式或 MySQL 5.6（`innodb_large_prefix=OFF`）上限 767 字节会报 1071；保持 DYNAMIC 即可（上限 3072），必要时改用前缀索引。 |
| 建模器 | `system_model.engine` 列默认值与新模型默认都是 InnoDB；下拉里保留 MyISAM 仅供老库手工回退，不要当默认选。 |
| 存量站点升级 | **不再提供独立 SQL 文件**（原引用的 `docs/sql/upgrade-engine-innodb.sql` 已于 2026-11-10 从文档移除，该文件在本副本全盘检索命中 0）。需要转存量库时按本节口径**现场生成并执行**：预览 → 生成 `ALTER TABLE ... ENGINE=InnoDB, ROW_FORMAT=DYNAMIC` → 元数据校正（`system_model.engine`）→ 验收 → 回滚；表名全部从 `information_schema` 反推，不依赖 `ymwl_` 前缀，执行前必须备份目标表。**开发库已于 2026-11-10 完成升级**（只读实测：`fhx_laikephp_cn` 的 18 张基础表全部 InnoDB，非 InnoDB 为 0 张）。 |

---

<a id="db-backup"></a>
## 数据库备份：程序不自带，用外部工具导出

> 定位：宿主**没有任何备份 / 还原功能**，后台也没有相关按钮。仅有的一套表级备份工具 `db_backup` 属开发工具集 `ymwl/think8-mcp`，客户现场用同一份源码是找不到它的。所以对外说明与实施培训一律按本节的几种外部做法讲，不要让客户以为后台能备份。

| 怎么做 | 操作 | 适用 |
|---|---|---|
| 宝塔面板 | 「数据库」→ 目标库「备份」；还原在同一位置「导入」 | 有面板的服务器；可挂计划任务做定时备份 |
| phpMyAdmin | 选中库 →「导出」→ 格式选 SQL → 执行 | 没有面板、只装了数据库管理工具；只备单表就在库里勾选那张表再导出 |
| 命令行 | 整库：`mysqldump -u 用户名 -p 库名 > 库名.sql`；单表：把库名换成「库名 表名」；导入：`mysql -u 用户名 -p 库名 < 库名.sql` | 无面板的 Linux 服务器，可写进 crontab 定时执行 |
| 客户端工具 | Navicat / DBeaver 右键库或表 → 转储 SQL 文件 | 运维人员本机操作 |

三条口径：

1. **动数据前先备份**，尤其是建表、加字段、批量改数据。建表与改结构属 DDL，会隐式提交，出错不能靠事务回滚，只能靠备份恢复。
2. **备份文件含全站数据**（含管理员密码哈希），不要放在 `public/` 下，也不要随代码包或截图发给外部。
3. 表前缀是 `ymwl_`，`mysqldump` 导出的是带前缀的真实表名，迁移到新库不需要额外改名。

---

<a id="doc-check"></a>
## 文档体检命令：doc:check

> 适用文件：[app/common/command/DocCheck.php](app/common/command/DocCheck.php)（命令实现）、
> [config/console.php](config/console.php#L6-L10)（命令注册）
> 定位：把「手册里的话是否还成立」变成一条可随时重跑的只读检查，替代人工逐条翻。

**为什么需要它**：手册里写死的目录清单、记录条数、“某个包在不在磁盘上”会随安装 / 卸载 / 新增而失效，
而失效的句子仍会被当成权威事实读。本命令只负责**把可疑处指出来**，判断与修正仍由人做；
它也是 [AGENTS.md](AGENTS.md)「范围外发现」那条规则的取证工具。

### 用法

```bash
php think doc:check                            # 全量体检
php think doc:check --only=section             # 只跑某一类：link|line|anchor|section|snapshot|plugin
php think doc:check -p docs/addons -p WIKI.md   # 限定范围，可重复
```

默认扫描范围：`WIKI.md`、`AGENTS.md`、`docs/`、`addons/`；遍历时跳过 `vendor`、`runtime`、`node_modules`、`_dist` 等目录。

### 六类检查

| 类型 | 查什么 | 级别 | 计入退出码 |
|---|---|---|---|
| `link` | Markdown 链接指向的文件或目录是否存在（网址、邮箱、`data:`、协议相对地址跳过） | 错误 | 是 |
| `line` | `#L123`、`#L12-L34` 是否超出目标文件实际行数 | 错误 | 是 |
| `anchor` | `#锚点` 在目标手册里是否存在（显式 `<a id>` 或标题生成的锚点；纯锚点查本文件） | 错误 | 是 |
| `section` | 正文里的「见第 X 节」：目标手册里到底有没有第 X 节；同一句带了 `#锚点` 时，锚点所在地必须就是第 X 节 | 错误 | 是 |
| `snapshot` | 易变断言：目录清单、数量快照、安装状态快照、“本副本”存在性断言、带日期的实测结论 | **仅提示** | 否 <!-- doccheck:ignore --> |
| `plugin` | 链接指向的文件属于某个插件（装/卸会让它在插件目录与项目根之间搬动）：按「文件还在插件包里」「已被搬到项目根」两个方向报出实际位置 | **仅提示** | 否 |

退出码：有错误类命中返回 `1`，否则 `0`（提示不影响退出码）。**本命令不写任何文件、不连数据库、不访问网络。**

### 防误报的三条豁免

| 豁免 | 规则 | 原因 |
|---|---|---|
| 围栏代码块 | 以三个反引号或三个波浪号开头的行之间整段跳过 | 里面是示例，不是正文断言 |
| 变更记录数据行 | 以 `| 20xx-xx-xx |` 开头的行跳过 `snapshot` | 历史正文按约定不改写，旧说法保留作反面引用 |
| 单行标记 | 行内写 `<!-- doccheck:ignore -->` 整行跳过 | 确需保留的特殊写法 |

**已知限制**：围栏代码块会整段跳过，但**行内代码（单反引号）不豁免**——把链接写法当示例写在行内代码里，
`link` 仍会把它当真链接去查目标是否存在，从而报一条假错误。写示例时改用文字描述，或在该行加单行豁免标记。

`section` 只防得住两类错：引了目标手册里不存在的节号、锚点与节号对不上。**防不住「节号存在但内容指错另一节」**
（编号在范围内，内容该看的是别的节）——要么人工核对内容，要么把跨手册引用改成带锚点的写法（节号 + 目标手册里的锚点），
让锚点与节号的比对兜住。为了让检查保持「报了就对」，两种情形主动放过：一行里出现两本以上手册且不靠锚点定位时，
不判越界（无从知道说的是哪本）；引用号跑到本文节号范围上下 5 之外时也跳过（几乎肯定指的是配对的另一本，如 README 与 CHANGELOG）。

### 怎么自测它真的能报出问题

“0 命中”可能是真干净，也可能是正则没匹配上，所以改完检查逻辑必须自测：
在 `runtime/temp/` 放一个临时手册，故意埋坏链接、越界行号、跨文件缺失锚点、本文件缺失锚点、越界节号、锚点与节号错配、易变断言各一处，
再写正常链接、正常锚点、正常行号、正常节号、网址、单行豁免、变更记录行、代码块坏链接各一处；
跑 `php think doc:check -p runtime/temp/xxx.md`，应恰好报出前七处（链接 1 + 行号 1 + 锚点 2 + 节号 2 + 易变断言 1）、后八处全部放过，退出码 `1`；跑完删除临时文件。

### 插件产物为什么不给链接

`plugin` 这一类就是为它设的：插件装/卸是「插件目录 ↔ 项目根」的移动，同一条路径只在一种状态下存在，写成链接必然时好时坏。遇到这类提示不要逐次改链接，改成纯文本 + 两态说明，例：`app/service/ai/AiAgent.php`（随 `aiassistant` 插件安装写入，未装插件时不存在）；约定见 [AGENTS.md](AGENTS.md) 「引用插件产物文件时不给路径链接」。

### 注册新命令为何必须改 config

[Console::loadCommands()](vendor/topthink/framework/src/think/Console.php#L212-L218) 只读 `config('console.commands')`，
所以 [app/command.php](app/command.php#L12) 那个 `return []` 在 ThinkPHP 8 里根本不生效，往里面加类没用。
新增命令只有两条路：改 [config/console.php](config/console.php)（属红线，需用户明确授权），
或做成插件走 `addons/{name}/console.php`（由 think8-addons 的 Service 自动注册）。
命令类本身放 `app/` 下即可被自动加载：[composer.json](composer.json#L41-L48) 是 `psr-4: app\ → app`，
且 `vendor/composer/autoload_real.php` 未开 `classMapAuthoritative`，**不需要跑任何 composer 命令**，vendor 零改动。

---

<a id="admin-theme"></a>
## 后台视觉主题与手机端适配

> 适用文件：[public.css](public/static/admin/css/public.css)（末尾「现代主题覆盖层」段落）、
> [table-card.js](public/static/admin/js/table-card.js)（窄屏列表卡片化）、
> [ie-notice.js](public/static/admin/js/ie-notice.js)

### 三层结构与改动落点

| 层 | 由谁决定外观 | 本项目的改法 |
|---|---|---|
| 外壳（头部、左侧菜单、多标签栏） | `plugs/lay-module/layuimini/layuimini.css` + `themes/default.css` | 在 `public.css` 覆盖，不改第三方文件 |
| 内容页（列表、表单、弹层） | `plugs/layui-v2.9` 默认外观 + `public.css` | 同上，覆盖式追加 |
| 登录页 | [login/index.html](app/admin/view/login/index.html) 模板内联 `<style>` | 直接改模板（它不引 `public.css`）；2026-11-22 改版已按用户要求回退，现为原样 |

主题规则全部集中写在 `public.css` 末尾、由 `现代主题覆盖层 BEGIN/END` 两条注释夹住，**删除该段即回到原始外观**（删完需重压产物）。

### 为什么选择器要加 body 前缀

页面加载顺序是 `public.min.css`（开发模式下为 `public.css`）→ `layuimini.min.css` → `themes/default.min.css`，
第三份里大量 `!important`（头部、侧边栏、菜单选中态都在这）。同优先级时后加载者胜出，
所以覆盖规则统一写成 `body .xxx`，靠多一个类型选择器压过去，而不是靠 `!important` 加码。

### 两条不能碰的红线

1. **不改表格单元格高度**。layui 的固定列（左侧固定、右侧操作列）按单元格高度推算偏移，
   用 CSS 改 `.layui-table-cell` 高度会让固定列错位。要“表格更松”只能改内边距与边框颜色，
   或接受重排（见下文手机端列表卡片化）。
2. **`config/version.php` 只按发版流程改，不要手改**。框架本体的功能或行为有变化时，
   由维护者随同一次提交递增 `version` 并把 `build` 更新为当次完成时间（`Y-m-d H:i:s`，
   取服务器时间）；纯文档、纯注释、插件内部改动不动。`no` / `id` / `name` 三个标识不动——
   `no` 与 `build` 会随升级请求上报云端（`app/admin/controller/Cloud.php`），客户站不要手改。
   指纹在 `APP_DEBUG=1` 时由 `time()` 生成（自动失效缓存），生产环境取该版本号。

### 产物重压

非开发模式（`.env` 的 `APP_DEV` 未开）下模板只引 `.min.css`，改完源文件必须重压，否则页面没有变化。

开发模式（`.env` 的 `APP_DEV=1`，判定统一走 `is_dev_mode()`）下，
[后台首页](app/admin/view/index/index.html) 与内页布局 [layout/default.html](app/admin/view/layout/default.html)
都在模板内直接判断并改引未压缩的 `public.css`，改完普通刷新即见效，不必重压；非开发模式仍引 `public.min.css`。

| 场景 | 命令 | 影响面 |
|---|---|---|
| 只改了 `public.css` | `csso -i public/static/admin/css/public.css -o public/static/admin/css/public.min.css` | 只动这一份产物 |
| 走项目标准命令 | `php think min -r css` | 会连带重压 layuimini / zTree / selectPage 等 5 份第三方产物 |

两者压缩算法相同（都是 csso），日常只改主题层用第一条，避免无谓改写第三方产物。

样式地址的指纹除了版本号，还带上产物的文件修改时间
（[layout/default.html](app/admin/view/layout/default.html)、[index/index.html](app/admin/view/index/index.html) 两处）。
**为什么要带**：生产环境 `APP_DEBUG=0` 时 `$config.VERSION` 取版本号，只有发版才变——改样式通常不升版本，
重压产物后地址不变，浏览器一直用旧缓存，改完还得逐个教用户 Ctrl+F5，手机上更指望不上。
带上 `filemtime` 后，重压一次地址就变，普通刷新即可拿到新版，不必为了刷缓存去动 `config/version.php`。

### 手机端适配口径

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

### 几个容易做错的细节（都是实测回来的）

| 现象 | 根因 | 做法 |
|---|---|---|
| 按钮文字看着偏下 | 中文字形墨迹在字体框里天然偏低：12px 字在 22px 按钮里实测距顶 7px、距底 4px | 按钮行高按“高度 − 4px”写（38→34、30→26、22→18、44→40），等于把字上提 2px；改完 xs 实测 5px / 6px |
| 输入框与“上传”按钮之间有白缝 | 上传按钮原本 `position:absolute` 压在输入框右侧，两边各带圆角，手机上按钮还比 42px 输入框矮 4px | `.layuimini-upload` 改 `flex`：输入框右侧改直角、按钮 `position:static` 并左移 1px 盖住输入框右边线，高度跟着输入框走（38 / 手机 42） |
| 侧边栏选中项不要胶囊 | —— | 选中态 `dd` 与内部 `a` 同色 `#1878cf`，圆角与外边距归零，底色顶到菜单两边 |
| 弹层标题的深色规则不生效 | `easy-admin.js` 里 `layer.config({skin:'layui-layer-easy'})` 是**被注释掉的**，弹层实际只有 `.layui-layer` | 弹层底部按钮的圆角 / 主色 / 行高已改挂到 `.layui-layer`；标题那条仍写着 `.layui-layer-easy`，等于没有生效，要改先恢复 skin 配置 |
| 纯 CSS 做不出卡片的字段名 | layui 渲染的 `td` 只带 `data-field`（英文字段名），中文表头在另一份 `th` 里，CSS 选择器读不到 | 用 [table-card.js](public/static/admin/js/table-card.js) 按 `data-key` 把 `th` 文案写进 `td` 的 `data-label`，CSS 再 `td::before{content:attr(data-label)}`；脚本不跑时自动降级为只显示值 |
| iframe 弹层只显示顶上一条、右边多一条滚动条 | `.layui-layer-content` 的高度是 auto，往里写 `iframe{height:100%}` 解析不出来，iframe 掉回浏览器默认的 150px（layer 自己写的像素高度被 `!important` 盖掉了） | 把 `.layui-layer` 改成纵向 flex：`.layui-layer-title` 固定高、`.layui-layer-content` 用 `flex:1 1 auto;min-height:0` 吃满剩余，iframe 才写 `height:100%`；同时给 layer 补 `box-sizing:border-box`，宽 100% 时不再被 2px 边框顶出横向滚动条 |

### 旧版 IE 的处理

后台在 IE 里本来就打不开：`layui.min.js` 内含箭头函数等新语法，IE 内核在解析阶段即报错，
与样式无关（详见 [ES5 / IE8 语法红线](docs/fhx/es5.md)）。因此：

| 项 | 做法 |
|---|---|
| 样式 | 不写 IE 降级代码，主题层直接使用现代 CSS |
| 提示 | [ie-notice.js](public/static/admin/js/ie-notice.js) 用 `document.documentMode` 判定 IE8~11，插入一条固定提示引导换 Chrome / Edge / 极速模式 |
| 引入位置 | [layout/default.html](app/admin/view/layout/default.html)、[index/index.html](app/admin/view/index/index.html)、[login/index.html](app/admin/view/login/index.html) 三处 `<head>` 末尾（登录页只加这一行脚本，样式保持原样） |

### 手机端列表卡片化（已实施）

窄屏（≤768px）下列表从「一行多列」变成「一行一张卡片」，每格前面带中文字段名。

| 环节 | 做法 |
|---|---|
| 字段名从哪来 | layui 渲染的 `td` 只带 `data-field`（英文字段名），中文表头在另一份 `th` 里；两者都带 `data-key`（形如 `1-0-3`）且一一对应 |
| 谁负责搬运 | [table-card.js](public/static/admin/js/table-card.js)：按 `data-key` 把 `th` 文案写进 `td` 的 `data-label`，只在窄屏执行，桌面端一行不碰 |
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

---

<a id="changelog"></a>
## 变更记录

| 日期 | 变更 |
|---|---|
| 2026-12-04 | **`doc:check` 新增第六类 `section` 检查，把「见第 X 节」指错变成能报出来的硬错**（改 `app/common/command/DocCheck.php`：新增 `checkSectionRefs` / `sectionTargets` / `sectionOwner` / `sectionMap` / `sectionNumberOfAnchor` / `cnNumber` 六个方法，`$checkNames` 与 `$stats` 加 `section`，`checkFile()` 在链接检查的 `continue` 之前调用（裸写「见第六节」的行往往没有链接，放在后面会被跳过）；同步本文件 doc:check 一章的检查清单、`--only` 取值与自测口径，并订正 `docs/frontend/editor.md` 两处引用）。**为什么**：`editor.md` 里「服务端出口见第七节」「安全结论见第八节」两处从首版就错（`git log -p` 显示该文件二级标题从未增删改，不是章节漂移），而 doc:check 原有五项没有一项核对正文里的「第 X 节」，错了也一路绿灯，只有人读到才暴露。**怎么改**：两条可机械判据——目标手册里到底有没有第 X 节；引用带锚点时锚点所在地必须就是第 X 节。归属算法：引用被包成链接就取该链接，否则取它前面最近的一个目标（链接目标或正文裸写的 `xxx.md`）；正文写「下面 / 上文 / 本节 / 本文 / 本文件」算当前手册；锚点按「它后面最近的标题」归节（手册习惯把 `<a id>` 写在标题上一行，按行扫描会错归到上一节）。**验证**：`php -l` 通过；临时手册自测恰好报出 3 条预期错误（本文件越界节号、锚点落在另一节、跨手册越界）并放过 1 条正确引用；全仓 `php think doc:check` 无硬错误。**注意**：只防「节号不存在」与「锚点与节号错配」，**防不住「节号存在但内容指错另一节」**，那类要靠人工核对或改成带锚点的引用；为了让「报了就对」，一行涉及两本以上手册且不靠锚点定位时不判越界，引用号超出本文节号范围 ±5 也跳过（那是配对的 README 与 CHANGELOG 互指）。 |
| 2026-12-04 | **本地环境文件不再入库：仓库只维护项目代码**（改 `.gitignore` 新增「本地 Web 服务器配置」一节并忽略 `/nginx.htaccess`、`/public/nginx.htaccess`、`/nginx.conf`；三者 `git rm --cached` 从仓库摘除、磁盘文件原样保留；`.htaccess` 与 `public/.htaccess` 继续随仓库分发，本机执行 `git update-index --skip-worktree` 使本地改动（含被 phpstudy 面板清空的）不再进提交；同步订正 `docs/faq.md` 1.3 节第 2 条）。**为什么**：站点根指项目根还是 `public/`、用 Apache 还是 nginx、面板写伪静态用什么编码，每台机器都不一样；这些文件带着本机路径与面板产物进仓库没有意义，还会覆盖别人的环境——本地测试环境把 `.htaccess` 覆盖成空文件时，差一点就把线上那份规则推成空。**怎么改**：已跟踪文件单靠 `.gitignore` 无效，必须先 `git rm --cached` 再忽略；`.htaccess` / `public/.htaccess` 要保留线上内容，所以不摘除，改用 `skip-worktree` 只挡本机改动。**验证**：`git status` 只显示三处删除，三者磁盘仍在（1277 / 0 / 3483 字节）；`git ls-files -v` 显示 `S .htaccess`、`S public/.htaccess`；`php think doc:check` 无硬错误。**注意**：`skip-worktree` 是本地索引标记、不入库，换机器或重装后要重新执行；上游改动这两个文件时 `git pull` 会被本地标记挡住，先 `git update-index --no-skip-worktree <文件>` 拉取后再重新标记。上一条里「根 `nginx.htaccess` 保留作兜底」应读作「仅本机保留」——它已不在仓库里。 |
| 2026-12-04 | **站点根改指 `public/`，敏感文件暴露由结构消除（phpstudy 面板操作）**（无代码与入库文件改动；`git restore` 还原被面板改坏的 `public/.htaccess`（0 → 190 字节）与 `public/nginx.htaccess`（GBK 副本 → 0 字节）；上一条写进根 `nginx.htaccess` 的规则保留作为「根又改回项目根」时的兜底，但已不再被 include）。**证据**：vhost `E:\phpstudy_pro\Extensions\Nginx1.15.11\conf\vhosts\fhx.laikephp.cn_80.conf` 第 4 行 `root` 已是 `E:/web/fhx.laikephp.com/public`、第 20 行 `include` 已改指 `public/nginx.htaccess`；`nginx.pid` 的 mtime 为 11:02:20，而 `access.log` 最后一条停在 10:56:11（那一刻没有任何 HTTP 请求）——即 11:02:17 那两次文件写入后 3 秒 nginx 被重启，动文件的是面板的「伪静态/重启」动作而不是任何 HTTP 入口。**面板副作用**：同一次操作把根 `nginx.htaccess` 的内容按 GBK 复制进 `public/nginx.htaccess` 并清写了 `public/.htaccess`——**昨夜 23:57 那次「`.htaccess` 与 `public/.htaccess` 被清成 0 字节」是同一机制**，不是有人手工删文件，也不是审查初判的「人为破坏」。**新根实测**：`/.env`、`/composer.json`、`/WIKI.md`、`/app/admin/controller/Ajax.php`、`/.htaccess`、`/upload/ueditor/` 均 404（属结构性，不再依赖规则）；功能侧 `/static/ueditor/ueditor.config.js` 200（23367）、`/static/ueditor/dialogs/image/image.html` 200（4699）、`/static/ueditor/themes/default/css/ueditor.css` 200、`/upload/attach/20260920/20822f52ffcd0a9293f983b23dbc5cf1.ico` 200（17370）、`/admin.php` 302；首页资源 URL 已自动不带 `/public` 前缀（`attrUrl()` / `__MY_PUBLIC__` 按入口动态取值，不是写死的）。**历史内容影响**：`ymwl_system_uploadfile` 只有 1 行且 `url` 存的是不带前缀的 `/upload/images/20221228/…`；`system_config`、`addon`、`admin_log`、`system_field` 与 `category`、`system_zone_uploadfile` 里 `'/public/'` 命中均为 0 行（后两张表本身为空）——**不需要做正文批量替换**。**未做 / 范围外**：`public/` 下任意 `.php` 仍会被 FPM 执行（实测 `/static/ueditor/php/controller.php` 返回 200 / 31 字节，即被文件首行的 `IS_ROOT_ACCESS` 闸门拒绝，不泄源码也不执行后续逻辑；上传目录目前没有同名 `.php`），要彻底堵住需在 vhost 的 `location ~ \.php(.*)$` 之前加一条 deny `location` 或给 `upload` 单独 `location`；用户已明确暂不处理。另：phpstudy 面板下次保存伪静态仍会重写这两个 `nginx.htaccess`，不要指望面板保留中文注释的 UTF-8 编码。 |
| 2026-12-04 | **敏感目录拒绝规则补写进 `nginx.htaccess`，堵住源码与 `.env` 可下载的口子**（改项目根 `nginx.htaccess`：0 字节 → 写入四条 `if + return 404`；恢复被清空的 `.htaccess`（901 字节）与 `public/.htaccess`（190 字节）；恢复 `public/upload/attach/20260920/20822f52ffcd0a9293f983b23dbc5cf1.ico`；删 `public/static/ueditor/third-party/jquery-1.10.2.min.map`；无表结构、无 PHP 改动）。**为什么**：审查报 `.htaccess` 被清成 0 字节，从版本库恢复后实测 `/.env` 仍返回 200 且下载 177 字节（与磁盘等大）、`/composer.json` 1545、`/WIKI.md` 344412——本机 80 端口由 **nginx 1.15.11** 提供服务，Apache 的 `.htaccess` 根本不被读取，vhost 在 `location /` 内 `include` 的项目根 `nginx.htaccess` 是空文件，等于四条拒绝规则一条都没生效。**怎么改**：把 `.htaccess` 里 `BEGIN fhx-deny-sensitive` 那段 mod_rewrite 规则等价翻译成 nginx 的 `if + return`（include 落在 `location /` 内部，nginx 不允许 `location` 嵌套，写不了 `location`）；匹配变量用 `$uri` 而不是 `$request_uri`，后者带查询串会把 `?back=/.env` 这类正常请求一起拦掉，而 Apache 的 `RewriteRule` 只匹配路径；点开头文件的规则扩到任意层级，覆盖 `/public/upload/.htaccess` 这类深度命中。**验证**：`nginx -t` 语法通过并 `-s reload`；`/.env`、`/composer.json`、`/WIKI.md`、`/docs/frontend/editor.md`、`/runtime/log`、`/.htaccess`、`/public/upload/.htaccess`、`/app/.htaccess`、`/nginx.conf`、`/think` 全部 404；功能侧未受影响——首页与 `/index.php` 200（10535 字节）、`/admin.php` 302、`/public/static/ueditor/ueditor.config.js` 200、改过的 `dialogs/image/image.html` 200、恢复的 ico 200（17370）；带 `?back=/.env&f=WIKI.md` 的请求仍 200，确认没误拦。**未做 / 范围外**：`.php` 请求命中的是 vhost 里另一条 `location ~ \.php(.*)$`，本文件拦不到，实测 `/vendor/autoload.php` 200、`/app/admin/controller/Ajax.php` 500、`/build.php` 200（都是空响应、不泄源码，但源码目录与上传目录里的 `.php` 仍会被 FPM 执行），要彻底堵住需在 vhost 的该条 `location` 之前加一条 deny `location`，属服务器配置改动、待确认；`public/nginx.htaccess` 仍是 0 字节（没有任何 vhost 引用它）；ico 恢复是因为库内 `system_uploadfile` id=2 仍指向它，map 删除是因为它只是 `jquery-1.10.2.min.js` 里 `//@ sourceMappingURL` 注释的目标，删掉无运行影响。**版本号**：`config/version.php` 的 `version` 0.1.0 → 0.1.1、`build` 改为当次完成时间，一并覆盖上一条上传行为改动（两轮都改了框架行为，上一个 commit 未升版）。 |
| 2026-12-04 | **移除编辑器里三个「在线列表」标签页并停用对应接口**（改 `public/static/ueditor/dialogs/image/image.html`、`attachment/attachment.html`、`video/video.html` 三个对话框：各删一个标签页与对应面板；改 `app/admin/controller/Ajax.php` 的 `uploadUeditor()`：`listimage` / `listfile` 在宿主侧直接返回空列表；同步本文件第 129 行、`docs/frontend/editor.md` 第六节、`docs/faq.md` 3.4·3.5、`docs/config/static.md` 第 145 行；不改 `controller.php` 与 `action_list.php`，恢复只需还原三份 HTML）。**为什么**：图片「在线管理」、附件「在线附件」、视频「在线视频」三页都只列旧目录 `/upload/ueditor/image/`、`/upload/ueditor/file/`，而上一条起新文件落在 `images/`、`attach/`，三页打开就是空的（视频那页因 `video.js` 里 `i == 3` 的索引判断写错，从来就没被实例化过，点了会报错），留着只会让使用者以为上传失败；同时这三个接口能被登录用户直接调 URL 枚举目录、批量拿到文件地址，界面撤掉后接口不封等于留后门。**怎么改**：三个 HTML 各删 `data-content-id="online"` 的标签与 `id="online"` 面板（成对删除，避免 `$G('online')` 取到 null 报错），JS 一律不动（不可达分支不影响运行，也便于回滚）；`Ajax::uploadUeditor()` 在 require 原生 controller 之前拦下 `listimage` / `listfile`，返回 `{state:"SUCCESS", list:[], start:0, total:0}`——空列表而非报错，旧缓存前端也只会看到空，不弹错。**验证**：`php -l` 通过；带真实会话请求 `action=listimage` 与 `action=listfile` 均返回空列表、HTTP 200；`action=config` 仍正常返回 2487 字节配置、HTTP 200（未被误伤）；重新上传一张图两次均返回同一地址（秒传仍生效），URL 带 `/public` 前缀 HTTP 200、去掉前缀 404；测试产生的 1 条登记与物理文件已先 `db_backup`（`runtime/backup/ymwl_system_uploadfile_20261204_004937.sql`）再删除，表恢复 2 条。**未做 / 范围外**：`controller.php` 的 `listimage` / `listfile` 分支与 `action_list.php` 保留未删（接口已在宿主侧拦截，恢复界面时可直接复用）；`image.js` / `attachment.js` / `video.js` 里的 `OnlineImage` / `OnlineFile` 类与 `case 'online'` 分支保留为不可达代码；三个 `lang` 包里的 `lang_tab_online` 词条未删。 |
| 2026-12-04 | **UEditor 四个上传动作接入统一上传服务，返回 URL 补齐部署前缀**（改 `app/admin/controller/Ajax.php`：`uploadUeditor` 按 action 分流，新增 `uploadUeditorSave()` 与 `scrawlToFile()`；改 `public/static/ueditor/php/Uploader.class.php` 的 `getFileInfo()`；删 `public/static/ueditor/php/controller.php` 第 44-46 行死代码；更新 `app/common/service/UploadService.php` 类注释；同步 `docs/frontend/editor.md` 第六节、`docs/faq.md` 3.4·3.5、`docs/config/static.md` 第 145 行与本文件第 129 行；无表结构变更）。**为什么**：① 编辑器上传走第三方原生 Uploader，落盘到 `/upload/ueditor/image/` 却不登记 `ymwl_system_uploadfile`——后台附件库看不到，同一张图反复上传会各存一份；② `getFileInfo()` 只回 `/upload/...`，站点根不在 `public/` 时（`__MY_PUBLIC__` 为 `/public`）文件实际落在 `public/upload/...`，返回链接少一段前缀，浏览器 404。**怎么改**：`uploadimage`、`uploadscrawl`、`uploadvideo`、`uploadfile` 四个 action 交给 `UploadService::save`（`source=ueditor` + `record` + `instant`），`config`、`listimage`、`catchimage` 仍 require 原生 controller；不传 UEditor 自带清单，后缀、大小、真实 MIME 一律按 `config/upload.php`；涂鸦的 `data:image/...;base64` 先落临时文件再包成 `UploadedFile(test=true)`，`finally` 清理；返回沿用 `{state,url,title,original,type,size}`，`url` 经 `attrUrl()` 补 `__MY_PUBLIC__`；`ValidateException` 单独捕获，把「上传文件后缀不允许」这类中文原因交给编辑器，不再被通用 catch 吞成「上传失败，请稍后重试」。**行为变化**：图片落 `/upload/ueditor/images/{Ymd}/`、其余落 `/upload/ueditor/attach/{Ymd}/`；UEditor 自带而全站白名单没有的格式（bmp、ppt·pptx、md、xml 等）被拒并提示中文原因；在线管理（`listimage`）看不到新上传的图，改到后台附件库查看。**验证**：`php -l` 三个 PHP 文件通过；真实会话实测四条链路——图片首次上传生成登记行、同图二次上传返回同一地址且不新增行、涂鸦 base64 命中同一地址、txt 附件与 3KB mp4 均落 `attach/`；三个返回 URL HTTP 200，同路径去掉 `/public` 对照 404；ppt 返回「上传文件后缀不允许」。测试产生的 3 条登记与物理文件先 `db_backup` 再删除（备份 `runtime/backup/ymwl_system_uploadfile_20261204_002721.sql`），表恢复测试前 2 条。`php think doc:check` 扫 54 个文件，链接失效 0、行号越界 0、锚点缺失 0、插件产物提示 0，易变断言提示 21 与基线一致。**未做 / 范围外**：`docs/frontend/editor.md` 第 64 行「见第七节」按内容应指第六节（既有节号错误，仅记录未改）；工作区里 `.htaccess` 与 `public/.htaccess` 的改动不是本次产生，未处理。 |
| 2026-12-03 | **补漏：`public/static` 与 `extend` 之前未随仓库分发**（把两处框架骨架的占位 `.gitignore` 由 `*` 改为说明性注释；新增 `public/static` 416 个文件约 13.5 MB、`extend` 13 个类库文件）。**为什么**：两个目录各带一个 `* + !.gitignore` 的骨架占位规则，把静态资源与扩展类库全部挡在仓库外——克隆部署后前台与后台都没有样式脚本，`extend/fhx` 的二维码 / 拼音 / 树形结构与 `extend/tools` 的 Excel 导入导出会直接报类不存在。**验证**：`git ls-files` 统计与磁盘一致（static 417 / extend 14，含各自的 `.gitignore`）；暂存区密钥扫描无命中；样式与类库可用性需部署后人工确认。 |
| 2026-12-03 | **AGENTS.md 拆为公开版与内部版，内部细则不再随仓库分发**（改写根目录 `AGENTS.md` 113 → 99 行；新增 `AGENTS.internal.md` 并加入 `.gitignore`；无代码与表结构变更）。**为什么**：公开仓库的 `AGENTS.md` 会被 Qoder / Cursor / Windsurf 这类工具自动加载，外部克隆者与客户站的 AI 会把它当本站规则执行——其中两条会真出事：① 「框架改了就递增 version / build」会让客户站把 `build` 改到比云端最新包还新，升级时被判定「已是最新」而拿不到修复包；② 原文「`think8-addons`、`think8-mcp` 走 `E:\web` 源码仓」在别人机器上不存在，AI 会转而直接改 `vendor/`，改动在下一次依赖重装或整包升级时被覆盖，且与官方升级冲突。**怎么拆**：公开版只留所有使用者都成立的约束（项目事实、通用红线、先读后改、顺着调用链读码、权威源、两段式写操作、排障顺序、交付标准）；内部版收走自有依赖包源码仓流程、版本号维护、暂存区密钥扫描与钩子、MCP 工具名与备份细则、文档维护纪律与牵连面分级、范围外报告五要素、仓库与发布口径。公开版开头写明「本机若存在 `AGENTS.internal.md` 先读它并以它为准」，外部没有该文件则忽略，不影响阅读。**引用核对**：本文第 731 行引用的「范围外发现」与第 775 行引用的「引用插件产物文件时不给路径链接」在公开版仍保留，无坏链接。**与上一行的关系**：上一行所述「`AGENTS.md` 新增 3.6 节」自本次起已移入 `AGENTS.internal.md` 第 2 节，公开版不再包含版本号规则。**代价与边界**：内部版是有意不入库的本机文件，换机、重装或项目目录丢失后不会自动恢复，需自行备份（建议同步到私有仓库）；新增规则按「是否依赖本机内部环境」判归属，同一规则只写一份。**验证**：`php think doc:check` 扫 54 个文件，链接失效 0 / 行号越界 0 / 锚点缺失 0 / 插件产物提示 0，易变断言提示 21 与基线一致；`git status` 确认 `AGENTS.internal.md` 未被跟踪。 |
| 2026-12-03 | **框架版本号改为由维护者随改动自动维护**（改 `config/version.php`：`version` 0.0.2 → 0.1.0、`build` 2026-08-27 22:37:09 → 2026-12-03 19:27:02；`AGENTS.md` 新增 3.6 节；`docs/intro/about.md` 与本文两处不再写死版本数字；不改代码逻辑与表结构）。**为什么**：版本号从 2026-08-27 起一直停在 0.0.2，后台首页、安装向导、插件页显示的构建时间与实际代码差了三个多月，交付与排障时无法凭它判断「这份代码是哪一版」；仓库已开源，克隆方也需要一个可信的版本标识。**维护规则**：框架本体的功能或行为有变化时，随同一次提交递增 `version`（小修加末位、成批功能跨次位），`build` 取服务器当前时间（`Y-m-d H:i:s`）；纯文档、纯注释、插件内部改动不动；插件版本号在各自 `info.json` 里走另一套规则，不因插件改动而升宿主版本。**消费方与边界**：`build` 由 `app/admin/controller/Cloud.php` 上报云端升级接口，是云端判断要不要发升级包的输入，客户站不得手改；生产环境静态资源指纹也用这个版本号（`Common.php` / `ApiController.php` 的 `VERSION`），升版会让浏览器重新拉一次 JS/CSS，属预期行为。**验证**：`php -l config/version.php` 通过；实读配置返回 `version=0.1.0`、`build=2026-12-03 19:27:02`。 |
| 2026-12-03 | **新增提交前密钥守卫，插件配置里的密钥一律留空**（新增 `.githooks/pre-commit`；`addons/aiassistant/config.php` 的 `api_key.value` 置空；`AGENTS.md` 第 2 节加第 6 条；不改代码逻辑与表结构）。**为什么**：插件配置 `addons/*/config.php` 是必须入库的文件，而后台改插件配置会把值写回它的 `value` 字段——只要提交前没清，密钥就会跟着进公开仓库；靠“记得清空”不可靠，要做成机制。**怎么拦**：钩子只检查暂存区（真正要提交的内容）——`addons/*/config.php` 里的 `sk-` 长串会被自动置空后写入索引（工作区文件不动，本地功能照常）；其他文件出现 `sk-` 或 `Bearer` 长串直接拒绝提交。**启用**：克隆后执行一次 `git config core.hooksPath .githooks`（本机已配）。**验证**：两类场景实测——临时文件写入假密钥后提交被拒（退出码 1）；`config.php` 填入假密钥后索引被置空、工作区仍保留（退出码 0）；`php -l` 通过。**口径**：该文件在仓库里的 `value` 永远为空串，本地真实密钥由钩子拦截，不写进 `.env`。 |
| 2026-12-03 | **开源仓库首发：GitHub `ymwl/kuaida` 建仓并推送首个提交**（新增根目录 `.gitignore`；改 `app/install/data/web.sql` 第 58 行出厂管理员记录；不改代码逻辑与表结构）。**为什么**：此前没有忽略清单，直接建仓会把 200MB 的 `runtime/` 缓存日志、含 `AIASSISTANT_API_KEY` 的 `.env`、另外 6 个插件包与本机真实上传文件一并公开。**推送口径**：`vendor/` 随包入库（`composer.json` 依赖的 `ymwl/think8-addons`、`ymwl/think8-mcp @dev` 未发布到公共包库，别人自装依赖会失败，代价是仓库多 24.3MB）；`addons/` 只留 `aiassistant` 与框架级 `addons/README.md`；`public/upload/` 只留出厂数据实际引用的 3 个文件（网站图标 `.ico`、默认头像 `.jpg`、目录 `.htaccess`）；`runtime/`、`.env`、`.idea/`、`config/install.lock`、`config/addons.php` 及其 `.lock` 一律不入库——后两者是「本机已装」标记与运行时生成的插件清单，带上去别人就走不了安装向导。**出厂数据清洗**：`web.sql` 第 1 号管理员原先带真实邮箱、微信、姓名、手机、IP 与有效密码哈希，现改为这五项全空、密码置不可登录占位串 `!not-initialized`，装完由安装向导写入使用者自己的账号（`app/install/controller/Index.php:470-478`）。**验证**：暂存 2796 个文件，核对 `.env` / `runtime/` / `.idea/` 均 0 条、`addons/` 仅 aiassistant 71 个文件、`config/` 无 addons.php 与 install.lock、`public/upload/` 仅 3 个文件；提交后包体 12.53 MiB；HTTPS 通道对 github.com 反复 `Connection was reset`（同一代理下 `think8-mcp` 仓正常），改走 SSH 推送成功，`git ls-remote` 复核远程 `master` 与本地提交 `4633dc1` 一致。**未做**：`config/addons.php` 里残留的 `wechat` / `dchaxun` / `formcollect` 幽灵插件名随该文件一起不入库，克隆后由框架首装时生成；源码内 `QQ3623820285`、微信 `zrwx978` 等作者署名按既定口径原样保留。 |
| 2026-12-02 | **PHP 版本下限从 8.0.2 订正为 8.2.0**（改 `README.md` 徽章与服务器要求表、`app/install/controller/Index.php` 第 2 步自检、`docs/intro/install.md`、`docs/config/static.md`、`docs/intro/about.md`；只改判定常量与文案，不动 `composer.json` 与 `config/`，无表结构变更）。**为什么**：`composer.json` 声明 `>=8.0`，但 `endroid/qr-code`、`topthink/think-filesystem`、`maennchen/zipstream-php` 都要求 `^8.2`、`phpoffice/phpspreadsheet` 限 `~8.2.0 || ~8.3.0 || ~8.4.0`，`vendor/composer/platform_check.php` 按 `PHP_VERSION_ID >= 80200` 硬判——旧口径会让 8.0 / 8.1 环境向导全绿装完、打开页面却白屏报 `Your Composer dependencies require a PHP version ">= 8.2.0"`。**怎么改**：安装向导阻断项阈值改 8.2.0，提示语写明卡在哪些依赖；`docs/config/static.md` 里「composer 要求 PHP 8.1+」与 `php8.1.27nts` 示例路径一并换成 8.2 口径；README 徽章与 `docs/intro/about.md` 同步为「声明 `>=8.0`、硬门槛 `>=8.2.0`、推荐 8.2 ~ 8.4」。**验证**：`php -l` 通过；同一临时脚本分别用 `php8.1.27nts` 与 `php8.2.9nts` 加载 `vendor/autoload.php` 做对照，8.1.27 抛 `RuntimeException: Composer detected issues in your platform: … ">= 8.2.0". You are running 8.1.27.`，8.2.9 正常 loaded（脚本已删）；`php think doc:check` 扫 54 个文件，链接失效 0 / 行号越界 0 / 锚点缺失 0，易变断言提示 22 条与基线一致，本次改动的四个文件零提示。**未做 / 范围外**：`composer.json` 的 `"php": ">=8.0.0"` 仍在（红线，未改）——要它跟依赖一致需人工确认后调整声明并重装依赖；`addons/*/info.json` 已全目录检索，无插件声明 `require_php`，不受本次影响。 |
| 2026-12-02 | **续上条：把上条末尾「范围外只报未改」的三处修完**（改 `docs/fhx/front-ui.md`、`docs/fhx/captcha.md`、`docs/faq.md` 与本文件第 2、5 章；纯文档，不动代码与表结构；**上条末尾那两段未改说明以本条为准**）。**为什么**：三处都是「读者照着找就找错」——兼容下限的旧说法会让人以为换个 layui 包即可支持旧内核；`security.php` 的旧行号如今落到 `xss_clean_fallback` 头上；消费端表把不在磁盘的插件路径与宿主代码并列成现行事实。**怎么改**：① `docs/fhx/front-ui.md` 第八节改为「现装 `layui.min.js` 本体含 ES6 箭头函数，JScript 5.8 实测连解析都过不去，自研 JS 写成 ES5 也换不来旧内核可用」，旧说法保留为订正块并指向 [ES5 / IE8 语法红线](docs/fhx/es5.md) 第一节的实测表；同册开头把「`formcollect` 包当前不在 `addons/` 目录」这类快照换成现场查法。② `docs/fhx/captcha.md` 第三节与 `docs/faq.md` 第七节第 1 条的 `security.php:233-255` / `:226` 三处行号引用改为「文件 + 函数名」并去掉 `#L` 锚点（行号本身是易变断言，`doc:check` 只判越界、查不出指错方法）；同节 `Yzm.php:25-41` / `:38` 已回读 `app/api/controller/Yzm.php` 确认仍对得上，未动。③ 本文件第 5 章消费端表按「宿主代码 / 切换当时的记录」分列并补核实方法（本地有无包看 `ymwl_addon.version` 非空、装没装看 `install`，`status` 不作判据），第 2 章 `.fhx-select` 小节的 `formcollect` 脚本引用同样注明路径随插件包走。同一病句已按关键词族（`发行文件|兼容下限|2.9.x|只需替换`、`security.php#L`、`formcollect|dchaxun`）全仓扫过：`docs/fhx/es5.md` 与 `docs/frontend/auth.md`（`security.php:112-132` / `:134-154`）经核对与现状一致、未改；`docs/controller/curd-trait.md` / `docs/frontend/form.md` 引的 `security.php:182-205` 仍落在 `xss_clean()` 体内、只是区间偏宽，按仅记录处理。**验证**：`php think doc:check` 扫 54 个文件，链接失效 0 / 行号越界 0 / 锚点缺失 0，易变断言提示由 23 降为 22（减的是 `front-ui.md` 那条目录快照，改后 `front-ui.md` 与 `captcha.md` 零提示），余 WIKI.md L481 / L698 两条仍为存量；`addons/` 现场扫描为 aiassistant、aicustomer、crm、erp、repair、source、studio 七个包，不含 `formcollect` / `dchaxun`，与改后口径一致。本文件仅第 2、5 章两处行数变化（净减 1 行：1018 → 1017），加本条变更记录后全文 1018 行。 |
| 2026-12-02 | **正文与 `docs/` 分册去重（只压不删，独有内容留全）**（只改本文件，无代码与表结构变更）。**为什么**：本手册与 `docs/` 分册并行演进，同一份属性表写两处必然漂移，本次实测抓到两处冲突并已按分册为准改写——① 早前本文的上传属性表把 `data-upload-accept` / `data-upload-mimetype` 当生效项，而 [上传组件](docs/frontend/upload.md) 第二节对着源码核过它们是「读了却没传给插件的死属性」；② 本文「验证码适用边界」写着外部站点嵌入与接口场景「不适用 session 图形码、应自行签发一次性 token」，而 `app/api/controller/Yzm.php` + `checkCaptcha()` 的 `sid` 无状态通道已在仓库里（[验证码统一出口](docs/fhx/captcha.md) 第一、三节）。**怎么改**：第 1 章 date / 上传 / editor / selectPage / tableSelect / select / IE8 七处，第 2 章整章（原八节压成三节 + 站点首页，删去本章速查表并把「相关文件」移到章末），第 3 章验证码、第 5 章字段渲染（含字段缓存小节）、第 7 章 Excel 的属性表与要点，一律压成结论 + 指向分册的链接；只留分册没写的点：上传的三条归属口径、tableSelect 三条必记行为、`ea.api.select()` 不被 `ea.listen()` 调用的坑、全局路由为何也有 session 的入口绑定机制与 `curl` 实证法、嵌入场景改走通道 B 的口径、字段缓存「外部改表仍需手动清一次」结论、Excel 的 246MB / 4MB 内存峰值实测与 `memory_get_peak_usage(true)` 对拍法、`$export_fields` 旧属性名已废弃、`date` 类型只对秒值格式化（已回读 `extend/tools/excel/Excel.php:394-398` 核实）。第 4 章错误页、第 6 章快搭、第 12 章 doc:check、第 13 章主题经逐条比对基本为本文独有，未动。**验证**：`php think doc:check` 扫 54 个文件，链接失效 0 / 行号越界 0 / 锚点缺失 0；余 23 条易变断言提示均为存量项（本文 L481「共 754 行」与 L699 的副本存在性断言都在本次改动之前就存在）。全文 1316 行 → 1018 行（同一计数口径）。**范围外只报未改**：[前台声明式渲染](docs/fhx/front-ui.md) 第 204-205 行「浏览器兼容下限由 layui 版本决定，将来只需替换发行文件」与本文第 2 章保留的那条实测更正（现装 `layui-v2.9/layui.min.js` 本体含 ES6 箭头函数，JScript 5.8 连解析都过不去）直接冲突，需按新口径修分册一侧；同册引用的 `app/common/functions/security.php:233-255` / `:226` 行号已漂移（`checkCaptcha` 现为 263-280 行），因目标行仍在故体检不报。 |
| 2026-12-02 | **MCP 安装向导补国内客户端，并修掉生成配置的残缺模板**（自有包 `ymwl/think8-mcp` 1.1.0 → 1.2.0，改源码仓后回拷 `vendor/`：`Agent.php` 加 `configType()` / `manualHint()` / `postInstallHint()` / `containerKey()` / `serverConfig()`，新增 7 个子类（Qoder、Trae、Lingma、CodeBuddy、Windsurf、GitHubCopilot、GeminiCli），`AgentsDetector` 注册 10 家，`InstallCommand` 菜单改由探测器生成并补 6 个工具键与 `in_site_tools` / `probe`、`security` 改为跟随 `is_dev_mode()`，`UpdateCommand` 跳过界面型客户端，新增 `tests/AgentsTest.php`；同步 [ai-mcp.md](docs/fhx/ai-mcp.md) 第二节）。**为什么**：① 原来 `install` 的客户端列表硬编码 5 家，与 `src/Install/Agents/` 那套（只有 3 家、仅 `mcp:update` 使用）两套并存，加一家得改两处；② 国内客户端（Qoder、Trae、通义灵码、CodeBuddy）此前根本不在列表里，客户只能手搓 JSON；③ 向导生成的 `config/mcp.php` 还是 1.0.x 旧模板，缺 `log_summary` 等 6 个工具键、缺 `in_site_tools` 与 `probe`，`security` 写死 `true`——新站跑一次向导就少 6 个工具、高危开关也失效。**怎么改**：客户端分两类——能写项目级配置文件的直接写盘并合并已有条目（Qoder `.qoder/mcp.json`、CodeBuddy `.codebuddy/mcp_settings.json` 等 8 家；VS Code 用 `servers` 键 + `type: stdio`），只能在界面里加的不写文件、改为打印可粘贴 JSON 并落一份项目根 `mcp-config.json`（Trae、通义灵码）。**验证**：`php -l` 全通过；`php tests/run-all.php` 四个文件全绿（新增用例覆盖菜单名唯一、Qoder 写盘与合并幂等、界面型不落盘、VS Code 容器键）；宿主实跑向导——菜单显示 11 项含国内 4 家，选「跳过」不落任何文件，选 Trae 打印 JSON 并生成 `mcp-config.json`（测完已删）；源码仓与 `vendor` 40 个 PHP 文件逐个 SHA256 一致。**未实测**：CodeBuddy 官方出现过三种落点（`.codebuddy/mcp_settings.json` / 项目根 `.mcp.json` / 用户级 `~/.codebuddy.json`），先按项目级写，面板没出现时改用粘贴；Gemini CLI 沿用原 `.gemini/mcp.json` 未逐版本复核。 |
| 2026-12-02 | **MCP 服务端只做工具：撤掉 Guidelines / Prompts / Skills**（自有包 `ymwl/think8-mcp` 1.0.6 → 1.1.0，改源码仓后回拷 `vendor/`：删 `src/MCP/{GuidelinesLoader,PromptsRegistry,SkillsRegistry}.php`、`src/Commands/{AddSkillCommand,ListSkillsCommand}.php`、`src/Skills/Remote/` 6 个类；改 `Protocol.php`（`SERVER_VERSION` 1.1.0、`capabilities` 只留 `tools`、删 prompts/resources 四个 build 方法）、`Server.php`（删四个 handler 与三个 setter）、`ServeCommand.php`、`UpdateCommand.php`（去掉 `--skills-only` / `--mcp-only`）、`McpServiceProvider.php`（命令 5 → 3）、`tests/ProtocolCompatibilityTest.php`、`README.md`；宿主同步 [ai-mcp.md](docs/fhx/ai-mcp.md) 四处、删空目录 `.ai/prompts/`、`composer dump-autoload` 清掉 11 条失效 classmap）。**为什么**：MCP 服务端该管「能干什么活」（工具）和「能查什么数据」，不该管「该怎么写代码」——内置默认规范与 `create-crud` 模板教的是单应用结构（`app/controller/`、`route/app.php`），与本项目多应用 + EasyAdmin 相反，客户端一采信就写错目录；项目规范归客户端 `AGENTS.md`，插件口径归插件 `guidelines/`。**验证**：`php tests/run-all.php` 全绿；`mcp:serve` 实测协商 1.1.0、`capabilities` 只有 `tools`、无 `instructions`、`prompts/list` 与 `resources/list` 各回 `-32601`、工具 26 个；`php think list` 只剩 3 条 mcp 命令。**站内 AI 助手不受影响**：仍直读 `.ai/guidelines/symbol-framework.md` 与插件 `guidelines/`，不经 MCP。 |
| 2026-12-02 | **MCP 工具失败改用 `isError` 回给模型，并在调用前校验入参**（自有包 `ymwl/think8-mcp` 1.0.5 → 1.0.6，改源码仓后回拷 `vendor/`：新增 `src/MCP/InputValidator.php`，改 `src/MCP/Protocol.php`、`src/MCP/Server.php`、`README.md`，新增 `tests/bootstrap.php`、`tests/InputValidatorTest.php`、`tests/ToolCallTest.php`、`tests/run-all.php` 并改写 `tests/ProtocolCompatibilityTest.php`；同步 [ai-mcp.md](docs/fhx/ai-mcp.md) 新增 3.3 节；无表结构变更、不动 `config/`）。**为什么**：原来工具一抛异常就回 JSON-RPC `-32603`，那是“请求本身坏了”的语义，多数客户端当传输故障处理、正文不交给模型，模型只看到“调用失败”；而参数填错（缺必填、类型不符、枚举越界）压根没校验，一路走到工具内部、各工具自己 `if` 一遍且措词各异，同一处错误模型会反复试。**怎么改**：① 新增 `Protocol::buildToolErrorResponse()`，把失败回成 `result.content` + `result.isError = true`；`Server::handleToolsCall()` 改成“调用前按工具自己的 `inputSchema` 校验 → 不过就回 isError 且不执行工具；执行抛异常也回 isError”，只有缺 `name` / 工具不存在仍走协议错误。② 新增 `InputValidator`，只认 `required`/`type`/`enum`/`minimum`/`maximum`/`minLength`/`maxLength`/`minItems`/`maxItems`/`items.type`，无损转换优先（`"5"`→`5`、`1`→`"1"`、`0/1` 与 `"true"/"false"`→布尔），错误指到字段并限 6 条。③ 补零依赖测试（`php tests/run-all.php`）。**验证**：三个 PHP 文件 + 五个测试文件 `php -l` 通过；`php tests/run-all.php` 全绿（协议编解码/版本协商/错误报文形态、校验用例、服务端三种回包边界）；宿主实跑 `php think mcp:serve` 喂六条请求（用 `Start-Process -RedirectStandardInput`，**别用 PowerShell 管道**，首行会被管道弄坏成 Parse error）：`initialize` 回 `serverInfo.version = 1.0.6`；`get_database_schema` 传 `column: ["a"]` 与 `get_logs` 传 `level: "nonsense"` 均回 `isError:true` 且文本指明字段与合法值；正常调用仍是纯文本无 `isError`；`code_edit` 空参数回工具自己的“path 必填”且 `isError:true`；不存在的工具仍是 `-32601`。**未做 / 范围外**：工具自己 `return "错误：…"` 仍是普通结果，要改成抛异常才走 isError；`code_edit` 等宿主工具的 `inputSchema` 缺 `required`，这层校验拦不住（只报未改）；站内助手直调 `execute()`，不走这层校验。 |
| 2026-12-02 | **续上条：工具侧开始真抛异常，`isError` 才真正生效**（改宿主 `app/mcp/ToolFailure.php`（新增）、`WebToolBase.php`、`BusinessReadyTool.php`、`WebSearchTool.php`、`WebFetchTool.php`、`app/service/ai/AiAgent.php`；无表结构变更、不动 `config/`）。**为什么**：上一笔只把 `-32603` 换成了 `result.isError`，可工具失败仍 `return ['error' => …]`，模型拿到的还是“正常结果”；站内助手按“没抛异常=成功”不登记短路名单，同一参数能连试十几次。**怎么改**：新增带 `retryable` 标记的 `ToolFailure`，`modeling_business_check` / `web_search` / `web_fetch` / `WebToolBase::json()` 全改抛；`AiAgent::executeTool()` 加 `catch (ToolFailure)`，回给模型的文本一字不变、只有不可重试的才进 `failedCalls`。**验证**：六个文件 `php -l` 通过；`mcp:serve` 实跑 `modeling_business_check` 缺参 → `isError`「缺少必填参数 controller」，传不存在的控制器 → `isError` + 工具原文（工具名是 `modeling_business_check`，不是 `business_ready`）。**未做 / 已核实**：建模工具（`modeling_create_table` 等）与 `db_clear_table` / `code_edit` 的 plan 报错本来就由 `ModelingService` / `DbClearService` / `CodeEditService` `throw new`、经 `catch (\Throwable)` 落 `isError`（同日六个工具空参实跑逐个确认），原报告里“返回 error 数组”的说法有误、已更正；两段式工具（plan 要参数、apply 只要 `plan_id`）的静态 `required` 不能补，补了会把 apply 打断。插件侧规则与验证记录见 [aiassistant CHANGELOG](addons/aiassistant/CHANGELOG.md#unreleased-toolfailure)，协议口径见 [ai-mcp.md](docs/fhx/ai-mcp.md) 3.3 节。 |
| 2026-12-02 | **续上条：「清本插件伪静态规则」的两份实现合并为一份**（改 `app/admin/service/AddonService.php`：`clearPluginRoutes()` 的重复循环删除、改为一行转调 `syncPluginRoutes($name, [])`，并订正 `writeAddonsConfig()` 函数头那句已失效的「卸载流程只清 route、从不碰 hooks」；`app/admin/service/AddonLifecycle.php` 卸载处改调 `clearPluginRoutes()`；同步 [addons/README.md](addons/README.md) 4.5 节；无表结构变更、不改 `config/` 内容）。**为什么**：上一笔只修了绕锁写盘，`AddonService::clearPluginRoutes()` 里还留着第二份归属判定——它判「值以 `插件名/` 开头」，与 `syncPluginRoutes()` 的「值第一段等于插件名」不一致：带前导斜杠、缺尾段的规则漏清（插件停用后伪静态地址照样能访问），而框架支持的 `{addon,controller,action}` 数组写法传进 `strpos()` 在 PHP 8 直接致命错误；调用方有三处——`AddonService::modifyAddon()`（禁用）、`Addon::modify()` 控制器（禁用）、旧卸载入口 `uninstallAddon()`。**怎么改**：保留 `clearPluginRoutes()` 方法名（公开接口，且与 `restorePluginRoutes()` 命名成对，二开站点可能直接调），方法体只留一行转调，归属判定从此全仓只剩 `syncPluginRoutes()` 一份；`AddonLifecycle` 卸载处跟着用这个具名入口，与控制器写法一致。**验证**：两个 PHP 文件 `php -l` 通过；反射从磁盘读出的 `clearPluginRoutes` 方法体确认只剩 1 行转调；实调 `clearPluginRoutes('source')` 无致命错误（0.024 ms）且 `config/addons.php` 前后 md5 一致；另做写盘幂等校验——按 `writeAddonsConfig()` 同式（去 `hooks` 后 `var_export`）算出的产物与磁盘现有内容逐字节相同，即无论是否触发写盘都不会改变该配置；内存 `hooks` 2 条仍被丢弃；`clearAddonRoutes` 确认已不存在；全仓检索确认宿主侧写 `config/addons.php` 只剩 `writeAddonsConfig()` 一处；`php think doc:check` 扫 53 个文件无硬错误。**未做**：`restorePluginRoutes()` 带地址冲突断言、`clearPluginRoutes()` 不带——清空不会撞地址，属预期差异而非缺陷。 |
| 2026-12-02 | **卸载插件不再绕开 `config/addons.php` 的写盘锁**（改 `app/admin/service/AddonLifecycle.php`：删掉私有 `clearAddonRoutes()`，卸载处改调 `AddonService` 的加锁清空入口；同步 [addons/README.md](addons/README.md) 4.5 节那条不变量；无表结构变更、不改 `config/` 内容）。**为什么**：`AddonService::writeAddonsConfig()` 写盘前既 `unset` 掉每请求重建的 `hooks` 投影，又在 `config/addons.php.lock` 上取 `flock` 独占锁；而 12-01 收口时漏了 `AddonLifecycle::clearAddonRoutes()` 这份自写实现——卸载与「保存插件配置」「禁用插件」并发时后写者覆盖前者（伪静态地址莫名失效或残留），还会把内存里的 `hooks`（本次探针实测 2 条）整份落盘，正是要消灭的幽灵钩子来源；手册当时写的「所有写盘路径都走它（含卸载）」因此是假话。**怎么改**：删掉重复实现，复用「传空规则即清空本插件 route」的公开入口，写 `config/addons.php` 自此真只剩 `writeAddonsConfig()` 一条路径。**验证**：`php -l` 通过；反射比对归属判定新旧差异（旧=值以 `插件名/` 开头，新=值第一段等于插件名）——常规三段值结论一致，带前导斜杠、缺段、数组形式三种脏值旧写法漏清甚至 `strpos()` 收到数组直接致命错误，新写法一律清除且 `dchaxun/verifier/login` 在清 `source` 时纹丝不动；实调 `syncPluginRoutes('source', [])` 正常返回（本地 `route` 为空即提前返回不写盘），`config/addons.php` 前后 md5 一致、mtime 仍为 `2026-12-01 13:26:44`，`clearAddonRoutes` 确认已不存在；`php think doc:check` 扫 53 个文件，链接失效 0 / 行号越界 0 / 锚点缺失 0，易变断言提示 23 条与基线一致。**未做 / 范围外**：`AddonService::clearPluginRoutes()` 与 `syncPluginRoutes()` 当时仍是两份「清本插件规则」的实现——同日已续做合并，见上一行。 |
| 2026-12-02 | **插件停用后五类扩展文件不再加载 + 启用名单直读 `info.json`**（承接 12-01 的 `getAddonsDirList()` 去递归扫描；框架 `ymwl/think8-addons` 1.2.6 → 1.2.7，改源码仓后回拷 `vendor/`；宿主同步两处小改动；无表结构变更、不动 `config/`）。**为什么**：① 上一轮只让钩子按启用状态过滤，`loadFun` / `loadRoutes` / `loadService` / `loadCommand` / `loadConfig` 五个加载器仍不看状态——插件停用后它的 `fun.php`、`route.php`、`service.json`、`command.php`、`console.php` 照样生效，同名函数还会与其它插件撞名报错；② `activeAddonMap()` 原来读 `addons_list` 缓存，缓存被后台清空时回退 `FileHelper::getFolder()` 全目录递归扫描（7 个插件 395 个文件实测 130 ms），这笔开销落在每请求的启动期，等于让下一个普通前台请求替后台买单。**怎么改**：① 五个加载器与 `autoload()` 共用 `activeAddonMap()`，不在名单里的插件目录一律 `continue`；② 名单改为直读各插件 `info.json`（`install` 与 `status` 同时非空才算启用）并新增 `$activeAddons` 属性缓存，每请求只算一次（7 个小文件几十微秒）；③ 宿主 `app/service/ai/FrontAssistantInjector.php` 把 `session('admin')` 判空提到插件配置读取之前（前台绝大多数是匿名访客，每页省约 1 ms）；④ 宿主 `app/common/middleware/LoadLangPack.php` 的 `saveToCookie()` 只在语言值与 cookie 不同时写入（原来每个响应都回发 `think_lang=zh-cn`）。**验证**：`php -l` 全通过；临时探针插件三态实测——`install/status` 双 0 五类全不加载、双 1 五类全加载、安装但停用（1/0）全不加载，探针目录与脚本测完已删；curl 实测首页 200、`/admin.php` 302 到登录页；响应头：无 cookie 首次请求下发 `think_lang=zh-cn`，带同值 cookie 不再下发，带 `think_lang=en-us` 尊重客户端值不下发。**文档同步**：`addons/README.md` 4.1 与变更记录、`docs/addons/dev.md` 第三/十节（行号引用按新文件重算）、`docs/addons/use.md` 第八节、`addons/aiassistant/CHANGELOG.md`。**回滚**：还原上述文件（框架部分将 `vendor/ymwl/think8-addons` 回退到 1.2.6）。 |
| 2026-12-01 | **收掉两笔「每请求白付成本 / 落盘残留」**：① `voku/portable-utf8` 的 456.7 KB `UTF8.php` 不再每请求无条件载入；② `config/addons.php` 不再落盘 `hooks`（新增 `extend/tools/lazy_voku.php`，改 `composer.json`、`app/common.php`、`app/common/functions/security.php`、`app/admin/service/AddonService.php` 与 `vendor/composer` 两个生成文件；第三方包源码零改动、无表结构变更）。**为什么**：① `vendor/voku/portable-utf8/bootstrap.php` 挂在 composer `autoload.files` 上，每个请求 `require vendor/autoload.php` 时无条件执行，而它只有两句——`Bootup::initAll()`（设 `default_charset`）和 `UTF8::checkForSupport()`，后者把 456.7 KB 的 `UTF8.php` 读进内存，实测每请求 9.6~26.1 ms、约 460 KB；本站 `xss_clean()` 只在保存动作（`app/admin/traits/Curd.php:113/143`、各插件保存接口）里调，纯 GET 页面根本不碰。② `hooks` 是「插件方法名 → 插件」的运行时投影，由 `think\addons\Service::autoload()` 在每个请求里按当前插件目录重建（`register()` 中 autoload 先于 loadEvent），而 `AddonService::writeAddonsConfig()` 会把当时内存里的整份配置 `var_export` 落盘；插件目录从磁盘删掉不会跟着清（卸载流程只清 `route`），于是文件里残留 `wechat`/`dchaxun`/`formcollect` 三个本地不存在的名字，下次请求 `autoload()` 又只增不删地并回内存配置。**怎么改**：① 新增 `extend/tools/lazy_voku.php`，从 `vendor/composer/autoload_files.php` 与 `autoload_static.php` 的 `$files` 里摘掉该 bootstrap 条目（**注意 `autoload_real.php` 实际读的是 `autoload_static::$files`，只改 `autoload_files.php` 不生效**），并挂到 `composer.json` 的 `post-autoload-dump`（排在 `service:discover`/`vendor:publish` 之后），`composer dump-autoload` 后自动再摘一次、重复执行无害；`Bootup::initAll()` 的等价初始化移到 `app/common.php`（`default_charset` + `mb_internal_encoding` + `mb_regex_encoding`，不依赖各机器 php.ini）；`xss_clean()` 在真正 `new AntiXSS()` 前补一次 `UTF8::checkForSupport()`，保证 `$SUPPORT` 探测结果与改造前一致（它不被任何 UTF8 方法自动调用，少了会走降级分支）。② `writeAddonsConfig()` 开头 `unset($addonsConfig['hooks'])`；`clearPluginRoutes()` 里那段重复的写盘代码删掉、统一调它（写 `config/addons.php` 只剩一条路径），现有文件用同一方法清一次。**验证**：启动载入文件 26 → 23、内存峰值 3643.5 → 1609.3 KB、`autoload.php` 耗时 24.4~28.1 → 14.1~20.7 ms（各 3 轮）；20 组 XSS 载荷（javascript 伪协议、`on*` 事件、`<svg/onload>`、实体与大小写变形、data URI、emoji、非法字节等）的 `xss_clean()` 输出指纹前后逐字节一致（md5 `0729bf432b6555d10213e58bc43887e1`）；`composer dump-autoload --no-scripts` 实测会把条目重新生成回来，剥离脚本再跑一次即恢复（幂等）；`default_charset`/`mb_internal_encoding` 仍 UTF-8；磁盘配置只剩 `autoload`/`route`/`service`，内存 `hooks` 只剩 7 个本地插件，`Cache::get('hooks')` 里本就没有幽灵名字（不存在的插件在 `array_filter(get_addons_class())` 阶段已被丢掉）；7 个文件 `php -l` 通过，`php think list` 正常，后台登录页与首页 HTTP 200；探针已删。**未做 / 范围外**：`vendor/voku` 源码未改，缓存 `hooks` 未强制失效（内容本就只含 7 个插件）；另：`2026-12-01 00:56` 两条 `McpServiceProvider` 类型错误仅记录——现复跑 `php think list` 正常，判为当时源码瞬时状态。 |
| 2026-12-01 | **插件系统每请求递归扫描插件目录，去掉后台/前台固定 130 毫秒**（改 `vendor/ymwl/think8-addons/src/addons/Service.php` 的 `getAddonsDirList()` 并新增 `scanAddonsDir()`，为自有包、经确认后修改；同步 think8-addons 库 README 更新日志与 `Version::VERSION` 1.2.5 → 1.2.6；无表结构变更、不动 `config/`）。**为什么**：同机同 PHP（8.2.9nts，两站都未开字节码缓存）对比 funadmin 站点，后台登录页 0.2347 s vs 0.0888 s。逐层拆到 `App::initialize()` → `RegisterService` 176.4 ms（对方 4.4 ms）→ `think\addons\Service::register()` 157.2 ms（对方 `fun\addons\Service` 15.3 ms）→ `getAddonsDirList()` 130 ms；起因是它调 `FileHelper::getFolder()`：对插件目录每个子目录递归遍历全部子文件算体积，并采集 20 项元数据，而本类 6 处调用（`loadService`/`autoload`/`loadRoutes`/`loadCommand`/`loadFun`/`loadConfig`）只读 `type` 与 `path_name`。本站 7 个插件 395 个文件全被 stat 一遍；对照实验：「只列顶层目录名」0.3 ms，「递归算体积」独占 99.6~101.6 ms。对方站点 `addons/` 是空目录（0 条目），本无这笔开销。**怎么改**：`getAddonsDirList()` 改调新增私有 `scanAddonsDir()`——`realpath` + `scandir` 只取目录项，返回 `type`/`name`/`path_name` 三项；`FileHelper::getFolder()` 本体不动，`helper.php` 的 `get_addons_list()`（后台插件列表页要显示体积，带 `addons_list` 缓存）照旧走它。**验证**：首次扫描 130.1/127.9/140.2 ms → **1.34 ms**，`register()` 全流程 157.2 → **17.4 ms**；新旧实现返回的插件目录路径集合逐个比对**完全一致**（7 个，均含 `Plugin.php`）；`get_addons_list()` 仍返回 7 个插件；钩子（`enabled`/`disabled`）与 `hooks` 缓存照常写入；后台登录页实访 3 次页面内计时 0.1527/0.1070/0.0786 s（中位 0.1070，改前 0.2347），前台 `/` HTTP 200；两份 `php -l` 通过；探针已删。**已知变化**：插件枚举顺序由「按格式化体积降序」（文件大小一变顺序就漂）改为「按目录名」，钩子注册先后因此稳定。**范围外（只报未改）**：站点 PHP 未开字节码缓存（178 个文件约 1.72 MB 每请求重新编译，估约 100 ms）、`voku/portable-utf8` 的 `UTF8.php` 456.7 KB 每请求无条件载入、`config/addons.php` 的 `hooks` 里残留 3 个本地不存在的插件名。**用户口径**：开源项目不动部署环境，优化必须落在代码与自有包内、随包分发才对别的站点有效。 |
| 2026-12-01 | **MCP 工具清单不再在每个请求预加载工具类**（改 `app/mcp/McpToolRegistry.php` 的 `exists()` 并新增 `mappedFile()`；同步 [ai-mcp.md](docs/fhx/ai-mcp.md) 第五节；无表结构变更、不动 `config/` 与 `vendor/`）。**为什么**：`config/mcp.php:46,59` 在配置加载阶段调用 `McpToolRegistry::custom()/inSite()`，而 `exists()` 里那句 `class_exists($class)` 带自动加载，于是**每个 HTTP 请求**（包括完全不碰 AI 与 MCP 的普通访客）都会把 25 个工具类文件（`app/mcp/` 14 + `vendor/ymwl/think8-mcp/` 11，源码 187 KB）读进内存，实测多占 922 KB（启动内存的 17%）。**怎么改**：判定改成“只查文件在不在”——`app\` 开头（含插件安装后落到宿主 `app/mcp/` 的工具）按 PSR-4 反推路径后 `is_file()`，不依赖 composer 映射，新装插件没跑 `dump-autoload` 也能登记；其余（框架自带只读工具在 vendor 包里）从 `spl_autoload_functions()` 取 `ClassLoader` 实例调 `findFile()` 再 `is_file()`；取不到加载器才退回 `class_exists()`（安全侧兜底，宁可多加载不可漏登记）。**验证**：启动载入的 mcp 文件 25 个 → 2 个（只剩注册表自身与 `McpServiceProvider`），内存 5386.2 KB → 4467.9 KB；`custom_tools` 仍 8 项、`in_site_tools` 仍 11 项且类名逐项一致；19 个工具逐个 `new $class($app)` 均成功并实现 `ToolInterface`（工具名 `modeling_create_table` … `read_file` 全部正确）；实例化后内存回到 5394.7 KB，证明“真要用时照样加载”；`php think mcp:serve --debug` 实跑 STDOUT 无异常、STDERR 打出 18 个内置 + 8 个自定义工具全部已加载且无一行「跳过无效」；反射调用 `exists()` 的五个用例全对（三个不存在类判假且零文件残留、两个存在类判真）；`php -l` 通过；四个探针已删。**未做**：`vendor/composer` 的优化类映射（1663 条、约 780 KB）照旧保留——去掉能省内存但每个请求的类查找退回目录试探、更慢，而 `memory_limit=128M` 实际只用 4%；opcache 未装属服务器配置，客户站现状需现场看 `phpinfo`。 |
| 2026-11-30 | **安全报告第 6 节 7 项加固落地**（改 `app/admin/model/Admin.php`、`app/admin/model/traits/MyDb.php`、`app/common/functions/encryption.php`、`app/common/controller/ApiController.php`、`app/admin/traits/Curd.php`、`public/static/ueditor/php/action_list.php`、`addons/source/controller/Index.php`、`addons/source/app/admin/model/source/AsyncCURL.php`、`addons/repair/app/admin/model/repair/NotifyLog.php`、`extend/tools/Hs.php`；同步安全检测报告第 6 节与第 8 节；无表结构变更）。**为什么**：这 7 项单看都只值 P3，但有三处真能出事——① 新增记录时前端塞一个主键，`save()` 会当成更新已有记录，等于绕过编辑权限覆盖别人那条数据；② `selectpage` 把 `keyValue` 原样拼进 `FIELD(...)`，构造一下就是注入；③ 登录的 md5 回退用 `==`，`0e` 开头的哈希能互相相等。**怎么改**：① md5 回退改 `hash_equals`；② `Curd` 新增 `stripPrimaryKey()`，保存前剔除主键（表里不存在的列由框架自己跳过：`Model::save()` 的新增与编辑两条路都带 `strict(false)`；不做全表字段白名单：几十张表逐表声明维护成本大于收益，需要收紧时在子类重写）；③ `selectpage` 的 `keyValue` 逐项「纯数字直出、其余加引号转义」；④ `MyDb::GetRanking` 补 `assert_db_identifier`（与 `ModelHandle` 同一套），并初始化 `$wheres`；⑤ `cpDecode` 的 `unserialize` 加 `allowed_classes => false`；⑥ 溯源页购买链接/企业官网输出前只拦可执行脚本（判断抽到 `\tools\Hs::safeLink()`，`www.xxx.com` 补 `https://`、相对路径原样出按钮）；⑦ UEditor 的 `$size/$start` 转 `(int)` 并兜底；⑧ `AsyncCURL` 去 `extract`、`NotifyLog` 的 `parse_str` 结果只留标量。**验证**：探针实测——`getPk/getTable/getTableFields` 可用（`ymwl_admin` 17 列）、`stripPrimaryKey` 能剔掉 `id`（表外列实测由 `Model::save()` 的 `strict(false)` 跳过，提前过滤是白查一次表结构）、`Hs::safeLink` 拦下 `javascript:`/`data:` 等可执行写法、放行 `www.xxx.com`（补 `https://`）与相对路径、`FIELD` 拼装把 `1),1)--` 落成字符串字面量、`cpEncode/cpDecode` 往返数组正常；10 个文件 `php -l` 通过；探针已删。**未做**：`csrf.origin_fallback` 未关（关掉后漏带令牌的后台写请求会 419，要先在测试站把保存/上传页面点一遍）；死代码选择「保留上锁」而不是删除（无 git 环境下删掉不可逆）。 |
| 2026-11-30 | **CURD 生成器的数据范围补两处缺口**（改 `app/admin/traits/Curd.php`、`app/admin/command/Curd/BuildCurd.php`、`templates/controller/controller.code`；同步 [数据范围口径](addons/aiassistant/guidelines/data-scope.md)；无表结构变更）。**为什么**：口径是「有 `owner_admin_id` 就出我的/团队/全部三页签，只有 `admin_id` 就按本人+下属限制」，但有两处没落地——① 只有 `admin_id` 的表生成的新增方法没写归属人，新建记录归属为空，提交人自己在列表里也看不到；② 列表里的开关（`modify()` 属性修改）完全不校验范围，知道 id 就能改别人的记录。**怎么改**：① `admin_id` 分支也生成 `add()` 覆盖，没指定归属人就写当前登录人（与 `owner_admin_id` 一致，表单里选了接收人就尊重表单值）；② `Curd` 加 `protected $dataScopeField = ''`，`modify()` 在 `find` 之后若该属性非空先 `modifyPermissionsByIds` 再保存；③ 生成器把该属性写进生成的控制器类体（`{{dataScopeField}}` 占位），老页面没这行就不校验，保持向后兼容。**验证**：只读生成两套（真表 `ymwl_admin` 走 `admin_id`、反射注入 `owner_admin_id` 走负责人套）各 11 项全过——属性、index 条件、导出同源、add 落值、edit/delete 拦截、页签只出现在负责人套、无占位残留、`edit()` 只生成一份；两份产物 `php -l` 通过。**未做**：升级前生成的存量页面没有该属性，属性修改仍不校验，要重新生成或手工补一行；插件（CRM/ERP/source）的归属字段与列表过滤不在本次范围。 |
| 2026-11-30 | **修复会话固定；客户端 IP 维持零配置可用**（改 `app/admin/model/Admin.php`、`app/admin/controller/Common.php`、`app/admin/controller/Index.php`、`app/common/functions/system.php`；同步 [系统配置](docs/config/system.md) 与安全检测报告 5.1/5.2 节；无表结构变更）。**为什么**：登录成功不换会话 ID、退出后旧 ID 还能被复用，属典型会话固定，必须修；`getRealIp()` 那条先试过收紧（没配白名单就一个代理头都不信），但会让 CDN / 反代站的全站 IP 塌缩成代理节点地址，`Login.php` 的「同 IP 15 次」变成全站共用一个额度，脚本故意失败 15 次就能让当天所有管理员登不进去，比原问题更严重，所以保持「未配置就按代理头取值」。**怎么改**：① `Admin::login()` 验证通过后先 `app('session')->regenerate(true)` 再写登录态（本框架会话 ID 不是 PHP 原生 `session_id`，正确 API 是 `Store::regenerate`，报告里写的 `regenerateId()` 不存在）；② `remember_token` 自动登录同样先换 ID；③ `logout` 改 `app('session')->destroy()`（清数据 + 换 ID），旧 ID 作废后再写 referer，顺带给 `$_SERVER['HTTP_REFERER']` 补 `?? ''` 以免无来源时报未定义索引；④ `getRealIp()` 只把取值 trim 一遍并改写函数头注释，口径不变。**验证**：会话探针 11 项全过——换 ID 后旧 ID 文件被删、拿旧 ID 重开读不到管理员、登录场景会话数据与 referer 保留、退出后新会话只剩 referer；IP 六组全过——零配置采信 `X-Forwarded-For`、无代理头回落连接地址、`EO-Connecting-IP` 优先于 `X-Forwarded-For`、配 `TRUSTED_PROXIES` 后非名单来源不被伪造；4 个文件 `php -l` 通过；后台登录页实访 HTTP 200 且正常下发 `FHX_SESSID`；探针与临时 `.env.proxy` 已删。**未做**：`General.php` 改密码后只清会话数据、未换 ID（数据已清空，旧 ID 读不到身份）；伪造 IP 绕 IP 级限流仍是已知限制，依账号级 6 次兜底。 |
| 2026-11-30 | **MCP 两个高危开关改为跟随开发模式**（改 `config/mcp.php` 两行与注释；同步 [ai-mcp.md](docs/fhx/ai-mcp.md) 与安全检测报告 5.5 节；无表结构变更）。**为什么**：`allow_run_php`/`allow_execute_sql` 原来写死 `true`，报告的建议是“上线前改 false”，但客户站在线升级是整包解压覆盖 `config/`，手工改的 `false` 会被冲回 `true`；而且两个开关与 `APP_DEV` 各说各话，容易出现“总闸关了、某个工具还开着”。**怎么改**：两项直接取 `is_dev_mode()`（即 `.env` 的 `APP_DEV`），不再单设配置项；注释里写明为何只能调这个函数——`mcp.php` 先于 `app.php` 加载，而 `is_dev_mode()` 来自 `app/common.php`，早于全部 config 文件。**验证**：探针 10 项全过——`APP_DEV=1` 时 `is_dev_mode()` 与两项配置均为严格 `true`，`run_php` 实跑返回 `ALIVE`、`execute_sql` 能查出 `SELECT 1`；换成 `APP_DEV=0` 后三者均为严格 `false`，两个工具都返回「工具已被配置禁用」；`php -l` 通过；探针与临时 `.env.dev0` 已删。**未做**：生产 `.env` 的 `APP_DEV=0` 仍是部署动作，本次只保证开关跟着它走。 |
| 2026-11-30 | **插件安装/升级覆盖宿主文件前自动留底，失败回滚真能把旧文件写回**（改 `app/admin/service/AddonFileManager.php`、`app/admin/service/AddonLifecycle.php`、`app/admin/controller/Addon.php`、`app/admin/service/UpgradeBackup.php`，同步 [addons/README.md](addons/README.md)、[插件在线升级](docs/addons/upgrade.md)；无表结构变更）。**为什么**：`move()` 覆盖模式是先 `unlink` 宿主旧文件再 `rename` 新文件，一个副本都不留；失败回滚只把已移入的新文件 rename 回插件目录，被删掉的旧文件回不来——宿主上那个位置直接变空，比升级前更糟。**怎么改**：`$overwrite` 且目标已存在时，先按项目相对路径复制到 `runtime/backup/addon_{name}_{YmdHis}/files/`（同目录 `manifest.json` 记 sha256 / 源与目标 / 动作），复制失败即抛异常中止（不留「假装备份过」）；同一插件只留最近 5 份；`move()` 的 catch、`moveBatch()` 的逆序回滚、`AddonLifecycle::install()` 与 `upgrade()` 的 catch 三处都补上 `restoreBackups()`；后台安装/升级成功文案带出留底目录。**验证**：探针 25 项全过——覆盖 2 个/新增 1 个计数、留底内容是旧版且按 `files/{相对路径}` 落盘、`manifest` 数与动作标记正确、目标被目录占住时移动失败但旧文件已写回且新文件退回插件目录、批量第一段成功第二段失败时第一段旧文件也写回、`addons/repair/app` 推导出 `addon_repair_`、写回三态（写回 / 目标被占跳过 / 留底缺失跳过）、按前缀只留 5 份且删最旧；4 个 PHP `php -l` 通过；探针临时目录与留底已清空。**未做**：插件行内的「还原」按钮（本轮只做底座，要手工按 `files/` 路径拷回）；`addons/{name}/` 被解压覆盖的内容与数据库变更不还原。 |
| 2026-11-30 | **在线升级：解压前自动留底 + 「还原上次整包升级」**（新增 `app/admin/service/UpgradeBackup.php`；改 `app/admin/service/RemotePackage.php`（拆出 `assertEntries()`）、`app/admin/controller/Cloud.php`（新增 `restore()`）、`app/admin/view/addon/index.html`、`public/static/admin/js/addon.js`，同步 `docs/fhx/build.md`；无表结构变更）。**为什么**：`Cloud::update()` 从下载到执行 SQL 全程零备份，`extractTo` 无差别覆盖客户二开改过的 `app/`、`public/`，一出事只能人工救；而整库备份在共享虚拟主机上会超时、占满磁盘，失败率比升级本身还高，实际事故也多是文件被覆盖（版本不兼容直接 500）而非数据损坏。**怎么改**：解压前只把「升级包里已存在、即将被覆盖」的文件复制到 `runtime/backup/upgrade_{时间戳}/files/`（保留相对路径，`manifest.json` 记 sha256/来源与目标版本/新增文件清单/操作人，只留最近 5 份）；**留底失败直接中止升级**；执行 `update/*.sql` 前把涉及的每张表存一份 `SHOW CREATE TABLE` 结构底稿（几 KB，不含数据）；新增 `cloud/restore`（仅超管）把被覆盖文件写回、删掉那次升级新增的文件，还原前先把当前内容另存到 `restore_{时间戳}/`，数据库与插件升级不在此列。**验证**：探针 28 项全过——覆盖 2 个/新增 1 个计数正确、留底内容为旧版、解压后为新版、还原后内容退回且新增文件被删、另存目录里是被覆盖的新内容、`manifest` 记录还原动作、非法编号与不存在的备份被拒、含 `../` 的包在留底阶段即被拒、只留 5 份且留的是最新几份、没有备份时提示文案正确；`php -l` 与 `node --check` 通过。**未做**：整库备份（有意不做）；插件升级的留底与回退（与系统升级分开，避免「还原」按钮退错对象）；升级后 SQL 中途失败仍无逐条回退。 |
| 2026-11-30 | **在线升级与插件安装：证书校验 + 下载域名白名单 + 解压前路径校验**（新增 `app/admin/service/RemotePackage.php`；改 `app/admin/controller/Cloud.php`、`app/admin/service/AddonDownloader.php`、`app/common/functions/system.php`；无表结构变更）。**为什么**：两处下载都把 `CURLOPT_SSL_VERIFYPEER`/`VERIFYHOST` 关了，包地址完全照云端响应给的用，解压又是 `extractTo` 直接落盘，中间人换一个包就能往 `app/` 写任意 PHP，整站接管且不用知道后台密码。**怎么改**：白名单只认 `laikephp.com` 及子域名的 https（相对路径补成 `api_domain`，禁 443 以外端口与带账号信息的地址）；下载强制 `VERIFYPEER=true`/`VERIFYHOST=2`，根证书挂项目自带的 `extend/cacert.pem`，只允许 https 与有限次重定向，先写 `.part` 成功才改名，重定向落地域名再校一次；解压前逐条拒绝 `../`、绝对路径、盘符、空字节，并比对归一化路径确认没跳出目标目录。`httpRequest()` 同步打开证书校验（它是云端响应的根信任，不修则白名单可被伪造的响应绕过），失败返回 JSON 提示而不是 `false`。**验证**：白名单 9 个用例（近似域名、后缀伪装、`@` 伪装、非 443、www 全拒）全对；`../`、`addons/../../`、`/abs.php`、`C:/`、`..\` 五种恶意包全被拦且目标目录无落地；真实插件包 23 个条目正常解压；真实 https 下载通过（`ssl_verify_result=0`），而用系统证书库同一地址报 `self-signed certificate in certificate chain`，证明 CAINFO 不能省；`httpRequest` 改前改后同请求响应体 md5 一致，说明只改了校验没改行为。 |
| 2026-11-30 | **站点根暴露面自检 + 日志脱敏**（新增 `app/service/LogMask.php`，改 `app/event.php`、`app/install/common.php`（新增 7 个函数）、`app/install/controller/Index.php::step2()`、`app/install/view/step2.html`、根 `.htaccess`，同步 `docs/intro/install.md`；无表结构变更）。**为什么**：交付对象大量是改不了网站根的共享虚拟主机（新网等纯 Nginx），站点根落在项目根时 `.env`、`runtime/` 日志、源码都在网址可达范围内。**怎么改**：① 安装向导第 2 步新增一行「站点根目录」，判据是「正在执行的 `install.php` 所在目录是否等于项目根」；先实测 `/.env` 能否下载（`fhy_sensitive_denied()`，curl 3 秒超时），已拦就判绿；Apache/LiteSpeed 再往根 `.htaccess` **开头**插带 `BEGIN fhx-deny-sensitive` 标记的规则并重新实测，已有标记则跳过；Nginx 不写无效文件，页面直接给 4 行 `location` 片段，粘完点「重新检测」会再实测；**这一项永远是 `warn`，不参与「必须满足」计数，任何情况不影响安装**。规则挡九个目录（`app`/`addons`/`config`/`docs`/`extend`/`licenses`/`route`/`vendor`/`runtime`）、根目录敏感文件、任意层级点文件与 `.md`/`.log`/`.sql`/`.sh`/`.ps1`/`.lock`/`.bak` 后缀，`public/` 全放行，命中返 404（不用 403，免得告诉扫描器这里真有东西）。② 日志落盘前脱敏：`LogMask` 挂到框架 `think\event\LogWrite` 事件（`app/event.php`），对密码/令牌/密钥类字段（含数组鍵名）打码、对 `Bearer ×××` 与 `sk-×××` 兑底；异常处理里原本只脱敏 GET/POST 的那一份保持不变。③ 根 `.htaccess` 同步补上同一段拒绝规则（源码发布即自带，不依赖向导跑过一次）。**验证**：四场景探针（Apache 暴露自动写并判重、Nginx 给片段、指向 `public/` 判绿、IIS 给片段）输出符合预期；本机实测 `/.env`、`/runtime/log/*.log`、`/composer.json`、`/AGENTS.md`、`/config/database.php`、`/docs/*.md` 均 404，`/` 200、`/admin.php` 302、`/public/static/...` 与 `/public/upload/...` 仍 200；LogMask 探针：`password=hunter2`→`***`、数组 `['password'=>'plain123']`→`***`、`Bearer ×××` 与 `sk-0835...` 均被遮、`password 为空` 这类叙述句不改；改动 PHP 逐个 `php -l` 通过。**未做**：`runtime/log` 里已经落盘的旧明文（20261115 等历史日志）未清理；`docs/intro/launch-safety.md` 指向已不存在的 `addons/aiassistant/app/` 的两处失效路径已在同一轮修正（改为 `app/service/ai/AiAgent.php`）。（紧下面那条 2026-11-30 记录里列的「未做：日志脱敏、安装向导站点根自检」两项，以本条为准，已完成。） |
| 2026-11-30 | **`.env` 不再放第三方接口密钥；密钥改存插件设置、打包自动清空**（改 9 个 PHP / 模板、2 个插件 `config.php`、1 个打包命令、8 份手册；`.env` 删 2 行；无表结构变更）。**为什么**：共享虚拟主机（新网等）不能把站点根绑到 `public`，站点根被当作网站根时 `.env` 可被直接下载；而本仓没有 `addon_config` 表，后台插件设置走 `Addons::setConfig()` 把表单整份 `var_export` 写回 `addons/{name}/config.php`，密钥只要进了 `config.php` 就会随插件包分发。**怎么改**：① 读取顺序翻转——`WebToolBase::deepseekKey()` 与 `WebSearchTool` 的 Tavily / Serper Key 改为「后台插件设置优先、`.env` 仅作旧站兼容」；② `addons/aiassistant/config.php` 的 `api_key` 写入本机真实密钥并从 `.env` 删除 `AIASSISTANT_API_KEY`，同时新增 `web_search_api_key` 配置项；③ `AddonPack` 新增 `stripSecrets()`，打包时把带 `'secret' => true` 的配置项 `value` 置空并打印「密钥字段已清空 N 个」，aiassistant 的 `api_key` / `web_search_api_key` 与 aicustomer 的 `embedding_api_key` 已打该标记；④ 9 处「推荐写 .env」的文案（插件设置页 tip、后台未配置提示、控制器报错、两处 MCP 工具提示、两处代码注释）全部改为指向后台插件设置。**验证**：改动 PHP 逐个 `php -l` 通过；临时探针读配置得 `api_key_len=35 prefix=sk-` / `env_has_key=0` / `is_configured=1`；`php think addon:pack aiassistant` 输出「密钥字段已清空 1 个」，解包读 `config.php` 为 `'value' => ''`、包内真实密钥零命中（探针与测试包已删）。**边界**：仓库里没有整站打包脚本（`build-package.ps1` 已于 2026-11-25 删除），`addon:pack` 只打 `addons/{name}/` 与账本登记的宿主文件，本就不含 `docs/`、`*.md`、`composer.lock`、`AGENTS.md`——「排除」对插件包天然成立；若将来还要整站源码交付，需单独确认是否重建脚本。**未做**：日志脱敏（`password` / `token` / `api_key` 打码）、安装向导的站点根自检。 |
| 2026-11-30 | **`public/upload` 与 `public/static` 无用文件清理**（删 250 个文件、约 11.1MB；无表结构变更、无代码改动）。**为什么**：`public/upload` 的 24 个上传文件里只有 2 个被系统引用——`images/20221228/bfaadea6….jpg`（超管头像 `ymwl_admin.avatar` + 附件表 1 号）与 `attach/20260920/20822f52….ico`（网站图标 `ymwl_system_config.value` + 附件表 2 号）；其余 22 张按「全库 23 张业务表的文本列 + app/addons 代码」双向查过，零引用。`public/static` 里被删的是三类：旧前台遗留（`user/` 14、`js/date` 3、`js/noty` 2、`common/` 除 3 个提示 svg 与 `jquery.2.1.1.min.js` 外 16）、后台死文件（`admin/css/{admin,login}.css`、`admin/fonts/iconfont` 8、`admin/images/wxMenu` 20 与 `folder.gif`/`image.gif`/`login-bg.jpg`/`tong.png`/`upback.gif`、`admin/js/{navbar,tab,rAF,html5,common}.js`）、第三方库与发行版冗余（`lay-module/echarts` 442KB、`step-lay`、`miniTongji`、`echarts/ymwlechart`、`xm-select` 的演示页、`art-template` 只留 `dist/template-native.js` 其余 78 个、`font-awesome` 的 scss 与除 `variables.less` 外的 less、`webuploader` 的 15 个组合变体、`dragsort` 的 bower 配置与演示页、`zTree/css/img/diy` 9 张自备图标（`zTreeStyle.min.css` 只引 4 张默认图，`group.js` 未用 `iconSkin`）、0 字节且无人引用的 `treeGrid.css`、`webuploader/README.md`）。**保留口径**：压缩产物 `.min` 在用的，同名源文件一律留着（`public.css`、`easy-admin.js`、`layWebupload.js`、`selectpage.js`、`treetable.js`、`tableSelect.js`、`iconPickerFa.js`、`autocomplete.js`、`citypicker.js`、`xm-select.js`、`layuimini/*.js`、`treeGrid.js`、`dltable.js`、`template-native.js`、`fhx-ui.js`、`ueditor.all.js`、`config-admin.js`）；`uploader/webuploader.js` 按既有约束（重压会静默破坏上传链路）连同 min 一起留；`admin/images/0.jpg` 是 `General.php` 的默认头像、`upload-icons/` 被 `data.php:166` 按扩展名取用，都保留；空目录 `static/addons/` 是插件前台资源落点，删后已建回；`config-admin.js` 的 `paths` 里注册的 `vue-2.6.10`／`qrcode`／`jq-module` 三个可选模块虽然全仓零 `require`，但注册即对外承诺（任何业务脚本随时可 `require("qrcode")`），首轮按「零调用」误删后已从回收站原样取回，四个文件逐个比对 MD5 一致。**验证**：24 项 `config-admin.js` 注册路径 0 缺失；「运行时真实加载」的静态文件存在性检查 0 缺失；登录页 200、后台首页 302 → 登录；`UploadService:254` 与 `ueditor/php/Uploader.class.php:123` 都会递归建目录，上传落点删掉不影响。**未做**：`ueditor/third-party` 的 `highcharts`／`snapscreen`／`SyntaxHighlighter`／`video-js`（23 个约 1MB）属「点到对应按钮才加载」，默认工具栏已无入口，留待确认。 |
| 2026-11-30 | **删除后台旧式整页公共模板 `app/admin/view/common/`**（移走 3 个模板、删 1 个插件补丁、改 4 份文件，无表结构变更）。**为什么**：上一轮把最后 4 个自带 head/foot 的页面（`auth/group/access`、`auth/rule/add`、`auth/rule/edit`、`system/email`）改成 layout 片段后，`head.html` / `foot.html` / `script.html` 在全仓已无 include 与 fetch 调用；`script.html` 引用的 `__CDN__/assets/js/require-backend` 是别的框架遗留（本项目没有该文件），`foot.html` 里的 aiassistant 悬浮球标记块也在插件卸载时被清空，只剩 3 个空 `<script></script>`。**怎么删**：三个模板先复制到 `runtime/backup/view-common-20261130/` 再删源文件与空目录，可原样取回。**连带**：删 `addons/aiassistant/patches/admin-foot.json`——该补丁目标就是 `common/foot.html`，而 `AddonLifecycle::applyMarkerPatch()` 在目标不存在时会抛异常中止安装，不删会让插件以后装不回来；它覆盖的「旧式无 layout 页」本轮改造后已不存在。**文档**：`addons/aiassistant/README.md` 组成表与「悬浮图标按权限显示」两处改为只剩 layout 一个注入点；`UiLocateService` 的候选文件清单去掉 `legacy` 那条；`docs/fhx/es5.md` 证据表去掉 `common/head.html:7` 的链接。**验证**：`php -l` 通过；`php think doc:check` 链接 / 行号 / 锚点 0 错；全仓再搜 `common/head`、`common/foot`、`common/script` 只剩 `runtime/backup` 与历史记录。 |
| 2026-11-30 | **后台 `app/admin` 无入口代码清理**（移走 45 个文件、删 7 个空目录、清 9 处死方法 / 无用 use / 白名单条目、同步 7 份文档与 [addons/README.md](addons/README.md)，无表结构变更）。**为什么**：`Module` / `Field` 两个旧建模控制器早被「模型管理 → 生成页面」取代——`auth_rule` 里零节点、模板与 JS 零引用，`add/edit` 依赖的 `view/module/form.html` 与 `view/field/form.html` 根本不存在，页面本来就打不开；`Attachs`、`model/Module`、`model/System`（只有零调用的 `getCycleList()`）、`model/Tags`、`model/Users`、`validate/Member`、`validate/Model`、`validate/Sys`、`command/Addon.php`、`command/Api.php`、`command/Menu.php` 同样零入口（三个命令行都没在 `config/console.php` 注册）。**怎么删**：全部 `Move-Item` 到 `runtime/backup/admin-cleanup-20261130/`（保留原目录结构，可原样取回），确认目录空后才删空目录。**清单**：控制器 3（`Module.php`、`Field.php`、`Attachs.php`）、模板 14（`view/model/*` 3、`view/module/*` 8、`view/attachs/index.html`、`view/login/log/{add,edit}.html`）、脚本 1（`admin/js/module.js`）、模型 4、验证器 3、`controller/system/field/` 下 9 份遗留数据（`Fields.json` 保留——`system/Fields.php:48` 仍在读它）、命令行 11（`Addon.php` + 4 个 stub、`Api.php` + 4 个文件、`Menu.php`）；空目录 7（`command/Curr`、`command/Addon`、`command/Api`、`view/aiassistant`、`view/attachs`、`view/model`、`view/module`）。**方法**：`Common::getFieldPattern()`（只被已删的两个控制器调用）、`Addon::clearAddonRoutes()`（真实逻辑在 `AddonLifecycle`）、`Index::_deleteDir()`、`Ajax::getUploadFiles()`、`admin/Log::add()/edit()`（`exit()` 占位）、`Addon.php` 两行无用 `use`、`AuthService::PUBLIC_ACTIONS` 去掉 `ajax/getuploadfiles` 与 `attachs/index`。**文档**：`docs/fhx/excel.md`（原先指向已删模板的链接降级为正文说明）、`docs/config/auth-ignore.md`（白名单清单）、`docs/intro/architecture.md`（`getFieldPattern()`）、`docs/fhx/es5.md`（A 表删 `module.js` 行：11 个文件 / 44 处 → 10 个 / 39 处；闸门 22 个文件 → 21 个、12 不过 → 11 不过；5.2 节 15 处 → 14 处）、`docs/addons/use.md`（`addon` 命令已删）、`docs/controller/annotation.md`（`Menu` 命令已删）、`docs/controller/validate.md`（`Member` / `Model` 两个验证器示例改为纯写法参考）。**验证**：改动文件逐个 `php -l` 通过；`composer dump-autoload --no-scripts -o` 重建类映射（删类文件后不重建，访问旧地址会 500 而不是 404）；`php think doc:check` 链接 / 行号 / 锚点 0 错；全仓复查旧控制器、模板、JS 与方法名零残留。|
| 2026-11-29 | **设置页模板转义同源缺陷修复 + `addon_config` 前提订正**（改 `addons/source/config.html` 三处、`addons/source/config.php` 一处值、4 份手册，无表结构变更）。**为什么**：上一轮把宿主默认模板改成按类型通用渲染时核出了「引擎 `default_filter` 就是 `htmlentities`，再写 `\|htmlentities` 会双重转义」「`extend` 不 `\|raw` 引号会变 `&quot;`」两个坑，当时只修了宿主模板；本轮按同一模式全仓扫，发现 source 自带模板也在犯：值输出叠了两次转义、`extend` 属性失效（placeholder 显示成带引号的 `"10000"`）、array 隐藏域 `json_encode` 直出不转义（值含 `</textarea>` 就破版）。**怎么改**：值改 `{$item.value}`、属性改 `{$item.extend\|raw`、JSON 外包 `htmlspecialchars(..., ENT_QUOTES)` 并补非数组兜底；连带清掉 `scan_tip_first` 的历史脏值（曾逐次保存叠到五层实体 `&amp;amp;amp;amp;middot;`，前台 `{$verify.badge}` 再转义一次，消费者看到的是实体串），改成干净的「正品验证通过 · 首次查询」；文档侧给 `docs/faq.md` 5.4 补「本仓没有 `addon_config` 表、走纯文件模式」的前提，`docs/addons/dev.md` 写值行与 `docs/addons/use.md` 读值行各补半句。**验证**：后台 `addon/config?name=source` 实测——placeholder 与 `rows` 恢复为真属性、`scan_tip_first` 显示干净文案、页面 `&amp;amp;` 计数 0、伪静态键值表 4 条正常回填且隐藏 JSON 可 `JSON.parse`、无 PHP 警告；`get_addons_config('source', true)` 返回干净值；`php think doc:check` 链接/行号/锚点 0 错。**范围外只报不改**：aiassistant / aicustomer 的 `config.html` 同样缺 `\|raw`，但两者 `config.php` 的 `extend` 全为空，当前零影响。 |
| 2026-11-29 | **插件设置页默认模板改成按类型通用渲染**（改 `app/admin/view/addon/config.html` 一份模板 + `app/service/modeling/PluginBuilder.php` 里生成的那份同名模板，无表结构变更）。**为什么**：这份「默认模板」其实是历史遗留的证书合成专用模板——`array` 分支写死 `data-name="row[pos][extimg]"`、五列是 x/y 坐标与透明度、还内嵌一段「证书查询图片」的说明；`string` 分支取值用 `$item.name`，而配置项数组里根本没有 `name` 键（全仓插件 `config.php` 零命中），真渲染只会得到空提交名 `row[]`。结果是不带 `config.html` 的插件，非 string 配置项在设置页只能看纯文本、存不进去。**怎么改**：`{switch}` 重排为 `string\|text` / `number` / `textarea` / `select` / `radio` / `switch` / `array`（通用键值表，可增删行、拖拽）七个分支，提交名统一 `row[键名]`；`switch` 用「隐藏域 0 + 复选框 1」兜底（layui 只收集勾选值，未勾选时靠隐藏域把 0 存住）；`array` 的隐藏 `textarea` 必须排在表格之后，否则 JSON 会被行内的 `row[k][0][key]` 数组覆盖；模板开头用一段 PHP 补齐 `rule` / `tip` / `options` / `extend` 等缺键，只作用于渲染、不回写 `config.php`；删掉证书合成专用片段。同时修掉一个通用坑：引擎的 `default_filter` 就是 `htmlentities`，原写法再写 `\|htmlentities` 会双重转义（`&` 变 `&amp;amp;`），值改为直接输出、`extend` 属性片段加 `\|raw`。**验证**：`php -l` 通过；喂入含缺键、`null` 值、未知类型、下拉/单选、开关开与关的 11 种配置项渲染两轮，输出完整、无 PHP 警告、无 `&amp;amp;` 双重转义、`extend` 引号原样保留、`array` 还原为 `{"/trace":"demo/index/query",...}`；`parse_str` 模拟浏览器提交：`array` 落到字符串可 `json_decode`、开关勾选得 `1`、未勾选得 `0`；生成器那份模板同样渲染通过（表头「对外地址」、冲突提示、`rewrite` 预填均在）。**同轮补记**：订正手册里「默认模板只渲染 string / 数组分支写死图片定位控件」的 6 处说法（[插件使用](docs/addons/use.md)、[插件开发](docs/addons/dev.md)、[常见问题](docs/faq.md)、[addons/README.md](addons/README.md)），其中三处行号引用随模板改动由 17-101 改为 61-102。**后台实测（同日补）**：登录后台依次打开 aiassistant（88 个控件）、aicustomer、source（1 个键值表）三个插件设置页，均无 PHP 警告、提交名统一 `row[键名]`；另建临时插件走默认模板逐类核对——`text` 值 `a&b "c" <d>` 单次转义、`extend` 属性原样生效、`select` / `radio` 选中项正确、`switch` 未勾选时靠隐藏域提交 `0`、勾选后提交 `1`、`array` 两行经 fieldlist 正常回填并在真实提交串里以「行内 `[0][key]` 在前、JSON 在后」的顺序送达（`parse_str` 后为字符串，`json_decode` 还原成与 `config.php` 相同的关联数组），只写 `title` / `value` 的配置项按 string 兜底，未知类型落纯文本且不参与提交；layui 的 `select` / `radio` / `switch` 均正常重建。本轮只采集提交串、未真发 POST（避免写库），保存链路沿用既有 `set_addons_config()`；临时插件 `zzcfgdemo` 未安装入库，`ymwl_addon` 零行，验证后目录已删。**未做**：生产环境（非本机 dev）上的保存回归。 |
| 2026-11-29 | **后台表单左侧标签与右侧输入框补齐等高**（改 `public/static/admin/css/public.css` 一处，并单文件重压 `public.min.css`，无 PHP / 表结构变更）。**为什么**：layui 原 `.layui-form-pane .layui-form-label` 靠 1px 边框把高度凑到 38px，覆盖规则去掉边框、改为 `height:auto` 后标签只剩 36px（20px 行高 + 上下 8px 内边距），比右侧 38px 输入框矮 2px，灰底标签块与输入框上下对不齐。**怎么改**：给它加 `min-height:38px`，上下内边距 8px → 9px（9 + 20 + 9 = 38），文字仍与输入框垂直居中，长标签仍按 `white-space:wrap` 换行撑高；窄屏（≤768px）标签移到控件上方时用 `min-height:0` 复位，不会多出空白。**验证**：浏览器实测维修设备「添加」弹窗，前 6 行输入 / 下拉的标签与控件高度同为 38px，上、下边缘差值均为 0；开发模式直接引 `public.css`，生产用的 `public.min.css` 已用 csso 单文件重压。**同轮补记**：订正手册里「内页布局固定引 `public.min.css`」的过时说法（本章「产物重压」+ [压缩构建](docs/fhx/build.md) 2.1 + [常见问题](docs/faq.md) 3.1）；[layout/default.html](app/admin/view/layout/default.html) 实际已自 2026-11-26 起按 `is_dev_mode()` 分流。 |
| 2026-11-28 | **列表也不再多出一列冗余名称（解决上一条的「尚存重复」，以本条为准）**（改 `app/admin/command/Curd/BuildCurd.php` 的 `renderJs()` 一处，无表结构变更）。**为什么**：上一条只去掉了表单里的「客户名称」，列表里「客户」（已靠 `templet` 显示名称）与「客户名称」仍并排两列，同一信息看两遍。**怎么改**：列定义循环开头加一条规则——设了 `syncFrom`（即被识别为外键冗余名称列）的字段直接跳过，不再生成列；`partner_name`、`owner_name`、`contact_name` 这类手工业务字段不受影响。**验证**：`php -l` 通过；重新生成 7 张表（各自备份于 `runtime/backup/changes/20261128231500` ~ `...231501`），逐页查看 JS 列定义：crm 三张只剩 `customer_id`（带 templet），erp 四张只剩 `supplier_id` / `warehouse_id` / `goods_id`，退货单的 `partner_name` 保留；7 个 JS `node --check` 通过。**代价**：关联行被删、名称查不到时，该列会回落显示数字 ID（以前可以由名称列兜底）。 |
| 2026-11-28 | **关联表单里的冗余名称栏去掉（订正同日上一条，以本条为准）**（改 `app/admin/command/Curd/BuildCurd.php` 两处注释 + `templates/view/module/sync.code`，无表结构变更）。**为什么**：弹窗选择框选中后就显示客户名称，下面再跟一栏只读的「客户名称」，同一信息在一屏里出现两次、白占一行。**怎么改**：`xxx_name` 冗余列不再生成可见的 form-item，改为 `<input type="hidden">`；仍保留 `data-sync-field` 回填与提交，数据库列、列表列、导出都不变。**验证**：`php -l` 通过；经「生成页面」重新生成 7 张表（各自备份），`customer_name / goods_name / warehouse_name / supplier_name` 全部只剩隐藏域，页面上不再有对应可见行；提交链路依赖 layui 收集 hidden，与既有 `switch.code`（hidden 0 + checkbox 1）同一写法。**未做**：本轮浏览器实测未执行（后台登录态过期）。**尚存重复**：列表里 `xxx_id` 列（已显示名称）与 `xxx_name` 列仍并排两列，是否一并隐藏留待确认。 |
| 2026-11-28 | **CURD 生成的外键字段不再只是手输 ID**（改 `app/admin/command/Curd/BuildCurd.php`、`templates/controller/controller.code`、`templates/view/module/relation.code`、新增 `sync.code`、`public/static/plugs/easy-admin/easy-admin.js` 及其 min 产物、`app/service/modeling/SchemaBuilder.php`、`app/mcp/CreateTableTool.php`、`ModelingService::visualChecks`，无表结构变更）。**为什么**：`crm_contact.customer_id` 这类外键在表单里只能手输 ID，列表列也显示数字，用户根本记不住；旧做法要人工给控制器补 `selectList` 才行。**怎么改**：生成器新增关联识别——列注释 `[join_table:表,foreign_key:显示列]` 优先，否则按字段名 `xxx_id` 在全库唯一命中（多命中时取与本表同命名空间前缀的那张，如 `addon_erp_`）；命中且被关联表已有后台列表页时，add/edit 生成 `data-toggle="tableSelect"` 弹窗选表格，编辑页由覆盖的 `edit()` 回显名称，列表列用 `templet` 读 `{字段}_text`，`index()` 里 `relationListText()` 一次批量查；主表存在冗余 `xxx_name` 列时自动只读，`easy-admin.js` 的 tableSelect 增加 `data-sync-field` 选中即回填（已用 uglifyjs 重压 min）。`SchemaBuilder` 建表时把 `join_table`/`join_field` 写进列注释，AI 快搭建表/生成页面工具的说明同步补上。**验证**：`php -l` 通过；经「生成页面」正式通道（带备份）重新生成 crm 3 张 + erp 4 张表，生成结果体检 checks 为空，外键均变弹窗选择、edit 回显 `_text`、列表 JS 带 `templet`。**影响**：关联表还没有后台列表页时该列保持文本框并由体检提示；以前手工改过的同名页面重新生成会覆盖，可在后台「变更记录」还原。手册见 [CURD 关联字段](docs/curd/command.md#relation-field)。 |
| 2026-11-26 | **模型管理新增 / 编辑表单补齐前端必填**（改 `app/admin/view/system/models/add.html`、`edit.html`，无表结构变更）。**为什么**：模型名、表名、排序三个 `label` 早带 `required` 红星，输入框却没有任何 `lay-verify`，留空只等服务端 `app/admin/controller/system/Models.php` 的 `$rule`（`table` / `name` 为 `require`）打回，红星形同虚设。**怎么改**：两页的模型名、表名 input 加 `lay-verify="required"`，排序加 `lay-verify="required|number"`，`lay-reqtext` 与占位文案沿用现有翻译写法。引擎、表格类型是 `<select>`（选项天然有值），分页、状态是 switch，不属假必填，未动。**验证**：写法与项目内其他必填字段一致，由 layui 提交前统一校验；本轮未单独做浏览器留空实测。 |
| 2026-11-25 | **移除根目录交付打包脚本 `build-package.ps1` 及其文档**（删 1 个脚本文件 + 同步多份手册，无代码与表结构变更）。**为什么**：该脚本的删除清单按「剥离 AI 与开发工具」写死，与保留 AI 助手能力的发布目标冲突，直接复用会产出「插件能装、功能全废」的残缺包；不再维护后留在手册里只会误导。**怎么改**：删除脚本；`docs/fhx/build.md` 删「交付打包」整节并改名「压缩构建」，后续章节顺延（三=version.php、四=build.php、五=检查清单）；WIKI 删该章与目录第 9 项、后续编号顺延；`docs/faq.md` 第 6.5 节、`docs/fhx/ai-mcp.md` 的交付摘除段、`docs/fhx/es5.md` 的 `.tmp_verify` 旁证、`docs/intro/about.md` 能力清单行、`docs/走向市场` 第 9 条一并删除；其余文档链接文字改为「压缩构建」。**验证**：`php think doc:check` 硬错误 0，链接与锚点全部可解析。**同日（用户问到「删一个文件为什么要动一堆文档」）**：[AGENTS.md](AGENTS.md) 第 3.2 节新增「文档牵连面分级」，判据是「读者照着这行字去找会不会找不到或找错」——**必改**（链接报错、正文在教人跑已不存在的东西、章节顺延导致「见第 X 节」指错、对外承诺了已不存在的能力、旧称呼里包着已不存在的部分）、**可省**（称呼不同但指向的东西都在：同一件事两处叫法不同、引用没写全书名、旁证句少了路径前缀）、**源头约束**（某个脚本或命令当下的具体清单不往别的章节塞引用）。**依据**：本次删脚本连带改了 17 个文件；其中 9 处的链接文字是「压缩构建与交付打包」，旧名里包着刚删掉的「交付打包」，读者点进去会以为漏了一节，按分级属必改而非「用词统一」（初稿曾误判为可省，同日订正）。 |
| 2026-11-22 | **后台换现代主题并补手机端可用性**（改 2 个模板 + 新增 1 个脚本 + 追加 1 份样式，无表结构变更、无 PHP 逻辑变更）。**为什么**：后台是 layui + layuimini 的出厂外观，方角、灰边框、紧凑行高，企业客户第一眼觉得“十年前的系统”；更要命的是手机上表格横向拖、按钮只有 20 多像素高，业务员现场点不准、点错一次要回电脑重改。**怎么改**：① `public/static/admin/css/public.css` 末尾追加「现代主题覆盖层」（BEGIN/END 注释夹住，删掉即回退）：页面底色 #f4f6f9、卡片圆角 10px + 双层柔和阴影、表头浅底加粗、行 hover 浅蓝、按钮/输入框/下拉面板圆角 6~8px、聚焦主色光晕、弹层标题圆角、侧边栏改板岩色、选中项整行铺色；覆盖规则统一加 `body` 前缀压过 `themes/default.css` 的 `!important`（因为 public.min.css 在页面里先加载）。② 新增 `≤768px` 与 `≤480px` 两档：表单标签移到控件上方、输入框放大到 42px、`.layui-inline` 与 `.between` 拆成整行、表格字号与内边距压缩、编辑弹层铺满全屏（`:not` 排除表格内 xs 按钮，避免撑破行高）。③ 新增 `public/static/admin/js/ie-notice.js`（ES5，`documentMode` 判定）并在两个布局模板引入，IE 用户不再看到无提示的白屏。④ 登录页曾试改圆角 + 毛玻璃卡片，用户看后要求保持原样，已回退（该模板现为原始样式，也未引入 IE 提示）。**为什么不做 IE 兼容**：`layui.min.js` 实测含 29 处箭头函数，IE 内核解析即报错，后台在 IE 里本来就打不开，写降级代码没有收益；口径见 [ES5 / IE8 语法红线](docs/fhx/es5.md)。**验证**：`csso` 压缩源文件退出码 0（语法合法），产物由 8.1KB 增至 14.3KB 且新规则串（`1f2a37`、`max-width:768px`、`layui-layer-iframe`）可检出；IE 提示在 Edge 下不出现；模板编译缓存已重新生成、`ie-notice.js` 引用路径正确；全仓确认 `public.min.css` 只被两个后台布局引用，前台页面零影响。**未做（待人工）**：登录态内的列表/表单/弹层回归、真机窄屏验收需登录账号，尚未执行；手机端列表卡片化已按用户意见开工（见本条末尾 ⑦）。**同日按用户看图反馈回修（以本条为准）**：① 左侧菜单选中项不再做圆角胶囊，`dd` 与 `a` 同色 `#1878cf`、圆角与外边距归零，底色顶到菜单两边；② 按钮文字看着偏下——实测中文字形墨迹在 22px 按钮里距顶 7px、距底 4px，遂把行高按“高度 − 4px”写（后续 xs 实测 5px/6px、sm 桌面 10px/9px）；③ 输入框与“上传”按钮之间的白缝，根因是上传按钮 `position:absolute` 压在输入框上且两边各带圆角，改为 `.layuimini-upload` 用 flex 同一行等高铺排（输入框右侧直角、按钮左移 1px 盖住右边线、手机跟随 42px）；④ 顺手补上 `.admin-main` 页面的表格 / 按钮 / 表单与手机端规则（账号管理、建模等页面此前拿不到主题）；⑤ 发现 `layer.config({skin:'layui-layer-easy'})` 在 `easy-admin.js` 里是注释掉的，弹层根本没有该类，上一版挂在这类名下的弹层按钮规则全部未生效，已改挂 `.layui-layer`（标题那条仍是死规则，已在正文标注）。验证：`csso` 退出码 0（产物 16.2KB）；真机宽度实测——1280 下 xs 按钮墨迹 5/6px、sm 10/9px，690 下上传行输入框与按钮均 42px、接缝 −1px（相互盖 1px）无横向溢出，1280 下列宽 200 的侧边栏选中项宽度也是 200、圆角 0、外边距 0；360 宽下上传行仍等高无缝、`scrollWidth == clientWidth`。**同日晚间（用户点名两项）**：⑥ 登录页单独补 `ie-notice.js`（只加一行脚本，样式保持原样），IE 提示覆盖三处 `<head>`；⑦ 手机端列表卡片化落地——新增 [table-card.js](public/static/admin/js/table-card.js)（ES5，按 `data-key` 把中文表头写进 `td` 的 `data-label`，窄屏才执行，给空单元格打 `data-empty`），`public.css` 窄屏段新增卡片规则（隐表头与固定列副本、`tr` 改卡片、`td` 改「标签 + 值」两列、标签超长截断），`layout/default.html` 引入脚本。**验证**：账号管理 / 登录日志两页实测——690 宽卡片 627px、360 宽 297px，两者 `scrollWidth == clientWidth`（无横向滚动），空字段（真实姓名 / 联系邮箱 / 联系电话 / 联系微信）自动隐掉，勾选框贴卡片右侧且可点，「删除」按钮 36×22 在卡内；1280 宽对照页表头 `block`、行 `table-row`、行高 39/41px、`td` 无 `data-label`，桌面零回归。**范围外发现（未改）**：crm 客户管理页（`/admin.php/crm.customer/index.html`）的 `.layui-table-box` 带 inline `display:none`，1280 宽也一样，表格在任何宽度都出不来；同宽对照「登录日志」页正常（`block`），说明与本主题改动无关，属插件页自身问题，留待单独确认。**同日再回修（用户看完卡片说「还没有客户列表那种卡片好看」）**：⑧ 窄屏卡片改成「名片」排法——每行挑一格当标题（左侧 34px 首字方块 + 16px 加粗，跳过自增 ID / 时间 / 带控件的格子），其余每格一行「字段名：值」，标签不再定宽 68px（长表头不再截成省略号），勾选框浮右上角，操作按钮沉底右对齐并加浅分隔线，自增 ID 不占行；[table-card.js](public/static/admin/js/table-card.js) 增加 `decorate()` 与「表头冒号后选项说明」的裁剪（「客户来源：1电话 2微信 3上门」→「客户来源」）。⑨ **样式指纹改成带文件修改时间**（两处模板 `?v={$config.VERSION}` → `?v={$config.VERSION}-{:filemtime(...)}`）：此前 `APP_DEBUG=0` 时版本号恒为 `0.0.2`，重压产物后地址不变、浏览器一直用旧样式，用户看到的还是上一版，只能靠 Ctrl+F5。**验证**：360 宽卡片 297px、`scrollWidth == clientWidth`，勾选框距顶 13 / 距右 15，标题取中文字段值首字；690 宽卡片 627px、11 行无横向溢出；1280 宽表头 `block`、行 `table-row`、行高 44px、`data-card-*` 标记 0 个。**订正上条的范围外发现**：crm 客户管理页「表格出不来」是误判——`ea.booksTemplet()` 在 `ea.checkMobile()` 为真时故意 `hide()` 掉 `.layui-table-box`、换成 `.book-box` 卡片；`checkMobile()` 用 `window.screen.width < 600` 判定，自动化环境 `screen.width = 0` 走进了手机分支，页面本身没有缺陷。**同日修窄屏弹层被压成一条**：⑩ `public.css` 窄屏段的 iframe 弹层改为 flex 铺满（`.layui-layer` 纵向 flex + 内容区 `flex:1 1 auto;min-height:0` + layer `box-sizing:border-box`）。根因是原来只写了 `iframe{height:100%!important}`，而 `.layui-layer-content` 高度是 auto，百分比解析不出来，iframe 掉回浏览器默认的 150px，弹层里只剩顶上一条、右边还多一条滚动条。**验证**：690 / 360 两档实测 layer 690×700 与 360×700，内容区与 iframe 均 649px，弹层内页 `scrollWidth == clientWidth`，输入框 645 / 315 与 `.layui-input-block` 同宽铺满；1280 档 layer 仍按自己的像素高度走、`display:block`（flex 未生效）、iframe 749px 铺满，桌面未受影响。**同日修列表页脚「到第 N 页」输入框被撑高**：⑪ 窄屏段把 `.layui-input` 一律放大到 42px，页脚的跳页输入框跟着变成 42px，而左右页码、按钮仍是 26px，看着像插进去一根长条。`public.css` 窄屏段补一条例外（`.layui-laypage input` 高与行高 26px、字号跟随父级、左右内边距 3px），只作用于分页框，表单输入框仍为 42px。**验证**：登录日志页（视口 705，命中 `≤768px` 分支）实测跳页框 26×40，左右 `a` / `button` / `span` 均为 26px、字号同为 12px；`csso` 重压 `public.min.css`（19801 → 20011 字节）并确认产物含新规则（后台加载的是 min 产物）。**同日修 tableSelect 弹窗表格行高被拉满**：⑫ 批次页选商品的弹窗只有 2 行数据时每行高约 100px。根因是 `public.css` 的 `.layui-table-body table{height:100%}`（原本让表格铺满容器、配合固定列对齐）在弹窗固定 315px 的容器里把两行均分了整个高度；列表页每页 15 行内容本身就撑满，所以一直没暴露。只加一条 `.tableSelect .layui-table-body table{height:auto}` 限定在弹窗内，不动全局规则（全局改会让固定列与主表行高不一致）。`csso` 重压 `public.min.css`（20011 → 20060 字节），产物含 `.tableSelect .layui-table-body table{height:auto}`；样式地址带文件修改时间，刷新即生效。**未做**：浏览器实测，由用户刷新确认。**同日修手机端弹窗选表格划不动**：⑬ 批次页选商品弹窗在手机上卡片化后内容一路往下长，超出屏幕部分划不到、分页条也点不到。根因是窄屏卡片化规则把 `.layui-table-main` 改成 `height:auto;overflow:visible`（本意是让列表页整页滚动），选商品弹窗里的表格也被这套规则命中；而弹窗本身是绝对定位、无高度上限，卡片撑多少它就长多少。`public.css` 窄屏段新增 `body .tableSelect`：改为 `position:fixed` + 贴底 + `max-height:72vh` + 内部 `overflow-y:auto`，搜索栏与分页条用 `position:sticky` 吸在上下两端；同时用 `margin:0` / `transform:none` 抵消 layui 入场动画的 15px 位移与自带 5px 外边距（这两项会把底边顶出视口、裁掉分页条）。**验证**：705×744 实测弹窗 `position:fixed`、`top 227 / bottom 744` 与视口底边齐平、`max-height 535.68`；临时把表格内容撑高模拟 10 条后 `scrollHeight 1716 > clientHeight 546`、`scrollTop` 设 400 实际生效，滚动后分页条仍钉在底部（`position:sticky`，bottom 743）。桌面端不受影响（规则全在 `≤768px` 媒体查询内）。**未修（仅报告）**：卡片里单选圈没有像勾选框那样浮到右上角——`table-card.js` 只识别 `.layui-form-checkbox`，没识别 `.layui-form-radio`，圈落在字段行中间，不阻断选择但不够显眼。**同日把「弹窗选表格」做成声明式组件**：⑭ 批次页选商品的初始化写在 `batchnum.js` 里六十行，别的页面要用（`Uncode` / `Uncodelog` 的商品下拉）只能整段复制。改在宿主框架层加一个 `data-toggle="tableSelect"`：`easy-admin.js` 新增 `admin.api.tableSelect()`（`api.tableSelect:2514-2606`），接进 `ea.listen()` 调用链（`listen:1454` 后加两行），模板只写一个只读 input + `data-*`。**属性**：`data-source`（必填，过 `admin.url()`）、`data-field`、`data-primary-key`、`data-value-text`、`data-cols="字段:标题\|字段:标题"`、`data-field-label`、`data-search-field`、`data-search-placeholder`、`data-limit`。**赋值与渲染**：把原 input 的 `name` 摘到同名隐藏域（提交主键）、可见框 `readonly` 只显示文本；回显靠 `value="主键"` + `data-value-text="名称"`；选一行后隐藏域 `.val(主键).trigger('change')`；内置 `response:{statusCode:1}` 对齐后端 `code=1`；已初始化元素带 `data-ts-ready` 防重复；RequireJS 加载 `layui.define` 模块拿不到导出，补了 `layui.tableSelect` 兜底。**文件**：`easy-admin.js`、`easy-admin.min.js`（uglifyjs 单文件重压 57426 → 59213 字节，四个特征串全部命中）、`batchnum/add.html` 与 `edit.html`（各 1 行声明，编辑页保留「已有溯源码不允许换商品」的只读分支）、`batchnum.js`（删 `renderGoodsPicker` 及两处调用，208 → 149 行）。**验证**（705×744 窄屏、已登录）：初始化 `data-ts-ready=1`、`name` 已摘、`readonly`、隐藏域生成；弹层 `position:fixed`、`top 227`、搜索列 `name`、列 `0,name,code,spec,company_name`；选中回填 `inputVal=沃满囤有机胚芽大米5kg[演示数据]` / `hiddenVal=2`；搜索「白酒」→ 1 行；表单序列化 `source_goods_id=2` 且可见框不参与提交；注入模拟元素重跑 `ea.api.tableSelect()` 验证 `data-value-text` 回显；必填拦截时 URL 未变、输入框标红、提示「请选择所属商品」。桌面端未受影响（弹窗样式规则全在 `≤768px` 媒体查询内）。**文档**：[docs/frontend/select.md](docs/frontend/select.md) 新增第四节（原四/五顺延为五/六）、本文件新第十节与两张速查表、[addons/source/README.md](addons/source/README.md) 与 CHANGELOG 第二十八节；插入章节使原十～十四顺延为十一～十五，[docs/fhx/es5.md](docs/fhx/es5.md)（5 处）与 [docs/faq.md](docs/faq.md)（1 处）对 IE8 节的「第十四节」引用同步改为「第十五节」，`php think doc:check` 硬错误 0。**同日补上卡片里的单选圈**：⑮ 上一节末尾“未修（仅报告）”的单选圈不浮右上角已修。`table-card.js` 只认 `.layui-form-checkbox`，补判 `.layui-form-radio` 同格打 `data-card-check`；真机点击时又暴露出两个只看外观发现不了的问题，一并处理：① 标题格里的 `.layui-table-cell` 是 `position:relative`，会盖住绝对定位的勾选格（`elementsFromPoint` 顶层实际是 name 格），给 `[data-card-check]` 加 `z-index:2`；② layui 自带 `.layui-table-view .layui-form-radio{line-height:0}`，圈只剩一个没有高度的字形、点不中，卡片里给回 `height/line-height:20px` + 6px 负外边距，可点范围 26×32；③ 标题格加 `padding-right:34px!important`（通用卡片规则把所有格子 padding 写成 `0!important`，必须同权重）避免长标题钻到圈下面。`csso` 重压 `public.min.css`（20537 → 20765 字节）。**验证**（视口 705）：批次页弹窗首行圈在 `left 615 / top 349`（卡片 `19~656 × 340~509`），`elementFromPoint` 命中 `I.layui-icon-circle`；点圈后 `.layui-form-radioed` 生效，再点「选择」回填 `visible=黔山驿酱香型白酒53度500ml[演示数据]` / `hiddenVal=1` 且弹窗关闭；登录日志页勾选框仍在右上（`633,100`，18×18），`elementFromPoint` 命中 `I.layui-icon-ok`、点击后 `layui-form-checked` 生效，标题格 `padding-right=34px`。桌面端不受影响（全部规则在 `≤768px` 媒体查询内）。 |
| 2026-11-21 | **生成页面标题不再带字段登记串**（改 `app/admin/command/Curd/BuildCurd.php` 一处，无表结构变更）。**为什么**：后台「字段管理」保存字段时会把 `[list:1,edit:1,search:1,total:0,sort:100,export:0,default:0]` 拼进列注释，而 `buildColum()` 只剥 `{控件}` 与 `(选项)`，方括号原样留在标题里，生成出来的表单标签、输入框提示、列表列标题、搜索提示全带着这串开关；注释里若带单引号还会截断生成脚本。**怎么改**：`buildColum()` 在处理完 `{}` 与 `()` 之后，再取第一个 `[]` 从标题里删除（只影响标题，登记项仍由字段管理自己解析，`system_field` 读写不受影响）。**验证**：`php -l` 通过；对 `ymwl_system_field` 内存生成（不落盘），62 个标签中带 `[list:` / `[sort:` 的为 0，`是空` 仍是 layui 开关、`表单类型` 仍是下拉且选项完整。历史页面不会自动变化，重新生成后生效。 |
| 2026-11-19 | **开发模式判断收敛为一个函数 `is_dev_mode()`**（改 5 个 PHP + 1 个模板 + 4 份文档，无表结构变更）。**为什么**：同一个开关原先有三种写法（常量 `IS_DEV`、`env('APP_DEV')`、`dev_write_enabled()`），容易被理解成要改两处；常量还要求 `config/app.php` 先于 `config/mcp.php` 加载，`dev_write_enabled()` 因此被迫写 `defined('IS_DEV') ? …` 兜底。**怎么改**：`app/common/functions/system.php` 新增 `is_dev_mode()`，只读 `.env` 的 `APP_DEV`（`1`/`true`/`on` 归一化），`dev_write_enabled()` 改为直接 `return is_dev_mode()`；字段管理的高级控件筛选与模板 `is_dev` 变量改用它；模型管理「生成页面」按钮权限改由 `Models::index()` 算好 `assign('page_btn_auth')`，`system/models/index.html` 不再直读常量；清掉 `Common.php`、`ApiController.php` 里全仓零读取的 `$config.IS_DEV` 死赋值。`config/app.php:17` 的 `define('IS_DEV', …)` 属红线文件，暂留待确认后删除（删后 `is_dev_mode()` 无需再改，已直接读环境变量）。**同日追加（用户选定精简方案）**：删掉 `dev_write_enabled()` 别名，`McpToolRegistry`、`AiAgent` 与四个写服务改为直接调 `is_dev_mode()`，对外只剩一个判定函数。**验证**：5 个 PHP `php -l` 全过；改后全仓 `IS_DEV` 只剩 `config/app.php:17` 一处。 |
| 2026-11-19 | **改代码 / 生成页面改为只在开发模式可用（`APP_DEV` 总闸）**（改 7 个 PHP + 1 个模板 + `.env` + 插件配置提示 + 3 份文档，无表结构变更）。**为什么**：改源码、建表、生成后台页面这几条路原先没有总闸——唯一的开关是插件配置 `allow_code_edit`，插件卸载后读不到就回退成“允许”，生产站点只要 MCP 通道通着就能改代码。**怎么改**：新增判定函数 `dev_write_enabled()`（`app/common/functions/system.php`），只认 `.env` 的 `APP_DEV`；`McpToolRegistry` 先把 6 个写工具（改代码/建表/改表/生成 CRUD/注册菜单/清表）从清单里剔除，`AiAgent` 运行时再剔一次，四个写服务在 plan 阶段各拒一次；模型管理「生成页面」按钮按 `IS_DEV` 隐藏。**口径**：只挡“程序改自己”，后台原有的手工管理（表更新、清数据、字段管理）不受影响；MCP 工具通道与站内助手同受此闸。 |
| 2026-11-19 | **AI 助手 1.3.1 ~ 1.8.0 的历次变更已移入插件目录**：[addons/aiassistant/CHANGELOG.md](addons/aiassistant/CHANGELOG.md)（文档归属调整，无代码变更）。 |
| 2026-11-18 | **快搭「生成页面」的产出目录不再固定 `curd/`，改为与命令行 `php think curd` 同一套命名**（改 `CrudPageService.php`、`system/models/page_plan.html`，无表结构变更、无存量文件迁移）。**为什么**：旧写法把模块名写死（`$module='curd'`），业务页全部堆在 `controller/curd/`，与仓库里现有 38 个控制器的摆放方式（`system/`、`auth/`、`source/`）不一致；更实际的是插件表（`addon_source_goods`）生成的文件挂在公共名下，进不了 `addons/{name}/file_map.json`，打插件包必漏文件。**怎么改**：① 新增 `resolveNaming()`，规则抄 `BuildCurd::setTable()` + `buildViewJsUrl()`：表名第一段当控制器目录、其余拼驼峰（`system_zone_uploadfile` → `system/ZoneUploadfile.php`，地址 `system.zone_uploadfile`），单段表放根目录，模型平铺为 `model/SystemZoneUploadfile.php`；插件表按插件惯例例外落到 `controller/{插件名}/` 与 `model/{插件名}/`；② 路径会撞上手写代码（`system/ConfigGroup.php`、`auth/Rule.php`、`admin/Log.php` 等），所以新增归属闸门 `assertTargetsWritable()` + `isGeneratedFile()`：六份产出文件都埋了标记「由「模型管理 → 生成页面」生成」，没标记的一律拒绝落盘（勾了覆盖也不行），核对弹窗新增「生成过 / 手写文件」状态列；③ 弹窗提示不再拼 `module/class`，改读预先算好的 `plan.controller_path`，路径分隔符统一成 `/`。**验证**：`php -l` 通过；反射比对 10 张真表，非插件表的 `controller/model/地址` 三项与 `BuildCurd::setTable()` 输出逐个一致（`system_field`→`system/Field`、`auth_rule`→`auth/Rule`、`category`→`Category` 无点等）；`system_config_group` 命中手写 `system/ConfigGroup.php` 被识别为「手写文件」，证明反向推导的目录名与框架实际取模板/取 JS 的规则一致（该页现成可用）；生成产物写临时目录后 `php -l` 全过、归属标记可识读，临时文件已删；`php think doc:check` 硬错误 0。修途中发现并当场改掉一个拼接口误：模型平铺时 `model{{NS}}{{CLASS}}` 粘成 `modelSystemZoneUploadfile`，已改为预先拼好完整类名。 |
| 2026-11-18 | **字段登记的排序改为按数据库列序落库，倒挂常量与死代码一并清除**（改 `TablHandle.php`、`docs/fhx/fields.md`，刷 `system_field` 19 行数据；`system/Fields.php` 的 `$sort` 由用户改为 `sort ASC,id ASC`）。**为什么**：读 `system_field` 的地方一律是 `order('sort ASC,id ASC')`（字段管理页、`CrudPageService::fieldRows()`、`ThinCurd::thinFields()`），而 `TablHandle::updatetable()` 写的是按倒序读法设计的常量——`id`=9999、`name`=9000、`status`/时间列=10、`delete_time`=0、其余走库默认 100，正序读出来 `id`、`name` 全掉到末尾、`create_time` 顶在最前，字段管理页与动态表单/列表列顺序整体颠倒。**怎么改**：① 删掉四处写死值，新登记的列 `sort` 直接取它在数据库里的位置（`show full fields` 的返回顺序即列序），注释里显式带 `sort` 的按注释值不覆盖；② 已登记的列走 update 分支**不提交 `sort`**，字段管理里手工调过的序不会被表更新冲掉；③ 其余按列名补的默认（`id` 列表显示/主键/宽 80、`status` 可编辑且默认 1、时间列宽 200）原样保留；④ 现存 19 行按真实列序刷正（先 `db_backup` 备份 `ymwl_system_field`）；⑤ 删零调用死代码 `TablHandle::updatetables()`（内含同一套倒挂常量）与空壳 `updatetableField()`，反向同步只剩 `updatetable()` 一条路径；⑥ `docs/fhx/fields.md` 新增「排序口径」小节并订正两处行号链接。**验证**：`php -l` 通过（文件由 899 行降到 756 行）；建临时表 `zz_tablhandle_sort_check`（8 列，`remark` 注释带 `sort:500`）实跑首次登记→ sort 依次 1/2/3/5/6/7/8、remark=500，且 `id` 的 list/is_key/width、`status` 的 edit/default、`create_time` 的 list/width 全部保持原语义；再手改 `amount`=1.5 并用 `AFTER name` 插一列 `coupon` 后二次表更新→手工序未被冲、新列按位置落 3 排在 name 与 status 之间；自检表与其登记已删除清零，`system_zone_uploadfile` 19 行按列序排列，字段缓存已刷。**同日追加（用户点名）**：⑦ `CommentConversionField()` 不再给 `list`/`edit`/`search`/`total`/`export` 补 0——注释里没写的开关不进登记数据，插入时走列默认值（均为 0），已登记的列在表更新时保持字段管理里的原值，不再被一次同步刷回 0；注释里显式写了 `[list:1,search:0]` 的仍按注释改（注释是权威源）。⑧ `ModelHandle::createTable()` 调 `updatetable()` 多传了一个 `$database`（4 参 vs 方法 3 参），已改回 3 参；`docs/fhx/fields.md` 同步补「注释没写的开关」一行、`system/models/update_select_table.html` 的弹窗提示同步改写。**验证**：自检表 8 列（`name` 带 `[edit:1,total:1]`、`remark` 带 `[list:1,search:1]`、`status`/`create_time` 只写控件无开关），首次登记后手动把 `status` 的 list/edit 改 0、`create_time` 的 list 改 0、`amount` 的 list/search 改 1、`remark` 的 list/search 改 0，二次表更新后：`status` 仍为 0/0、`create_time` 仍 0、`amount` 仍 1/1（未被刷掉），`remark` 按注释回到 1/1（注释声明仍生效）；自检表与登记已清理，`system_field` 仍 19 行。**再追加（用户选定方案）**：⑨ 新增 `TablHandle::CommentKeyFilter()`，注释 `[...]` 解析出的键先统一改名再按白名单过滤（只有 `name`/`type`/`field_length`/`formtype`/`option`/`list`/`edit`/`search`/`total`/`export`/`sort`/`width`/`default`/`is_null`/`is_key` 能进登记，`show` 自动当 `list`，其余丢弃），修掉历史注释里的 `show`（`system_field` 无此列）把「新建表」与「表更新」整批量打断的 `fields not exists:[show]`；同时把 `[list]` 这种只写键名不写值的写法按 1 处理（原来取到 null 写库报错）。`docs/fhx/fields.md` 补一段过滤口径并订正三处行号链接（`updatetable` L91-L252、`dropMissingFields` L253-L278、`CommentKeyFilter` L34-L48）。**验证**：`ModelHandle::createTable()` 全链跑通（临时表 `zz_create_table_check`）→ 返回 true，7 列登记到位且 `name`/`sort`/`create_time`/`status` 由 `show:1` 映射成 `list=1`、`create_time` 的 `search=1`/`name` 的 `edit=1` 生效、`system_model` 行写入 `is_page=1`/`tabletype=ordinary`；纯函数再验三例：带 `status:1` 与 `join_table:...` 的注释两键均被丢弃（`join_table` 后来经用户反馈恢复，见 ⑪）、`[width:180,list]` 得到 width=180/list=1；自检表与登记已清理，`system_field` 仍 19 行。**再追加（用户要求「改成一致」）**：⑩ 控件类型与选项也按同一口径收口：`CommentConversionField()` 不再无条件写 `formtype='input'`、空注释也不再写 `option=''`，两个插入分支各补一句（注释没声明控件类型时新登记落 `input`，避免字段管理下拉显示空白）；`ModelHandle` 默认建表注释 4 处与 `app/install/data/web.sql` 24 处 `[show:` 改为 `[list:`（全仓已无 `[show:`）；本地库 `system_field` 16 列与 `system_model` 8 列的列注释也按用户确认一并统一为 `list`（先 `db_backup` 两表，再逐列 `MODIFY COLUMN`，列定义取自 `information_schema` 原样拼回，24 条 0 失败；事后拿备份里的 `CREATE TABLE` 与现状逐列对比，去掉注释后 0 处差异，列数 34/12、索引数 2/1、行数 19/1 均不变，全库已无 `[show:`）。`docs/fhx/fields.md` 提交清单与刷新范围段、「表更新」弹窗提示同步改写。**验证**：自检表 7 列（`amount` 注释无花括号、`remark` 带 `{textarea}`、`kind` 带 `{select}(a:A级,b:B级)`、`level` 带 `{select}` 无选项）首次登记后手改 `amount`=number+x:1,y:2、`remark`=editor、`level`=switch、`kind` 选项=c:C级，二次表更新后：`amount` 保持 number + 原选项、`level` 保持 switch、`remark`/`kind` 按注释回到 textarea/select + 注释里的选项（声明仍生效）；自检表与登记已清理，`system_field` 仍 19 行、`system_model` 仍 1 行。**再追加（用户要求「多余内容也清理」，连同产出方一起修）**：⑪ 新增 `TablHandle::buildColumnComment()` 统一拼列注释，「修改字段」与「新增字段」两处原先复制粘贴的拼装代码合并，只写 `{控件}`、`(选项)` 与 `[list/edit/search/total/export/sort/default]`（真的选了链接表时再追加 `join_table`/`foreign_key`），`status`（状态记录）与 `describe`（3000 字描述）不再写进注释（它们各有独立的列与编辑框，塞进注释只会拉长且有超长/转义风险）；顺带修掉 `UpdateField()` 把编辑开关写成 `$data['edit']`（未定义变量，恒为 0，开了编辑的字段会被记成 `edit:0`、下次表更新把开关刷掉）的错；`app/install/data/web.sql` 的 `join_table`、`width` 两列注释同步去掉多余键。**用户反馈后订正**：`join_table`/`foreign_key` 是联表配置，不能当多余键删——它们靠注释承担两条真实用途：手工建表/建模时在注释里写 `[join_table:ymwl_customer,foreign_key:name]`，点一次表更新即可自动登记联动下拉框；登记行被删后重加也能靠注释恢复。已把它们放回 `$commentKeyAllow` 白名单与写侧清单，`status`/`describe` 仍丢弃；写侧另外加了“只有真的选了链接表才写 `join_table`/`foreign_key`”的判断——字段表单给 `foreign_key` 预置了默认值 `name`，不判就会给普通文本字段也描上 `foreign_key:name`，又是同一种噪音。清理时从 `system_field.join_table`、`width` 两列注释里去掉的 `join_table:system_model`、`foreign_key:name` 属于列描述自己的自我引用（无读取价值），不写回。**验证**：`php -l` 通过；反射实跑 `buildColumnComment()` 五例；真表验证两条通道——手写注释 `所属客户{lselect}[list:1,edit:1,join_table:system_model,foreign_key:name]` 建表后跑 `updatetable()` → 登记行 `formtype=lselect`、`join_table=system_model`、`foreign_key=name`；`AddField`/`UpdateField` 写到列注释为 `所属客户{lselect}[list:1,edit:1,sort:100,join_table:system_model,foreign_key:title]`，同时带 `foreign_key=name` 但不选链接表的普通字段只得到 `备注{textarea}[list:1,sort:100]`（`status`/`describe` 未出现）；现网库 `system_field` 的 `formtype`（去 `status:1`）、`join_table`（去 `join_table:system_model`）、`width`（去 `foreign_key:name,status:1`）三列按用户确认 `MODIFY COLUMN` 只改注释，3 条 0 失败；事后与 `db_backup` 备份（`runtime/backup/ymwl_system_field_20261118_221617.sql`）逐列对比去掉注释后 0 处差异、列数 34、行数 19、索引 2；全库再扫 `join_table:`/`foreign_key:`/`status:`/`describe:` 0 处（`ymwl_addon` 两列方括号里的 `[0:不支持;1:支持]` 是「值:含义」选项表，不是同一套键，未动）；`docs/fhx/fields.md` 补一段写侧口径 |
| 2026-11-18 | **旧生成器 MyCurd 与其配套死代码一并清除**（删 1 个类、移走 13 个模板、改 3 个 PHP、同步 5 份文档，无表结构变更）。**为什么**：`MyCurd`（1559 行，生成整套控制器/模型/视图/JS）全仓零调用，且依赖 `system_model` 早已不存在的 `databases` 列——一旦被调用就抛「未知列」；`PublicUse` 里为它配套的 12 个方法同样零调用，其中 `Auth()` 直接 `deleteDir(root_path())`，等于一条「调用即删库」的炸弹。**怎么改**：① 删 `app/admin/model/publicuse/MyCurd.php`，`src/` 下 13 个模板移入 `runtime/backup/publicuse_src_20261118/`；② `PublicUse.php` 由 813 行瘦身到 143 行，只留 3 个有调用方的方法（`getConfigDir` / `Conversion` / `UnderlineToHump`），文件头注明删了什么、备份在哪；`getApp` / `getdir` 同日再删——它们只服务 add/edit 里早已注释掉的「所属应用」下拉，`app` 下没有任何 `install/config.json`、返回恒为空数组，控制器两处 `assign('app')` 与两个视图的注释块一并清掉；零调用的 `HerTime.php` 移入 `runtime/backup/HerTime_20261118.php`，`docs/frontend/date.md` 第八节降级为「已移出、用时取回」；③ `ModelHandle` 的 `updateTable()` / `deleteTable()` 里 5 处 `Db::connect($x['databases'])` 改 `Db::query()` 走默认连接；④ 同步 `docs/fhx/excel.md`（导出排除清单改为 `Curd.php` 运行时按表结构生成）、`docs/fhx/fields.md`、`docs/frontend/date.md`、`docs/frontend/auth.md`（示例节点换成 `update_select_table`）与 `WIKI.md` 模板规则段。**验证**：三个 PHP `php -l` 通过；应用上下文实跑 `PublicUse` 三个方法正常，`get_class_methods` 只剩 `getConfigDir,Conversion,UnderlineToHump`；`app/` 下 `databases` 只剩 3 行说明性注释。 |
| 2026-11-18 | **快搭第二档：模型管理「生成页面」+ 薄壳 add/edit + 字段核对写回**（新增 2 个类、新增 1 个模板、改 1 个控制器 + 2 个前端文件 + 1 个命令模板，无表结构变更）。**为什么**：`docs/完善快搭功能` 第二档——现在每建一张表都要么手写控制器/视图/JS，要么跑命令行生成整套静态代码；加一个字段就得重新生成或手改页面。**改了什么**：① 新增 [ThinCurd.php](app/admin/traits/ThinCurd.php)：`index/add/edit` 每次请求按 `system_field` 现算列定义与表单 HTML 再交父类，`modify()` 只把本表配置成 `switch` 的字段临时加进 `allowModifyFields`；② 新增 [CrudPageService.php](app/admin/service/CrudPageService.php)：`preview()` 出核对清单（字段三开关、6 个产出文件是否已存在、关联字段告警、父级菜单下拉），`generate()` 先查冲突（不勾覆盖就停下、什么都不写）→ 把核对结果写回 `system_field` → 写 6 个文件 → 按 href 幂等 upsert 菜单与 add/edit/delete/export/modify 五个节点 → 清权限缓存；③ [system/Models.php](app/admin/controller/system/Models.php) 新增 `page_plan()`（只读预览）与 `generate_page()`（POST 落盘）；④ 新增 [page_plan.html](app/admin/view/system/models/page_plan.html) 核对弹窗（字段表三列勾选 + 表头全选 + 产出文件新旧标记 + 菜单名/父级/覆盖开关），[index.html](app/admin/view/system/models/index.html) 补 `data-auth-page`，[models.js](public/static/admin/js/system/models.js) 行操作加「生成页面」；⑤ [BuildCurd 模板](app/admin/command/Curd/templates/controller/indexMethod.code) 的列表响应 `'code' => 0` 改为 `1`——easy-admin 统一按 1 判成功，生成出来的列表原本一律被当成失败。**验证**：三个 PHP `php -l` 通过；`preview('system_model')` 实跑输出正常（6 个目标路径、无字段配置时给出告警、31 个父级菜单选项）；用 `think\Template` 按真实变量集渲染 `page_plan.html`，循环/条件/勾选态全部正确；控制器、模型、视图、JS 四份生成产物逐份打印核对，框架路径推导（`parseClass` → `curd\CrmCustomer`、视图 `view/curd/{表名}/`、JS `admin/js/curd/{表名}.js`）与 `Common::viewInit()`、`App::getTemplateFile()` 的实际规则一致。**未做（待确认）**：① 未在真库实跑全链路（要建测试表 + 写 `auth_rule`，属两段式写操作）；② 本机库里 `ymwl_system_model` 与 `ymwl_system_field` 都是 0 行、两侧均无历史数据；③ 「模型管理」页在 `auth_rule` 里既没菜单也没节点，除超管外根本打不开，需补菜单 + `system.models/page_plan`、`system.models/generate_page` 两个节点；④ `ModelHandle::createTable()` 建表后按 `where('databases', …)` 更新 `system_model`，而该表无此列（实测 `1054 Unknown column`），建表必报错、属阻断缺陷；⑤ `app/admin/model/publicuse/MyCurd.php` 零调用，删或移出待定（已删，见本表首行）。 |
| 2026-11-18 | **模型管理收尾清理 + AI 文档路径订正**（改 `system/Models.php`、`system/models/add.html`、`system/models/index.html`、`docs/fhx/ai-mcp.md`）。**为什么**：`system_model` 表没有 `databases` 列，但代码里有四处按它取连接或查询（清除表数据、删除表后刷字段缓存、新建表表单的「所属数据库」下拉、「全表更新」方法），PHP 8 下每处都产生「未定义数组键」警告，逻辑上也早该退回默认连接；`update_all_table()` 开头就 `exit()`、从未执行过，留着会误导；`docs/fhx/ai-mcp.md` 四处链接指向 `addons/aiassistant/app/service/ai/DbClearService.php`，而该目录自 2026-11-13 起不再保留 `app/` 镜像，文件只有宿主 `app/service/ai/` 一份。**怎么改**：清除表数据改用 `Db::query()` 走默认连接；删除表后刷字段缓存只传表名；新建表表单删掉「所属数据库」下拉与控制器的 `$databases` 赋值；删掉 `update_all_table()`（留两行注释说明去向）与 `data-auth-update` 属性；文档链接改为 `../../app/service/ai/…`，并订正「插件目录保留 app/ 镜像」的过时描述（`file_map.json` 登记的就是宿主路径）。 |
| 2026-11-18 | **模型管理入口打通：「生成页面」按钮终于点得到**（改 2 个文件 + 登记 1 个菜单节点，无表结构变更）。**为什么**：模型管理是薄壳生成器的唯一入口，但 `auth_rule` 里没有任何相关节点——后台左侧看不到，只能超管敲地址；进来后「表更新」只在开发模式（`.env` 的 `APP_DEV=1`）可见，且请求地址缺控制器前缀（实际打到 `/admin.php/get_tables`），弹窗里没有表可勾；新建表时 `ModelHandle::createTable()` 又按不存在的 `databases` 列做条件，必报「未知列」。**怎么改**：`auth_rule` 新增「模型管理」节点（id=691，pid=3 网站配置，sort=70，menustatus=1）；`system/models/index.html` 的 `data-auth-isdev` 换成 `data-auth-updatetable`，`models.js` 的 `auth: 'isdev'` 换成 `auth: 'updatetable'`，`get_tables` 请求补上 `system.models/` 前缀；`createTable()` 去掉 `databases` 条件，`is_page` 未提交按 0 处理。 |
| 2026-11-18 | **MCP 工具清单改为「插件申报 + 注册器装配」**（新增 `app/mcp/McpToolRegistry.php`；`config/mcp.php` 的 `custom_tools` / `in_site_tools` 改调注册器；新增 `addons/aiassistant/mcp_tools.php` 申报单；`DbClearTool` / `DbClearService` / `ModelingAgent` 随插件搬入 `addons/aiassistant/app/`；同步 `addons/README.md`、`docs/fhx/ai-mcp.md`、`docs/intro/architecture.md`）。**为什么**：原先 `config/mcp.php` 写死插件类名，插件一卸载宿主配置仍登记着，工具项残留；若再删文件，`class_exists` 会 include 不存在的路径产生告警。现在注册器只登记 `info.json` 里 `install=1` 且类文件真实存在的插件申报，装机/卸机自动增减，宿主配置无需回改；装/卸后 MCP 客户端重连一次刷新清单。**补记（2026-11-19，以本条为准）**：句中「随插件搬入 `addons/aiassistant/app/`」是当时的做法；2026-11-13 起本仓库不再保留插件目录的 `app/`、`public/` 镜像，代码只在宿主一份，现行口径见 [addons/README.md](addons/README.md)。 |
| 2026-11-18 | **后台改表结构后只刷新该表字段缓存**（改 2 个 PHP + 6 份文档，无表结构变更）。**为什么**：原先「字段管理」新增字段直接 `Cache::clear()` 整池清（连带把权限与系统配置缓存一起清掉），删除字段/改列名却清的是一个人为不存在的 `{表}_fields` 键——删列后仍按旧列名拼 SQL。现在 `app/common/functions/cache.php` 新增 `clear_table_fields_cache($table)`，用 `getSchemaInfo($表, true)` 回源刷新并覆盖同一条缓存键；新增/编辑/删除三个分支统一调用。手动改库仍需「清除缓存」一次。 |
| 2026-11-18（补记） | **模型管理与字段操作补漏**（改 `system/Models.php`、`system/Fields.php`）。① `Fields::delete()` 原来先 `ALTER TABLE ... DROP COLUMN` 再判 `issystem`，批量里混入系统字段会真删列且 DDL 不可回滚，现改为先全量校验再执行；②「模型管理」的编辑表（改表名/引擎/注释）、选择表更新、单表更新三处改完表结构后补调 `clear_table_fields_cache()`，其中「选择表更新」原来把 `success` 写在 `foreach` 内，多选只会处理第一张表，现将校验前置、提示移出循环；③ `Fields::modify()` 里的 `cache($row['table'].'_fields',null)` 死键删除；④「选择表更新」原先把前端传来的含前缀表名直接传给 `TablHandle::updatetable()`，内部再拼一次前缀变成 `ymwl_ymwl_xxx`，查表必失败——该入口此前完全用不了，现改为先剥前缀、整体校验后再逐张执行；⑤ 新建表、删除表也各清一次——建表走回源刷新（覆盖重建同名表的旧键），删表时表已不存在，改为新增的 `forget_table_fields_cache()` 按框架同规则删键。以上以本条为准。 |
| 2026-11-17 | **宣传口径收口：摘掉未使用的微信库与图片处理库、清掉假配置**（改 1 个依赖 + 1 个出厂 SQL + 4 份文档，无表结构变更）。**为什么**：「走向市场」第 10 条——出厂数据带 17 条短信配置（`sms_appkey='123456789'`、`sms_pwd='访问密码 080e'`、产品码 `BLZX`），后台无入口、代码零引用；邮件配置页的发件人名称是 `八零在线`、端口写错成 `4651`、账号密码是 `11` / `22`，客户照默认值填完一定发不出去；`composer.json` 里的 `zoujingli/wechat-developer` 与 `intervention/image` 在宿主与插件里零调用，手册却把公众号、图片处理写成能力。**改了什么**：① [web.sql](app/install/data/web.sql) 488 → 473 行：删 `ymwl_config` 的 17 条 `sms` 组配置，`smtp` 组把 `email_id` 改 `符号象快搭`、`test_eamil_info` 改中性文案、`smtp_port` 4651→465、`smtp_user` / `smtp_pwd` / `test_eamil` 清空；② `composer remove zoujingli/wechat-developer intervention/image`（连带 `intervention/gif`，共 3 个包卸载，`vendor/`、`composer.lock` 与 autoload 一并更新）；③ [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md) 升 v1.2，MIT 清单删掉这三项，并补一句「不在清单内的能力」；④ [about.md:32](docs/intro/about.md#L32) 依赖表订正为「微信 / 短信 / 支付 / 图片处理均不内置」；⑤ 新增本章「数据库备份」一节，[install.md:95](docs/intro/install.md#L95) 的备份行改按宝塔 / phpMyAdmin / 命令行导出讲。**验证**：`composer validate` 通过（只剩原有 3 条风格警告）、`composer why` 两包均「Could not find package」、`vendor/services.php` 仍注册 `think8addons` 与 `think8mcp`、`php think list` 正常列出 `curd` / `min` / `auth:check` / `doc:check` / `mcp:*`；出厂 SQL 行数与配置项计数核对（`sms` 命中 0、「八零在线」命中 0）；`php think doc:check` 链接 / 行号 / 锚点 0。**实测**：在临时空库 `fhx_seed_check2` 实导一遍（18 张表、`ymwl_config` 17 行、sms 组 0 条、`fixedpage=index/main`、`ymwl_admin` 1 行），验完已删库；完整安装向导流程仍待交付前在副本空库实跑。 |
| 2026-11-17 | **后台 jQuery 收成一份，删掉零引用的 1.8.1**（删 1 个静态文件 + 改 2 个模板 + 改 1 份说明，无 PHP 与数据库变更）。**为什么**：`public/static` 下原本有 4 份 jQuery——后台主框架 3.4.1（`common/foot.html`）、`auth/group/access.html` 与 `module/fieldForm.html` 在 `{include foot}` 之后又引 2.1.1（把全局 `$` 换回老版本，zTree 与 `admin/js/common.js` 就各挂各的）、安装向导 1.10.2（第三、四、五步）与 2.1.1（第二步）、再加一份 `jquery-1.8.1.min.js` 全仓零引用（文件名标 1.8.1、内容实为 1.8.0）。**改了什么**：① 删 `public/static/common/js/jquery-1.8.1.min.js`（约 92KB，全仓零引用）；② [access.html](app/admin/view/auth/group/access.html) 与 `fieldForm.html`（该模板已随 2026-11-30 清理删除）删掉 2.1.1 的 script 标签，直接用 foot 已加载的 3.4.1，各留一行注释说明不要再加回来；③ THIRD-PARTY-NOTICES 第二节把 jQuery 一行拆成三行，注明安装向导单独带 1.10.2 / 2.1.1 两个旧版本（都在安装期才加载，MIT，版权头完整）。**为什么不合并安装向导那份**：它是「装站那一次」才访问的独立页面，跟后台不在同一页，版本不同不会互相踩；它的 `validate.js`（2006-2011 修改版）与 `ajaxForm.js` 4.2.1 都是在 1.10.2 下调通的，升级要拿「客户能不能装上」去换 90KB，不划算；安装环境可能断网，也不能改成 CDN。**验证**：zTree 3.5.28 只用 `.bind()`，没用 jQuery 3 已删的 `.live()`／`.size()`／`$.parseJSON`／`$.browser`；AngularJS 1.6.2 官方支持 jQuery 3；在本地站点造最小测试页（加载顺序与真实页面一致：jQuery 3.4.1 → zTree core/excheck → AngularJS 1.6.2）用浏览器实测，jQuery 3.4.1、zTree 插件注册、初始化、checkAllNodes、getCheckedNodes 回读 3、setting 可写、Angular 绑定渲染全部通过，控制台无脚本错误（测试页已删）；`php think doc:check` 链接 0 / 行号 0 / 锚点 0。**未做**：安装向导的 jQuery 保持不动；这两个页面登录后的人工点验仍待做（自动化只验证了组件层，没有登录态）。 |
| 2026-11-17 | **第三方组件许可逐个核实 + 补齐许可全文**（新增 4 个许可文本 + 改 2 份说明，无代码与数据库变更）。**为什么**：[THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md) 第三节原先按「推定」写，六项没有书面依据，其中两项推定是错的；而 Font Awesome 的字体用 SIL OFL 1.1、DragSort 用 MS-PL，这两个许可都明确要求随包附许可全文，缺了就是实质不合规。**核实结果**（依据上游许可文件，2026-11-17）：WebUploader 0.1.8 是 **BSD-3-Clause**（原文写作 MIT，已更正；版权行 `Copyright (c) 2014, FEX@Baidu Inc.`，依据 `https://github.com/fex-team/webuploader/blob/master/LICENSE`）；qrcode.js MIT（`(c) 2012 davidshimjs`）；UEditor MIT（`(c) 2013 ueditor`）；jQuery List DragSort 0.5.2 是 **MS-PL**（原文写作「需核实」；包内 `bower.json` 的 license 指向 dragsort.codeplex.com，其 GitHub 镜像标记 MS-PL）；Font Awesome 4.7 字体 SIL OFL 1.1 / CSS·LESS·SCSS MIT / 文档 CC BY 3.0（依据 `fontawesome.com/v4/license/`）；city-picker MIT `© Tao Shi`（上游 `github.com/tshi0912/city-picker`，README 末行明示）。**改了什么**：① 新增 `licenses/MIT.txt`、`licenses/BSD-3-Clause-WebUploader.txt`、`licenses/MS-PL-dragsort.txt`、`licenses/OFL-1.1-FontAwesome.txt`，全文取自上游，各带版权行与包内位置说明；MS-PL 3(D)、BSD-3 第 1 条、OFL 第 2 条要求「随包附全文/保留声明」由这几个文件满足；② THIRD-PARTY-NOTICES 升 v1.1，第三节从「待确认」改为核实结果表（组件 / 许可 / 版权归属 / 包内位置 / 依据链接），并写明三处与旧推定的出入；文末「许可全文」一节改为指向 `licenses/`；③ [NOTICE](NOTICE) 那句「见第二节」改为「第二、三节 + licenses/ 目录」。**验证**：`php think doc:check` 链接 0 / 行号 0 / 锚点 0，无硬错误（许可文本为 `licenses/*.txt`，不进手册扫描范围）；`build-package.ps1` 按目录整体复制且排除清单里没有 `licenses`，会随包发出。**同类缺口已收口（2026-11-17 补）**：先查了 `public/static/js/` 那 9 个文件的真实去向——5 个在用的（jQuery 1.10.2、jQuery Form 4.2.1、jQuery Validation、particles.js、Respond.js）文件头本来就带版权行与许可指向，MIT 的「保留声明」义务已由文件自身满足，不列进清单；`jquery.min.js`、`wind.js`、`jquery.SuperSlide.2.1.3.js` 全仓零引用（含编译缓存），已删除，包也小一点；唯一缺声明的是压缩版 html5shiv（头部被压缩工具删掉），连同 UEditor 自带的 codemirror 2.2（MIT，Marijn Haverbeke）、SyntaxHighlighter（MIT，Alex Gorbatchev，内含 XRegExp 1.5.1）、UEditorSnapscreen.exe（随 UEditor 按 MIT）一并写进 THIRD-PARTY-NOTICES 第三节，`licenses/MIT.txt` 的适用组件清单同步补到 6 项。`ueditor/third-party/highcharts/` 下三个空目录保留（空目录不进 zip）。 |
| 2026-11-17 | **许可改为 Apache-2.0，图表对话框改用 ECharts**（换 1 个许可全文 + 新增 NOTICE + 改 1 个 composer 元信息 + 改 2 个 PHP + 改 5 个图表前端文件 + 删 33 个 Highcharts 文件，无表结构变更）。**为什么**：产品定位改成「框架免费开源、升级与插件另收费」，原来那份 110 行自定义协议（1 站 1 授权、禁止转售）与「免费开源」自相矛盾；同时 UEditor 图表对话框带着 Highcharts 3.0.6（商用需付费许可），是清单里唯一有真金白银风险的第三方件。**改了什么**：① [LICENSE.txt](LICENSE.txt) 换成 Apache License 2.0 官方英文全文（201 行，取自 `vendor/topthink/think-orm/LICENSE`，一字未改；`topthink/framework` 自带的那份只是中文摘要，不是全文），新增 [NOTICE](NOTICE) 承载版权归属、分发须保留声明、第三方组件归属，并写明 `addons/` 下商业插件不在 Apache-2.0 范围；② [composer.json](composer.json) 的 `license` 改 `Apache-2.0`；③ 免费用户可用：[Config.php](app/admin/controller/system/Config.php) 删掉「授权秘钥不能为空」硬校验、[Cloud.php](app/admin/controller/Cloud.php) 未授权提示改为「自动升级需要购买授权」；④ 图表：[charts.html](public/static/ueditor/dialogs/charts/charts.html) 换 `plugs/echarts/echarts.min.js`，[chart.config.js](public/static/ueditor/dialogs/charts/chart.config.js) 6 项改成 `echarts` 字段（line/lineLabel/area/bar/column/pie），[charts.js](public/static/ueditor/dialogs/charts/charts.js) 的 `renderCharts()` 整体重写（`echarts.init` + `buildChartOption()`，饼图、条形图换轴单独处理），[charts.css](public/static/ueditor/dialogs/charts/charts.css) 补容器 `height:400px`（ECharts 必须显式高度，Highcharts 原本自带 400px 默认值）；⑤ [ueditor.parse.js](public/static/ueditor/ueditor.parse.js)（前台文章展示时解析图表）同步改：`loadHighcharts()` → `loadEcharts()`（加载 `../plugs/echarts/echarts.min.js`）、`renderChart()` 改用 `echarts.init` + `buildOption()`，`analysisConfig()` 不动；⑥ 删 `ueditor/third-party/highcharts/` 下全部 33 个文件（roots 下 4 个 + adapters 6 + modules 18 + themes 5，目录本身留空）与 `plugs/art-template/test/` 的 highcharts 夹具及其引用，`ueditor.all.js` 无需改动（它只存表格与 `data-chart` 属性，渲染只发生在对话框与 parse 两处）。**验证**：相关 PHP `php -l` 通过；`ueditor.parse.js`、`charts.js`、`chart.config.js` 均过 `node --check`；全仓无 `highcharts` 引用残留（只剩第三方说明文档里的描述）；全仓检索 `proprietary`／「按站点授权」命中 0；`php think doc:check` 硬错误 0。**未做**：`composer.lock` 内容指纹因改 name 仍对不上（要消掉需 `composer update --lock`，这条属红线外的独立动作，待单独确认）；THIRD-PARTY-NOTICES 里六项随包缺许可文本的组件仍需向上游确认。 |
| 2026-11-17 | **出厂数据清洗 + 后台欢迎页**（改 1 个出厂 SQL + 3 个 PHP + 新增 1 个模板，无表结构变更）。**为什么**：交付包出厂就带开发者个人信息、真密钥、写死安装标识、6 行本地根本不存在的幽灵插件和指向已删文件的附件记录；后台固定页又指向一个客户没装的插件，客户装完第一眼就是 404。**改了什么**：① [web.sql](app/install/data/web.sql) 498 → 488 行：删 `ymwl_addon` 整条 `INSERT` 与 6 行数据（含 4 个真实插件授权编号）、删指向不存在文件的 `head.jpg` 上传记录；1 号管理员清空姓名/手机/邮箱/微信/IP/头像/记住我令牌，密码换成不可登录的占位串 `!not-initialized`（装完由向导写入客户自己的账号密码，[Index.php:442-451](app/install/controller/Index.php#L442-L451)）；`fixedpage` 改 `index/main`、`license_key` 与 `install_id` 置空（`install_id` 的说明改成「首次使用自动生成」）。**按用户要求保留**：资源地址 `http://fhy.laikephp.com/`、公告广告（微信 zrwx978）、网站图标三项不动（图标文件已确认存在于 `public/upload/attach/20260920/`）。② 新增后台欢迎页：[Index::main()](app/admin/controller/Index.php) 按 `CacheService::getAdminPermission()` 的口径过滤快捷入口（与权限判定同一个缓存源，点进去不会被拦），并汇总运行环境（PHP / MySQL / ThinkPHP / 上传上限）；模板 [main.html](app/admin/view/index/main.html) 为横幅（左欢迎语 + 右广告位）+ 公告条（取 `system_config.notice`，后台原来没有任何页面消费它）+ 常用功能卡片 + 运行环境一行，样式内联（本项目既有做法，无需 `{literal}`）；`index/main` 本就在 [Common.php](app/admin/controller/Common.php#L38-L40) 的公共动作白名单里，非超管也能进。③ [Ajax.php:61-65](app/admin/controller/Ajax.php#L61-L65) 加兜底：固定页指向的节点不存在时回退到欢迎页，插件卸载或出厂包没预置插件都不会再出现登录即 404；④ [LicenseService::getInstallId()](app/admin/service/LicenseService.php) 由「取不到就 insert」改成「有行就回写、无行才 insert」——出厂值置空后原写法会插出重复配置行。**验证**：三个 PHP `php -l` 通过；出厂 SQL 在临时空库 `fhx_seed_check` 实跑后核对：18 张表、`fixedpage=index/main`、`license_key` 空、`install_id` 空且仅 1 行、管理员无隐私字段、插件表 0 行、上传记录 1 行（验完已删库，临时脚本与备份均已删）；欢迎页模板用 `think\Template` 按真实变量集渲染两种场景（有公告+有入口 / 无公告+无入口），循环、条件与占位符全部正常；浏览器实测 `https://fhx.laikephp.com/admin.php` 正常跳登录页（本机站点入口是 `admin.php`，`/admin/…` 这类路径在 Web 服务器层就是 404，与程序无关）。**未做**：登录态下的欢迎页尚未人工看一眼，目前真实开发库的 `fixedpage` 仍是 `dchaxun.writeoff/index`（靠兜底回退，可在登录后验证这条路径）。 |
| 2026-11-17 | **安装向导加固：自检如实、覆盖安装先拦、装坏能重来**（改 2 个 PHP + 4 个模板 + 3 份文档，无表结构变更）。**为什么**：「走向市场」第 7 条——自检还在查 PHP 5.6 时代的项、不查 zip/openssl；整份出厂 SQL 一次 `exec` 却不核对；安装锁到第 5 步才建，中途失败二次进入无保护；覆盖检测查的 `{前缀}admin_menu` 出厂 SQL 里根本没有。**改了什么**：① [Index.php](app/install/controller/Index.php) 的 `step2()` 重写为 `$checks[]` + `envCheck()` 两级（block 阻断 / warn 只提醒）：PHP 版本真判 8.0.2，PDO / PDO_MySQL / Curl / GD（含 FreeType）/ MBstring / fileinfo / Session / fsockopen / `.env` 可写不达标就禁用「下一步」；Zip、OpenSSL、上传上限不足 2M 只提醒，页面上写明后果。② `step3()` 从 `runtime/install_state.json` 回填上次的库地址 / 端口 / 账号 / 库名 / 前缀（密码不回填）；`step3.html` 改 AJAX 提交（出错不冲掉已填内容），覆盖安装需「勾选确认 + 再输一次库名」两项都对才放行。③ 新增 `step4run()` 与 `step4.html` 重写：`install` → `setDbConfig` → `setSite` 逐行显示结果，失败行带「重试」与「返回重新填写」。④ `install()` 保持**一次性执行**（68KB / 49 条语句毫秒级；写切句器会把引号里的分号切歪，且 `SET FOREIGN_KEY_CHECKS` 是会话级、分批跨请求会失效），执行后按 `install_expected_tables()` 的 18 张表核对，缺表判失败并报缺哪几张；表已齐直接跳过（超时 / 重复提交不重跑）。⑤ 覆盖检测改用 `install_tables_present()` 查 `information_schema`；`testDataExist()` 不再把连不上当「验证成功」；`testDbPwd()` 同时查 `VERSION()`，utf8mb4 需 ≥ 5.5.3。⑥ [common.php](app/install/common.php) 尾部新增 `install_expected_tables()` / `install_state_file|read|write|clear()`（flock + 临时文件改名，不存密码）/ `install_tables_present()` / `install_detect_host()` / `install_normalize_host()`；`web_split_sql()` 加注释说明已不参与安装。⑦ 新增 `guardInstallStage()`：`db_done` 不许回到会 `DROP TABLE` 的步骤、`app_done` 直接跳 `step5`；`step5()` 不再信 session，`touch` 安装锁失败即报错，成功后清进度文件。⑧ `setSite()` 按当前访问域名写 `.env` 的 `APP_HOST` 与 `system_config` 的 `app_host` / `domain`，并为本站生成 `APP_KEY`；表完整性检查从 try 内移出（`HttpResponseException extends \Exception`，写在 try 里会被自己的 catch 吞成「网站创建失败」）。**验证**：两个 PHP 文件 `php -l` 通过；`php think doc:check` 链接 / 行号 / 锚点均为 0（24 条易变断言提示为既有）；用临时脚本把 4 个模板按真实变量集各渲染一遍，均无未解析标签，且 step2 黄字建议、step3 回填与覆盖确认区、step5 站点地址与体检提示都出现在输出里；另用只读脚本核对 `install_tables_present()` 在本库查到 18/18 张、域名归一化误值全部返回空串、进度文件往返不落密码且坏文件容错（两个脚本均已删）。**未做**：本机是已装好的站（`config/install.lock` 在），没在活库上实装，交付前需在副本 + 空库实跑「正常安装 / 中途失败重试 / 覆盖安装拦截」三条路径。 |
| 2026-11-15 | **删除失效的旧系统设置页 `app/admin/view/system/system.html`**（删 1 个模板 + 改 2 份文档，无代码与数据库变更）。**为什么删**：它对应的动作 `System::system()` 早已不存在（[System.php](app/admin/controller/System.php) 只剩 `email`、`trySend`），访问 `system/system` 会被 [Common::_empty()](app/admin/controller/Common.php#L137-L139) 兜成「空操作」错误页，模板根本进不到渲染；`ymwl_auth_rule` 里也没有这个节点，后台「系统设置」菜单指向 `system.config/config`，由 [config.html](app/admin/view/system/config/config.html) 按 `ymwl_system_config` 表通用渲染；模板依赖的 `$system1`、`$cycleList` 全仓无任何赋值来源（模型里的 `getCycleList()` 无人调用），配套的 `public/static/admin/js/system/system.js` 也不存在。**同步改的文档**：[docs/fhx/es5.md](docs/fhx/es5.md) 第 1 章证据表去掉该模板那半条、只留 `general/profile.html`（行号 102 一并订正为磁盘实际的 103）；[docs/fhx/build.md](docs/fhx/build.md) 1.1 节 `ueditor/ueditor.all` 的「谁引用它」改为「由 easy-admin 在 `.editor` 出现时动态 require，宿主模板无直引」——删掉的正是全仓唯一直接引 `ueditor.all.min.js` 的页面。**验证**：`php think doc:check` 链接 / 行号 / 锚点均为 0。 |
| 2026-11-15 | **后台补齐跨站请求伪造校验（观察模式上线）**（新增 1 个中间件 + 1 个公共函数，改 1 个应用中间件 + 2 个控制器 + 1 个配置文件 + 3 个前端文件的请求头（含 2 个压缩产物），无表结构变更）。**为什么**：全站只有登录页校验表单令牌（[Login.php](app/admin/controller/Login.php#L33-L36)），前端 `ea.headers()` 虽已带 `X-CSRF-TOKEN`，服务端没有中间件接；直接写的 `$.post`、上传控件与富文本编辑器根本不带令牌，「管理员已登录时被外站借用身份改数据」一直是发版阻断项。**为什么不直接启用框架自带的表单令牌中间件**：`token()` 每次调用都覆盖会话值（`Request.php:1889-1897`）、`checkToken()` 校验通过即删除（`Request.php:1920`），后台多标签页与分片上传会互相把令牌踩失效；`Jump::error()` 刷新令牌后前端只回写了页面隐藏字段（`easy-admin.js:307`），请求头仍是旧值。**改了什么**：① 新增 [CsrfCheck.php](app/admin/middleware/CsrfCheck.php)，挂在 admin 应用（[middleware.php](app/admin/middleware.php)，排在 Session 之后）：只校验「已登录 + POST/PUT/DELETE/PATCH」，`login` 路径豁免，令牌取「请求头 X-CSRF-TOKEN → 表单 `__token__` → 网址参数 `token`」，与 `session('csrf_token')` 用 `hash_equals` 比对且不消费；令牌不符但 Origin/Referer 为本站时放行并记 `[csrf] same-origin-fallback` 日志（兼容第三方插件里不走 jQuery 的控件）；`config('fhx.csrf.mode')` 为 `observe` 时只记日志，`strict` 时返回 419「页面已过期，请刷新后重试」。② [security.php](app/common/functions/security.php) 新增 `csrf_token()`（会话级固定值，懒生成）。③ [Common.php](app/admin/controller/Common.php) 的 `CSRF_TOKEN` 改用它；[General.php](app/admin/controller/General.php) 改密时一并作废令牌。④ [easy-admin.js](public/static/plugs/easy-admin/easy-admin.js) 增加 `$.ajaxPrefilter` 全局补头（后台实际加载的是 `easy-admin.min.js`，已按 `php think min` 同参数重新压缩，产物 57426 字节，源与产物均为 ES5），富文本 `serverUrl` 拼 `?token=`。⑤ [layWebupload.js](public/static/plugs/webupload/layWebupload.js) 在 `uploadBeforeSend` 里给分片补 `X-CSRF-TOKEN`——WebUploader 直发不经 jQuery，`$.ajaxPrefilter` 覆盖不到（该文件同样加载 `.min` 产物，已按同参数重压为 7773 字节）；`app/admin/view/system/system.html`（该模板已于 2026-11-15 删除，见本表当日条目）与 [profile.html](app/admin/view/general/profile.html) 两处原生 `layui.upload` 的 `render()` 补 `headers`。⑥ [config/fhx.php](config/fhx.php) 新增 `csrf` 三项（`mode=observe` / `origin_fallback=true` / `log=true`）——该文件属 `config/` 红线，本次改写已获用户明确同意。**验证**：相关 PHP 文件 `php -l` 通过；两个新 min 含预期特征并通过 ES5 闸门（`cscript //E:JScript` 三步法，只报运行时缺 `define`）；`php think doc:check` 链接 0 / 行号 0 / 锚点 0。**用 `php -S 127.0.0.1:8123 -t public public/router.php` 起临时服务实测四条路径**：未登录 POST `ajax/upload` 回 `{"code":-200}`（不被误拦）；已登录无令牌 POST 回业务响应，并在 `runtime/admin/log/*_warning.log` 记 `[csrf] observed ... token=none`；带同源 Origin/Referer 的无令牌 POST 记 `[csrf] same-origin-fallback` 后放行；带正确 `X-CSRF-TOKEN` 头静默通过、不记日志。**实测当场修掉一个 `php -l` 查不出的错**：CsrfCheck 原写 `$request->session()->get(...)`，而 TP8 的 [Request::session()](vendor/topthink/framework/src/think/Request.php#L1041-L1047) 是取值方法、无参返回整个数组，已登录的写请求会 `Call to a member function get() on array` 500（未登录也会在 `needCheck()` 里先撞上），改为 `$request->session('csrf_token', '')` 与 `$request->session('admin')` 后正常。**未做（待用户操作）**：`strict` 的 419 分支本次未实测，切档前先看一段 `observed` 日志里有没有正常业务请求混进来；观察期结束后把 `csrf.mode` 改成 `strict`；登录成功后未 `session_regenerate_id()`、后台仍有写操作走 GET 不走 POST，属本次范围外只报未改。 |
| 2026-11-15 | **部门授权归位：`ymwl_auth_group` 的授权页从 `Auth` 控制器搬到 `auth/Group`，`Auth.php` 整个删除**（改 1 个 PHP + 1 个模板 + 1 个 JS + 1 个出厂数据源，有备份、无表结构变更）。**为什么**：这两个动作读写的是 `ymwl_auth_group`，却挂在 `Auth` 控制器下，视图只能叫 `view/auth/group_access.html`，与「表名 → 控制器目录 → 模板目录」对不上；搬完后 `Auth.php` 只剩两个私有守卫、没有任何公开动作，已无任何页面能进来，留着只会让下次清理再判断一遍。**改了什么**：① [auth/Group.php](app/admin/controller/auth/Group.php) 新增 `access()`（原 `groupAccess`）与 `setaccess()`（原 `groupSetaccess`），`checkRulesScope()` 随方法搬入（`checkGroupScope()` 复用类里已有的一份），补 `use think\facade\View`；② 模板改到 `app/admin/view/auth/group/access.html`，`{:url('groupSetaccess')}`→`{:url('setaccess')}`，删掉 `view/auth/group_access.html`；③ 删 `app/admin/controller/Auth.php` 与 `public/static/admin/js/auth.js`（后者上一条已收成空模块，宿主控制器没了就是纯孤儿）；④ `view/auth/group/index.html` 的按钮判断 `auth('Auth/groupAccess')` → `auth('auth.group/access')`，`js/auth/group.js` 的 `access_url` 同步，否则「授权」按钮不显示、点了打不开；⑤ `ymwl_auth_rule` 118 行 href 改 `auth.group/access`（组授权串存节点 id，权限不受影响），[web.sql](app/install/data/web.sql) 同步；⑥ `setaccess` 仍**不登记节点**（与搬前一致）：超管天然可用，非超管就算被勾了 `access` 也存不了，保持既有行为；⑦ **删类文件后必须重建 autoload**：`vendor/composer/autoload_classmap.php` / `autoload_static.php` 里还写着 `app\admin\controller\Auth` → `app/admin/controller/Auth.php`，旧 URL 一进去就是 500（`include(...Auth.php): Failed to open stream`——classmap 命中后直接 include，不会落到「控制器不存在」的 404 分支），已 `composer dump-autoload --no-scripts -o` 重建（2192 个类，两个映射文件先备份到 `runtime/backup/`），重建后旧入口与真正的死控制器一样返回 404。**踩到的坑**：`js/auth/group.js` 原本带 5 处对象尾逗号与 4 处 `class:` 裸键，IE8 系引擎直接编译失败（cscript 报 `(12,5)`、`(74,33)`、`(118,21)`，一次只报第一个；报错行是闭合括号所在行）；本批逐处清掉并把 `class` 改成 `"class"`，现整份过 JScript 5.8 闸门——不修的话这个文件一直不能通过闸门，却从未被列入实测清单。**验证**：`php -l` 通过、`group.js` 过闸门（`exit=0`，仅剩 `define` 未定义的运行时错）；`php think auth:check` 275 动作 / 95 已登记 / 168 未登记 / 0 残留（动作数 282→275：`Auth` 侧 9 个动作消失、`Group` 侧新增 2 个）；超管真机实测部门权限页 6 行、「授权」按钮地址为 `auth.group/access?id=X`、授权页 200（zTree 98 节点、组 4 已勾 10 个）、空 rules 的临时组打开时 0 勾选、保存返回 `{code:1, url:"/admin.php/auth.group/index.html"}` 且 `rules` 落库正确；临时组删净（`auth_group` 回 6 行）、组 4 的 rules 未被触碰（37 字符）、`auth_rule` 仍 97 行。**文档同步**：[docs/config/auth-ignore.md](docs/config/auth-ignore.md) 范围表两行改成 `auth.group/access` / `auth.group/setaccess`，本文件权限章节表同步订正（含把该行残留的 `ruleAdd/...` 旧方法名改成 `Rule::add/...`）。 |
| 2026-11-15 | **菜单规则归位：`ymwl_auth_rule` 的增删改查从 `Auth` 控制器搬到 `auth/Rule`**（改 2 个 PHP + 3 个模板 + 2 个 JS + 1 个出厂数据源，有备份、无表结构变更）。**为什么**：视图路径由「控制器名 + 动作名」推导，`Auth::adminRule` 只会找 `view/auth/admin_rule.html`，与表名对不上；按表名落到 `view/auth/rule/{index,add,edit}.html`。**同时修掉上一条引入的 500**：上一条把 `Auth::ruleAdd`/`ruleEdit` 里的 `new Leftnav()`、`Tree::getChildrenIds()` 当成无用代码，连 `use fhx\Leftnav;`、`use fhx\Tree;` 一起删了，「添加节点」「编辑节点」两页直接 500（`Class "app\admin\controller\Leftnav" not found`，`Auth.php:182`），`php -l` 查不出来。**改了什么**：① 新建 [auth/Rule.php](app/admin/controller/auth/Rule.php)，8 个动作改为 `index`/`add`/`edit($id = 0)`/`delete`/`order`/`state`/`tz`/`clear`，`requireSuperAdmin()` 随方法搬入；`where('id='.$id)` 改参数绑定；`myurl('adminRule')` 改 `myurl('index')`；`app/admin/controller/Auth.php` 279 → 122 行，只剩 `groupAccess`/`groupSetaccess` 两个动作与 `checkGroupScope`/`checkRulesScope` 两个守卫，删掉不再使用的 `use AuthRule`；② 模板搬到 `app/admin/view/auth/rule/{index,add,edit}.html`，`{:url('ruleAdd')}`→`{:url('add')}`、`{:url('ruleEdit')}`→`{:url('edit')}`，删掉 `auth/admin_rule.html`、`auth/rule_add.html`、`auth/rule_edit.html`；③ 新建 `public/static/admin/js/auth/rule.js`（`Controller.index`，接口全换 `auth.rule/*`，顺手清掉原文件里 `console.log(typeof layui.treeGrid.render)` 调试行），`js/auth.js` 收成空模块（`Auth` 只剩授权页、其脚本内联在模板里，留文件只为 `viewInit()` 拼出的 `admin/js/auth.js` 不 404）；④ `ymwl_auth_rule` 7 行 href 改为 `auth.rule/index|add|edit|delete|order|state|tz`（`Auth/ruleorder` 的小写写法一并统一），[web.sql](app/install/data/web.sql) 同步；`Auth/groupAccess`（118）属 `Auth` 控制器，未动。**权限面**：组授权串存的是节点 id（18/108~112/114 不变），只改 href 文本；这批动作都有超管硬拦截。**验证**：2 个 PHP `php -l` 通过；`rule.js`、`auth.js` 过 JScript 5.8 编译闸门（`exit=0`、无「编译错误」）；`php think auth:check` 282 动作 / 95 已登记 / **0 残留**（未登记 175，其中 `auth.rule/clear` 与 trait 空壳 `export`/`modify`/`selectpage` 属既有项，`clear` 与原 `Auth/clear` 同状态）；超管真机实测：列表页 200、树表 **194 行**、`rule.js` 按新路径加载、按钮链接为 `auth.Rule/add|edit`；添加页 200、父级下拉 98 项、提交地址 `auth.Rule/add`；编辑页 200、回显 href 已是 `auth.rule/index`；新建临时节点逐个实测 7 个动作——`add` 成功并返回 `/admin.php/auth.Rule/index.html`、`edit` 改父级成功、`edit` 把父级设为自己被拦（回「父级不能是当前菜单的子级和自身」，证明 `Tree::getChildrenIds` 正常）、`order`/`state`/`tz`/`delete` 全部 `code=1`；临时节点 687/688 删净，节点表回 97 行；`Auth/groupAccess?id=4` 页 200、zTree 98 节点、保存地址仍是 `Auth/groupSetaccess`。**文档同步**：[docs/config/auth-ignore.md](docs/config/auth-ignore.md) 范围表把 `Auth::ruleAdd/...` 那行换成 `Rule::add/edit/order/state/tz/delete/clear`（控制器 `auth/Rule.php`），并把「节点配置类方法目前多数没登节点」订正为「除 `clear` 外都已登记并只授超管组」。**范围外只报未改**：`Rule::edit` 的父级环校验用 `where('menustatus','=',1)` 取数据集，`menustatus=0` 的节点不在其中，把这类节点的父级设成它自己不会被拦（实测 687 这样通过，改成 `menustatus=1` 的 688 才被拦住）——属原有逻辑边界，修法是先查全表再过滤，待用户定。 |
| 2026-11-15 | **员工管理归位：`ymwl_admin` 的增删改查从 `Auth` 控制器搬到 `Admin` 控制器**（改 2 个 PHP + 3 个模板 + 2 个 JS + 2 个数据源，有备份、无表结构变更）。**为什么**：视图路径由「控制器名 + 动作名」推导，`Auth::adminList` 只会找 `view/auth/admin_list.html`，与表名对不上；而原有 [Admin.php](app/admin/controller/Admin.php) 已是必炸的死代码（`index()` 里 `withJoin('type')` 模型没这个关联、按 `status` 筛选而表里只有 `is_open`），超管点进去就 500。**改了什么**：① `Admin::index()` 换成原 `adminList` 的逻辑（`withJoin(['authGroup','authRole'])`、`is_open`、非超管按 `getViewAdminIds()` 加范围），新增 `add()`、`delete()`、`state()`、`edit($id = 0)`；② `app/admin/controller/Auth.php` 删掉 `adminList`、`adminAdd`、`adminEdit`、`adminDel`、`adminState`、`adminPhone` 六个方法与四个无用 `use`（541 → 279 行，只剩纯鉴权）；③ 模板搬到 `app/admin/view/admin/{index,add,edit}.html`，删掉 `view/auth/admin_{list,add,edit}.html`；④ 前端脚本拆出 `public/static/admin/js/admin.js`（`init` 走 `admin/index` 等），`js/auth.js` 只剩 `Controller.adminRule`（231 → 127 行）；⑤ `ymwl_auth_rule` 5 行 href 同步为 `admin/index`、`admin/add`、`admin/edit`、`admin/delete`、`admin/state`（组授权存的是节点 id，任何人现有权限不受影响），[app/install/data/web.sql](app/install/data/web.sql) 同步。**删掉的死代码**：`adminPhone`（手机号开关）——前端 `cols` 里从来没渲染过 `isphone` 列，模板的 `lookiphone` 块永远出不来，也没有对应权限节点，方法、模板块一起删；`js/auth.js` 里的 `Controller.edit`——`Auth` 控制器没有 `edit` 动作，`eval('Controller.'+ACTION)` 永不命中。**踩到的坑**：父类 `AdminController` 经 `Curd` trait 声明的 `edit($id)` 是签名契约，写成 `edit()` 会报 `must be compatible` 致命错误（四个入口全 500），最终签名为 `edit($id = 0)`，参数为 0 时回退读 `admin_id`。**验证**：3 个 PHP 文件 `php -l` 通过；两个前端 JS（`admin.js`、`auth.js`）按 [docs/fhx/es5.md](docs/fhx/es5.md) 3.2 的三步法过 JScript 5.8 编译——`admin.js` 首次报 `(12, 5) 缺少标识符、字符串或数字`（从 `auth.js` 搬过来的 `var init` 尾逗号），清掉三处尾逗号并把 `class:` 改成 `"class":` 后，两文件均 `exit=0`、无编译错误、尾逗号候选归零；`php think auth:check` 279 动作 / 95 已登记 / 172 未登记 / 0 残留（动作数比上一条少 5：`Auth` 侧减 6、`Admin` 侧新增 `state` 1 个；已登记少 2 的原因未追查，节点表无残留）；超管真机实测四个入口全 200、列表 4 条、状态开关来回改成功；普通账号（组 4，无 `admin/add` 节点）列表页 200 但只返回自己范围、编辑页正常、添加页回「您无此操作权限」；为测试建的临时账号与临时文件已全部删除（admin 表回 2 行）。**回滚**：`ymwl_auth_rule` 从 `runtime/backup/ymwl_auth_rule_20261115_212438.sql` 恢复 5 行 href；代码层把方法从 `Admin.php` 搬回 `Auth.php` 并还原模板与 JS。**文档同步**：`docs/config/auth-ignore.md` 的范围表换成 `admin/index`、`Admin::add/edit/delete/state`；`docs/fhx/es5.md` 的 A 表（去 `auth.js` 行，13 文件/54 处→12/51）、闸门实测清单（`auth.js` 转通过、新增 `admin.js`，14 不过/8 通过→13/10）与 3.4 实测记录按本次重扫更新，并注明 105/43 两个总数仍是 11-09 旧值未重算；`docs/controller/validate.md` 的 `validate()` 例子改指 `Admin.php:132`（添加）与 `:268`（修改）。**另订正 `secret` 相关文档 5 份**（经用户确认）：`faq.md` 第 8 条、`config/system.md:71`、`fhx/build.md` 第四节与交付清单、`intro/install.md:67`、`intro/about.md`——`config/version.php` 现在只有 3 行、无 `secret` 键，全仓含 `vendor/` 检索 `VERSION_SECRET` / `version.secret` 命中 0，`.env` 实测只有 `APP_DEBUG`/`APP_DEV`/`APP_HOST`；同时把 `about.md` 产品版本从 `0.0.1` 订正为 `0.0.2`（build `2026-08-27 22:37:09`），升级/授权上报字段改成实测值（升级 `domain/license/build/php/email/no`，授权 `k/h/v/t/email` + openssl 公钥验签，都不是 HMAC）。`php think doc:check` 由「1 处硬错误（faq.md 行号越界）」归零：链接 0 / 行号 0 / 锚点 0，易变断言提示 23 条（提示级）。**范围外只报未改**：① 列表接口 `withoutField('pwd,salt,ip')` 没排除 `remember_token`（免密登录 token 的哈希）会随 JSON 发给前端；② `Auth/groupSetaccess` 在节点表里没有记录，非超管给组授权会被「没有配置权限节点」拦住，属既有设计。 |
| 2026-11-15 | **清理旧组管理残留（代码 + 数据）**，无表结构变更。代码：删掉 `Auth.php` 的 `groupAdd`、`groupEdit`、`adminGroup`、`groupDel` 四个方法与已成死方法的 `checkScopePid()`（原只被前两者调用），模板 `auth/groupForm.html`、`auth/admin_group.html`，以及无对应控制器的 `app/admin/view/users/` 下四个模板；现在 `Auth.php` 只剩三个私有守卫（`checkGroupScope`、`requireSuperAdmin`、`checkRulesScope`），均有调用方。数据：删掉 `ymwl_auth_rule` 里两条已无代码的节点 `Auth/groupRunaccess`、`Auth/groupState`（99→97 行，删后 `auth:check` 残留节点归零）；五个业务组的权限串里 `613~623` 段悬空编号（节点表 605~626 整段为空）通过后台重存授权清掉，重存前后有效节点完全一致（每组 10 个：系统管理、权限管理、管理员管理、员工管理增删改状态、登录日志、操作日志、日志详情），未削弱任何人的实际权限。**验证**：`php -l` 通过；`php think auth:check` 284 动作 / 97 已登记 / 177 未登记 / 0 残留；超管真机实测部门权限页 200、组列表 6 个组、授权页正常出树，旧入口 `Auth/adminGroup` 返回干净的 404；日志无 error/warning。**回滚**：代码层无回滚必要（均为死代码）；数据层需从 `runtime/backup/ymwl_auth_group_20261115_195852.sql` 与 `ymwl_auth_rule_20261115_174105.sql` 恢复对应行。 |
| 2026-11-15 | **收口权限管理里三处「读」接口的数据范围**（改 2 个 PHP 文件，有备份、无表结构变更）。接上一条，把能看但不能改的入口一并收掉：① `auth/Group.php` 的 `index()` 列表加范围，非超管只返回自己所在组与下级组（原来整棵部门树都能看到，含「超级管理组」）；② `Auth::groupAccess` 打开授权页前过 `checkGroupScope()`，非超管只能看自己管辖的下级组，改 URL 里的 `id` 也看不到别人的勾选情况，与保存同口径；③ `Auth::adminGroup`（旧列表页）同样只返回自己分支。**验证**：2 文件 `php -l` 通过；临时组 A（pid=4）+ 子组 B + 平级组 C + 临时账号（建后已删，改前 `db_backup` 两张表）实测——非超管 `auth.group/index` 与 `Auth::adminGroup` 都只返回 A、B 两个组（修前 9 个）；`groupAccess?id=B` 正常打开，`?id=A`（本组）、`?id=C`（平级）、`?id=1`（超管组）均回「无操作当前数据权限」；超管三个入口仍返回全部 9 个组、任意组的授权页都能打开。**回滚**：两处范围片段删掉即可（`Group.php` 的 `index()` 里 4 行；`Auth.php` 的 `groupAccess()` 首两行）。另修掉 `Auth::groupEdit` GET 分支同源的 `group_id` 列名错误（组表只有 `id`，旧编辑页会报列不存在），改后超管实测页面能正常打开（含父级下拉与组名）。**后续订正（同日）**：整套旧组管理页面已由用户全部删除——`Auth::groupAdd`、`Auth::groupEdit`、`Auth::adminGroup`、`Auth::groupDel` 四个方法，连同模板 `groupForm.html`、`admin_group.html`；本条里关于旧编辑页、旧列表页的说明以及回滚说明里的 `adminGroup()` 分支一并作废，`auth:check` 的控制器动作数从 288 降为 284。组管理现在只有 `auth/Group.php` 一套（配 `Auth::groupAccess` 授权页与 `Auth::groupSetaccess` 保存）。 |
| 2026-11-15 | **补齐权限管理自身的管辖范围与数据完整性守卫（改 2 个 PHP 文件，有备份、无表结构变更）**。① 组管理 [auth/Group.php](app/admin/controller/auth/Group.php)（菜单实际走这一套，节点 `auth.group/add`、`auth.group/edit`、`auth.group/delete`）：`add()` 校验父级只能选自己所在组或下级组，`edit()` 校验目标必须是下级组且新父级不能出分支，`delete()` 校验目标必须是下级组，并新增两道拦截——有下级组的不能删、**组内还有管理员不能删**（删掉后这些人 `group_id` 指向不存在的组，登录只能看公共动作页）。② `app/admin/controller/Auth.php`：新增 `requireSuperAdmin()`，`ruleAdd`/`ruleEdit`/`ruleOrder`/`ruleState`/`ruleTz`/`ruleDel`/`clear` 非超管一律拒绝；`groupSetaccess` 新增 `checkRulesScope()`，勾选节点不能超出自己拥有的（祖先链与 `authopen=0` 的节点豁免）；`adminPhone` 补上唯一缺的 `modifyPermissions()`；旧入口 `groupAdd`/`groupEdit`/`groupDel` 与 `auth.group/*` 同口径，并修正 `groupEdit` 拿 `group_id` 当主键的旧错（组表主键是 `id`，旧写法会报列不存在）。**验证**：2 文件 `php -l` 通过；临时组 + 临时账号（建后已删，改前 `db_backup` 三张表）实测——非超管建组到上级/平级分支均回「父级部门只能选本部门或下级部门」、建在自己组下成功；改组本组与平级回「无操作当前数据权限」、改下级成功、把下级挪出分支被拦；删本组/平级被拦、删有员工的组回「还有 1 名管理员」、删空的下级组成功；授权本组/平级被拦、给下级勾自己没有的节点回「不能授予自己没有的权限：登录日志」、勾自己有的节点成功；节点配置类动作全部回「权限节点只能由超级管理员操作」；`adminPhone` 改下级账号成功、改超管被拦；超管以上操作全部正常（含给组勾超权节点、删任意组、节点增删改）。**回滚**：两个文件对应段还原（`Group.php` 删两个私有方法与三处调用；`Auth.php` 删 `requireSuperAdmin()`、`checkScopePid()`、`checkRulesScope()` 与各处调用）。 |
| 2026-11-15 | **修掉三项后台权限遗留（改 3 个 PHP 文件，有备份、无表结构变更）**。① 操作日志页对非超管必 500：`app/admin/controller/admin/Log.php:30` 调 `\app\service\AdminService::getChildrenAdminIds()`，这个类全仓不存在（同名方法在 `\app\admin\model\Admin` 上），改为调模型；列表仍按「本人 + 下级组」过滤（`group_id>1` 才加条件，超管看全部）。② 删号/停用后旧登录态不失效：`Common::initialize()` 原来只从 session 取登录快照，从不回查账号；现在每次请求按主键查 `admin_id` + `is_open`，查不到或不为 1 就 `session(null)` + 清免密 cookie，按未登录处理（AJAX 返回 -200，页面 302 回登录页）；③ 权限管理缺管辖范围：`Auth.php` 新增 `checkGroupScope()`，`groupSetaccess`（给组授权）与 `groupDel`（删组）非超管只能操作自己组的**下级组**（不含本组，否则等于自我提权 / 把自己弄成孤儿账号），`ruleDel` 的节点是全局配置、只允许超管。**验证**：3 文件 `php -l` 通过；临时组 + 临时账号（建后已删，改前已 `db_backup` 三张表）实测——非超管 `admin.log/index` 由 500 变为 `code=1 count=4`（只看到自己的日志）、`groupSetaccess` 改本组与改上级组均回「无操作当前数据权限」、`groupDel` 删本组同样被拦、`ruleDel` 回「权限节点只能由超级管理员操作」；删掉该账号（不清缓存）后同一会话访问 `index/index` 立即 302 到登录页，`is_open=0` 同样立即失效；超管 `groupDel` 删临时组返回成功、`admin.log/index` 仍能看到全部 53 条。**回滚**：三个文件对应行还原即可（`Log.php` 改回旧调用；`Common.php` 删回查段；`Auth.php` 删 `checkGroupScope()` 与三处调用）。 |
| 2026-11-15 | **订正 [docs/intro/about.md](docs/intro/about.md) 「授权密钥」行到现场现状**（纯文档，无代码与数据库变更）。**起因**：`config/version.php` 已不含 `secret` 键（11-14 条目已记），而该行仍写「从环境变量 `VERSION_SECRET` 读取，带内置兜底值」。**核实**：全仓检索 `config('version.secret')` 与 `['secret']` 命中 0；`.env` 里也没有 `VERSION_SECRET` 这个键（只判键名存在性，未输出值）。**改法**：该行改为「已移除：`secret` 键不在 `config/version.php`，全仓无代码读取 `version.secret`；云端升级只上报 `no` 与 `build`，授权校验上报 `version`」，来源列改为「`config/version.php`、`Cloud.php`、`LicenseService.php`」，方便后人自己复核而不必信这句话（初稿曾写成「升级与授权只用 no、build」，经复核发现授权校验请求体里的 `v` 就是 `version`，已校正——这类「谁上报了哪个字段」的结论必须看请求体拼装处而不是看字段名猜）。**未改（只报）**：`config/version.php` 第 4 行注释仍写着「secret 密钥已迁移至 .env 文件的 VERSION_SECRET」，这句现在没有对应物；该文件属 `config/`（红线第 4 条），需用户明确授权才能动。**验证**：改后重读 about.md 核对；`php think doc:check` 链接 0 / 行号 0 / 锚点 0，易变断言提示 20 条（与基线一致）。 |
| 2026-11-15 | **移除插件 `info.json` 的 `require_crm` / `max_crm` 系统版本兼容检查**（改 1 个 PHP 文件 + 3 份文档，无数据库变更）。**为什么删**：宿主 `version` 长期停在 `0.0.1`，而这两项是拿它去比插件声明的下限（手册示例写的 `1.0.0`），插件一照模板填，安装/启用就会被自己系统判为「版本不够」而拒绝——这项检查防的是「插件比系统新」，代价却是自己发插件先卡自己，不如直接去掉。**改了什么**：① [AddonLifecycle.php](app/admin/service/AddonLifecycle.php) 的 `checkCompatibility()` 删掉整段系统版本比对（docblock 同步删两行说明），**只保留 `require_php`**；② [docs/addons/dev.md](docs/addons/dev.md) 的 info.json 示例去掉这两个键、字段说明表删对应行；③ [addons/README.md](addons/README.md) 字段表删两行、「版本与兼容性」与「安装」步骤改为只讲 `require_php`（同时删掉「字段名沿用历史不许改」那条注记——字段本身已不存在）；④ [docs/addons/upgrade.md](docs/addons/upgrade.md) 报错速查表里三条报错并为只列 PHP 版本一条。**行为变化**：老插件 info.json 里若仍写着这两项，**不再校验、也不再报错**（属放松，不会拦住任何安装）；`require_php` 的运行时校验与 `require_framework` 仅元数据的定位不变。**未改**：`vendor/ymwl/think8-addons/README.md` 里关于这两字段的描述属上游包，按 `vendor/` 零改动原则保留；云端若回传这两字段也照旧忽略。**验证**：`php -l app/admin/service/AddonLifecycle.php` 通过；全仓检索 `require_crm`/`max_crm` 仅剩 `vendor/` 下命中；`php think doc:check` 链接 0 / 行号 0 / 锚点 0，易变断言提示 20 条（与基线一致）。 |
| 2026-11-14 | **产品中文更名：符号象 Think → 符号象快搭**（纯命名，无代码逻辑与数据库变更）。**改了什么**：`config/version.php` 的 `name`（这一项只管展示：安装向导标题 `app/install/view/public/header.html:2` 与 `head.html:2`、后台插件页顶部那行「当前版本」前缀 `app/admin/view/addon/index.html:4`、模板变量 `SOFT_NAME`（`app/admin/controller/Common.php:132`））+ 本文首行标题 + [docs/README.md](docs/README.md) 前言首句 + [docs/intro/about.md](docs/intro/about.md) 的一句话定位与「版本与标识」表产品名称行，并在 about.md 补一段「命名分两层」口径（对客户叫中文产品名，`id`/`no`/代号 `fhx` 是固定标识）。**没改什么（刻意）**：① `no`、`id = fhxthink`、`version`、`build` 四项原样——升级请求体只往外发 `build` 与 `no`（`app/admin/controller/Cloud.php:33-41`），`version` 又是插件 `require_crm`/`max_crm` 的比较基准（`app/admin/service/AddonLifecycle.php:597-601`），本次不夹带版本动作，**`version` 仍停在 `0.0.1`、`build` 仍是 `2025-08-27`，属未决项**；② `require_crm`/`max_crm` 字段名不动（[addons/README.md](addons/README.md) 已定死「不因产品名变化改字段名，否则老插件失效」）；③ 目录与命名空间代号 `fhx` 不动（`extend/fhx/`、`\fhx\`、`public/static/fhx/`、`config/fhx.php`、缓存前缀 `runtime/cache/fhx_/` 全部绑死，改它成本远超命名收益）；④ 后台「网站名称 / 网站简称」是运营配置项，由人工在后台改，本次未动库、未动 `app/install/data/web.sql` 的默认值；⑤ `vendor/ymwl/think8-addons/README.md` 里的「符号象CRM」叫法按 vendor 零改动原则保持原样（要统一得改上游源码仓再手工同步两边副本，另议）。**顺带核实的一件事**：`config/version.php` 的 `secret` 键已不在数组里（上一轮报的硬编码兜底密钥已消失），全仓检索 `config('version.secret')` 与 `['secret']` 命中 0，确认无代码再读它，移除不影响运行；**但 docs/intro/about.md 「授权密钥」行仍写着「带内置兜底值」，已与磁盘现场不符，本轮按「范围外只报不改」未动**。**验证**：`php -l config/version.php` 通过；四个文件改后逐一重读核对；全仓（排除 `runtime/`）检索「符号象 Think」只剩 about.md 里那 2 处刻意保留的更名注记，「符号象快搭」命中 5 处（version.php 1、about.md 3、docs/README.md 1）。 |
| 2026-11-14 | **文档层三条口径变更 + 插件文档分层首站**（纯文档，无代码与数据库变更）。① [AGENTS.md](AGENTS.md) 新增 3.1「需求判断：从企业实际使用出发」——一切需求理解、方案建议、改动提议以企业真实业务场景与使用成本为出发点，取舍按「业务正确与数据准确 > 日常操作效率 > 数据可追溯 > 界面观感 > 代码结构」，原有 3.1~3.4 顺延为 3.2~3.5。② 3.3 / 3.4 与 [docs/intro/db-spec.md](docs/intro/db-spec.md) 变更流程第 3 步、[docs/faq.md](docs/faq.md) 排障起手式第 6 条同步取消「必须给出回滚 SQL / 回滚方式」——退库与还原由人工执行，不再写进方案与 plan（`db_backup` 备份、执行后验证汇报、DDL 隐式提交提醒三条照旧）。③ 插件文档分层落地：`README.md` 只留当前口径 + 一版一行的变更索引，版本流水迁到插件 `CHANGELOG.md`（规则写进 [AGENTS.md](AGENTS.md) 3.2 权威源与 [addons/README.md](addons/README.md) 的文档分层块、常见坑第 14 条）；首站完成 `addons/source/`：原第八～二十二节 767 行逐字搬到 [addons/source/CHANGELOG.md](addons/source/CHANGELOG.md)，与 `runtime/backup/docs/` 里的搬前备份逐行比对一一致，文中 4 处「详见第 X 节」改指 CHANGELOG；当日实测 README 由 947 行降为 205 行（体积 94.6 KB → 23.3 KB，后续以磁盘现场为准）；插件根文档不进 `file_map.json`（与 `README.md` 同类，插件目录即打包基准）。**其他插件的 README 本轮未动**（用户圈定只做 `addons/source/`），已分层的插件现场看 `addons/*/CHANGELOG.md` 是否存在。 |
| 2026-11-13 | **后台「系统配置」新增「站点地址」（`app_host`），保存时写入根目录 `.env`，命令行与非网页场景能拼出完整链接**（有数据库变更：`ymwl_system_config` 插入 1 行；`.env` 新增 `APP_HOST` 一行）。**背景**：`app_host` 只读 `.env` 的 `APP_HOST`，后台改不到；命令行下 `config('app.app_host')` 为空、`Helper::domain()` 返回空串。**改动**：① 新增 [app/common/functions/env.php](app/common/functions/env.php) 的 `env_save()`，幂等改写 `.env` 顶层键并保留 BOM 与换行风格，不可写直接抛错；② [system/Config](app/admin/controller/system/Config.php#L167-L177) 保存基础配置时归一化后写 `.env`，[回显](app/admin/controller/system/Config.php#L193)以 `.env` 为准；③ 新增 `normalizeAppHost()` 校验（补协议、去尾斜杠、拒绝带路径）；**中途推翻的做法**：最初用 `AppInit` 监听每次启动回灌 config，因「每次启动都赋值」被否，改为只写 `.env`，该监听类与 `app/event.php` 绑定已删除还原；④ 安装包 [web.sql](app/install/data/web.sql) 同步该行。**生效范围**：只对主动读 `config('app.app_host')` 的代码（如溯源插件扫码链接）生效；框架 `url(..., true)` 仍不读它。详见 [docs/config/system.md](docs/config/system.md)。 |
| 2026-11-13 | **修掉 `doc:check` 报出的文档问题，并逐条复核完 24 条易变断言提示**（纯文档，无代码与数据库变更）。**改动**：① [docs/fhx/build.md](docs/fhx/build.md) 两处行号 `190` → `189`（第 190 行的链接 `#L37-L190`、第 201 行表格里的「6 报告 174-190」）——`build-package.ps1` 字节级复核为 189 行（末尾 `34,13,10`、`[IO.File]::ReadAllLines` 与 `Get-Content` 一致）；**第二处是同源全仓检索才找到的，体检命令只抓带 `#L` 的链接，表格里的纯文本行号它抓不到**。② [addons/README.md](addons/README.md)「找插件参考什么」两处去掉残留快照数字（「现有 8 行、`source` 是 `version=1.0.0`、`install=1`」与「已由 7 行变 8 行」），只留「写死即过期源」的教训与现场查法。③ [addons/source/README.md](addons/source/README.md) 11.2 节「共 80 条」改为「当时账本为 80 条，此后有删条目，现存条数现场数 `files` 键」——现场实测 `file_map.json` 的 `files` 为 **79** 条（该文件 11.x 节记载后来删过 `IpLocation.php` 条目，80→79 对得上）。④ [docs/fhx/ai-mcp.md](docs/fhx/ai-mcp.md) 第 47 行「本副本三个文件都还不存在」改为「在不在随环境变化，引用前先确认」。**24 条提示的复核结论**：4 条改口径（上述 ②③④），**20 条现场核实为正确或属明确标注的历史记录，保留不动**：`addons/` 下只有 `source`；`addons/aiassistant`、`app/admin/controller/dchaxun`、`public/static/addons/dchaxun`、`addons/formcollect`、`.ai/`、`.mcp.json`、`.cursor/mcp.json`、`.codex/mcp.json`、`app/service/modeling`、`app/service/ai/LlmClient.php` 均不存在；`app/service/ai` 确实只剩 `DbClearService.php` 与 `ModelingAgent.php`；`app/**/*.html` 里 `fhx-ui` 命中 0。**纠正上一轮报告里的两处错误**：① 曾报「`.mcp.json` 实测已存在」——本轮用绝对路径 + `[IO.File]::Exists` + `Test-Path` 三重确认**不存在**，会话开头目录树里的 `.mcp.json` 是过期快照，故 ai-mcp.md 第 47 行原本并未说错，它的问题是把此刻状态写成了常驻事实；② 曾据 Read 工具显示 190 行而推断「行号可能没越界」——**Read 显示的行数含末尾换行产生的空行**（AGENTS.md 显示 87 实为 86、本文显示 1011 实为 1010、脚本显示 190 实为 189，规律一致），189 才是权威值，原越界结论成立，体检命令的 `fgets` 计数没错。**验证**：`php think doc:check` 全量扫 39 个手册，链接失效 **0**、行号越界 **0**、锚点缺失 **0**，易变断言提示由 24 降为 **20**，退出码 0；四处改动均已重读磁盘核对。**回滚**：四个文件文字还原即可（build.md 两处改回 190、addons/README.md 两处补回快照数字、source/README.md 改回「共 80 条」、ai-mcp.md 改回「本副本三个文件都还不存在」）。 |
| 2026-11-13 | **新增文档体检命令 `doc:check`，并把「范围外发现只报不改」写成规则**（无数据库变更）。**起因**：清理插件现状快照时发现，这类问题全靠人工自觉发现，有三个弱点：会漏报（同一病句散落 4 处，首轮只报了 2 处）、不跨会话（只存在记忆里，AGENTS.md 无此条）、不可复现（没有命令能重跑验证）。**改动**：① 新增 [app/common/command/DocCheck.php](app/common/command/DocCheck.php)（412 行，纯只读），四类检查 `link`/`line`/`anchor`/`snapshot`，前三类算错误、`snapshot` 仅提示；三条防误报豁免（围栏代码块、变更记录数据行、单行豁免标记）；有错误时退出码 1。② [config/console.php](config/console.php#L6-L10) 的 `commands` 追加一行注册该命令（**红线第 4 条，已获用户明确授权**；该文件只被命令行读取，不影响网页请求）。③ [AGENTS.md](AGENTS.md) 第 4 节新增「范围外发现（只报不改）」：只读查证不顺手修、报告五要素（现象/证据/影响/最小修复/分级）、**发现一处必须同源全仓检索一次报全**、未决项下次开头复述、文档类问题用 `doc:check` 复现。④ 本文新增[文档体检命令](#doc-check)一节并补目录条目。**可行性查证**：`Console::loadCommands()` 只读 `config('console.commands')`，故 `app/command.php` 那个 `return []` 在 TP8 里不生效，注册必须走 config；`composer.json` 是 `psr-4: app\ → app` 且 `autoload_real.php` 未开 `classMapAuthoritative`，新类无需跑任何 composer 命令即可加载，vendor 零改动。**验证**：两个 php 文件 `php -l` 通过；`php think list` 可见 `doc:check`；全量实跑扫 39 个 md，`link` 0、`anchor` 0、`line` 1、`snapshot` 24 条提示；另在 `runtime/temp/` 造临时手册自测，故意埋的坏链接/越界行号/两处缺失锚点/易变断言共 5 条全部报出，正常链接、正常锚点、正常行号、网址、单行豁免、变更记录行、代码块坏链接 7 处全部放过，退出码 1，自测文件已删除。**验证中发现并修掉的自身误报**：新节把链接语法示例写在行内代码里，被 `link` 当成坏链接（按「发现一处必须同源全仓检索」复核，这类误报全仓仅此 1 处）；另有 2 处描述检查规则的正文踩中自己的 `snapshot` 关键词。已改为文字描述 + 单行豁免标记，并在正文补「已知限制：行内代码不豁免」；修后复跑回到 `link` 0 / `anchor` 0 / `line` 1 / `snapshot` 24。**范围外发现（只报未改）**：`docs/fhx/build.md` 第 190 行引用 `build-package.ps1#L37-L190`，该文件实测 189 行，行号越界 1 行；另有 24 条易变断言提示待人工复核。**回滚**：删除 DocCheck.php、config/console.php 去掉那一行、AGENTS.md 与本文文字还原。 |
| 2026-11-13 | **清理「插件现状」类快照，改为现场查口径**（纯文档，未写库，只做了只读查询）。**起因**：之前几条把 `addons/` 目录清单与 `ymwl_addon` 的行数当事实写进了常驻文档，而插件是可安装可卸载的动态对象——`source` 装上之后这些句子当场变假。**实测**：`ymwl_addon` 现 8 行，`source` 为 `version=1.0.0`、`install=1`，其余 7 行 `install=0`、`version` 空；`addons/source/` 在磁盘上（105 个文件，含 `app/`、`public/` 全量镜像），宿主侧 `app/admin/{controller,model,validate}/source/` 37 个 php 与 `public/static/addons/source/` 均已发布。**改动**（四处同一病句：「`addons/` 下只有 `README.md`」／「7 行全部未安装」／「这 7 个都未安装」）：① [AGENTS.md](AGENTS.md) 第 1 节该条改为「安装状态一律现场查，本文件不留快照」，只留不随插件增减变化的判据；② [addons/README.md](addons/README.md)「本站插件现状」改名「找插件参考什么」，表格去掉两列状态、补 `source` 一行，正文给出现场查询语句，自愈说明去掉具体行名，并更正其中「本副本只有本手册」与「`public/static/addons/` 不存在」（后者改指 `public/static/addons/dchaxun/`）；③ [docs/addons/use.md](docs/addons/use.md) 第一节末的副本现状、[存储引擎一节](#db-engine)的适用文件备注、[docs/fhx/ai-mcp.md](docs/fhx/ai-mcp.md) 通道表 B 行、[docs/README.md](docs/README.md)「未覆盖内容」同批改为「扫 `addons/*/info.json` + 查 `install`」的现场判法。**另补一条入口约束**：AGENTS.md 3.1「权威源」新增「插件的框架级规则以 `addons/README.md` 为准，动 `addons/` 下任何文件前先读它」（原先该节只提了 `menu.php`、插件内 README 与 `docs/addons/dev.md`，按原检索顺序走一遍可能永远翻不到插件手册）。**未改写**：本表 2026-11-10 两条里的历史正文按惯例保留，其快照部分以本条为准。**验证**：只读查库与磁盘清点；全仓库 md 复核「只有 `README.md`／一个都没装／无任何插件」已 0 命中（本文与 addons/README.md 变更记录里作为反面引用的除外）。**回滚**：四处文字还原即可，无代码与数据库变更。 |
| 2026-11-10 | **后台 JS 归位到 admin 模块默认路径（`source` 插件，纯路径搬迁，无行为变更）**。**背景**：10 个后台脚本原在 `public/static/addons/source/admin/`，靠 10 个控制器各写一行 `assignconfig('CONTROLLER_JS_PATH', …)` 覆盖框架默认值；按「进 admin 模块的代码遵守 admin 路径、只有前台资源才进 `public/static/addons/{name}/`」的口径改回框架默认。**改动**：①10 个脚本移到 `public/static/admin/js/source/`（文件名与控制器同名）；②删除 `app/admin/controller/source/` 10 个控制器里的覆盖行，`Common::viewInit()`（[:113-129](app/admin/controller/Common.php#L113-L129)）按 `request->controller()`（`source.Goods`）自动推导 `admin/js/source/goods.js`，[config-admin.js:43](public/static/config-admin.js#L43) 照旧自动加载；③`addons/source/file_map.json` 对应 10 条账本键值同步改到新路径（共 20 处），否则卸载会按旧路径找不到文件、留下残留；④文档口径同步：`addons/README.md` 静态资源节、`docs/addons/dev.md` 目录表与验收清单第 5 条、`addons/source/README.md` 均改为「后台跟 admin 走 / 前台进插件目录」，并修正 `dev.md` 里「禁止 `public/static/admin/js/`」与上一行「后台 JS 放 `public/static/admin/js/{插件名}/`」自相矛盾的表述。**验证**：10 个控制器 `php -l` 全通过；10 个后台页面 HTML 的 `CONTROLLER_JS_PATH` 实测均为 `admin/js/source/xxx.js`；10 个脚本 HTTP 200 且字节数与搬迁前一致；9 个列表接口 `code=1`。**回滚**：文件移回 `public/static/addons/source/admin/`，账本改回，10 个控制器加回 `assignconfig` 行。 |
| 2026-11-10 | **新增插件：一物一码溯源管理系统（`addons/source`，版本 1.0.0，9 张表）**，把旧 FastAdmin 风格源码改造成本项目的 ThinkPHP 8 + EasyAdmin 规范并完成全链路实测。插件细节（目录职责、表结构、前台流程、配置项、踩坑记录）见 [addons/source/README.md](addons/source/README.md)，本条只记跨项目层面的改动。**一、插件落地**：建 9 张 `ymwl_addon_source_*` 表（卸载脚本同步）、后台菜单「溯源管理」下 10 个页面共 34 个权限节点（写入 `auth_rule`）、10 个后台控制器与模型/验证器/模板/JS 按宿主分层落位、后台 JS 放 `public/static/admin/js/source/`（框架按控制器名自动加载）、前台资源放 `public/static/addons/source/`、`file_map.json`（75 条）与 `db_map.json` 账本齐备；前台新增三条路由 `/trace/{code}`、`/trace-captcha/{code}`（另 `trace/:code/:captchacode` 供验证码表单提交）、异步命令 `php think source:task`、HTTP 定时入口 `/addons/source/autotask/index`。**二、三个必修缺陷**：①前台扫码 404——溯源码是带连字符的 UUID，而 TP8 路由变量默认正则 `\w+` 不含 `-`，`completeMatch(true)` 下整条规则永不命中、回退成控制器解析报错；`route.php` 三条规则补 `->pattern(['code' => '[A-Za-z0-9\-]+'])` 后 200。②扫码永远提示「企业信息尚未完善」——`BaseQuery::find()`（[:1466](vendor/topthink/think-orm/src/db/BaseQuery.php#L1466)）在没有任何 `where`/`order` 时直接返回空，企业信息查询补 `->order('id','asc')` 后正常。③后台所有模块点「添加/保存」500（`Class "voku\helper\AntiXSS" not found`）——[security.php](app/common/functions/security.php) 的 `xss_clean()` 引用了从未安装、`composer.json`/`composer.lock` 也没有声明的第三方包，而 `Curd::add/edit`（[:85](app/admin/traits/Curd.php#L85)、[:114](app/admin/traits/Curd.php#L114)）与插件商品保存都会调它；改为 `class_exists` 判断，缺库时走新增的内置降级函数 `xss_clean_fallback()`（整段删 script/style/iframe/form 等危险标签、去 `on*` 事件属性、去 `javascript:`/`vbscript:`/`data:text/html` 伪协议，富文本标签保留）。**验证**：`php -l` 全部通过；`xss_clean()` 六组输入实测（纯文本原样、富文本保留、script 删除、onclick 移除、javascript: 被替换、onerror 移除）；后台 10 个页面与 9 个列表接口均 200、空数据下数据看板返回 0 不报错；商品新增/编辑/开关切换/删除、企业信息新增/编辑、生成记录新增/即时执行/幂等重跑、溯源码编辑状态/按批次号与商品名筛选/批量删除（级联删扫码记录）全部实测通过；二维码接口返回 300×300 PNG、同步导出与异步导出（含 `excellog` 下载）均出有效 xlsx；`php think source:task` 与 HTTP 入口三分支（无密钥 403、密钥错 403、密钥对 200 JSON）实测；前台链路实测首次扫码完整页、停用码提示、重复扫码 302 到验证码页、验证码错误提示、验证码正确后回到结果页。**三、新增根目录 `.htaccess`**：该站点 Apache vhost 的 `DocumentRoot` 指向项目根（不是 `public`），而根目录只有 `htaccess-apache` 模板、没有实际生效的 `.htaccess`，导致伪静态地址全部 404；按项目自带模板复制一份后 `/trace/*`、`/index/index` 均正常。**回滚**：删除根 `.htaccess`；`route.php` 去掉三处 `->pattern()`；`Goods::preparePost()` 恢复「还原原始 content」两行；`security.php` 还原为直接 `new \voku\helper\AntiXSS()` 并删 `xss_clean_fallback()`（回滚后需先 `composer require voku/anti-xss`，否则保存接口恢复 500）。**作者署名（保留，勿动）**：`public/static/admin/js/auth/group.js` 第 131 行带有「PHP legitimate website development technical support: QQ:3623820285」字样，经确认是作者本人的署名标识，属永久保留内容；本次及后续一律原样保留，不作删除、改写或安全定性。 |
| 2026-11-10 | 文档口径与引用清理（本次未对数据库作任何写操作，只做了两条只读查询）。**一、存储引擎升级已落地**：开发库 `fhx_laikephp_cn` 实测 18 张基础表全部 `InnoDB`，非 InnoDB 为 0 张 ⇒ 2026-11-09 条目里「尚未做」的部分由人工完成。据此**取消** `docs/sql/upgrade-engine-innodb.sql` 在本文的两处引用（该文件在本副本从未存在，全盘检索命中 0），[存储引擎统一 InnoDB](#db-engine) 一节改为「现场按本节口径生成语句并执行」。**二、移除指向不存在对象的引用**（这些都不是框架文件，不该按仓库文件去校）：`AGENTS.md` 原「可用的项目级 Skill」一节整体删除（`.dsh/skills/` 目录不在本副本，那 5 个技能一个也加载不到，留着会持续误导后续会话），本文档信息表与 [addons/README.md](addons/README.md) 里指向 `.ai/guidelines/symbol-framework.md`、`.dsh/skills/addon-package-release/SKILL.md` 的链接同步去掉；`app/service/ai/AgentStore.php` 与 `addons/dchaxun/fun.php` 改为代码文本 + 「随插件走」的归属标注。**边界**：根目录交付打包脚本（`build-package.ps1`，已于 2026-11-25 移除）的 `/XD` 排除列表里的 `.dsh` **不动**（那是交付安全项，删了会把本机 AI 配置打进客户包），当时描述该列表的文字也保持原样。**三、前台兼容性口径**：新浏览器必须可用为验收条件，PC 端旧内核只是尽量兼容（依据与实测见 [docs/fhx/es5.md](docs/fhx/es5.md) 第 1.1 节），WIKI 第十四节已从「必过闸门」降级为建议检查。**新发现（已查明机制，无需手工写库）**：`ymwl_addon` 有 7 行插件记录，而 `addons/` 目录下只有 `README.md`。真实机制（读源码 + 只读实测）：`ymwl_addon` 只是**投影表**，权威源是 `addons/{name}/info.json` 与云端接口；投影表的 `localDefaults` 写死了 `status=1`（[model/Addon.php:23-29](app/admin/model/Addon.php#L23-L29)），所以那列恒为 1、不表启用；判安装看 `install`（7 行全 0），判本地是否取到包看 `version`（7 行全空），`net_version` 只有 `dchaxun`1.6.3 / `wechat`1.0.2 / `database`1.0.2 / `formcollect`1.0.0 四行有值。因此重新打开一次后台「插件」列表时 `Addon::rebuild('local')` 会自动删掉 `version` + `net_version` 都为空的 `aimodeling` / `nav` / `aiassistant` 三行，其余 4 行作为「云端有、本地未取包」正常保留（[:167-171](app/admin/model/Addon.php#L167-L171)）；该步是后台页面自带行为但会 DELETE 投影行，本次**未触发、未写库**（本会话早先记的「后台列表会列出这 7 个」与「需人工数据订正」两点均不准确，一并更正）。另：AGENTS.md 第 1 节原「当前已安装插件：`aiassistant`、`nav`；`formcollect`、`dchaxun` 为未安装源码包」已按上述实测改写为插件现状说明。**验证**：只读查 `information_schema` 与 `ymwl_addon`；链接复核范围 docs 35 篇 + WIKI.md + AGENTS.md，**坏链 0**。**另查出并已处理**：`addons/README.md` 那 7 条指向插件目录/插件内文件的链接（`aiassistant/`、`nav/`、`formcollect/`、`dchaxun/`、`dchaxun/README.md`×2、`aiassistant/config.html`）已按同一口径改成代码文本 + 「随插件走」标注。**同时更正一处判定字段用错的事实**：该手册「本站插件现状」原用 `status=1` 判「已安装」，而框架的真实判据是 `install`——安装完成会同时写 `status=1` 与 `install=1`（[AddonLifecycle.php:206-211](app/admin/service/AddonLifecycle.php#L206-L211)），卸载两者都归 0，点启用前还会查 `empty($addoninfo['install'])` 并报「插件尚未安装，请先安装后再启用」（[controller/Addon.php:407-411](app/admin/controller/Addon.php#L407-L411)）。实测 `ymwl_addon` 7 行**全部 `status=1` / `install=0`**，故按框架口径这些插件**都是未安装**（原文称 `formcollect` 为 `status=0` 也与实测不符）。同批把 [docs/addons/use.md](docs/addons/use.md) 的副本现状说明改为上述实测口径，不再引用不存在的插件目录。**最终复核**：docs 35 篇 + WIKI.md + AGENTS.md + addons/README.md 共 893 条链接，坏链 0。 |
| 2026-11-09 | 全项目存储引擎统一 InnoDB，移除 MyISAM（**有数据库变更**，存量库需跑新增的 `docs/sql/upgrade-engine-innodb.sql`）。**背景**：开发库 18 张表里 9 张 InnoDB + 9 张 MyISAM，MyISAM 全是基础表（`admin`/`auth_rule`/`category`/`config`/`login_log`/`role`/`role_user`/`system_field`/`system_model`）；MyISAM 不参与事务，而 [AddonLifecycle.php](app/admin/service/AddonLifecycle.php) 的安装/卸载/升级（:107 / :272 / :365）在事务里写 `auth_rule`，`addons/dchaxun/fun.php:449` 新建查询表的事务里同时写 `system_field`（MyISAM）与 `addon_dchaxun`（InnoDB）—— 回滚对前者完全不生效，之前修的「`system_field` 重复字段配置」只修好了一半。全仓库搜 `FULLTEXT`/空间索引/`REPAIR TABLE`/`DELAY_KEY_WRITE` 均 0 命中，MyISAM 的独有能力一点没用到，而 InnoDB 自 5.6 起已支持全文索引。**改法**：①`app/install/data/web.sql` 九处 `ENGINE=MyISAM` → `InnoDB`，其中 `ymwl_role_user` 原 `ROW_FORMAT=FIXED`（InnoDB 不支持，报 1478）一并改成 `DYNAMIC`，`system_model.engine` 列默认值 `'MyISAM'` → `'InnoDB'`；②遗留建模入口 `app/admin/controller/Module.php:117/142`、`Field.php:108/133` 硬编码的 `ENGINE=MyISAM` → `InnoDB`（对应的 `ymwl_module`/`ymwl_field` 表不在 `web.sql` 里、`auth_rule` 也无菜单节点，属死代码，经确认一并统一）；③模板 `app/admin/controller/system/field/Fields.json`、`Fields.txt` 的 `"engine"` → `InnoDB`；④新增项目级约定一节[数据库：存储引擎统一 InnoDB](#db-engine)：所有建表必须显式写引擎（实测开发机 MySQL 5.7.26 的 `default_storage_engine` 就是 MyISAM，漏写就掉回去）。**验证**：两个控制器 `php -l` 通过、`Fields.json` `json_last_error=0`；在开发库实跑脚本第 0 步与 2.1 的生成查询，正确产出 9 条 `ALTER TABLE ... ROW_FORMAT=DYNAMIC, ENGINE=InnoDB` 与 1 条完整保留列类型/字符集/注释的 `MODIFY COLUMN ... DEFAULT 'InnoDB'`。**尚未做**：开发库自身的 9 张 MyISAM 表还没转（属 DDL，待备份后执行），存量客户站点也未跑过，均需先备份再执行。**2026-11-10 复核补记**：上面提到的独立升级脚本经确认**不再维护**，引用已从本文件移除；本条「尚未做」的开发库转引擎**已由人工执行完成**（只读实测 18 张基础表全部 InnoDB）。另：`addons/dchaxun/` 属**随插件走**的路径，不按框架文件校验，不影响本节结论。 |
| 2026-11-08 | `extend/fhx/Barcode.php` 的字体探测改为 `@is_file()`，适配开启 `open_basedir` 的服务器（无数据库变更）。**现象**：线上打开条形码链接报 `is_file(): open_basedir restriction in effect. File(/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf) is not within the allowed path(s): (/www/D/www/reg.sgski.cn/:/tmp/)`。**根因**：调用方指定的 `text_font` 落空后，`resolveFont()` 会按 `$fontCandidates` 逐个 `is_file()` 探测系统字体；Linux 上 `/usr/share/fonts/...` 是 `open_basedir` 之外的绝对路径，`is_file()` 直接抛 E_WARNING；而本类是在 `Content-Type: image/png` 已经发出的情况下被调用的，警告文字被写进 PNG 字节流，图片直接损坏。**改法**：`resolveFont()` 里两处 `is_file()` 全部加 `@`，找不到字体仍然退回 GD 位图字体，只是不再把警告输出到图片流里。**验证**：`php -l` 通过；本地应用上下文实跑 `resolveFont()` 返回宿主 `simhei.ttf`，`code128Png('7110520160505022')` 输出 290x82 有效 PNG（文件头 `89504e47`），条形编码与改前一致。**回滚**：把两处 `@is_file()` 改回 `is_file()` 即可。 |
| 2026-11-07 | 新增根目录 `build-package.ps1`，生成不含 `ymwl/think8-mcp` 的客户交付包（无数据库变更）。**背景**：客户不会执行 `composer install`，把包挪到 `require-dev` 对它无效，只能物理移除；而 `vendor/services.php` 注册了 `McpServiceProvider`、`installed.json` 又被 `php think service:discover` 反读，手删目录会导致全站 500。**做法**：robocopy 复制到 `_dist\{时间戳}`（排除 `.idea` `.qoder` `.dsh` `docs` `开发笔记` `runtime` `.env` `AGENTS.md` `WIKI.md` `nginx.conf` 等），副本内 `composer remove ymwl/think8-mcp` 并删 `config/mcp.php`、`app/mcp/`、`app/service/ai/`、`config/install.lock`，验证后压缩。**踩到的坑**：①无 BOM 的 UTF-8 脚本在 PowerShell 5.1 下中文乱码致引号错位；②robocopy 的 `/XD` 对中文目录名不生效，改为复制后按名字删；③`Compress-Archive` 与 `ZipFile.CreateFromDirectory` 都写反斜杠条目，改为 `ZipArchive` 逐条写入再替换成正斜杠。**验证**：产物 3867 条目、含反斜杠条目 0 条；`vendor/services.php` 无 think8mcp、`php think list` 无 `mcp:*`、首页返回 302；开发目录 `vendor/ymwl` 仍是 think8-addons + think8-mcp，`config/mcp.php`、`app/mcp/`、`install.lock` 均在。**回滚**：删除 `build-package.ps1` 与 `_dist/` 即可，不影响运行代码。 |
| 2026-11-06 | `extend/fhx/Barcode.php` 修复「核销码数字比条形码还宽」（无数据库变更）。**现象**：1 倍宽的条形码下方数字向左右顶出条码。**根因**（实测）：16 位码的条纹区固定 125 个模块，而旧代码写死 GD 内置 5 号位图字体，每字 9px 共 144px > 125px，数字不仅顶出条码，还侵入左右各 10 模块的**静区**（扫码枪定位起始符所需的纯白区），有降低识别率的风险；2/3 倍宽（条纹区 250/375px）本来就不会溢出，所以只在窄条码上能看到。**改法**：①新增 `textLayout()`，以条纹区宽度（不含静区）为上限自动选字号——优先 TTF（`imagettfbbox` 测量，从 `text_size`（默认 16）往下找第一个放得下的，上限为条纹区宽×`TEXT_FIT_RATIO`=0.94），没有可用 TTF（服务器未编译 FreeType / 字体缺失）则退回位图字体从 5 号往下挑，两路径都不溢出；②`drawText()` 以条纹区（而非整图）为基准居中，行高按实际字体算，不再写死 15px；③新增 `text_font`/`text_size` 选项与系统字体候选表；④SVG 输出改用 `textLength`+`lengthAdjust` 把行宽锁在条纹区内；⑤新增 `RENDER_VERSION=2`，插件两处调用方（`addons/dchaxun/controller/Index.php` 证书合成、`controller/Barcode.php` 出图接口）把它拼进图片缓存 key 并显式传 `text_font` 为插件自带 `simhei.ttf`，旧条形码缓存图自动失效重生成。**行为变化**：条纹编码与模块整数倍规则一字未改（可扫性不变）；1 倍宽下数字从 15px 降到 10px（125px 条纹区物理上装不下 16 个 15px 字），2/3 倍仍为 16px；图片高度随字号变化（145×81 变 145×77）。**验证**：`tmp/bc-verify.php` 逐像素比对，TTF/位图 × 1/2/3 倍共 6 组均 text=IN、quiet=CLEAN、条形区与改前基线 0 像素差异，SVG 两组行宽在条纹区内；`tmp/bc-compare.png` 为 4 倍放大前后对比。**回滚**：`Barcode.php` 恢复写死 5 号位图字体那段（并删 `textLayout`/`bitmapLayout`/`resolveFont`/`drawText`/`RENDER_VERSION`/`TEXT_FIT_RATIO`/`$fontCandidates`），插件两处调用方删掉 `text_font`/`render` 两个选项。注：已合成的证书图 `public/upload/zs/*.jpg` 文件名只含数据与模板时间戳、不含渲染版本，历史证书需清掉该目录（或改记录/模板）才会重新合成。 |
| 2026-11-06 | 后台权限补「数据外泄类操作必须先有节点」（无数据库变更）。**背景**：权限拦截点是 `Common::initialize()`，只校验「已登记且 `authopen=1`」的节点，查不到节点就放行；而 `Curd::export()` 给所有继承 `AdminController` 的控制器都送了一个导出方法，扫全局发现 22 个 `*/export` 端点里只有 `dchaxun.index/export` 有节点，其余（`dchaxun.writeoff/export`、`dchaxun.store/export`、`system.models/export` 等）任何登录用户都能把整表数据下载走。**改法**：①`Common` 新增 `$strictAuthActions`（默认 `['export']`），非超管 + 名单内动作 + 压根没节点 → `$this->error` 拒绝并提示路径；②`CacheService` 新增 `hasAuthRule()`（只看节点在不在、不看 `authopen`，带 `system` 标签缓存），并把 `getAuthRuleId()` 的缓存也打上 `system` 标签；③`security.php` 的 `auth()` 拆成三分支（没节点 / 有节点但 `authopen=0` / 有节点且 `authopen=1`），`$strict` 只拦第一种，同时补上「查不到管理员记录返回 0」；④`dchaxun` 导出按钮改 `auth('.../export', true)`（宿主与插件两份视图）。**行为变化**：未配节点的导出对非超管关闭（超管不受影响，否则漏配时连管理员都进不去）；`import` 未纳入名单（`dchaxun.chaxun/import` 没节点，纳入会把导入功能对非超管直接关掉）。**验证**：4 个 PHP 文件 `php -l` 通过；实跑 `hasAuthRule`/`getAuthRuleId`（`writeoff/export` false + NULL、`index/export` true + 715）；用 `group_id=4` 账号模拟会话跑七组 `auth()`，`writeoff/export` 非严格 1、严格 0，有节点的走原逻辑（该组未被授权 715 仍为 0，与改动前一致）；`system` 标签清缓存实测生效；测试会话已清理。**回滚**：删 `$strictAuthActions` 与那段判定（`Common`）、删 `CacheService::hasAuthRule()`（并把标签缓存改回）、`auth()` 还原为「`authopen=1` 查不到就按 `$strict` 返回」，视图去掉 `true`。 |
| 2026-11-06 | 后台通用导出 `Curd::export()` 重构为「配置驱动 + 流式」，成为全项目可复用的导出入口（无数据库变更）。**背景**：原实现分两条路——没配列时 `select()->toArray()` 全表进内存再走 PhpSpreadsheet（3 万行×9 列峰值 246MB），配了 `export_fields` 时另手写一套 PhpSpreadsheet 单元格样式（列宽、表头底色、逐格字体），两份逻辑都要维护；且自动模式写死 `order('id','desc')` 把列表排序丢了、`memory_limit` 放开成 `-1`。**改法**：①`Curd::export()` 收成薄壳：取 `buildTableParames()` 的筛选与排序 → `buildExportColumns()` 出列配置 → `buildExportQuery($where, $sort)->cursor()` 边取边交给 `Excel::exportStream()` 写盘，两条路合一，内存降到 `exportStream` 同一量级（30 万行峰值 4MB）；②新增可声明属性 `$exportName` / `$exportFields` / `$exportMemoryLimit`（默认 512M），并把列构建、查询构建、文件名构建拆成 `buildExportColumns()`、`buildExportColumnsFromTable()`、`buildExportQuery()`、`buildExportFilename()` 四个可重写钩子，后续模块只声明配置或重写钩子，不必复制方法体；③`map`（下拉翻译）用回调实现，配置里没有的值原样保留，不像 `selectd` 那样查不到就留空；④`Excel::exportStream()` 增加第 5 个参数 `$style`，支持 `width`（像素）/`font_name`/`font_size`/`header_bg`，并给 `cellText()` 补 `DateTimeInterface` 分支（模型 `$type` 转成日期对象时不再致命错误）、给 `formattingField()` 补空字段名短路（`function` 列不写 `field` 也不会拿空键取数）；⑤清掉未使用的 `use jianyan\excel\Excel;`（该依赖没装）。**行为变化**：自动模式改为跟随列表排序（原来恒定 id 倒序）；后台导出统一浅绿表头 + 微软雅黑；单元格仍按字符串写入，纯数字内容不变科学计数法、不丢前导零。**验证**：两文件 `php -l` 通过；用 `addon_dchaxun_writeoff_log`（2 行）反射调用实跑——自动模式得 20 列、表头取字段注释、SQL 为 `ORDER BY writeoff_time ASC`（跟随 `sort_by`/`sort_order`）、生成的 xlsx 读回 2 行与库内一致；声明模式 6 列实跑，`map` 命中翻译成「商店(已映射)」、未命中保留「餐饮」，`date` 列格式化为 `2026-11-03 19:48:16`，`formatter` 计算列输出 14/16，60/160 像素写成 7.9/22.1 字符宽，表头底色 `CDF79E` 与字体 Microsoft Yahei 均落盘；峰值内存 12MB（含 PhpSpreadsheet 读回校验）。**回滚**：`git checkout` 两个文件即可（`exportData()` 与 `exportStream()` 旧调用方式都还兼容），无数据需回滚。 |
| 2026-11-06 | `extend/tools/excel/Excel.php` 新增流式导出 `exportStream($rows, $header, $filename, $path)`（无数据库变更）。**背景**：原 `exportData()` 要求先取完整数组，且用 PhpSpreadsheet 把整本表建在内存里，实测 3 万行×9 列峰值 246MB；核销台账导出靠 `ini_set('memory_limit','-1')` 硬扛。**改法**：新增 `exportStream()`，数据源可以是生成器，逐行格式化、逐行交给 openspout（`openspout/openspout v4.28.5`，`composer.json` 里早有这个依赖、此前未被业务代码使用）写盘；表头规则与 `exportData()` 完全一致（text/date/selectd/function、`a.b` 点式取值）；`$path` 为空走 `openToBrowser()` 直接下载，非空则写文件并返回 true（便于命令行核对）；单元格统一按字符串写（纯数字不变科学计数法、前导零不丢、`=` 开头不当公式），超过 32767 字符截断；清残留缓冲前先判 `ob_get_level()`——直接 `ob_end_clean()` 在无缓冲区时会被框架错误处理器升级成异常。**实测**：1 万 / 10 万 / 30 万行 × 9 列峰值均为 4MB（`memory_limit=128M` 下 30 万行 59 秒导出 13.3MB 文件）；同样数据量旧方案 3 万行即 246MB。**未改**：`exportData()` 与仍在用它的 `app/admin/traits/Curd.php` 通用导出保持原样（**注：同日随后一条记录已把 `Curd::export()` 改为走 `exportStream()`，不再用 `exportData()`**）。 |
| 2026-11-05 | 异常日志补请求现场，解决线上 `[0]方法参数错误:id` 这类记录无法定位的问题（无数据库变更，只改 `app/ExceptionHandle.php`）。**背景**：`APP_DEBUG=false` 时框架 `Handle::report()` 只记 `[代码]消息`，日志里只有 `[0]方法参数错误:id`，看不出是哪个页面、什么请求触发的；`config/log.php` 的 `record_trace` 又是注释状态。**改法**：重写 `report()`，抛 `Throwable` 时走 `$this->app->log->record($this->buildReportLog($exception), 'error')`；`buildReportLog()` 拼「`[代码]消息 | 请求方法 完整URL | 控制器/操作 | ip | 异常文件:行号 | GET={} | POST={}`」；`dumpRequestData()` 对 `password` / `pwd` / `repassword` / `token` / `__token__` / `secret` / `key` 等键名统一打码成 `***`，数组字段折叠为 `[array]`，`json_encode` 后超过 2000 字节截断并标「...(已截断)」；URL 里形如 `?token=xxx&id=15&key=yyy` 的敏感参数同样用正则替换为 `***`（保留 `id` 等业务参数）。**兼容**：`config/log.php` 打开 `record_trace` 时自动追加 `getTraceAsString()`，开关仍是配置文件里的那一个；`isIgnoreReport()` 命中时直接返回（`HttpException` / `HttpResponseException` / `ModelNotFoundException` / `DataNotFoundException` / `ValidateException` / `AuthenticationException` 照旧不记）；增强逻辑自身抛异常时 `parent::report()` 回退，不影响异常处理主流程；`render()` 未改动。**验证**：`php -l app/ExceptionHandle.php` 通过；实跑得 `[2026-11-05T15:06:23+08:00][error] [0]method param miss:id | GET http:// | -/- | ip=0.0.0.0 | E:\web\...\runtime\mcp_php_...php:24 | GET=[] | POST=[]`；脱敏正则实测 `?token=abc123&id=15&key=zzz&tab=1#frag` → `?token=***&id=15&key=***&tab=1#frag`。**回滚**：把 `report()` 改回 `parent::report($exception);` 并删除 `buildReportLog()` / `dumpRequestData()` 两个方法即可（日志会退回只记代码与消息）。 |
| 2026-11-05 | 后台编辑弹层补 `id` 隐藏域，兜住「编辑自定义字段 / 编辑证书信息点保存报 `方法参数错误:id`」（无数据库变更，改 3 个模板）。**背景**：`Fields::edit($id)`、`Chaxun::edit($id)` 用反射绑定必填参数 `$id`，而 `id` 只存在于 URL 的 `?id=` 里（`Fields::index()` 拼 `parameter='?table='.$table`，`toolSpliceUrl()` 再补 `&id=`）；layui `form.js` 在没人注册 `form.on('submit(过滤器)')` 时返回 `undefined`、jQuery 不阻止默认动作，浏览器原生 GET 提交会按 HTML 规范用表单数据整体替换 action 的 query 串，`id` 与 `table` 一起丢光 → 报此错并返回 HTML 错误页，前端弹不出提示。**改法**：`app/admin/view/system/fields/_form.html` 在 `<form>` 后加 `{if !empty($row.id)}<input type="hidden" name="id" value="{$row.id}">{/if}`（`add.html` 与 `edit.html` 共用该模板，加 `{if}` 是为了新增页不插入空主键）；`app/admin/view/dchaxun/chaxun/edit.html` 与插件目录副本 `addons/dchaxun/app/admin/view/dchaxun/chaxun/edit.html` 同步加 `<input type="hidden" name="id" value="{$row.id|default=''}">`。**验证**：用 `View::display()` 实测三场景（有 id 输出 `[ID=15]`、无 id 不输出、空串不输出），真实 `SystemField` 模型对象（`id=15` / 空模型）结果一致；核对 `TablHandle::UpdateField` / `AddField`、`PublicUse::Conversion` 只按名字取 `field` / `type` / `lang` / `default` 等键，多出的 `id` 对其无影响；`file_map.json` 只记路径映射无哈希，已登记的表单文件改内容无需补登。**备注**：这是兜底改动，`Fields::edit()` 用 `isAjax()`、`Chaxun::edit()` 用 `isPost()` 判断保存，若仍退化成原生 GET 提交则不会保存（但不再抛参数错误）；同批上报的 `app/admin/view/system/models/index.html` 第 21 行「修改」按钮 `data-open="system.models/edit"` 不带 id、与 `Models::edit($id)` 必填参数矛盾，已定位但**尚未修改**。**回滚**：删掉上述三个模板新增的 `id` 隐藏域行即可。 |
| 2026-11-04 | `dchaxun` 查询管理列表新增「证书数量」列，显示每个证书查询的总记录数与待审核数，有待审核时红色高亮提醒。**后端**：宿主 `app/admin/controller/dchaxun/Chaxun.php` 与插件目录副本 `addons/dchaxun/app/admin/controller/dchaxun/Chaxun.php` 同步，新增 `use think\facade\Cache` 与私有方法 `getCertCountStats(array $list): array`：收集本页所有证书查询（`is_cert=1`）的表名去重，先查缓存（键 `dchaxun_cert_stat_{表名}`，TTL 300 秒），未命中的表逐表一条 SQL（`SELECT COUNT(*) AS total, SUM(status=0) AS pending`）条件聚合取回总数与待审核数，写入缓存；`index()` 返回列表前调用该方法，给每行附加 `cert_total` 与 `cert_pending` 两个虚拟字段。**前端**：`public/static/admin/js/dchaxun/chaxun.js` 与插件目录副本 `addons/dchaxun/public/static/admin/js/dchaxun/chaxun.js` 同步，在 status 列后、create_time 列前新增 `cert_count` 列（宽 130），`templet` 内判断 `is_cert != 1` 返回空，否则显示「N 条」，`cert_pending > 0` 时追加红色圆角徽标「M 待审」（`background:#FF5722;color:#fff`）。**性能**：每个证书表每次请求最多一条聚合 SQL，命中缓存后零查库；缓存 5 分钟过期自动刷新，翻页不会重复 COUNT。**验证**：两份 PHP `php -l` 通过，两份 JS `node --check` 通过。**回滚**：删除两个 Chaxun.php 的 `getCertCountStats()` 方法与 `index()` 内的统计附加段、删除两个 chaxun.js 的 `cert_count` 列定义（无数据库变更）。 |
| 2026-11-04 | `dchaxun` 核销页 `addons/dchaxun/view/verifier/hexiao.html` 扫码体验第二轮修正（无数据库变更，只改这一个文件）。**现象**：前一轮把 Quagga 解码尺寸 `inputStream.size` 提到 1280 后，手机上画面卡顿、发灰，反而扫不出；且每次点「扫码核销」都要重新挑镜头。**根因**：①解码尺寸 1280 让每帧解码时间翻倍，主线程被占住、预览掉帧，观感就是「糊了扫不动」（电脑上因为 CPU 快才只多 20 毫秒，所以本地验证不出来）；②取景框用 `box-shadow:0 0 0 9999px rgba(0,0,0,.42)` 做框外压暗，把整幅画面压暗 42%，看着像镜头糊；③抬分辨率时第一步请求 1920×1080（横屏），拿到就停，竖屏容器里画面被压扁，条码被横向拉窄；④镜头记忆只存 `deviceId` 一个键，微信里同一镜头的 `deviceId` 隔次打开会变，一匹配不上就重新自动挑一遍，而自动挑选可能挑到糊的那颗。**改动**：删除 `size` 让它回默认 800、`frequency` 15→10；取景框去掉压暗层只留 2px 白边与扫描线（`.is-hit` 由绿遮罩改为绿色发光 `0 0 14px`）；`upgradeSteps` 改为竖屏优先（1080×1920 → focusMode → 1920×1080 → 1280×720），`upgradeTrack` 停止条件改为「宽 ≥1000 且（非竖屏 或 高 ≥ 宽）」，拿到横屏尺寸不算数继续往下试；镜头记忆改三级匹配 `deviceId → label → label 里的 camera 序号`（`saveCamera(cam)` 改为收镜头对象，同时写 `dchaxun_camera_id` / `_label` / `_no` 三个键），新增 `pickedThisSession` 保证同一次打开只自动挑一次（防止微信里写不进本地存储时反复挑），`openDefaultCamera(done, remember)` 在自动挑选全失败时把实际拿到的镜头记下来；记忆加版本号 `CAMERA_MEMO_VERSION='2'`，旧版只存 deviceId 的记忆（可能正好是糊的那颗）升级后自动清空一次，强制重新挑一遍。**验证**：`node tmp\check-hexiao.js` 语法 OK、内联脚本 1115 行、ES5 闸门通过；`node tmp\upgrade-test.js` 从 HTML 里抽出 `upgradeTrack` 用假 track 跑四个分支全部 PASS（支持 1080×1920 一次命中；只支持横屏时依次试完 4 步不停在横屏；全不支持时 4 步收手不死循环；已是 1440×3200 时第 2 步命中）；`node tmp\camera-memo-test.js` 用假 localStorage 跑七个分支全部 PASS（旧版记忆被复位、deviceId 变了按 label 命中、label 也变了按 camera 序号命中、全不匹配返回 -1、重开页面记忆仍在、单镜头机型不越界）。**第三轮（用户反馈：换镜头会跳到别的镜头、刷新后仍要重挑）**：①**根因是一个执行顺序错误**：`loadSavedCamera()` 写在初始化区（变量声明之后）就调用了，而 `var CAMERA_MEMO_VERSION = '2'` 写到了四百行之后，调用那一刻常量还是 `undefined`，与本地存的 `'2'` 永远不相等，于是每次刷新都判定成「旧记忆」而清空重挑；修法是把常量移到变量声明区（初始化调用之前），并在注释里标明为什么不能写在后面。②镜头记忆改双存储：新增 `readMemo` / `writeMemo` / `dropMemo`，读的时候先读 localStorage、读不到再读 sessionStorage，写的时候两边都写（微信里 localStorage 偶发不可用时，同一个标签页刷新仍然记得住）。③循环切换改为镜头列表：新增 `.cam-panel` 底部弹层（`.cam-box` / `.cam-item` / `.cam-item__tag`，绝对定位 z-index 5 盖在取景层上），`openCamPanel()` 列出所有后置镜头，当前镜头高亮并标「正在使用」，其余显示自动挑选时量到的清晰度分数（`cameraScores`，挑选时逐个写入），`useCamera(index)` 切换并立即保存；`switchCamera()` 已删除，按钮文案改为「选择镜头（当前 camera N）」；点空白处或「取消」收起，关闭取景层时一并收起。**第三轮验证**：`node tmp\camera-memo-test.js` 扩到八个分支全部 PASS（新增「localStorage 读写全抛错时仍靠 sessionStorage 记住」与「刷新一次后记忆不被误删」两个用例，后者正是这次的 bug）；`node tmp\check-hexiao.js` 语法与 ES5 闸门通过（内联脚本 1222 行）；用 390×845 手机视口在真实浏览器里量选镜头面板：铺满 390×845、贴底布局、上圆角 16 像素、最大高度 642 像素（76vh）、三个列表项高约 45 像素、当前项边框 `rgb(18,148,95)`、标签色 `rgb(94,224,164)`、无横向溢出。**第三轮回滚**：删 `.cam-panel` 相关样式与结构、`openCamPanel` / `closeCamPanel` / `buildCamList` / `useCamera`，按钮事件改回循环切换；`readMemo` / `writeMemo` 换回直接读写 localStorage。**回滚**：①想恢复 1280 解码就加回 `size: 1280` 与 `frequency: 15`；②想恢复压暗就把 `.scan-frame` 的 `box-shadow` 改回 `0 0 0 9999px rgba(0,0,0,.42)`；③想恢复旧的横屏优先就把 `upgradeSteps` 前两项换回 `1920×1080` 并把 `upgradeTrack` 的判定还原为 `width >= 1000`；④镜头记忆回滚需同时改 `loadSavedCamera` / `saveCamera` / `findCameraIndexById` 三处签名，旧键 `dchaxun_camera_id` 仍可用。**备注**：识别能力提升已撤回，手机上想扫更小的码请把手机靠近条码；新增的三个 localStorage 键（`_label` / `_no`）在清缓存后会自动重建，无需迁移。 |
| 2026-11-04 | `dchaxun` 核销页换扫码库并解决「一维码扫不出来」。**背景**：`html5-qrcode` 在微信内置浏览器里对一维条形码识别能力不足，用户实测画面能出来但永远零结果。**换库**：引入 Quagga2（`@ericblade/quagga2` 1.13.0 的 `dist/quagga.min.js`，157403 字节），本地化放到 `public/static/addons/dchaxun/verifier/quagga2.min.js` 并镜像到插件目录 `addons/dchaxun/public/static/addons/dchaxun/verifier/`，`file_map.json` 已补登；`hexiao.html` 先引它，`window.Quagga` 不存在时自动退回原来的 html5-qrcode，保证功能不整体失效。**两个静默缺陷**：① `Quagga.init()` 只准备管线与解码画布，必须在回调里再显式调 `Quagga.start()` 才开始逐帧识别，漏写表现为取景正常、无报错、零结果；② `locate:true` 时定位器在真实画面上找不到条码（连自生成的干净 Code128 小图、倾斜 15° 的画面都会静默返回空），改为 `locate:false` 整帧解码，同时保留 `numOfWorkers:0` 避免 Blob Worker 在内核不可用。**取流顺序**：Quagga 的解码画布在流就绪时按视频当时真实尺寸一次算定，所以改成「自己 `getUserMedia` 取流 → 逐级 `applyConstraints` 抬分辨率 → 临时接管 `navigator.mediaDevices.getUserMedia` 把这条高清流交给 Quagga.init」。**多镜头机型（关键）**：`facingMode:'environment'` 只说明「要后置」，多摄机器上系统给的可能是超广角/微距镜头，画面本身糊、抬分辨率救不回来；改为枚举 `enumerateDevices()` 取后置列表，用 `deviceId` 指定镜头。首次启动逐个镜头各拍一帧、缩到短边 240 算拉普拉斯方差打分，自动选最清晰的并写入 `localStorage`（键 `dchaxun_camera_id`），之后直接用；取景框下方保留「画面不清楚？换个镜头（当前 camera N）」按钮循环切换并覆盖记忆，无记忆或列表对不上时保持浏览器默认流，不主动换以免切到前置。**探测器实现要点**：探测用的 video 必须挂进页面（屏幕外 2px、透明），否则部分内核不出帧；每两次探测间隔 120ms 让摄像头真正释放；对焦需要时间，开流后等 500ms 再采样。**能力边界（本地实测）**：条码横向占画面宽 ≥50% 才稳定可解（46% 失败），轻/重高斯模糊均可解，歪 8° 可解、歪 15° 需 `locate:false`。**验证**：`tmp/qg-live.html` 用 `canvas.captureStream` 造流跑通 init→start→onDetected，3 秒内连续解出 `1234567890123456` 共 45 次；`tmp/measure-test.html` 直接抽取 `hexiao.html` 里的 `measureVideo` 打分，清晰 7172 / 轻糊 4397 / 重糊 3056 / 纯条码图 5333，单调正确且选中清晰那张；内联脚本语法与 ES5 闸门通过。**回滚**：`hexiao.html` 还原为 html5-qrcode 版、删除 `quagga2.min.js`（宿主与插件两处）及 `file_map.json` 对应条目（无数据库变更）。**待办**：真机复测通过后删除调试页 `public/scan-diagnose.html`。**第二轮（真机确认清晰度已解决后）**：①解码尺寸默认会把画面缩到 800 像素再解码，条码跟着变小；实测对比 0/1080/1280/1600/1920 五档，占宽 55% 与 46% 的码在 800 下全失败、1280 起全部成功（电脑上一帧只多 20 毫秒），故 `inputStream.size=1280`、`frequency` 15（**该项在真机上导致画面卡顿、反而扫不出，已由本日后一条记录撤回，size 与 frequency 均已还原**）；②`canvas.createOverlay:false`，不用库自带的覆盖画布（它会往取景层插一块跟画面等大的 canvas 把布局撞乱），实测覆盖画布数量为 0；③页面加固定取景框：`.reader-wrap`（定位基准 + overflow:hidden 裁压暗）+ `.scan-frame`（框外 `box-shadow:0 0 0 9999px` 压暗、扫描线 `scanMove` 动画），识别成功加 `is-hit` 变绿（`var(--ok)` 即 #12945f）+ 隐扫描线；**选固定框而非追踪框的原因**：`locate:false` 返回的 box 是整帧矩形，要真框必须开定位器，而实测开定位器后占宽 46% 的码从能识别变识别不出，且微信扫一扫本身也是固定取景框；④提示音：Web Audio 合成 2000Hz 短音（增益快速下降），不进额外音频文件；点击扫码按钮时 `primeAudio()` 预热音频上下文（微信/iOS 需在用户手势里建）；`onScanSuccess` 里先把声音放出去，结果卡片至少等 260 毫秒再弹，保证「响完才出结果」（网络异常与查码失败分支同样走 `afterBeep`）。**验证**：`tmp/qg-live2.html` 用占宽 55% 的图（默认 800 下扫不出）在新配置下 3.8 秒识别 6 次、覆盖画布数 0；`tmp/frame-preview.html` 实测取景框 337×203 居中、压暗阴影 0.42、识别后边框色 rgb(18,148,95) 且阴影转深绿（**其中压暗层因真机上看着发灰已在后一条记录中改为细边框，边框/变绿/扫描线保留**）；内联脚本语法与 ES5 闸门通过（1034 行）。**回滚**：还原 `size` / `frequency` / `canvas.createOverlay` 三处配置，删除 `.reader-wrap` / `.scan-frame` 样式与 HTML 结构（恢复 `.reader` 自身 max-width），`onScanSuccess` 去掉 beep/flash/afterBeep，删 `primeAudio`/`playBeep`/`flashFrame` 与 `beepCtx`。 |
| 2026-11-04 | 后台表格按钮新增公共「直接跳转」方式 `method: 'target'`（easy-admin 层，供全项目复用）。**改法**：`public/static/plugs/easy-admin/easy-admin.js` 的 `buildToolbarHtml()` 与 `buildOperatHtml()` 各加一个分支，`method: 'target'` 时输出 `data-target-url="地址"`；`listen()` 中新增 `[data-target-url]` 事件委托：读按钮自身 `target` 属性决定跳转方式，不写默认 `_blank`（`window.open`），`_self` 用 `window.location.href`，地址统一过 `admin.url()`（`http(s)://` 与 `/` 开头原样，其余补后台模块前缀）。**使用**：`{ text:'查询页', url:'/h5/login', method:'target', extend:'target="_blank"' }`，不再需要在控制器 JS 里手写监听。**同步改动**：`public/static/admin/js/dchaxun/index.js` 的「查询页」按钮由 `method:'none'` + `ymwl-event="query"` 改为 `method:'target'`，并删除页内那段自定义 click 监听；`public/static/admin/js/dchaxun/verifier.js` 的「登录页」按钮改为 `method:'target'`，地址由 `dchaxun/verifier/login` 改为 `/h5/login`（原地址是后台控制器路径，`app\admin\controller\dchaxun\Verifier` 没有 `login` 方法，打开会 404；核销员登录页的实际入口是插件伪静态 `/h5/login`）。两份文件已同步回插件目录 `addons/dchaxun/public/static/admin/js/dchaxun/`（其中 verifier.js 副本原本缺失「登录页」按钮，本次一并对齐）。**验证**：4 个 JS 文件 `node --check` 通过；宿主与插件副本逐行对比无差异；浏览器点击效果待人工确认。**回滚**：删除 easy-admin.js 中两处 `else if (method === 'target')` 分支与 `[data-target-url]` 监听，把两个控制器 JS 的按钮还原为 `method:'none'` + 原 `extend` 与页内监听（无数据库变更）。 |
| 2026-11-04 | `dchaxun` 后台数据列表的「打印」按钮改为按查询类型显示：`public/static/admin/js/dchaxun/index.js` 与插件目录副本 `addons/dchaxun/public/static/admin/js/dchaxun/index.js` 同步，把原来直接写在 `ea.table.render` 里的工具条数组抽成变量 `toolbar`，只有证书查询（`CONFIG.is_cert != 0`）才把「打印」按钮追加进去；普通查询（`is_cert=0`）不再显示该按钮，判断口径与同文件第 29 行「证书预览」列保持一致。**原因**：普通查询不生成证书，点打印只会打开一张空页。**验证**：两份文件 `node --check` 通过（退出码 0），浏览器实际效果待打开普通查询列表人工确认。**回滚**：把 `toolbar` 变量还原为 `ea.table.render({ toolbar: [...] })` 内的字面量，并把打印按钮那段放回数组末尾即可（无数据库变更）；`file_map.json` 里该文件条目已存在，无需补登。 |
| 2026-11-03 | `dchaxun` Excel 导入的「显示值还原成库内值」逻辑从控制器提取成公共函数，与 `real_field_val()` 形成正反配对。**改法**：①`app/common/functions/data.php` 新增 `real_field_val_reverse($field,$value)`：日期/日期时间把「2026年11月3日」「2026/11/03」这类写法转回时间戳（已是纯数字的原样保留），下拉/单选/开关按 `option` 的「键:显示文本」把文本翻回键（直接填键也认），联动多选转交 `lcheckbox_names_to_ids()`；②新增 `lcheckbox_names_to_ids()`：把门店名称列表（英文逗号、中文逗号、顿号都认）还原成门店 ID，关联表映射按「表+主键+名称字段」静态缓存，每次请求只查一次库，重名取第一条，匹配不到的名称原样保留便于发现填错；③宿主 `app/admin/controller/dchaxun/Index.php` 与插件目录副本的导入循环各删掉 27/30 行内联 switch，改为调用该函数，并把导入用的字段查询从 `field,formtype,option` 补到带 `join_table` / `relationship_primary_key` / `foreign_key`（否则反向拿不到关联表信息）。**行为变化**：宿主那份原先只有 `select`/`radio` 分支、没有 `switch`，导入模板里「可否核销」写「是/否」不会被还原成 1/0（会原样往 TINYINT 列写中文），提取后两份统一按 `switch` 处理。**验证**：3 个 PHP 文件 `php -l` 通过；用真实字段配置实测 `2026年11月3日` → `1793635200`、`2026/11/03` → 同值、`1730592000` → 原样；`是` → `1`、`否` → `0`、`已核销` → `1`；`城东旗舰店,城西分店` → `2,3`、顿号分隔同值、`2,3` → `2,3`、`城东旗舰店,不存在的店` → `2,不存在的店`、空 → 空；正反往返 `2,3 → 城东旗舰店,城西分店 → 2,3` 与 `1 → 是 → 1` 均一致。**回滚**：还原两个控制器中的原 switch 段与字段查询，删除 `real_field_val_reverse()` / `lcheckbox_names_to_ids()`（无数据库变更）。 |
| 2026-11-03 | `app/common/functions/data.php` 的 `real_field_val()` 补上 `lcheckbox`（联动多选）显示值转换：库里存的是英文逗号分隔的关联表主键（如归属门店 `2,3`），展示时按字段配置的 `join_table` / `relationship_primary_key` / `foreign_key` 翻译成关联表名称（`2,3` → `城东旗舰店,城西分店`）。实现为新增全局函数 `relate_names_by_ids($table,$pk,$nameField,$value)`：同一次请求内按「表+主键+名称字段」静态缓存已查结果，列表/导出逐行转换只查一次库；空值返回空，`join_table` 为空或表名不合法（非字母数字下划线）时原样返回，主键全部查不到时也原样返回 ID 便于排错。**影响范围**：后台 Excel 导出与前台查询结果页、证书合成都会走 `real_field_val()`，但只有字段配置里带 `join_table` 才生效——`dchaxun\Index::export()`（字段 SQL 只取 `field,name,xsname,width,rule,formtype,option`）、前台 `res()` 的展示字段查询、`zs()` 的字段查询都没取 `join_table`，后经确认已一并补上：宿主 `app/admin/controller/dchaxun/Index.php` 与插件目录副本的导出字段 SQL 各补三列，前台控制器 `addons/dchaxun/controller/Index.php` 的 `res()` 展示字段与 `zs()` 字段查询各补三列，现在导出 Excel、前台结果页、证书合成遇到 lcheckbox 都会翻译成门店名称。**验证**：`php -l` 通过；项目内实跑 `real_field_val()` 确认 `2,3` → `城东旗舰店,城西分店`、空值 → 空、`999`（不存在的门店）→ `999`、非法表名不查库、非 lcheckbox 字段行为不变；按改动后的三条查询语句实跑，导出字段（20 个）、前台展示字段、证书合成字段的返回键均含 `join_table` / `relationship_primary_key` / `foreign_key`，归属门店 `2,3` 在三处都翻译为「城东旗舰店,城西分店」。**回滚**：还原上述四个文件的查询语句、删除 `real_field_val()` 里的 `lcheckbox` 分支与 `relate_names_by_ids()` 函数（无数据库变更）。**顺带发现**：当时宿主的 `export()` 里还留着调试残留 `var_dump($arr_fields)`（导出前）、`var_dump($value)`（每格）与 `exit()`（写完第一行就退出），插件目录副本没有（后台实际走宿主文件，导出会中断）；后续检查时这三行已被清理，导出恢复为写完整表后再退出。 |
| 2026-11-03 | `dchaxun` 修复核销码可能跨证书表重复导致串号。**现象**：后台生成核销码只在当前表判重（`Index::getUniqueWriteoffCode()` 原写法 `Db::name($this->table)->where('writeoff_code',$code)->count()`），而前台 `Verifier::check()` 是逐表扫全部证书表、命中第一条就返回，台账 `uk_writeoff_code` 又是全局唯一——两张表出现同码时，先核销的一张会把另一张的码判成「已完成核销」，另一张证书直接作废；证书表的 `idx_writeoff_code` 只是普通索引，数据库层也不拦重复。**改法**：①`app/admin/controller/dchaxun/Index.php` 与插件目录副本新增 `getWriteoffScopeTables()`：取 `addon_dchaxun` 登记的全部表（**含停用表**，停用表以后可能重新启用）并用 `SHOW COLUMNS` 确认带 `writeoff_code` 列，当前表始终在内，静态缓存每次请求只算一次；`getUniqueWriteoffCode()` 改为遍历全部表判重，仍最多重试 5 次。②`addons/dchaxun/controller/Verifier.php` 的 `findWriteoffSource()` 改为 `findWriteoffSources()`：每张表 `limit(2)` 取行、命中 2 条以上立即返回（同一张表里重复两行也能发现）；`evaluateCode()` 命中 0 条报「未找到该核销码」，**命中多于 1 条直接返回 `state=invalid`「该核销码存在重复记录，请联系管理员处理」并写 `Log::error`**，不再猜是哪张表，从根上避免串号。**影响**：新增/编辑单条多 1~2 次带索引的等值查询（毫秒级）；批量导入每行多 N 次（N=证书表数量），证书表变多或导入量大时需改为预载内存集合。**验证**：3 个 PHP 文件 `php -l` 通过；查 `vendor/topthink/think-orm` 的 `Mysql::parseKey()` 确认 `field('table')` 会自动加反引号（`table` 是保留字，安全）；数据库连接当前不可用（2006），实机回归未执行，待库可用后按「A 表取码 → 手工往 B 表插同码 → 前台 check 应返回重复」验证。**回滚**：还原上述三个文件（本次无数据库变更）。**顺带发现（未改）**：查表清单缓存 5 分钟且只认启用表，新建查询表后 5 分钟内新码扫不到；表停用后其码会提示「未找到该核销码」。 |
| 2026-11-03 | `dchaxun` 修复新建查询表时 `system_field` 出现重复字段配置（实测「测试查询」`addon_dchaxun_ceshichaxun` 有 8 组重复：id 100-107 与 108-115；前者是首次失败留下的，后者随 `addon_dchaxun` 记录 id=3 一起成功写入）。**根因**：`addons/dchaxun/fun.php` 的 `zhengshu_create_chaxun_table()` 先逐条写 `system_field` 再 `CREATE TABLE`，而 MySQL 的建表属于 DDL，执行前会隐式提交当前事务，等于把刚写的字段配置提前提交；之后只要建表或后续插入失败，调用方（`Chaxun::add()`、编辑页导入模板分支）的 `Db::rollback()` 就回滚不掉，重试一次就多一套配置。**改法**：①字段配置先只收集进 `$field_rows` 数组，不再边循环边插库；②建表提到最前面，成功后 `Db::connect()->close()` 把 ORM 残留的事务计数清零（实测：外层事务被 DDL 隐式提交后，不清零的 `startTrans()` 只走 savepoint 分支、不发 `BEGIN`，插入仍会直接落库）；③再开事务：先按 `table` 删掉同名表的历史残留字段配置，再写 `system_field` 与 `addon_dchaxun`，统一 `commit`；④任一步失败回滚事务并 `DROP TABLE IF EXISTS` 删掉本次建出的表（建表是 DDL，无法随事务回滚，只能这样补偿），保证重试从干净状态开始。**副作用**：调用方在调用前开的 `Db::startTrans()` 会被建表 DDL 隐式结束，故建表之后的 Excel 数据导入仍不受事务保护（与改动前一致，本次未改调用方）。**验证**：`php -l` 通过；事务状态探针确认「DDL 隐式提交后未清零 → inTransaction=N」「close() 后 → inTransaction=Y」；全表扫描确认重复范围仅上述 8 组。**回滚**：还原 `addons/dchaxun/fun.php` 该函数。**遗留**：存量 8 组重复中 id 100-107 为废弃副本（delete 后须备份），需人工确认后再清理。 |
| 2026-11-03 | `dchaxun` 门店新增「扫码核销方式」开关。**数据库**：`ymwl_addon_dchaxun_store` 在 `writeoff_periods` 之后新增 `auto_writeoff` `tinyint(1) unsigned NOT NULL DEFAULT 0`（注释「扫码自动核销(0:手动确认,1:自动核销)」）；改前已 `db_backup` 备份（4 行 → `runtime/backup/ymwl_addon_dchaxun_store_20261103_200649.sql`），存量门店默认 0＝手动确认，行为不变；回滚：`ALTER TABLE ymwl_addon_dchaxun_store DROP COLUMN auto_writeoff`。`install.sql` 门店表定义已同步。**后台**：`add.html` / `edit.html`（宿主与插件目录副本）在「允许核销时间」后加 `lay-skin="switch"` 开关（文案「自动核销|手动确认」，编辑页按 `$row.auto_writeoff==1` 回显）；`Store::filterStoreData()` 新增 `auto_writeoff`（`isset` 且等于 1 才落 1，未勾选落 0，避免浏览器不提交开关导致旧值残留）；列表 `store.js`（两份）的「核销方式」列改为 `ea.table.switch` 可点开关（`filter: 'auto_writeoff'`、`tips: '自动核销|手动确认'`，无 `modify` 权限时降级为只读文字），点击直接 POST `dchaxun.store/modify` 保存；`Store::$allowModifyFields` 增加 `auto_writeoff`（宿主与插件副本），开关值 `'1'` / `'0'` 直接落库，切完 `modifyReload` 刷新列表。**前台**：`Verifier::buildSessionUser()` 带上门店 `auto_writeoff`；`evaluateCode()` 在门店存在后以门店表实时值写入返回字段 `auto_writeoff`（`check` / `writeoff` 的返回都带上）；`hexiao.html` 顶部扫码按钮下方显示当前模式，查码返回 `state=valid` 且 `auto_writeoff=1` 时不再显示「确认核销」，直接自动调 `/h5/writeoff`（摄像头扫码与手输券码同一规则，由需求方选定），成功仍走绿勾 1.4 秒回扫码；自动提交失败（网络异常/后台拒绝）把确认按钮交还给核销员，同一张码只自动提交一次，避免反复提交；`state=done` 仍只展示核销门店/时间/核销员。**验证**：`php -l` 通过（3 个 PHP 文件；后补 2 个 Store.php 与 2 个 store.js 复查同样通过），列表查询返回的 `auto_writeoff` 为 int（`1` / `0`，switch 内 `value === 1` 的严格比较成立），`$row->save(['auto_writeoff' => '1' | '0'])` 均写入成功并由 `TimeModel` 自动带 `update_time`，测试门店已还原为 0；`node --check` 与内联脚本语法检查通过、无 ES6 特性；反射调用 `evaluateCode()` 实测 `auto_writeoff=0 → state=valid 且返回 0`、`=1 → state=valid 且返回 1`，`buildSessionUser()` 返回含门店名与开关值，测试门店的时段/开关已还原原值。**待办**：若出插件升级包，需补 `addons/dchaxun/update/{version}.sql`（`ALTER TABLE ... ADD COLUMN auto_writeoff`）并提升 `info.json` 的 `version` / `build`。 |
| 2026-11-03 | `dchaxun` 拆开「可否核销」与「是否已核销」。原因：原 `is_writeoff` 显示名「是否核销」容易被读成核销结果，实际是「这个码能不能核销」的开关，核销成功后这一列仍是「是」。**数据库**（改前已 `db_backup` 备份 `ymwl_addon_dchaxun_zczszxcxxt` / `ymwl_addon_dchaxun_ceshichaxun` / `ymwl_system_field` 到 `runtime/backup/`，时间戳 20261103_152128）：两张证书表新增 `can_writeoff` tinyint(3) unsigned 默认 1（可否核销），把旧 `is_writeoff` 的值搬入后，`is_writeoff` 改为「是否已核销」，默认值由 1 改为 0；存量 5 行（`zczszxcxxt` 4 行、`ceshichaxun` 1 行）按台账回填 `is_writeoff`（台账 0 行，结果全 0）。`system_field`：id 86 / 93 改为「是否已核销」，`formtype=radio`、`option=0:未核销,1:已核销`、`form=0`、`edit=0`（后台只读）；新增 id 98 / 99 「可否核销」，`formtype=switch`、`option=1:是,0:否`、`sort=99`。**后端**：`addons/dchaxun/fun.php` 建表系统字段同步（新查询表直接带两个字段）；`Verifier::evaluateCode()` 改为判断 `can_writeoff`（历史表缺列时按允许放行，避免升级后老数据全部无法核销），核销成功后调 `markCertificateDone()` 把证书表 `is_writeoff` 标 1（台账仍是唯一依据，标记失败只记日志、不影响核销结果）；`app/admin/controller/dchaxun/Index.php` 与插件目录副本：列表行补 `can_writeoff` 默认 1，`modify()` 白名单 `is_writeoff` → `can_writeoff`。**前端**：`public/static/admin/js/dchaxun/index.js`（两份）——「可否核销」沿用可切换开关，「是否已核销」改为只读文字「已核销 / 未核销」。`is_writeoff` 不在新增/编辑表单里，保存时既不会被提交也不会被覆盖。**验证**：4 个 PHP 文件 `php -l` 通过；`FieldRenderService` 列定义确认 switch / select 正确、表单不含 `is_writeoff`；反射调用确认 `can_writeoff=1` 可核销、`=0` 返回「该核销码未开启核销」、`markCertificateDone()` 能把标记写 1，测试数据已还原。**回滚**：`UPDATE ymwl_addon_dchaxun_zczszxcxxt SET is_writeoff = can_writeoff`（`ceshichaxun` 同）→ `ALTER TABLE ... DROP COLUMN can_writeoff` → `is_writeoff` 改回默认 1 与原注释；`system_field` 删 98 / 99，86 / 93 改回 `name=是否核销`、`formtype=switch`、`option=1:是,0:否`、`form=1`、`edit=1`、`default=1`。 |
| 2026-11-03 | `dchaxun` 插件账本补齐（打包基准与卸载依据）。原因：安装是「移动」、卸载是「按账本移回」，`addons/dchaxun/file_map.json` 只登记了首版文件，门店 / 核销员 / 核销台账等二开新增的 20 个宿主文件从未补登，卸载时既不搬回也不删除，打包也会缺文件。处理：①按账本把 122 个文件从项目目录回补到 `addons/dchaxun/app/`、`addons/dchaxun/public/`，插件目录成为完整源码；②`file_map.json` 由 102 条补到 122 条（新增 Store / Verifier / Writeoff 控制器、DchaxunStore / DchaxunVerifier / DchaxunWriteoffLog 模型、store / verifier / writeoff 视图与 `index/print.html`、store / verifier / writeoff.js、verifier 三份静态资源），已登记条目未改动；③`db_map.json` 由 2 张补到 7 张（`addon_dchaxun`、`addon_dchaxun_ceshichaxun`、`addon_dchaxun_setup`、`addon_dchaxun_store`、`addon_dchaxun_verifier`、`addon_dchaxun_writeoff_log`、`addon_dchaxun_zczszxcxxt`），与 `SHOW TABLES LIKE 'ymwl_addon_dchaxun%'` 完全一致。自检：账本键在插件目录全存在、值在项目根全存在、宿主无漏登文件（untracked=0）。规则同步进 `addons/README.md` 与 `AGENTS.md`：账本与文件一一对应，新增补登、删除时源文件与条目一起删，已有条目不改。 |
| 2026-11-03 | `dchaxun` 新增「扫码核销 + 核销台账」。**数据库**（改前已 `db_backup` 备份 `ymwl_addon_dchaxun_zczszxcxxt` 到 `runtime/backup/ymwl_addon_dchaxun_zczszxcxxt_20261103_115949.sql`）：新建台账表 `ymwl_addon_dchaxun_writeoff_log`（`id` / `chaxun_id` / `data_table`（不含前缀）/ `data_id` / `writeoff_code` / `writeoff_name` / `writeoff_type` / `store_id` / `store_name` / `verifier_id` / `verifier_name` / `writeoff_time`（int 时间戳）/ `writeoff_date`（`Y-m-d`，供「今日/本月」走等值与前缀索引）/ `create_ip`；索引 `uk_writeoff_code`（**唯一**，并发重复核销只可能成功一次）、`idx_store_time` / `idx_verifier` / `idx_date` / `idx_chaxun`）；证书表加 `writeoff_name varchar(200)`（核销码名称，`issystem=1` 必填）与 `writeoff_type varchar(100)`（核销类型，`issystem=0` 下拉 `餐饮/商店`）、加 `idx_writeoff_code`，存量 4 行已回填（名称取证书名称/姓名，类型统一回填「餐饮」，需人工按实际业务改）；`system_field` 补 id 96 / 97 两条；`auth_rule` 新增「核销台账」（id 734，pid 709「查询系统」，`href=dchaxun.writeoff/index`，sort 3）。`install.sql` / `uninstall.sql` 已同步。**回滚**：`DROP TABLE ymwl_addon_dchaxun_writeoff_log`、`ALTER TABLE ymwl_addon_dchaxun_zczszxcxxt DROP COLUMN writeoff_name, DROP COLUMN writeoff_type, DROP KEY idx_writeoff_code`、删 `system_field` 96/97 与 `auth_rule` 734；改前用备份还原证书表。**后端** `addons/dchaxun/controller/Verifier.php` 新增四个公开动作：`check`（只读查码，返回 `state=valid|done|invalid`）、`writeoff`（仅 POST，**不信任页面传来的门店/名称**，按码重新取一遍后写台账；唯一索引冲突时按「已完成核销」返回）、`records`（渲染统计页）、`records_data`（JSON）；**方法名必须带下划线**——ThinkPHP 8 已移除 `url_convert`，URL `records_data` 不会映射到 `recordsData`（写成驼峰会 404）。判定顺序：找不到码 → 台账里已核销（返回门店/时间/核销员）→ `status<>1`「对应核销码信息未审核，无法核销」→ `is_writeoff<>1`「该核销码未开启核销」→ `store_ids` 为空「该核销码未配置可核销门店」→ 核销员未绑门店 → 门店停用 → 当前门店不在归属门店「当前门店无权核销，允许门店：…」→ 不在 `writeoff_periods` 时段「当前不在可核销时段，允许时段：…」→ 可核销；时段左闭右开、`start>end` 按跨零点。多证书表逐表等值查询（`SHOW COLUMNS` 校验有无 `writeoff_code`，表清单与列信息缓存 5 分钟）。**伪静态**：`/h5/records` → `dchaxun/verifier/records`，`addons/dchaxun/config.php` 的 `rewrite` 与 `config/addons.php` 的 `route` 两侧同步。**前台**：`view/verifier/hexiao.html` 重写（本地扫码库 `public/static/addons/dchaxun/verifier/html5-qrcode.min.js` 2.3.8 不走 CDN、非 HTTPS/无摄像头/权限被拒三类「环境不支持」提示、扫码后先 `check` 再出「核销码有效 + 确认核销」卡片、成功后绿勾 1.4 秒自动回扫码支持连续核销、手输券码兜底）；`view/verifier/records.html` 新增（今日/本月/累计、按类型 chips、日期范围、关键字、分页）；`mine.html` 底部「统计」标签接 `records_url`。**后台**：控制器 `app/admin/controller/dchaxun/Writeoff.php`、模型 `app/admin/model/DchaxunWriteoffLog.php`、视图 `app/admin/view/dchaxun/writeoff/index.html`、脚本 `public/static/admin/js/dchaxun/writeoff.js`（只读：4 张汇总卡 + 按门店/按类型次数报表 + 可筛选明细）。**两个坑**：① 模板内联 JSON 必须 `|raw`（`{$verifier_json}` / `{$store_options}` 不加会输出 `&quot;` 导致整段脚本语法错误）；② ThinkPHP 8 的 `find()` 在没有任何 `where`/`order` 时直接返回空，纯聚合查询要用 `select()` 取首行，否则汇总恒为 0；另 `writeoff_time` 是 int 时间戳，时间范围筛选需把 `Y-m-d H:i:s` 转时间戳（框架 `range` 分支已转，控制器再兜底一次）。**验证**：`php -l` 与 ES5 闸门全部通过；浏览器实测非 HTTPS 提示、查码有效、确认核销、重复扫码（显示门店/时间/核销员）、无权门店、无门店、手输兜底、统计页、后台卡片与报表、后台按名称/类型/门店/核销员/时间范围筛选与重置均正常，测完已删除测试台账行与临时会话。 |
| 2026-11-02 | `dchaxun` 核销员前台「我的」页新增修改密码（无数据库变更，复用 `/h5/profile`）。后端：`Verifier::profile()` 新增调用 `parsePasswordChange()`，`old_pwd` / `new_pwd` / `confirm_pwd` **三栏全部留空则不碰 `pwd` 列**，填了任意一栏即按改密码处理；必须验对原密码（`password_verify` 比对 bcrypt），新密码 6-32 位、与确认栏一致且不同于原密码，通过后 `password_hash(..., PASSWORD_BCRYPT)` 与资料一并写库；**校验不过直接返回中文提示且不写任何列**（避免「以为改了其实没改」）；没改密码时提示仍为「保存成功」。防暴力猜密码：原密码连错 5 次锁 10 分钟，计数键 `dchaxun_pwd_fail_{核销员id}`，与登录的 `dchaxun_login_fail_{md5(账号)}` **分开计数**，防止把改密码当成绕过登录锁定的口子；改密后会话立即作废：`profile()` 删掉会话里的 `dchaxun_verifier` 键（只删该键，同会话的后台 `admin` 登录状态不受影响），返回 `relogin=1` 与 `url`（登录页地址），前端就地提示并停 1.5 秒后跳登录页要求用新密码重新登录（顺便验一次新密码确实能用）；只改资料不改密码时会话保持有效不跳转。前端：`view/verifier/mine.html` 资料卡片内邮箱行之后新增「原密码 / 新密码 / 确认密码」三行（`type=password`、`maxlength=32`、`autocomplete=current-password` / `new-password`）与一行说明样式 `.form-note`，共用原「保存资料」按钮提交，提交前做同样的本地校验（密码不在前端 trim，首尾空格统一由框架全局过滤 `default_filter=trim` 处理，与后台设密码口径一致），保存成功后三个密码框一律清空不回填，会话失效分支统一走新增的 `gotoLogin()`；密文从不回传前端（`getProfile()` 字段列表不含 `pwd`）。验证：`php -l` 通过，内联脚本过 `.tmp_verify\es5check.js`（PASS），反射调用逐分支确认“全留空→不改密码 / 缺原密码 / 原密码错”返回文案，并真实 HTTP 验证 mine 页渲染与 profile 错密码返回（测试用临时会话文件与失败计数缓存已删除，`pwd`/`update_time` 测试前后 MD5 一致即未被误写）。回滚：删 `parsePasswordChange()` 与 `profile()` 中的三段调用、删 mine.html 三行密码输入与对应脚本即可，无数据需回滚。 |
| 2026-11-02 | `dchaxun` 视图目录重新分层：查询皮肤由 `view/{模板名}/` 迁到 `view/template/{模板名}/`，核销员页面由 `view/h5/` 迁到 `view/verifier/`，静态资源 `public/static/addons/dchaxun/h5/` 与插件源目录 `addons/dchaxun/public/static/addons/dchaxun/h5/` 同步改名 `verifier/`，保证重装时发布路径一致。同步修改：`Index::initialize()` 的 `view_path`、`Verifier` 三处 `fetch()`、核销员三页的样式/图片引用、后台配置页模板下拉的扫描路径与提示文字（只扫 `view/template/` 并过滤非目录项，核销员页面不会再被当成可选模板）。数据库 `addon_dchaxun_setup.template` 值不变（仍为 `blue` 等目录名），前台访问地址 `/h5/login` 等保持不变。 |
| 2026-11-02 | `dchaxun` 核销员个人资料与头像（**取代同日「我的」页内视图切换方案**）。数据库：`ymwl_addon_dchaxun_verifier` 在 `email` 后新增 `avatar varchar(255) NOT NULL DEFAULT ''`（注释「头像」），执行前已备份整表到 `runtime/backup/ymwl_addon_dchaxun_verifier_20261102_220424.sql`，回滚语句 `ALTER TABLE ymwl_addon_dchaxun_verifier DROP COLUMN avatar`（会丢头像路径）；`install.sql` 已同步。后台：列表新增头像列（32px 圆图，空显示「无」，模板拼接前统一转义）；新增/编辑表单新增头像上传（`data-upload` 单文件，png/jpg/jpeg/gif）；`filterVerifierData()` 补 `avatar` 并统一走 `normalizeAvatar()` 白名单（仅接受 `/upload/{来源}/{images|attach}/...` 站内路径，外链、`javascript:` 与带引号值一律置空，最长 255）。前台：新增独立「我的」页 `mine()` + `view/h5/mine.html`，核销页移除内嵌视图、底部「我的」改为链接；可改姓名/电话/微信/邮箱/头像，**登录账号与归属门店只读**（页面展示为只读项，`profile()` 后端白名单不含这两个字段，提交了也忽略）；`profile()` 校验姓名非空与邮箱格式，未提交 avatar 时不碰头像列，保存后刷新会话中的姓名；`avatar()` 复用 `UploadService::save`（source=dchaxun，png/jpg/jpeg/gif，≤2MB，登记 `system_uploadfile` 且 `admin_id=0`，真实图片内容校验），上传成功立即写库并返回新地址；头像/资料请求均校验登录态，失效返回「登录已失效」。样式：`mp-nav__user`、`tab-bar` 与 `--tab-active` 移到 `common.css`（插件源目录与宿主 `public/` 两份已同步）。路由：插件 `config.php` 的 `rewrite` 新增 `/h5/mine`、`/h5/profile`、`/h5/avatar` 三条；**`config/addons.php` 本次未手工修改**，需在后台「插件管理 → dchaxun → 设置」保存一次由框架同步；未同步期间 `addon_url()` 自动回退原生 `/addons/dchaxun/verifier/*` 地址，功能不中断。前台脚本保持 ES5（已过 `.tmp_verify\es5check.js`）。 |
| 2026-11-02 | `dchaxun` 核销页 `addons/dchaxun/view/h5/hexiao.html` 新增「我的」视图：底部「我的」标签改为 `data-tab="mine"`，点击后在**同一地址内**切换视图（不新增路由、不改后端），隐藏券码条与扫码主体，显示身份卡（渐变圆形头像取姓名首字、姓名、登录账号）、归属门店（未绑定时显示「未绑定门店」）与核销员编号，底部提供描边样式的「退出登录」；另加页脚与导航标题联动（核销⇄我的），底部标签 `is-active` / `aria-current` 同步。退出登录：先 `confirm` 二次确认，再异步 `POST` 到 `/h5/logout` 并带 `X-Requested-With`（后端返回 JSON），成功按返回 `data.url` 跳登录页，失败就地 `alert` 并恢复按钮（防重复点击，按钮内文字单独用 `span#logoutText` 替换以保留图标）。打开「我的」时用 `/h5/info` 静默刷新资料（后台改过的姓名/门店即时同步），会话失效（账号删除/停用）提示后用 `logout` 地址回登录页；网络异常静默不打断。内联脚本保持 ES5（不用 `let/const`/箭头函数/模板字符串），已过 `.tmp_verify\es5check.js`；视觉沿用 `common.css` 设计令牌（`--brand-orange` / `--grad-brand` / `--line` / `--radius-pill`）。 |
| 2026-11-02 | `dchaxun` 新增「核销员前台登录」：插件前台控制器 `addons/dchaxun/controller/Verifier.php`（`login` / `hexiao` / `info` / `logout`），视图 `addons/dchaxun/view/h5/{login,hexiao}.html`，静态资源源目录 `addons/dchaxun/public/static/addons/dchaxun/h5/`（`common.css`、`scan-illustration.png`，安装/重装时按 `public/` → 宿主 `public/` 规则发布，当前已同步到 `public/static/addons/dchaxun/h5/`）。伪静态新增四条（`addons/dchaxun/config.php` 的 `rewrite` 与 `config/addons.php` 的 `route` 两侧同步）：`/h5/login` → `dchaxun/verifier/login`、`/h5/hexiao` → `dchaxun/verifier/hexiao`、`/h5/info` → `dchaxun/verifier/info`、`/h5/logout` → `dchaxun/verifier/logout`，前台地址不再出现插件名；原生 `/addons/dchaxun/verifier/login` 的 GET 被框架 301 到 `/h5/login`。登录校验：`password_verify` 比对 bcrypt 密码（不复用 `ymwl_admin`），仅 `status=1` 允许登录；账号不存在与密码错误统一提示「账号或密码错误」，同一账号连续失败 5 次锁 10 分钟（`Cache` 计数，键 `dchaxun_login_fail_{md5(账号)}`）；成功后会话只存 id/姓名/账号/门店 id 与门店名，不存密码；`getLoginUser()` 每次访问都以库为准复核，被删除或停用的核销员旧会话立即失效。未登录访问 `/h5/hexiao` 302 回 `/h5/login`；页面登录用异步 POST（`X-Requested-With` 触发 JSON），成功后按返回的 `url` 跳转，失败就地展示提示。根目录 `h5/` 旧静态稿保留为设计对照，不再作为访问入口（`/h5/login.html` 仍是 404）。 |
| 2026-11-02 | `dchaxun` 核销员编辑页创建时间显示成 1970 年排障：`TimeModel` 开了自动时间戳，`think-orm` 读取 `create_time`/`update_time` 时会经 `getAttr` 自动格式化成 `Y-m-d H:i:s` 字符串，控制器再 `(int)` 强转会把 `2026-11-02 19:43:06` 截成 `2026`，`date()` 出来就是 `1970-01-01 08:33:46`。已在 `Verifier::edit()` 改为新增的 `formatTimestamp()`（字符串原样返回、数字时间戳才 `date()` 格式化，空/0 返回空串）。列表不受影响：`ea.table.datetime` 对字符串只做 `value * 1000` 判断失败后原样输出。**同型号写法仍存在于 `Store::edit()`（门店编辑页同样会显示 1970），本次未改，待确认。** |
| 2026-11-02 | `dchaxun` 新增「核销员」：表 `ymwl_addon_dchaxun_verifier`（13 个字段：姓名、联系电话、微信号、邮箱、归属门店 `store_id`、登录账号 `username`（唯一索引 `uk_username`）、登录密码 `pwd`、状态、创建人 ID 与账号、创建/修改时间；索引 `uk_username`/`idx_store_id`/`idx_status`）；设定期：核销员**不复用**后台 `ymwl_admin` 账号，自带独立登录账号密码；归属门店为**单选**（`store_id` 单值，与查询表的 `store_ids` 多选区分）；密码统一 `password_hash(..., PASSWORD_BCRYPT)` 存储，全新开发不做 md5 兼容因此**无 `salt` 字段**；编辑时密码留空表示不修改。后台新增「查询系统 → 核销员管理」（控制器 `app/admin/controller/dchaxun/Verifier.php`、模型 `app/admin/model/DchaxunVerifier.php`（`hidden=['pwd']` 防止密码随列表 JSON 外泄）、视图 `app/admin/view/dchaxun/verifier/`、脚本 `public/static/admin/js/dchaxun/verifier.js`）：列表展示姓名/账号/电话/微信/邮箱/归属门店名/状态开关，门店名由 `index()` 重写后用门店表映射为 `store_id`→`store_name` 并从返回列表中剔除 `pwd`；表单归属门店用单选下拉（含停用门店，避免历史数据无法回显）；登录账号重复时先查库再兼容唯一索引报错，给出中文提示。菜单与权限节点 `dchaxun.verifier/*` 已写入 `auth_rule`（父节点 id 729，子节点 730-733，写入前已备份 `ymwl_auth_rule`）；`install.sql` / `uninstall.sql` / `menu.php` 已同步。同次：重建缺失的 `.tmp_verify\es5check.js` 语法闸门（修正两处误报机制，见第十四节）。**遗留未改**：已上线的 `public/static/admin/js/dchaxun/store.js` 未过该闸门（第 47 行 `class:` 保留字未加引号、第 64 行 `ea.table.switch()` 点号访问保留字），本次未顺手修改，待确认。 |
| 2026-11-02 | `dchaxun` 新增「核销码」：字段 `writeoff_code`（`VARCHAR(32)`，`issystem=1`，`form=0`/`edit=0` 不在新增编辑表单、`list=1` 列表展示、`search=1` 可扫码枪检索、`export=1` 导出含码）；新增证书时自动生成 16 位纯数字（首位 1-9、偶数位，供 Code 128 Code C 使用），`Index::add()`/`import()`/`edit()` 均自动补发，前端提交的同名字段一律忽略。新增 `extend/fhx/Barcode.php`（Code 128 Code C 编码器，支持 PNG/SVG，条形下方带数字）与插件接口 `/addons/dchaxun/barcode/build?text=偶数位纯数字`（非法参数 400）；列表每行注入 `writeoff_code_url`，`index.js` 按条形码图片展示；证书模板配置新增「核销码条形码」开关/位置/宽度/高度（`pos.extcode`；宽度为 1/2/3 倍，分别约 145/290/435 像素，配置页直接标注实际像素，旧配置存像素宽的自动按最小宽度反算兼容），`zs()` 合成证书时叠加。字段管理中系统字段（`issystem=1`）的列表显示/排序/表单显示/搜索/导入导出/必填/唯一/编辑统一显示「-」，不再提供开关。存量表 `ymwl_addon_dchaxun_zczszxcxxt` 已备份后 ALTER 加列并补发 4 条存量核销码；新建查询由 `zhengshu_create_chaxun_table()` 自动附加该字段。 |
| 2026-11-01 | `dchaxun` 查询表生成逻辑 `zhengshu_create_chaxun_table()`（`addons/dchaxun/fun.php`）同步：新建查询时（含手动输入字段与上传 Excel 模板两条路径，以及 `import()` 导入路径）自动追加两个系统内置字段 `is_writeoff`（是否核销，`TINYINT(3)` 默认 1，`system_field` formtype=switch）与 `store_ids`（归属门店，`VARCHAR(500)`，formtype=lcheckbox，`join_table=addon_dchaxun_store`，多选以英文逗号分隔门店 ID），列类型与元数据逐一对齐已上线的证书查询表；两者 `issystem=1`，禁止在字段管理中删除或修改；用户字段或模板若与保留名撞名，以系统定义为准避免重复建列；普通查询与证书查询（`is_cert`）均附加。仅对新建表生效，存量缺列的查询表需另出升级脚本。 |
| 2026-11-01 | `dchaxun` 数据列表「是否核销」支持开关切换：`index.js` 用 `ea.table.switch` 渲染（开=是、关=否），`index.html` 补 `data-auth-modify`；`dchaxun.index/modify` 在 `app/admin/controller/dchaxun/Index.php` 中重写（原 `Curd::modify` 依赖模型对象，对 `Db::name()` 查询构造器不可用），仅允许修改 `status` 与 `is_writeoff`，并做数据权限校验；同步新增权限节点 `dchaxun.index/modify`（`auth_rule` id 728，标题「属性修改」）。同日：数据新增/编辑页的「是否核销」也改为开关（`system_field` formtype=switch，显示文本「是|否」），保存时未勾选统一存 0（新增 `Index::fillSwitchFields()`）；`FieldRenderService` 的 switch 渲染修正 option `1:是,0:否` 的中文解析、列表 tips 与搜索下拉。 |
| 2026-10-31 | `dchaxun` 业务表 `ymwl_addon_dchaxun_zczszxcxxt` 新增两个字段：`is_writeoff`（是否核销，tinyint 默认 1，注释标记 `{radio} (0:否,1:是)`）与 `store_ids`（归属门店，varchar(500)，多选，英文逗号分隔门店 ID，空串表示未选）；`system_field` 已补两条配置（是否核销 radio、归属门店 lcheckbox 关联门店表），数据新增/编辑页可选择，列表返回固定包含 `is_writeoff` / `store_ids`（缺列时补 0 / 空串）并生成 `store_ids_text` 展示门店名称；`build_checkbox_input()` 与 `FieldRenderService::checkboxInput()` 同步修复多选回显、标题显示名称、无 sort 字段表的排序报错；查询表生成逻辑 `zhengshu_create_chaxun_table()` 尚未同步。 |
| 2026-10-31 | `dchaxun` 插件新增「核销门店」：表 `ymwl_addon_dchaxun_store`（11 个字段：门店名称、地址、联系人、联系电话、允许核销时段、状态、创建人 ID 与账号、创建/修改时间）；允许核销时段用逗号分隔的文本保存（如 `11:00-13:00,22:00-02:00`），结束时间小于开始时间即按跨零点处理，留空表示不限时段，后台保存时统一中英文分隔符并校验格式；新增后台「查询系统 → 门店管理」（控制器 `app/admin/controller/dchaxun/Store.php`、模型 `app/admin/model/DchaxunStore.php`、视图 `app/admin/view/dchaxun/store/`、脚本 `public/static/admin/js/dchaxun/store.js`），菜单与权限节点 `dchaxun.store/*` 已写入 `auth_rule`；`install.sql` / `uninstall.sql` 已同步。 |



| 2026-10-06 | 追加「自定义字段渲染：FieldRenderService」：旧“生成字符串存库 + 二次编译”机制移除，字段管理视图合并为 `_form.html`，规则体系统一到 `field.php`。 |
| 2026-10-01 | 追加「验证码统一出口：/captcha 全局路由」：插件不再自建 verify，formcollect / dchaxun 已完成收敛。 |
| 2026-09-30 | 首次建立；追加「前台渲染：fhx.listen()」并将 `fhx-ui` 纳入 `Min.php` 压缩清单。 |

