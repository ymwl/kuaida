<?php

declare(strict_types=1);

namespace app\mcp;

use app\service\ai\CodeEditService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 文件读取工具（只读）
 *
 * 与 code_edit 共用同一套路径边界（app/、addons/、route/、public/static/；
 * 拒绝 vendor/、config/、runtime/、.ai/、.env 与入口脚本），另多一条只读通道：
 * docs/ 下的项目技术手册可读不可写（写仍由 code_edit 拦着）。
 * 返回带行号正文 + 总行数，超出单次上限时给出 next_start_line 续读。
 */
class ReadFileTool implements ToolInterface
{
    public function __construct(private App $app)
    {
    }

    public function getName(): string
    {
        return 'read_file';
    }

    public function getDescription(): string
    {
        return '读取文件（只读）：按行返回带行号的正文，改代码前先看懂整份文件再用 code_edit，不要靠片段拼。路径白名单与 code_edit 相同（app/、addons/、route/、public/static/；禁止 vendor/、config/、runtime/、.ai/、.env 与入口脚本），并额外开放 docs/ 项目技术手册只读（读得到、写不进去）。扩展名限 php/html/htm/js/css/json/sql/md。默认返回第 1~400 行，文件更长时用 start_line 续读；超过 512KB 的文件请改用 ui_locate 按特征串取片段。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'path'       => ['type' => 'string', 'description' => '项目相对路径，如 app/service/ai/AiAgent.php'],
                'start_line' => ['type' => 'integer', 'description' => '起始行号（从 1 开始），默认 1；续读时传上次返回的 next_start_line'],
                'max_lines'  => ['type' => 'integer', 'description' => '本次最多返回行数，默认 400，最大 800'],
            ],
            'required'   => ['path'],
        ];
    }

    public function execute(array $params): string
    {
        $result = (new CodeEditService())->readFile($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
