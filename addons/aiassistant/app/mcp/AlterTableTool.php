<?php

declare(strict_types=1);

namespace app\mcp;

use app\service\modeling\ModelingService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

class AlterTableTool implements ToolInterface
{
    public function __construct(private App $app) {}

    public function getName(): string
    {
        return 'modeling_alter_table';
    }

    public function getDescription(): string
    {
        return '符号象建模：变更已有表的结构，三种动作可混用——加字段（columns）、改字段注释/可空/默认值（modify）、改字段名（rename）。不支持删除字段。先 plan 返回 DDL 预览，确认后 apply 执行，执行前自动备份表结构。'
            . '改注释是修页面控件的正路：把注释写成「客户来源{select}(1:电话,2:微信,3:上门)」后重新生成页面，表单才会变成下拉框。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'table'   => ['type' => 'string', 'description' => '已有表名（不含前缀）'],
                'columns' => [
                    'type'        => 'array',
                    'description' => '要新增的字段定义数组，结构同 modeling_create_table（只做加列）',
                    'items'       => ['type' => 'object'],
                ],
                'modify'  => [
                    'type'        => 'array',
                    'description' => '改已有字段。只能改注释 / 是否可空 / 默认值；类型与长度保持不变',
                    'items'       => [
                        'type'       => 'object',
                        'properties' => [
                            'name'     => ['type' => 'string', 'description' => '要改的字段名'],
                            'comment'  => ['type' => 'string', 'description' => '新注释；枚举写「客户来源{select}(1:电话,2:微信)」，二态开关写「{switch}(0:关闭,1:开启)」'],
                            'nullable' => ['type' => 'boolean'],
                            'default'  => ['type' => 'string', 'description' => '新默认值；传 null 表示去掉默认值'],
                        ],
                        'required'   => ['name'],
                    ],
                ],
                'rename'  => [
                    'type'        => 'array',
                    'description' => '改字段名（原数据随列迁移）。改完原来生成的后台页面要重新生成或手工同步',
                    'items'       => [
                        'type'       => 'object',
                        'properties' => [
                            'from' => ['type' => 'string', 'description' => '原字段名'],
                            'to'   => ['type' => 'string', 'description' => '新字段名，小写字母开头'],
                        ],
                        'required'   => ['from', 'to'],
                    ],
                ],
                'plan_id' => ['type' => 'string', 'description' => 'plan 阶段返回的 plan_id'],
                'apply'   => ['type' => 'boolean', 'description' => 'true 表示执行；缺省为 plan 预览'],
            ],
            'required'   => [],
        ];
    }

    public function execute(array $params): string
    {
        $service = new ModelingService();
        $result  = !empty($params['apply'])
            ? $service->applyAlterTable((string)($params['plan_id'] ?? ''))
            : $service->planAlterTable($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
