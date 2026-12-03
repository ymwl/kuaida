<?php

declare(strict_types=1);

namespace app\mcp;

use ymwl\think8mcp\MCP\Tools\ProbeHttpTool;

/**
 * 站内助手专用的站点探测工具（只读版）
 *
 * 复用框架包里的 ProbeHttpTool（host 白名单、超时、正文截断、二进制保护都在父类），
 * 只做一件事：把请求方法收紧成 GET / HEAD。
 *
 * 为什么要收紧：父类允许 POST，等于让模型能真的往自己站点提交表单、写进数据。
 * 站内助手定位是「取证」，不承担改状态，所以这里直接拒绝 POST。
 *
 * 工具名沿用 probe_http：模型对「探测页面」的理解一致；站内清单与 MCP Server
 * 清单分属两套注册表，同名不会冲突。
 */
class ProbeHttpReadOnlyTool extends ProbeHttpTool
{
    public function getDescription(): string
    {
        return '对自己的站点发起真实 HTTP 请求（只读：仅 GET / HEAD），返回状态码、关键响应头与响应体（自动截断）。'
            . '用于验证页面是否可访问、伪静态是否生效、301 跳到哪里、接口返回的是正常数据还是报错页。';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'url' => [
                    'type'        => 'string',
                    'description' => '请求地址：相对路径（如 /admin.php）或完整 URL（http://自己的域名/...）。相对路径基于站点基址（app_host / APP_URL）。',
                ],
                'method' => [
                    'type'        => 'string',
                    'description' => '请求方法，仅支持 GET / HEAD（默认 GET）',
                    'enum'        => ['GET', 'HEAD'],
                ],
                'follow' => [
                    'type'        => 'boolean',
                    'description' => '是否跟随重定向（默认 false，直接展示 301/302 与 Location，便于核对跳转目标）',
                ],
            ],
            'required' => ['url'],
        ];
    }

    public function execute(array $params): string
    {
        $method = strtoupper(trim((string) ($params['method'] ?? 'GET')));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return '安全限制：站内助手只允许 GET / HEAD 探测，不允许提交表单类请求（POST）。';
        }

        // 清掉父类可能用到的提交体参数，彻底堵住「方法写成 GET、却带 data 触发写入」的可能
        $params['method'] = $method;
        unset($params['data'], $params['as_json']);

        return parent::execute($params);
    }
}
