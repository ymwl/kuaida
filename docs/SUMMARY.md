# 符号象开发手册 · 目录

> 本手册的章节骨架参考 EasyAdmin 官方文档的目录结构编写，内容全部依据本仓库当前代码逐条核实。
> 每一节都标注了「事实来源」文件路径，改代码请先看代码，改行为请同步改本手册。

* [前言](README.md)

* [简介](intro/about.md)
  * [项目简介](intro/about.md)
  * [系统安装](intro/install.md)
  * [上线安全手册](intro/launch-safety.md)
  * [系统架构](intro/architecture.md)
  * [数据库规范](intro/db-spec.md)
  * [错误页面与调试开关](intro/error-page.md)

* [命令行 CURD](curd/command.md)
  * [CURD 命令大全](curd/command.md)
  * [表结构与字段注释规范](curd/table-spec.md)

* [配置项](config/system.md)
  * [系统配置](config/system.md)
  * [权限与放行配置](config/auth-ignore.md)
  * [静态资源配置](config/static.md)

* [控制项](controller/properties.md)
  * [控制器属性](controller/properties.md)
  * [权限节点与注解](controller/annotation.md)
  * [CURD trait 提供的方法](controller/curd-trait.md)
  * [验证器使用](controller/validate.md)

* [前端](frontend/basics.md)
  * [必看基础信息](frontend/basics.md)
  * [前端 auth 权限验证](frontend/auth.md)
  * [Form 表单](frontend/form.md)
  * [Table 数据表格](frontend/table.md)
  * [内置监听事件](frontend/events.md)
  * [动态生成下拉选择](frontend/select.md)
  * [上传组件](frontend/upload.md)
  * [时间控件](frontend/date.md)
  * [富文本编辑器](frontend/editor.md)
  * [后台视觉主题与手机端适配](frontend/theme.md)

* [插件功能](addons/use.md)
  * [插件使用](addons/use.md)
  * [插件开发](addons/dev.md)
  * [升级包与补丁](addons/upgrade.md)

* [符号象特有机制](fhx/fields.md)
  * [自定义字段渲染 FieldRenderService](fhx/fields.md)
  * [快搭：模型管理生成页面](fhx/model-builder.md)
  * [前台声明式渲染 fhx.listen()](fhx/front-ui.md)
  * [验证码统一出口 /captcha](fhx/captcha.md)
  * [Excel 导出](fhx/excel.md)
  * [AI 助手与 MCP 工具](fhx/ai-mcp.md)
  * [压缩构建](fhx/build.md)
  * [ES5 / IE8 语法红线](fhx/es5.md)

* [工具](tools/doc-check.md)
  * [文档体检 doc:check](tools/doc-check.md)

* [常见问题](faq.md)
