<?php

declare(strict_types=1);

namespace app\service\ai;

use think\facade\App;
use think\facade\Log;

/**
 * LLM 客户端（OpenAI 兼容 /chat/completions）
 *
 * 企业环境下的关键约束：
 *  1. 只允许 http/https，且不跟随重定向，避免 Bearer 令牌被 302 带到未知主机；
 *  2. 连接超时 / 总时长 / 流式空闲超时分离，长回答不会被整体超时硬切断；
 *  3. 429、5xx 与网络错误按指数退避重试；已经向调用方输出过增量后绝不重试，防止内容重复；
 *  4. 错误统一归类（配置 / 网络 / 协议 / HTTP），日志只记状态与摘要，不记密钥与完整响应；
 *  5. 支持 max_tokens 与 stream_options.include_usage；端点不认识时自动降级重试；
 *  6. 端点不支持 stream 时按一次性 JSON 解析并回放文本，而不是误报“流式响应为空”。
 *
 * 对外接口保持 chat() / stream() 不变，上层 Agent 循环无需感知传输细节。
 */
class LlmClient
{
    /** 配置或参数错误（不可重试） */
    private const ERR_CONFIG = -1001;

    /** 网络层错误（可重试） */
    private const ERR_NETWORK = -1002;

    /** 响应不符合协议（不可重试） */
    private const ERR_PROTOCOL = -1003;

    /** 可重试的 HTTP 状态码：408 超时、409 冲突、425 过早、429 限流、5xx 服务端错误 */
    private const RETRYABLE_STATUS = [408, 409, 425, 429, 500, 502, 503, 504];

    /** 非流式响应体上限（4MB），防止异常端点把进程内存打满 */
    private const MAX_JSON_BODY = 4194304;

    /** 插件配置缓存（键=>值），避免同一请求内重复读取 */
    private static ?array $conf = null;

    /** “已关闭 TLS 校验”的告警只记一次，避免刷日志 */
    private static bool $warnedTls = false;

    /** 最近一次调用返回的 usage（prompt/completion/total tokens），供上层统计成本 */
    private array $usage = [];

    /** 最近一次调用返回的思考内容（reasoning_content），只用于展示/审计，不进入消息历史 */
    private string $reasoning = '';

    /** 最近一次调用的 HTTP 状态码（0 表示没拿到响应），便于排障 */
    private int $status = 0;

    /** 服务端建议的重试等待秒数（Retry-After） */
    private int $retryAfter = 0;

    /**
     * 最近一次成功调用的 token 用量。
     *
     * @return array{prompt_tokens?:int,completion_tokens?:int,total_tokens?:int}
     */
    public function lastUsage(): array
    {
        return $this->usage;
    }

    /**
     * 最近一次调用的 HTTP 状态码（0 表示请求未拿到响应）。
     */
    public function lastStatus(): int
    {
        return $this->status;
    }

    /**
     * 最近一次调用返回的思考内容（reasoning_content）。
     * 只用于前端展示与审计，不参与消息历史，也不会回传给模型。
     */
    public function lastReasoning(): string
    {
        return $this->reasoning;
    }

    /**
     * 配置是否完整可用（地址合法 + 已填 Key）。
     */
    public function isConfigured(): bool
    {
        try {
            $this->endpoint();
            $this->apiKey();

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * 非流式对话：一次性返回 assistant message（含可能的 tool_calls）。
     *
     * @param array $messages OpenAI 格式消息列表
     * @param array $tools    OpenAI 格式工具 schema 列表
     * @param array $options  覆盖项：model / temperature（来自智能体，服务端已校验）
     */
    public function chat(array $messages, array $tools = [], array $options = []): array
    {
        $url    = $this->endpoint();
        $apiKey = $this->apiKey();
        $json   = $this->payloadJson($this->buildPayload($messages, $tools, false, true, $options));

        $this->usage    = [];
        $this->status   = 0;
        $this->reasoning = '';

        return $this->withRetry('chat', function () use ($url, $apiKey, $json): array {
            $res = $this->send($url, $apiKey, $json);

            return $this->parseMessage($res['body'], $res['status']);
        });
    }

    /**
     * 流式对话：解析 SSE，边收边回调文本增量；返回累积后的完整 message。
     *
     * 返回结构与 chat() 一致（含 content 与可能出现的 tool_calls），
     * 便于上层 Agent 循环在「流式输出」与「工具调用」之间无缝切换。
     *
     * 只有在本轮尚未向调用方输出任何文本时才会重试；一旦吐字，失败即上抛，
     * 避免把同一段内容重复推给前端。
     *
     * @param callable      $onDelta    function(string $delta): void
     * @param array         $options    覆盖项：model / temperature（来自智能体，服务端已校验）
     * @param callable|null $onThinking function(string $delta): void（推理模型的思考增量）
     */
    public function stream(array $messages, array $tools, callable $onDelta, array $options = [], ?callable $onThinking = null): array
    {
        $url    = $this->endpoint();
        $apiKey = $this->apiKey();

        $withUsage = (int) $this->cfg('stream_usage', 1) === 1;
        $delivered = false;

        $this->usage     = [];
        $this->status    = 0;
        $this->reasoning = '';

        return $this->withRetry(
            'stream',
            function () use ($url, $apiKey, $messages, $tools, $onDelta, $onThinking, $options, &$delivered, &$withUsage): array {
                $json = $this->payloadJson($this->buildPayload($messages, $tools, true, $withUsage, $options));

                try {
                    return $this->streamOnce($url, $apiKey, $json, $onDelta, $delivered, $onThinking);
                } catch (\RuntimeException $e) {
                    // 少数严格校验的网关不认识 stream_options：去掉后重试（仅当还未吐字）
                    if ($withUsage && !$delivered && $e->getCode() === 400
                        && stripos($e->getMessage(), 'stream_options') !== false) {
                        $withUsage = false;

                        throw new \RuntimeException(
                            '端点不支持 stream_options（include_usage），已关闭 token 统计后重试',
                            self::ERR_NETWORK
                        );
                    }

                    throw $e;
                }
            },
            static function () use (&$delivered): bool {
                return !$delivered;
            }
        );
    }

    /**
     * 拼装请求体（流式/非流式共用）。
     *
     * @param array $options 覆盖项：model / temperature
     */
    private function buildPayload(array $messages, array $tools, bool $stream, bool $withUsage = true, array $options = []): array
    {
        $temperature = isset($options['temperature']) && is_numeric($options['temperature'])
            ? (float) $options['temperature']
            : null;

        $payload = [
            'model'       => $this->modelName($options),
            'messages'    => array_values($messages),
            'temperature' => $this->temperature($temperature),
        ];

        $maxTokens = $this->intCfg('max_tokens', 0, 0, 32768);
        if ($maxTokens > 0) {
            $payload['max_tokens'] = $maxTokens;
        }

        if ($tools !== []) {
            $payload['tools']       = array_values($tools);
            $payload['tool_choice'] = 'auto';
        }

        if ($stream) {
            $payload['stream'] = true;
            if ($withUsage) {
                $payload['stream_options'] = ['include_usage' => true];
            }
        }

        $effort = strtolower(trim((string) $this->cfg('reasoning_effort', '')));
        if (in_array($effort, ['low', 'medium', 'high'], true)) {
            $payload['reasoning_effort'] = $effort;
        }

        return $payload;
    }

    /**
     * 非流式请求：返回状态码与完整响应体。
     *
     * @return array{status:int, body:string}
     */
    private function send(string $url, string $apiKey, string $json): array
    {
        $body     = '';
        $status   = 0;
        $headers  = [];
        $overflow = false;

        $options = $this->commonOptions($json, $apiKey);

        $options[CURLOPT_HEADERFUNCTION] = function ($ch, string $line) use (&$status, &$headers): int {
            return $this->readHeaderLine($line, $status, $headers);
        };
        $options[CURLOPT_WRITEFUNCTION] = function ($ch, string $chunk) use (&$body, &$overflow): int {
            if (strlen($body) + strlen($chunk) > self::MAX_JSON_BODY) {
                $overflow = true;

                return 0; // 中止传输
            }
            $body .= $chunk;

            return strlen($chunk);
        };

        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('AI 请求初始化失败（接口地址无效）', self::ERR_CONFIG);
        }
        curl_setopt_array($ch, $options);
        $ok     = curl_exec($ch);
        $errno  = curl_errno($ch);
        $error  = curl_error($ch);
        $status = $status ?: (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->status     = $status;
        $this->retryAfter = $this->retryAfterSeconds($headers);

        if ($overflow) {
            throw new \RuntimeException(
                'AI 响应体超过 ' . (self::MAX_JSON_BODY >> 20) . 'MB 上限，已中止',
                self::ERR_PROTOCOL
            );
        }
        if ($ok === false || $errno !== 0) {
            throw $this->networkError($errno, $error);
        }
        if ($status < 200 || $status >= 300) {
            throw $this->apiError($status, $body);
        }

        return ['status' => $status, 'body' => $body];
    }

    /**
     * 单次流式请求（不含重试）。失败时抛出 RuntimeException，由 stream() 决定是否重试。
     *
     * @param bool $delivered 引用：是否已向调用方输出过增量（用于禁止重试与降级判断）
     */
    private function streamOnce(string $url, string $apiKey, string $json, callable $onDelta, bool &$delivered, ?callable $onThinking = null): array
    {
        $body      = '';   // 仅在确认不是 SSE 前累计，用于端点不支持 stream 时降级
        $buffer    = '';
        $content   = '';
        $toolCalls = [];
        $usage     = [];
        $reasoning = '';
        $status    = 0;
        $headers   = [];
        $sawSse    = false;
        $overflow  = false;

        $idle  = $this->intCfg('stream_idle_timeout', 90, 0, 600);
        $total = $this->intCfg('stream_max_seconds', 600, 0, 3600);
        if ($total <= 0 && $idle <= 0) {
            // 两个上限都关掉会把请求变成可能永久挂起：退回普通请求超时
            $total = $this->intCfg('timeout', 90, 5, 600);
        }

        $options = $this->commonOptions($json, $apiKey);
        $options[CURLOPT_HTTPHEADER] = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
            'Accept: text/event-stream',
            'Cache-Control: no-cache',
            'User-Agent: LaikePHP-AI-Assistant/1.4',
        ];
        $options[CURLOPT_RETURNTRANSFER] = false;
        $options[CURLOPT_TIMEOUT]        = $total > 0 ? $total : 0;
        if ($idle > 0) {
            $options[CURLOPT_LOW_SPEED_LIMIT] = 1;
            $options[CURLOPT_LOW_SPEED_TIME]  = $idle;
        }

        $options[CURLOPT_HEADERFUNCTION] = function ($ch, string $line) use (&$status, &$headers): int {
            return $this->readHeaderLine($line, $status, $headers);
        };
        $options[CURLOPT_WRITEFUNCTION] = function ($ch, string $chunk) use (
            &$body,
            &$buffer,
            &$content,
            &$toolCalls,
            &$usage,
            &$reasoning,
            &$headers,
            &$sawSse,
            &$overflow,
            &$delivered,
            $onDelta,
            $onThinking
        ): int {
            if (!$sawSse) {
                $isJson = stripos((string) ($headers['content-type'] ?? ''), 'json') !== false;
                if (!$isJson && strpos($chunk, 'data:') !== false) {
                    $sawSse = true;
                } elseif (strlen($body) + strlen($chunk) > self::MAX_JSON_BODY) {
                    $overflow = true;

                    return 0;
                } else {
                    $body .= $chunk;
                }
            }

            self::consumeStream($chunk, $buffer, $content, $toolCalls, function (string $delta) use ($onDelta, &$delivered): void {
                $delivered = true;
                $onDelta($delta);
            }, $usage, $onThinking === null ? null : function (string $delta) use ($onThinking, &$delivered): void {
                // 思考增量也算“已向用户输出”：失败后不再重试，避免重复思考
                $delivered = true;
                $onThinking($delta);
            }, $reasoning);

            return strlen($chunk);
        };

        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('AI 请求初始化失败（接口地址无效）', self::ERR_CONFIG);
        }
        curl_setopt_array($ch, $options);
        $ok     = curl_exec($ch);
        $errno  = curl_errno($ch);
        $error  = curl_error($ch);
        $status = $status ?: (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->status     = $status;
        $this->retryAfter = $this->retryAfterSeconds($headers);

        // 服务端若未以换行结尾，最后一条增量会留在 buffer 里：补一次冲刷
        if (trim($buffer) !== '') {
            self::consumeStream("\n", $buffer, $content, $toolCalls, function (string $delta) use ($onDelta, &$delivered): void {
                $delivered = true;
                $onDelta($delta);
            }, $usage, $onThinking === null ? null : function (string $delta) use ($onThinking, &$delivered): void {
                $delivered = true;
                $onThinking($delta);
            }, $reasoning);
        }

        if ($overflow) {
            throw new \RuntimeException('AI 响应体超过上限，已中止', self::ERR_PROTOCOL);
        }
        if ($ok === false || $errno !== 0) {
            throw $this->networkError($errno, $error);
        }
        if ($status < 200 || $status >= 300) {
            throw $this->apiError($status, $body);
        }

        $this->usage     = self::normalizeUsage($usage);
        $this->reasoning = $reasoning;

        if ($content === '' && $toolCalls === []) {
            // 端点不支持 stream（按普通 JSON 返回）：解析后把文本回放给调用方
            $data = json_decode($body, true);
            if (is_array($data) && isset($data['choices'][0]['message'])) {
                $message = $this->parseMessage($body, $status);
                $text    = (string) ($message['content'] ?? '');
                if ($text !== '') {
                    $delivered = true;
                    $onDelta($text);
                }

                return $message;
            }

            if ($sawSse) {
                // 服务端确实说了 SSE，只是这一轮没有文本（例如纯工具轮或只有 reasoning 内容）
                $this->log('warning', '[aiassistant] 流式响应没有文本增量 status={status}', ['status' => $status]);

                return ['role' => 'assistant', 'content' => ''];
            }

            throw new \RuntimeException('AI 流式响应为空（未收到任何数据）', self::ERR_PROTOCOL);
        }

        $message = ['role' => 'assistant', 'content' => $content];
        if ($toolCalls !== []) {
            ksort($toolCalls);
            $message['tool_calls'] = array_values($toolCalls);
        }

        return $message;
    }

    /**
     * 解析一次性响应体为 assistant message。
     */
    private function parseMessage(string $body, int $status): array
    {
        $this->status = $status;

        $data = json_decode($body, true);
        if (!is_array($data)) {
            $hint = trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));

            throw new \RuntimeException(
                'AI 返回的不是合法 JSON（可能被网关/防火墙拦截）：' . mb_substr($hint, 0, 200),
                self::ERR_PROTOCOL
            );
        }
        if (isset($data['error'])) {
            throw $this->apiError($status, $body);
        }

        $message = $data['choices'][0]['message'] ?? null;
        if (!is_array($message)) {
            throw new \RuntimeException('AI 响应缺少 choices[0].message', self::ERR_PROTOCOL);
        }

        $this->usage     = self::normalizeUsage($data['usage'] ?? []);
        $this->reasoning = (string) ($message['reasoning_content'] ?? ($message['reasoning'] ?? ''));

        return $this->normalizeMessage($message);
    }

    /**
     * 归一化 assistant message：只保留 OpenAI 标准字段。
     *
     * 特意丢弃 reasoning_content 等厂商扩展字段——它们会被持久化，并在下一轮
     * 原样回传给接口，部分模型（如 DeepSeek reasoner）会因此报参数错误。
     */
    private function normalizeMessage(array $message): array
    {
        $out = [
            'role'    => (string) ($message['role'] ?? 'assistant'),
            'content' => isset($message['content']) && is_scalar($message['content'])
                ? (string) $message['content']
                : '',
        ];

        if (!empty($message['tool_calls']) && is_array($message['tool_calls'])) {
            $calls = [];
            foreach (array_values($message['tool_calls']) as $call) {
                if (!is_array($call)) {
                    continue;
                }
                $calls[] = [
                    'id'       => (string) ($call['id'] ?? ''),
                    'type'     => (string) ($call['type'] ?? 'function'),
                    'function' => [
                        'name'      => (string) ($call['function']['name'] ?? ''),
                        'arguments' => (string) ($call['function']['arguments'] ?? ''),
                    ],
                ];
            }
            if ($calls !== []) {
                $out['tool_calls'] = $calls;
            }
        }

        return $out;
    }

    /**
     * 归一化 usage，只保留可累加的 token 字段。
     */
    private static function normalizeUsage(mixed $usage): array
    {
        if (!is_array($usage)) {
            return [];
        }

        $out = [];
        foreach (['prompt_tokens', 'completion_tokens', 'total_tokens'] as $key) {
            if (isset($usage[$key]) && is_numeric($usage[$key])) {
                $out[$key] = (int) $usage[$key];
            }
        }

        return $out;
    }

    /**
     * 解析 SSE 增量：按行切分，累积文本与工具调用分片。
     *
     * @param string   $chunk     新到达的数据块
     * @param string   $buffer    行缓冲（引用，保留未完整的一行）
     * @param string   $content   累积文本（引用）
     * @param array    $toolCalls 累积的工具调用（引用，按 index 归并分片）
     * @param callable $onDelta   文本增量回调 function(string $delta): void
     * @param array    $usage     累积的 usage（引用，来自最后一个 chunk）
     */
    public static function consumeStream(
        string $chunk,
        string &$buffer,
        string &$content,
        array &$toolCalls,
        callable $onDelta,
        array &$usage = [],
        ?callable $onThinking = null,
        string &$reasoning = ''
    ): void {
        $buffer .= $chunk;

        while (($pos = strpos($buffer, "\n")) !== false) {
            $line   = rtrim(substr($buffer, 0, $pos), "\r");
            $buffer = substr($buffer, $pos + 1);

            if (strpos($line, 'data:') !== 0) {
                continue;
            }

            $data = trim(substr($line, 5));
            if ($data === '' || $data === '[DONE]') {
                continue;
            }

            $json = json_decode($data, true);
            if (!is_array($json)) {
                continue;
            }

            if (isset($json['usage']) && is_array($json['usage'])) {
                $usage = self::normalizeUsage($json['usage']);
            }

            $delta = $json['choices'][0]['delta'] ?? null;
            if (!is_array($delta)) {
                continue;
            }

            // 推理模型：DeepSeek 用 reasoning_content，部分网关用 reasoning；只展示，不回传
            $thinking = $delta['reasoning_content'] ?? ($delta['reasoning'] ?? null);
            if (is_string($thinking) && $thinking !== '') {
                $reasoning .= $thinking;
                if ($onThinking !== null) {
                    $onThinking($thinking);
                }
            }

            if (isset($delta['content']) && $delta['content'] !== '') {
                $content .= (string) $delta['content'];
                $onDelta((string) $delta['content']);
            }

            foreach ((array) ($delta['tool_calls'] ?? []) as $call) {
                if (!is_array($call)) {
                    continue;
                }
                $i = (int) ($call['index'] ?? 0);
                if (!isset($toolCalls[$i])) {
                    $toolCalls[$i] = ['id' => '', 'type' => 'function', 'function' => ['name' => '', 'arguments' => '']];
                }
                // id 只应在首个分片出现；重复下发时以第一次为准，避免被拼成乱码
                if (isset($call['id']) && $call['id'] !== '' && $toolCalls[$i]['id'] === '') {
                    $toolCalls[$i]['id'] = (string) $call['id'];
                }
                if (isset($call['type']) && is_string($call['type']) && $call['type'] !== '') {
                    $toolCalls[$i]['type'] = $call['type'];
                }
                if (isset($call['function']['name'])) {
                    $toolCalls[$i]['function']['name'] .= (string) $call['function']['name'];
                }
                if (isset($call['function']['arguments'])) {
                    $toolCalls[$i]['function']['arguments'] .= (string) $call['function']['arguments'];
                }
            }
        }
    }

    /**
     * 公共 cURL 选项：协议白名单、TLS、超时、请求头。
     */
    private function commonOptions(string $json, string $apiKey): array
    {
        $verify = (int) $this->cfg('ssl_verify', 1) === 1;
        if (!$verify && !self::$warnedTls) {
            self::$warnedTls = true;
            $this->log('warning', '[aiassistant] 已关闭 TLS 证书校验（ssl_verify=0），仅建议在可信内网使用');
        }

        $options = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
                'Accept: application/json',
                'User-Agent: LaikePHP-AI-Assistant/1.4',
            ],
            CURLOPT_CONNECTTIMEOUT => $this->intCfg('connect_timeout', 15, 1, 120),
            CURLOPT_TIMEOUT        => $this->intCfg('timeout', 90, 5, 600),
            CURLOPT_NOSIGNAL       => true,
            CURLOPT_TCP_KEEPALIVE  => 1,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ];

        // 只允许 http/https，即使配置被写成 file://、dict:// 也不会被 cURL 接受
        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS]       = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        if ($verify) {
            $caCert = $this->resolveCaCert();
            if ($caCert !== null) {
                $options[CURLOPT_CAINFO] = $caCert;
            }
        }

        return $options;
    }

    /**
     * 读取一行响应头：处理 100-continue / 3xx 的多次状态行与 Retry-After。
     */
    private function readHeaderLine(string $line, int &$status, array &$headers): int
    {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $line, $match) === 1) {
            $status  = (int) $match[1];
            $headers = [];

            return strlen($line);
        }

        $pos = strpos($line, ':');
        if ($pos !== false) {
            $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
        }

        return strlen($line);
    }

    /**
     * 解析 Retry-After（秒数或 HTTP 日期）。
     */
    private function retryAfterSeconds(array $headers): int
    {
        $value = trim((string) ($headers['retry-after'] ?? ''));
        if ($value === '') {
            return 0;
        }
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? 0 : max(0, $timestamp - time());
    }

    /**
     * 统一重试：只有网络错误与 429/5xx 等可重试状态才退避重试。
     *
     * @param callable      $attempt  实际执行体
     * @param callable|null $mayRetry 额外的前置判断（流式场景用于“已吐字则不重试”）
     */
    private function withRetry(string $operation, callable $attempt, ?callable $mayRetry = null): mixed
    {
        $maxRetries = $this->intCfg('max_retries', 2, 0, 5);
        $attemptNo  = 0;

        while (true) {
            $attemptNo++;

            try {
                return $attempt();
            } catch (\Throwable $e) {
                $retryable = $this->isRetryable($e) && ($mayRetry === null || (bool) $mayRetry());

                if (!$retryable || $attemptNo > $maxRetries) {
                    $this->logFailure($operation, $attemptNo, $e);

                    throw $e;
                }

                $delayMs = $this->retryDelayMs($attemptNo);
                $this->log('warning', '[aiassistant] LLM 调用失败，准备重试 operation={operation} attempt={attempt} status={status} code={code} delay_ms={delay_ms} message={message}', [
                    'operation' => $operation,
                    'attempt'   => $attemptNo,
                    'status'    => $this->status,
                    'code'      => $e->getCode(),
                    'delay_ms'  => $delayMs,
                    'message'   => $e->getMessage(),
                ]);
                $this->sleepMilliseconds($delayMs);
            }
        }
    }

    /**
     * 判断异常是否值得重试。
     */
    private function isRetryable(\Throwable $e): bool
    {
        $code = (int) $e->getCode();
        if ($code === self::ERR_NETWORK) {
            return true;
        }

        return $code > 0 && in_array($code, self::RETRYABLE_STATUS, true);
    }

    /**
     * 计算本次重试等待毫秒数：优先 Retry-After，否则指数退避 + 抖动。
     */
    private function retryDelayMs(int $attemptNo): int
    {
        if ($this->retryAfter > 0) {
            return (int) min(30000, max(0, $this->retryAfter) * 1000);
        }

        $base  = $this->intCfg('retry_delay_ms', 800, 100, 10000);
        $delay = (int) min(15000, $base * (2 ** max(0, $attemptNo - 1)));

        // 抖动：多实例同时被限流时避免同一时刻再次打满
        return $delay + random_int(0, max(1, (int) ($delay * 0.2)));
    }

    /**
     * 毫秒级休眠：分片调用 usleep，避免部分系统对单次超长休眠的限制。
     */
    private function sleepMilliseconds(int $milliseconds): void
    {
        $remaining = max(0, $milliseconds) * 1000;
        while ($remaining > 0) {
            $slice = min($remaining, 500000);
            usleep($slice);
            $remaining -= $slice;
        }
    }

    /**
     * 网络层异常（含超时与 TLS 错误）。
     */
    private function networkError(int $errno, string $error): \RuntimeException
    {
        if ($errno === 28) {
            return new \RuntimeException('AI 请求超时（连接或流式响应长时间无数据）', self::ERR_NETWORK);
        }

        $tlsCodes = [35, 51, 53, 54, 58, 59, 60, 66, 77, 80, 83, 90, 91];
        if (in_array($errno, $tlsCodes, true)) {
            return new \RuntimeException("AI 请求失败（TLS/证书错误 {$errno}）：{$error}", self::ERR_NETWORK);
        }

        return new \RuntimeException("AI 请求失败（网络错误 {$errno}）：{$error}", self::ERR_NETWORK);
    }

    /**
     * HTTP 层异常：尽量提取上游 error.message，并截断避免把整页 HTML 抛给用户。
     */
    private function apiError(int $status, string $body): \RuntimeException
    {
        $message = '';
        $data    = json_decode($body, true);

        if (is_array($data)) {
            $error = $data['error'] ?? null;
            if (is_array($error)) {
                $message = (string) ($error['message'] ?? '');
            } elseif (is_string($error)) {
                $message = $error;
            }
            if ($message === '' && isset($data['message']) && is_string($data['message'])) {
                $message = $data['message'];
            }
        }

        if ($message === '') {
            $message = trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
        }

        $message = mb_substr($message, 0, 300);
        if ($message === '') {
            $message = '无错误详情';
        }

        return new \RuntimeException("AI 接口错误（HTTP {$status}）：{$message}", $status);
    }

    /**
     * 请求体编码：失败立即报错，避免把空 body 发给接口后只得到「无法解析 JSON」的迷惑提示。
     */
    private function payloadJson(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            throw new \RuntimeException('AI 请求体编码失败：' . json_last_error_msg(), self::ERR_CONFIG);
        }

        return $json;
    }

    /**
     * 接口地址：只接受 http/https，且必须配置了 API Key。
     */
    private function endpoint(): string
    {
        $base = trim((string) $this->cfg('base_url'));
        if ($base === '') {
            throw new \RuntimeException(
                'AI 未配置：请在后台「插件管理 - AI快搭助手 - 设置」填写接口地址(Base URL) 与 API Key',
                self::ERR_CONFIG
            );
        }
        if (preg_match('#^https?://#i', $base) !== 1) {
            throw new \RuntimeException('AI 接口地址无效：必须以 http:// 或 https:// 开头', self::ERR_CONFIG);
        }

        return rtrim($base, '/') . '/chat/completions';
    }

    /**
     * API Key。
     */
    private function apiKey(): string
    {
        $key = trim((string) $this->cfg('api_key'));
        if ($key === '') {
            throw new \RuntimeException(
                'AI 未配置：请在后台「插件管理 - AI快搭助手 - 设置」填写接口地址(Base URL) 与 API Key',
                self::ERR_CONFIG
            );
        }

        return $key;
    }

    /**
     * 采样温度归一化到 0~2，越界值不会让上游直接 400。
     */
    private function temperature(?float $override = null): float
    {
        if ($override !== null) {
            return max(0.0, min(2.0, $override));
        }

        return max(0.0, min(2.0, (float) $this->cfg('temperature', 0.2)));
    }

    /**
     * 模型名称：智能体覆盖优先，缺省跟随插件配置；非法名称直接拒绝。
     */
    private function modelName(array $options): string
    {
        $model = trim((string) ($options['model'] ?? ''));
        if ($model === '') {
            return (string) $this->cfg('model', 'deepseek-chat');
        }

        if (preg_match('/^[A-Za-z0-9._:\/-]{1,60}$/', $model) !== 1) {
            throw new \RuntimeException('模型名称不合法', self::ERR_CONFIG);
        }

        return $model;
    }

    /**
     * 解析 CA 证书路径：相对路径按项目根目录解析；不存在时回退系统 CA。
     */
    private function resolveCaCert(): ?string
    {
        $path = trim((string) $this->cfg('ca_cert', 'extend/cacert.pem'));
        if ($path === '') {
            return null;
        }

        $candidates = [$path];
        if (preg_match('#^(?:[A-Za-z]:|[\\\\/])#', $path) !== 1) {
            $candidates[] = App::getRootPath() . ltrim(str_replace('\\', '/', $path), '/');
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * 写日志：日志故障绝不能影响主流程，因此统一兜底。
     */
    private function log(string $level, string $message, array $context = []): void
    {
        try {
            $context += [
                'plugin' => 'aiassistant',
                'model'  => (string) $this->cfg('model', ''),
            ];

            if ($level === 'warning') {
                Log::warning($message, $context);
            } else {
                Log::error($message, $context);
            }
        } catch (\Throwable) {
            // 日志不可用（runtime 不可写等）时静默降级
        }
    }

    /**
     * 记录最终失败（重试耗尽或不可重试）。
     */
    private function logFailure(string $operation, int $attempt, \Throwable $e): void
    {
        $this->log('error', '[aiassistant] LLM 调用失败 operation={operation} attempt={attempt} status={status} code={code} message={message}', [
            'operation' => $operation,
            'attempt'   => $attempt,
            'status'    => $this->status,
            'code'      => $e->getCode(),
            'message'   => $e->getMessage(),
        ]);
    }

    /**
     * 读取插件配置项（后台「插件管理-设置」可视化填写）。
     * 兼容函数尚未加载（如未安装插件）时回退默认值；
     * 后台未填写时再回退 .env：仅为旧站兼容，新站请填后台，.env 不再放密钥。
     */
    private function cfg(string $key, mixed $default = ''): mixed
    {
        if (self::$conf === null) {
            self::$conf = function_exists('get_addons_config')
                ? (array) get_addons_config('aiassistant', true)
                : [];
        }

        $value = self::$conf[$key] ?? null;
        if ($value !== null && $value !== '') {
            return $value;
        }

        $envKeys = match ($key) {
            'api_key'  => ['AIASSISTANT_API_KEY', 'AI_API_KEY', 'API_KEY'],
            'base_url' => ['AIASSISTANT_BASE_URL', 'AI_BASE_URL', 'BASE_URL'],
            'model'    => ['AIASSISTANT_MODEL', 'AI_MODEL', 'MODEL'],
            default    => [],
        };

        if (function_exists('env')) {
            foreach ($envKeys as $envKey) {
                $envValue = env($envKey, '');
                if (is_string($envValue) && trim($envValue) !== '') {
                    return trim($envValue);
                }
            }
        }

        return $default;
    }

    /**
     * 读取整数配置并夹取到安全区间。
     */
    private function intCfg(string $key, int $default, int $min, int $max): int
    {
        return max($min, min($max, (int) $this->cfg($key, $default)));
    }
}
