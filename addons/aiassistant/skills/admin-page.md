---
title: 后台列表页与表单写法
keywords: 列表,表格,表单,字段,控件,后台页面,增删改查,CRUD,导入
---

# 后台列表页与表单写法

本项目后台是 EasyAdmin 风格，列表与表单由字段声明驱动，不要手写表格 HTML，也不要在业务层重复初始化框架已经做的渲染。

动手前按顺序读：

1. `docs/fhx/fields.md`——字段怎么声明、有哪些类型。
2. `docs/frontend/table.md`（列表）、`docs/frontend/form.md`（表单与评分、拖拽字段）、`docs/frontend/basics.md`（前端基础与属性速查）——列表、表单、搜索区的渲染约定。
3. `docs/curd/table-spec.md`——建表与字段规范（长度、默认值、时间字段）。

写的时候守这几条：

- 关联字段命名：完整表名去掉表前缀（插件表再去掉 `addon_`）后加 `_id`。
- 列表要按人分权限（我的 / 团队的 / 全部）：`BuildCurd` 生成时已自动带（表里有 `owner_admin_id` 就出页签与 scope 条件，只有 `admin_id` 就只做服务端范围限制）；手工改页面时照 `addons/aiassistant/guidelines/data-scope.md` 办，`admin_id` 取可见人必须传 `getViewAdminIds($admin, true)`，页签靠 easy-admin 内置监听，不另写 JS。
- 时间字段允许为空时用 NULL 表示「未填」，不要用 0 或空字符串代替。
- 列表的时间列用内置渲染器：`ea.table.date`（到日）/ `ea.table.month`（到月，传函数引用不能写字符串）/ `ea.table.datetime`（到秒），
  精度不够用 `format` 参数；**不手写 `new Date()` 拼时间，也不把旧写法注释掉留着**。
- 能排序的列只能是本表真实字段：`sort: true` 点下去后端只放行 `$this->model->getTableFields()` 里的字段，
  联表字段（`group.name`）写了也不会生效，要按关联字段排只能控制器里写死 `$sort`。
- 选项类字段的值与显示文案成对配置；批量导入的数据用竖线分隔。
- 枚举 / 开关类字段的**列注释就是控件声明**：写成 `客户来源{select}(1:电话,2:微信,3:上门)`、`是否启用{switch}(0:关闭,1:开启)`，
  选项之间用英文逗号、值:文字用英文冒号；只写「客户来源：1电话 2微信」这类自然语言，生成出来是文本框，列表也只显示数字。
  注释里的 `[list:1,edit:1,search:0]` 是字段登记的开关，不要和控件标记混写。
- 前端脚本保持 ES5：不用 `let` / `const` / 箭头函数 / 模板字符串，不留尾逗号；
  属性名撞 JavaScript 保留字时用 `obj["class"]` 这种写法。
- 静态资源按归属放：后台页面脚本进 `public/static/admin/js/{模块}/`，与控制器动作同名。
- 下拉不手搓结构，表格与表单优先复用框架内置控件与拖拽排序插件。
- 页签 / 分段按钮的选中态只切修饰类：`addClass('layui-btn-primary')` 与 `removeClass('layui-btn-primary')`，
  **绝不要 `removeClass('layui-btn')`**——按钮外观全挂在基础类上，删了就掉回浏览器原生方角灰底，
  语法检查与业务体检都查不出。动这类交互前先读同模块兄弟页面（如设备页 `repair/device.js`）的写法。
- 同理不要删 `.layui-input`、`.layui-form-select` 等基础类，只切修饰类。

改完自检：PHP 跑 `php -l`；JS 跑 `node --check`。
页面还要真打开跑一遍，不要只看代码：改完你会在对话里看到一条「页面自检通过」或「页面自检发现 N 处问题」的提示，
那是浏览器用同源 iframe 真实打开了页面、点了一遍页签、对比了点击前后的类名与边框样式（`aiassistant/pagecheck.js`）。
看到问题清单就用它给你的元素文字与说明直接改，不要说「静态检查已通过所以没问题」。
