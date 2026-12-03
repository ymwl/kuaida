<?php

declare(strict_types=1);

namespace app\mcp;

use app\service\modeling\ModelingService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

class RegisterMenuTool implements ToolInterface
{
    public function __construct(private App $app) {}

    public function getName(): string
    {
        return 'modeling_register_menu';
    }

    public function getDescription(): string
    {
        return '符号象建模：向 auth_rule 注册后台菜单（父菜单 + 添加/编辑/删除子权限）。href 使用点分路径段，如 crm.contract/index。先 plan 预览，确认后 apply 执行。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'href'    => ['type' => 'string', 'description' => '菜单路径，如 crm.contract/index'],
                'title'   => ['type' => 'string', 'description' => '菜单标题'],
                'icon'    => ['type' => 'string', 'description' => 'Font Awesome 类名，如 fa fa-users'],
                'pid'     => ['type' => 'integer', 'description' => '父菜单 id，顶级为 0'],
                'plugin'  => ['type' => 'string', 'description' => '插件标识，主应用留空'],
                'plan_id' => ['type' => 'string'],
                'apply'   => ['type' => 'boolean'],
            ],
            'required'   => [],
        ];
    }

    public function execute(array $params): string
    {
        $service = new ModelingService();
        $result  = !empty($params['apply'])
            ? $service->applyRegisterMenu((string)($params['plan_id'] ?? ''))
            : $service->planRegisterMenu($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
