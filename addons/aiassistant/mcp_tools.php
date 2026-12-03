<?php

/**
 * AI 快搭助手插件对外申报的 MCP 工具
 *
 * 本文件只放工具类名清单，放在插件根目录（不在 app/ 下），安装时不会被搬到
 * 宿主目录，因此永远留在插件目录充当“申报单”，也无需登记 file_map。
 *
 * 读取方：app\mcp\McpToolRegistry。仅当本插件 info.json 的 install=1 且类文件
 * 真实存在时才登记；插件卸载后工具自动从清单消失，宿主配置无需改动。
 *
 * custom  : 外部 AI 客户端可调用的工具（建表、改表、生成 CRUD、注册菜单、元素定位、改代码、清表）
 * in_site : 站内 AI 助手专用的工具（搜索、网页抓取、本站只读探测、读文件）
 *
 * 说明：\Foo\Bar::class 只做字符串解析、不触发类加载，本插件未安装时 require
 * 本文件也安全。
 */
return [
    'custom'  => [
        \app\mcp\CreateTableTool::class,
        \app\mcp\AlterTableTool::class,
        \app\mcp\GenerateCrudTool::class,
        \app\mcp\BusinessReadyTool::class,
        \app\mcp\RegisterMenuTool::class,
        \app\mcp\UiLocateTool::class,
        \app\mcp\CodeEditTool::class,
        \app\mcp\DbClearTool::class,
    ],
    'in_site' => [
        \app\mcp\WebSearchTool::class,
        \app\mcp\WebFetchTool::class,
        \app\mcp\ProbeHttpReadOnlyTool::class,
        \app\mcp\ReadFileTool::class,
    ],
];
