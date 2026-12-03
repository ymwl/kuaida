<?php
declare(strict_types=1);

namespace app\mcp;

use app\service\ai\UiLocateService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 页面元素定位工具（只读）
 *
 * 由浏览器端页面上下文推导应改的控制器/视图/JS/layout 文件，并在白名单目录内
 * 做特征串检索，返回候选文件与 file:line 命中——供编码智能体与站内 AI 助手共用。
 */
class UiLocateTool implements ToolInterface
{
    public function __construct(private App $app)
    {
    }

    public function getName(): string
    {
        return 'ui_locate';
    }

    public function getDescription(): string
    {
        return '页面元素定位（只读）：根据页面 URL 与选中元素的上下文（模块/控制器/动作、CSS 选择器、id/class/data-*、HTML 片段、可见文本），推导出「应改哪个文件」——控制器、视图模板、控制器 JS、layout，或插件前台模板与静态资源；同时在 app/ addons/ route/ public/static/ 内检索特征串，返回 file:line 命中与代码片段。每个命中默认带命中行前后各 2 行上下文，用 context_lines 调整（最大 20）；要看整份文件用 read_file，不要靠片段拼接；改代码用 code_edit（两段式）。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'page_url'   => ['type' => 'string', 'description' => '当前页 URL，如 http://host/admin.php/aiassistant.index/index 或 http://host/addons/formcollect/index/form'],
                'module'     => ['type' => 'string', 'description' => '模块名（后台页面 window.CONFIG.MODULE，如 admin）'],
                'controller' => ['type' => 'string', 'description' => '控制器（后台 window.CONFIG.CONTROLLER，点分形式，如 aiassistant.index）'],
                'action'     => ['type' => 'string', 'description' => '动作名（如 index）'],
                'selector'   => ['type' => 'string', 'description' => '选中元素的 CSS 路径，如 div#ai-chat-send.layui-btn'],
                'html'       => ['type' => 'string', 'description' => '选中元素的紧凑 outerHTML（建议 ≤4000 字符）'],
                'text'       => ['type' => 'string', 'description' => '选中元素的可见文本（短句，用于检索）'],
                'context_lines' => ['type' => 'integer', 'description' => '每个命中返回的上下文行数（命中行前后各这么多行），默认 2，最大 20；0 表示只返回单行摘要'],
                'attrs'      => [
                    'type'        => 'object',
                    'description' => '元素关键属性（id/class/data-* 等）',
                    'additionalProperties' => ['type' => 'string'],
                ],
            ],
            'required'   => [],
        ];
    }

    public function execute(array $params): string
    {
        $result = (new UiLocateService())->locate($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
