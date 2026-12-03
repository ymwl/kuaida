<?php

declare(strict_types=1);

namespace app\mcp;

use app\service\modeling\ModelingService;
use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

class CreateTableTool implements ToolInterface
{
    public function __construct(private App $app) {}

    public function getName(): string
    {
        return 'modeling_create_table';
    }

    public function getDescription(): string
    {
        $prefix = (string) config('database.connections.mysql.prefix');
        $tip    = $prefix === '' ? '当前站点未设置表前缀' : '系统按当前配置自动补 ' . $prefix . '，带了也会自动剥掉';

        return '符号象建模：创建数据表。先在 plan 模式返回 DDL 预览，人工确认后再以 apply=true 执行。表名不含前缀（' . $tip . '）。若后续要用插件模式生成 CRUD，表名请命名为 addon_{plugin}_{业务名}（如 addon_crm_contract）。字段注释同时也是生成后台页面的控件声明：枚举字段要写「中文名{select}(1:电话,2:微信)」，开关写「中文名{switch}(0:关闭,1:开启)」，这两类只写自然语言（如「客户来源：1电话 2微信」）生成出来是文本框；日期列（date / datetime / timestamp）不用写标记也会自动配日期控件，精度也按列类型；用 bigint 存秒值的日期字段要写「生日{date}(date)」，生成器会给它补秒值↔日期的读写转换。存 Unix 时间戳的列一律 bigint(20)，不要用 int（2038 年溢出）。关联另一张表时只建 xxx_id 一列并给它填 join_table（如 customer_id 填 join_table=crm_customer），不要再另建一个 xxx_name 文本列；确实要存冗余名称就建 xxx_name，页面生成器会自动把它做成只读并跟着选中的结果带出。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'table'   => ['type' => 'string', 'description' => '表名（不含前缀），如 crm_customer；带前缀也会自动剥掉'],
                'comment' => ['type' => 'string', 'description' => '表注释'],
                'columns' => [
                    'type'        => 'array',
                    'description' => '字段定义数组；未指定主键时自动注入自增 id',
                    'items'       => [
                        'type'       => 'object',
                        'properties' => [
                            'name'           => ['type' => 'string'],
                            'type'           => ['type' => 'string', 'description' => 'varchar/bigint/int/tinyint/decimal/text/datetime/date/timestamp/json 等；存 Unix 时间戳的时间列一律 bigint(20)，不要用 int（2038 年溢出）'],
                            'length'         => ['type' => 'integer'],
                            'precision'      => ['type' => 'integer'],
                            'scale'          => ['type' => 'integer'],
                            'nullable'       => ['type' => 'boolean'],
                            'default'        => ['type' => 'string'],
                            'comment'        => ['type' => 'string', 'description' => '字段注释，会决定生成页面的控件：枚举写「客户来源{select}(1:电话,2:微信,3:上门)」，二态开关写「是否启用{switch}(0:关闭,1:开启)」，这两类不带标记会生成文本框；日期列（date/datetime/timestamp）按列类型自动配日期控件，注释写「生日{date}」可显式指定，只选日期写「{date}(date)」；int/bigint 存秒值的日期字段必须写标记（如「生日{date}(date)」），生成器会给它补秒值↔日期的读写转换；时间戳列一律 bigint(20)，不要用 int（2038 年溢出）。选项之间用英文逗号，值:文字之间用英文冒号，文字里不要再出现英文逗号或冒号'],
                            'join_table'     => ['type' => 'string', 'description' => '本列存的是另一张表的主键时填那张表名（不带前缀，如 crm_customer）：页面会生成为可搜索、可翻页的弹窗选表格，列表显示关联名称。它会被写进列注释的 [join_table:..,foreign_key:..] 声明'],
                            'join_field'     => ['type' => 'string', 'description' => '被关联表里用哪一列做显示名，默认 name（如商品可写 name）'],
                            'primary'        => ['type' => 'boolean'],
                            'auto_increment' => ['type' => 'boolean'],
                            'index'          => ['type' => 'boolean'],
                            'unique'         => ['type' => 'boolean'],
                        ],
                        'required'   => ['name', 'type'],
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
            ? $service->applyCreateTable((string)($params['plan_id'] ?? ''))
            : $service->planCreateTable($params);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
