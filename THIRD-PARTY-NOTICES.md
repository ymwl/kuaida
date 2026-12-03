符号象快搭 第三方组件与许可声明
版本 v1.2（2026-11-17）

本文件列出随交付包分发的第三方组件及其许可。本软件自有部分见根目录 LICENSE.txt。
使用本软件时，除遵守 LICENSE.txt 外，还须遵守下列各组件的原始许可。
清单依据：vendor/ 下各组件自带 composer.json 的 license 字段、随包前端文件的头部
声明、前端组件自带 package.json，以及第三节逐个查证的上游许可文件（2026-11-17）。
许可全文放在 licenses/ 目录（MIT.txt、BSD-3-Clause-WebUploader.txt、
MS-PL-dragsort.txt、OFL-1.1-FontAwesome.txt），随交付包一起分发。

--------------------------------------------------------------------------------
一、后端依赖（PHP，位于 vendor/）
--------------------------------------------------------------------------------
许可 Apache-2.0
  topthink/framework、topthink/think-orm、topthink/think-filesystem、
  topthink/think-view、topthink/think-multi-app、topthink/think-captcha、
  topthink/think-container、topthink/think-helper、topthink/think-template、
  topthink/think-trace、topthink/think-validate、ymwl/think8-addons

许可 MIT
  phpoffice/phpspreadsheet、openspout/openspout、endroid/qr-code、
  league/flysystem、league/flysystem-local、league/mime-type-detection、
  maennchen/zipstream-php、markbaker/complex、markbaker/matrix、composer/pcre、
  voku/anti-xss、voku/portable-ascii、symfony/var-dumper、
  symfony/polyfill-* 系列、psr/container、psr/http-message、psr/log、
  psr/simple-cache

许可 BSD-3-Clause
  firebase/php-jwt

许可 BSD-2-Clause
  bacon/bacon-qr-code、dasprid/enum

许可 LGPL-2.1（重要，见第四节）
  phpmailer/phpmailer（LGPL-2.1-only）、ezyang/htmlpurifier（LGPL-2.1-or-later）

双许可（本项目选择前列）
  voku/portable-utf8 —— Apache-2.0 或 GPL-2.0，本项目按 Apache-2.0 使用

本系统自有组件
  ymwl/think8-mcp（本项目自研，随包以 Apache-2.0 授权）

不在本清单内的能力（已从 composer.json 移除，交付包里不存在）：
  微信 / 公众号开发库（zoujingli/wechat-developer）、图片处理库
  （intervention/image、intervention/gif）。对外宣传不要把这些当作内置能力。

--------------------------------------------------------------------------------
二、前端与静态资源（位于 public/static/，已核实头部声明）
--------------------------------------------------------------------------------
  layui 2.9                                     MIT
  jQuery 3.4.1（后台主框架）                      MIT
  jQuery 1.10.2 / 2.1.1（安装向导专用，旧版本）     MIT
  Vue 2.6.10                                    MIT
  ECharts                                       Apache-2.0
  RequireJS 2.3.6                               MIT
  zTree                                         MIT（与 jQuery 同许可）
  viewer.js                                     MIT
  art-template 3.1.3                            BSD（组件自带 package.json）
  xm-select                                     Apache-2.0
  jquery.particleground                         MIT
  KISSY（art-template 内附）                     MIT
  ZeroClipboard（UEditor 内附）                   MIT
  video.js（UEditor 内附）                        Apache-2.0
  canvg / rgbcolor（UEditor 内附）                MIT

--------------------------------------------------------------------------------
三、包内无许可文件的前端组件（2026-11-17 已逐个查证上游）
--------------------------------------------------------------------------------
下列组件在交付包里没有自带许可文件，已按上游仓库的许可文件逐个核实，
结果如下（许可全文见 licenses/ 目录）：

  组件                          许可              版权归属 / 包内位置
  WebUploader 0.1.8-alpha       BSD-3-Clause      Copyright (c) 2014, FEX@Baidu Inc.
                                                  plugs/webupload/uploader/
                                                  ueditor/third-party/webuploader/
  qrcode.js                     MIT               Copyright (c) 2012 davidshimjs
                                                  plugs/qrcode/qrcode.min.js
  UEditor                       MIT               Copyright (c) 2013 ueditor（百度 FEX）
                                                  public/static/ueditor/
  jQuery List DragSort 0.5.2    MS-PL             Michael McDonald
                                                  plugs/dragsort/jquery.dragsort.js
  Font Awesome 4.7              字体 SIL OFL 1.1   Dave Gandy / fontawesome.io
                                样式（CSS/LESS/SCSS）MIT
                                文档 CC BY 3.0
                                 plugs/font-awesome-4.7.0/
  city-picker                   MIT               Copyright (c) Tao Shi
                                                  plugs/city-picker/citypicker.js
                                                  （本项目用的是其二次修改版，头部标注了修改者）

核实依据（2026-11-17）：
  WebUploader   https://github.com/fex-team/webuploader/blob/master/LICENSE
  qrcode.js     https://github.com/davidshimjs/qrcodejs/blob/master/LICENSE
  UEditor       https://github.com/fex-team/ueditor/blob/master/LICENSE
  DragSort      包内 bower.json 的 license 指向 dragsort.codeplex.com；该项目
                GitHub 镜像 https://github.com/SPOOCQ/jquery-dragsort 标记 MS-PL
  Font Awesome  https://fontawesome.com/v4/license/
  city-picker   https://github.com/tshi0912/city-picker（README 末行 "License MIT © Tao Shi"）

核实后与早期按 MIT 推定的说法有三处出入，交付时以本节为准：
  1. WebUploader 是 BSD-3-Clause，不是 MIT；其第 3 条还要求不得以百度的名义
     为基于该组件的产品做背书；
  2. DragSort 是 MS-PL，不是 MIT；第 3(C) 条要求保留原有声明，第 3(D) 条要求
     以源码形式分发时附上完整许可文本，licenses/MS-PL-dragsort.txt 即为此用；
  3. Font Awesome 4.7 的字体文件必须随包带 SIL OFL 1.1 全文与版权行
     （licenses/OFL-1.1-FontAwesome.txt），CSS/LESS/SCSS 部分才是 MIT。

随 UEditor 一起分发、目录内同样没有独立许可文件的三个第三方件（2026-11-17 核实）：

  组件                                     许可                版权归属 / 包内位置
  codemirror 2.2（编辑器代码高亮）         MIT                 Copyright (C) 2011 Marijn Haverbeke
                                                               ueditor/third-party/codemirror/
  SyntaxHighlighter（前台文章代码块着色）  MIT                 Alex Gorbatchev
                                                               ueditor/third-party/SyntaxHighlighter/
                                                               内含 XRegExp 1.5.1（MIT，Steven Levithan）
  UEditorSnapscreen.exe（截图插件）        随 UEditor 按 MIT   百度 FEX
                                                               ueditor/third-party/snapscreen/

  video.js、ZeroClipboard、WebUploader 也是随 UEditor 分发的，已在第二节和本节表格里
  列出，这里不重复。

另有一份在用的文件，同样没有版权行——因为压缩时被删掉了：

  html5shiv（压缩版）   public/static/js/html5.min.js
    MIT，作者 Alexander Farkas。这份是压缩后的版本，文件头的版权注释被压缩工具一并
    删掉，所以版权行只在本文件里保留。它只在 IE9 以下的老浏览器加载（模板里用
    <!--[if lt IE 9]> 条件注释包着），现代浏览器不会执行。

上述四项的核实依据：
  codemirror        https://github.com/codemirror/codemirror5/blob/v2.2/LICENSE
  SyntaxHighlighter https://github.com/syntaxhighlighter/syntaxhighlighter（README 末段 License: MIT）
  html5shiv         https://github.com/aFarkas/html5shiv（MIT）
  snapscreen        UEditor 项目自带工具，随 UEditor 的 MIT 许可一并分发，无独立许可文件

licenses/ 目录下的四份许可全文（MIT、BSD-3-Clause、MS-PL、OFL 1.1）随源码整体分发，
不需要单独配置；若日后删除某个组件，记得把对应的许可文件一起删掉。

--------------------------------------------------------------------------------
四、LGPL 组件注意事项（影响二次开发）
--------------------------------------------------------------------------------
phpmailer/phpmailer 与 ezyang/htmlpurifier 采用 LGPL 许可。LGPL 允许随商业软件
分发，但前提是：

  1. 保留其版权与许可声明（本文件即满足此条）；
  2. 不修改这两个库的源码。一旦修改，须按 LGPL 公开修改后的库源码。

本项目未修改上述两个库。二次开发时如需改其行为，应通过调用方代码或继承扩展实现，
不要直接改 vendor/ 下的文件。

--------------------------------------------------------------------------------
五、图表组件（已处理）
--------------------------------------------------------------------------------
UEditor 自带的图表对话框原来加载 Highcharts 3.0.6，而 Highcharts 旧版本只给「非商业
免费」许可，商业销售场景下需要单独买许可。

现已在 2026-11-17 改用包内已有的 ECharts（Apache-2.0，可免费商用）重写：
  - dialogs/charts/charts.html 改为加载 plugs/echarts/echarts.min.js；
  - dialogs/charts/charts.js 的渲染逻辑改为 ECharts，图表类型配置挪到 chart.config.js；
  - ueditor.parse.js（前台文章展示时解析图表）同步改为加载 ECharts 并重写渲染；
  - third-party/highcharts/ 下的文件已全部删除（含 adapters / modules / themes）。

因此交付包里不再包含 Highcharts，这一项许可风险已消除。以后新增图表功能也请继续用
ECharts，不要引入 Highcharts。

--------------------------------------------------------------------------------
许可全文
--------------------------------------------------------------------------------
包内没有自带许可文件的组件，其许可全文放在 licenses/ 目录：
  licenses/MIT.txt                        MIT（UEditor、qrcode.js、city-picker）
  licenses/BSD-3-Clause-WebUploader.txt   BSD-3-Clause（WebUploader）
  licenses/MS-PL-dragsort.txt             MS-PL（jQuery List DragSort）
  licenses/OFL-1.1-FontAwesome.txt        SIL OFL 1.1（Font Awesome 4.7 字体）

其余组件的许可原文本就在各自的组件目录里（vendor/ 下的 composer 包都自带 LICENSE），
不用另附。各许可的标准文本也可在 SPDX 许可清单查询：https://spdx.org/licenses/
如被授权方需要某一许可的完整文本随包留存，可向授权方索取，授权方补充提供。

授权方：符号象网络部
联系微信：zrwx978
