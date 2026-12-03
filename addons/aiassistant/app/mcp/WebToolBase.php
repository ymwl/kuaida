<?php

declare(strict_types=1);

namespace app\mcp;

use think\App;
use ymwl\think8mcp\MCP\Tools\ToolInterface;

/**
 * 站内 Web 工具公共能力：配置读取、域名白名单、JSON 输出、统一 cURL 选项。
 *
 * 不注册到 MCP Server 的内置工具池，只通过 config/mcp.php 的 in_site_tools
 * 挂到站内 AI 助手。
 */
abstract class WebToolBase implements ToolInterface
{
    public function __construct(protected App $app)
    {
    }

    /**
     * 读取 aiassistant 插件配置。
     */
    protected function config(string $key, mixed $default): mixed
    {
        if (!function_exists('get_addons_config_value')) {
            return $default;
        }

        $value = get_addons_config_value('aiassistant', $key, $default);

        return ($value === null || $value === '') ? $default : $value;
    }

    protected function json(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($json === false) {
            throw new ToolFailure('工具结果编码失败（数据里含无法编码的内容）');
        }

        return $json;
    }

    /**
     * 域名白名单：逗号/空格/分号分隔；空数组表示不限制。
     *
     * @return array<int, string>
     */
    protected function domains(string $configKey): array
    {
        $raw = (string) $this->config($configKey, '');
        if ($raw === '') {
            return [];
        }

        $domains = [];
        foreach (preg_split('/[\s,，;；]+/u', $raw) ?: [] as $domain) {
            $domain = strtolower(trim($domain, " \t\n\r\0\x0B."));
            if ($domain !== '' && preg_match('/^[a-z0-9.-]{1,253}$/', $domain) === 1) {
                $domains[$domain] = true;
            }
        }

        return array_keys($domains);
    }

    /**
     * 主机是否在白名单内（空名单 = 放行）。
     */
    protected function hostAllowed(string $host, string $configKey): bool
    {
        $host = strtolower(rtrim($host, '.'));
        if ($host === '') {
            return false;
        }

        $domains = $this->domains($configKey);
        if ($domains === []) {
            return true;
        }

        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 统一出站 cURL 选项：只允许 http/https、不跟随重定向、校验证书。
     */
    protected function httpOptions(int $timeout = 10): array
    {
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => max(1, min(10, $timeout)),
            CURLOPT_TIMEOUT        => max(1, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'LaikePHP-AI-Assistant/1.4',
        ];

        $ca = root_path() . 'extend' . DIRECTORY_SEPARATOR . 'cacert.pem';
        if (is_file($ca)) {
            $options[CURLOPT_CAINFO] = $ca;
        }

        return $options;
    }

    /**
     * 简单的分钟级限流；缓存不可用时放行。
     */
    protected function allowByRate(string $scope, int $limit): bool
    {
        if ($limit <= 0) {
            return true;
        }

        try {
            $key   = 'aiassistant_web_rate_' . $scope . '_' . date('YmdHi');
            $count = (int) \think\facade\Cache::get($key, 0);
            if ($count >= $limit) {
                return false;
            }
            \think\facade\Cache::set($key, $count + 1, 90);
        } catch (\Throwable) {
            return true;
        }

        return true;
    }

    /**
     * 读取 API Key：优先通用变量，再读 provider 专属变量。
     */
    protected function envKey(array $names): string
    {
        foreach ($names as $name) {
            $value = function_exists('env') ? env($name, '') : getenv($name);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    /**
     * DeepSeek 根地址：优先插件 base_url，其次 .env 的 AI_BASE_URL / BASE_URL。
     * 兼容末尾带 /v1 或 /chat/completions 的写法。
     */
    protected function deepseekBase(): string
    {
        $base = trim((string) $this->config('base_url', ''));
        if ($base === '' && function_exists('env')) {
            $base = trim((string) env('AI_BASE_URL', env('BASE_URL', '')));
        }

        $base = rtrim($base, '/');

        return (string) preg_replace('#/(v1|chat/completions)$#i', '', $base);
    }

    /**
     * DeepSeek API Key：与模型调用共用同一套 Key。
     * 后台插件设置优先；.env 仅作旧站兼容，新站不要再把密钥写进 .env。
     */
    protected function deepseekKey(): string
    {
        $key = trim((string) $this->config('api_key', ''));
        if ($key === '') {
            $key = $this->envKey(['AIASSISTANT_API_KEY', 'AI_API_KEY', 'DEEPSEEK_API_KEY']);
        }

        return $key;
    }

    /**
     * DeepSeek 官方工具端点：/v1/tools/{search|fetch}。
     */
    protected function deepseekEndpoint(string $path, string $override = ''): string
    {
        $override = trim($override);
        if ($override !== '') {
            return $override;
        }

        $base = $this->deepseekBase();
        if ($base === '') {
            throw new \RuntimeException('未配置 DeepSeek Base URL，无法调用官方 Search/Fetch');
        }

        return $base . '/v1/tools/' . ltrim($path, '/');
    }
}
