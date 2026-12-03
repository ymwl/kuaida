<?php

namespace app\admin\controller\aiassistant;

use app\common\controller\AdminController;
use app\service\ai\AgentStore;
use app\service\ai\AiAgent;
use app\service\ai\ChatStore;
use app\service\ai\LlmClient;
use app\service\ai\MemoryStore;
use app\service\ai\RunStore;
use app\service\ai\UsageStore;
use think\App;
use think\facade\Log;

class Index extends AdminController
{
    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    public function index()
    {
        $this->assertAllowed();

        $store   = new ChatStore();
        $adminId = $this->adminId();

        // 指定会话优先；否则打开最近一次会话；都没有时新建一个空会话
        $sessionId = (int) $this->request->get('session_id', 0);
        $session   = $sessionId > 0 ? $store->findSession($sessionId, $adminId) : null;
        if (!$session) {
            $session = $store->latestSession($adminId);
        }
        if (!$session) {
            $session = $store->createSession($adminId, $this->modelName());
        }

        $agentStore = new AgentStore();
        $agents     = $agentStore->listFor($adminId, $this->isSuper());
        $agentObj   = $this->agent();
        $usageStore = new UsageStore();

        $this->assign('ai_configured', $agentObj->isConfigured());
        $this->assign('ai_model', $this->modelName());
        $this->assign('tool_catalog', $agentObj->toolCatalog());
        $this->assign('today_usage', $usageStore->today($adminId));
        $this->assign('usage_limits', $usageStore->limits());
        $sessions = $store->sessions($adminId);
        // 首次使用引导：接口/Key 没配、或该管理员一次对话都没发过时显示；发过一条就自动消失111
        $everUsed = false;
        foreach ($sessions as $item) {
            if ((int) ($item['message_count'] ?? 0) > 0) {
                $everUsed = true;
                break;
            }
        }
        $this->assign('sessions', $sessions);
        $this->assign('show_guide', !$agentObj->isConfigured() || !$everUsed);
        $this->assign('settings_url', (string) myurl('addon/config', ['name' => 'aiassistant']));
        $this->assign('current_session_id', (int) $session['id']);
        $this->assign('current_agent_id', (int) ($session['agent_id'] ?? 0));
        $this->assign('agents', $agents);
        $this->assign('can_manage_system', $this->isSuper());
        $this->assign('allow_user_agents', $agentStore->allowUserAgents());
        $this->assign('tools_supported', $agentStore->toolsSupported());
        // 不传第二个参数＝瘦身版：不带工具结果原文，只留历史计划卡要的字段（会话越长原文越大；要看完整过程去「对话记录」详情页）
        $this->assign('history', $store->detailMessages((int) $session['id']));
        $this->assign('resumable', (new RunStore())->pending((int) $session['id'], $adminId, $this->staleSeconds()));
        $this->assign('memory_enabled', (int) $this->config('memory_enabled', 1) === 1);
        $this->assign('quick_questions', $this->quickQuestions());

        return $this->fetch();
    }

    public function chat()
    {
        $this->assertAllowed();
        $this->extendTimeLimit();
        $this->checkPostRequest();

        $resume     = (int) $this->request->post('resume', 0) === 1;
        $regenerate = (int) $this->request->post('regenerate', 0) === 1;
        $message    = trim((string) $this->request->post('message', ''));
        if (!$resume && !$regenerate && $message === '') {
            $this->error('消息不能为空');
        }

        // 页面上下文（悬浮面板拾取元素时携带）：白名单 + 截断后透传；续跑与重新生成都不取新上下文
        $context = ($resume || $regenerate) ? [] : $this->parseContext((string) $this->request->post('context', ''));

        $adminId    = $this->adminId();
        $store      = new ChatStore();
        $runStore   = new RunStore();
        $usageStore = new UsageStore();
        try {
            $usageStore->assertWithinLimits($adminId);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        if ($regenerate) {
            // 重新生成：先把库里本轮已存的回复回退掉，再用原提问重跑（历史不重复、也不留半截）
            $sessionId = (int) $this->request->post('session_id', 0);
            $session   = $store->findSession($sessionId, $adminId);
            if (!$session) {
                $this->error('会话不存在或无权访问');
            }
            $rewind = $store->rewindToLastUser($sessionId);
            if (!$rewind['ok'] || $rewind['message'] === '') {
                $this->error($rewind['ok'] ? '最后一条提问内容为空，无法重新生成' : $rewind['message']);
            }
            $message = $rewind['message'];
            $context = $this->parseContext($rewind['context']);
            // 智能体沿用会话绑定，避免重新生成时被悄悄换回默认助手
            $agent = (new AgentStore())->findVisible((int) ($session['agent_id'] ?? 0), $adminId, $this->isSuper()) ?: [];
        } elseif ($resume) {
            if (!$this->resumeEnabled()) {
                $this->error('断点续跑已关闭');
            }

            // 续跑：不接受新提问，沿用会话绑定的智能体，从库里已有的断点接着跑
            $sessionId = (int) $this->request->post('session_id', 0);
            $session   = $store->findSession($sessionId, $adminId);
            if (!$session) {
                $this->error('会话不存在或无权访问');
            }
            $pending = $runStore->pending($sessionId, $adminId, $this->staleSeconds());
            if ($pending === null || !empty($pending['running']) || (int) $pending['saved'] <= 0) {
                $this->error('没有可续跑的进度');
            }
            $runStore->claim((int) $pending['id']);
            $agent = (new AgentStore())->findVisible((int) ($session['agent_id'] ?? 0), $adminId, $this->isSuper()) ?: [];
        } else {
            $agent     = $this->resolveAgent((int) $this->request->post('agent_id', 0));
            $sessionId = (int) $this->request->post('session_id', 0);
            $session   = $store->ensureSession(
                $sessionId,
                $adminId,
                $this->modelName($agent),
                $message,
                (int) ($agent['id'] ?? 0),
                (string) ($agent['name'] ?? '')
            );
        }
        if (empty($session['id'])) {
            $this->error('会话创建失败');
        }

        // 历史从数据表还原（system 提示词由 Agent 每轮动态拼接，不入库）
        $history = $store->history((int) $session['id']);
        $runId   = $runStore->start((int) $session['id'], $adminId, (int) ($session['agent_id'] ?? 0));
        $saved   = 0;
        $onProgress = $this->progressCallback(
            $store,
            $runStore,
            (int) $session['id'],
            $adminId,
            $runId,
            count($history),
            $context,
            $saved
        );

        try {
            $result = $this->agent($agent)->run($history, $resume ? '' : $message, $context, $onProgress);
        } catch (\Throwable $e) {
            try {
                $runStore->abort($runId, $saved, $e->getMessage());
            } catch (\Throwable) {
                // 运行记录写不进去不能掩盖原始错误
            }
            $this->error($e->getMessage());
        }

        // 只补落库里还没写的那部分（检查点已写的跳过）；起始序号仍以「压缩前的历史条数」为准
        // 已落库条数以控制器实际写成功的为准：检查点写失败时它会停住，这里从该位置整段补写
        $startIndex = (int) ($result['history_offset'] ?? count($history));
        $rest       = array_slice($result['new_messages'] ?? [], $saved);
        if ($rest !== []) {
            $count = $store->appendMessages(
                (int) $session['id'],
                $adminId,
                $rest,
                $startIndex + $saved,
                $saved === 0 ? $context : []
            );
        } else {
            $count = $store->messageCount((int) $session['id']);
        }
        $runStore->finish($runId);

        $this->logToolAudit($result['tool_audit'] ?? [], $adminId, (int) $session['id']);
        $usageStore->record(
            $adminId,
            (int) ($session['agent_id'] ?? 0),
            $result['usage'] ?? [],
            count($result['tool_audit'] ?? [])
        );

        $this->success('ok', null, [
            'session_id' => (int) $session['id'],
            'message_count' => $count,
            'reply'      => $result['reply'],
            'pending'    => $result['pending'],
            'applied_plans' => $result['applied_plans'] ?? [],
            'usage'      => $result['usage'] ?? [],
            'reasoning'  => (string) ($result['reasoning'] ?? ''),
            'agent_id'   => (int) ($session['agent_id'] ?? 0),
            'agent_name' => (string) ($session['agent_name'] ?? ''),
            'today'      => $usageStore->today($adminId),
            'limits'     => $usageStore->limits(),
        ]);
    }

    /**
     * 流式对话（SSE）：逐字推送回复文本与工具进度，结束时补发 done 事件。
     *
     * 事件类型：thinking（思考增量）/ text（文本增量）/ tool（开始调用工具）/ tool_result（工具返回）/
     *          plan（待确认计划）/ round_end（本轮工具结束）/ error / done。
     * 历史与落库逻辑与 chat() 完全一致，仅把「一次性返回」改为「边生成边推送」。
     */
    public function stream()
    {
        $this->assertAllowed();
        $this->extendTimeLimit();
        $this->checkPostRequest();
        // 用户点「停止」会主动断开连接：默认设置下 PHP 在下次输出时会直接结束脚本，
        // 下面的 catch 就来不及把进度标成「中断可续跑」，已完成的工具轮会白跑。
        ignore_user_abort(true);

        $resume     = (int) $this->request->post('resume', 0) === 1;
        $regenerate = (int) $this->request->post('regenerate', 0) === 1;
        $message    = trim((string) $this->request->post('message', ''));
        if (!$resume && !$regenerate && $message === '') {
            $this->error('消息不能为空');
        }

        // 续跑与重新生成都不取新上下文：上下文属于上一次提问，重复带上会误导模型
        $context    = ($resume || $regenerate) ? [] : $this->parseContext((string) $this->request->post('context', ''));
        $adminId    = $this->adminId();
        $store      = new ChatStore();
        $runStore   = new RunStore();
        $usageStore = new UsageStore();
        try {
            $usageStore->assertWithinLimits($adminId);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        if ($regenerate) {
            // 重新生成：先把库里本轮已存的回复回退掉，再用原提问重跑（历史不重复、也不留半截）
            $sessionId = (int) $this->request->post('session_id', 0);
            $session   = $store->findSession($sessionId, $adminId);
            if (!$session) {
                $this->error('会话不存在或无权访问');
            }
            $rewind = $store->rewindToLastUser($sessionId);
            if (!$rewind['ok'] || $rewind['message'] === '') {
                $this->error($rewind['ok'] ? '最后一条提问内容为空，无法重新生成' : $rewind['message']);
            }
            $message = $rewind['message'];
            $context = $this->parseContext($rewind['context']);
            // 智能体沿用会话绑定，避免重新生成时被悄悄换回默认助手
            $agent = (new AgentStore())->findVisible((int) ($session['agent_id'] ?? 0), $adminId, $this->isSuper()) ?: [];
        } elseif ($resume) {
            if (!$this->resumeEnabled()) {
                $this->error('断点续跑已关闭');
            }

            // 续跑：不接受新提问，沿用会话绑定的智能体，从库里已有的断点接着跑
            $sessionId = (int) $this->request->post('session_id', 0);
            $session   = $store->findSession($sessionId, $adminId);
            if (!$session) {
                $this->error('会话不存在或无权访问');
            }
            $pending = $runStore->pending($sessionId, $adminId, $this->staleSeconds());
            if ($pending === null || !empty($pending['running']) || (int) $pending['saved'] <= 0) {
                $this->error('没有可续跑的进度');
            }
            $runStore->claim((int) $pending['id']);
            $agent = (new AgentStore())->findVisible((int) ($session['agent_id'] ?? 0), $adminId, $this->isSuper()) ?: [];
        } else {
            $agent     = $this->resolveAgent((int) $this->request->post('agent_id', 0));
            $sessionId = (int) $this->request->post('session_id', 0);
            $session   = $store->ensureSession(
                $sessionId,
                $adminId,
                $this->modelName($agent),
                $message,
                (int) ($agent['id'] ?? 0),
                (string) ($agent['name'] ?? '')
            );
        }
        if (empty($session['id'])) {
            $this->error('会话创建失败');
        }

        // 历史从数据表还原（system 提示词由 Agent 每轮动态拼接，不入库）
        $history    = $store->history((int) $session['id']);
        $runId      = $runStore->start((int) $session['id'], $adminId, (int) ($session['agent_id'] ?? 0));
        $saved      = 0;
        $onProgress = $this->progressCallback(
            $store,
            $runStore,
            (int) $session['id'],
            $adminId,
            $runId,
            count($history),
            $context,
            $saved
        );

        $this->sseStart();
        $emit = function (array $event): void {
            $this->sseSend($event);
        };

        try {
            $result = $this->agent($agent)->runStream($history, $resume ? '' : $message, $context, $emit, $onProgress);

            // 只补落库里还没写的那部分（检查点已写的跳过）；起始序号仍以「压缩前的历史条数」为准
            $startIndex = (int) ($result['history_offset'] ?? count($history));
            $rest       = array_slice($result['new_messages'] ?? [], $saved);
            $count      = $rest !== []
                ? $store->appendMessages(
                    (int) $session['id'],
                    $adminId,
                    $rest,
                    $startIndex + $saved,
                    $saved === 0 ? $context : []
                )
                : $store->messageCount((int) $session['id']);
            $runStore->finish($runId);

            $this->logToolAudit($result['tool_audit'] ?? [], $adminId, (int) $session['id']);
            $usageStore->record(
                $adminId,
                (int) ($session['agent_id'] ?? 0),
                $result['usage'] ?? [],
                count($result['tool_audit'] ?? [])
            );

            $this->sseSend([
                'type'          => 'done',
                'session_id'    => (int) $session['id'],
                'message_count' => $count,
                'reply'         => $result['reply'],
                'pending'       => $result['pending'],
                'applied_plans' => $result['applied_plans'] ?? [],
                'usage'         => $result['usage'] ?? [],
                'agent_id'      => (int) ($session['agent_id'] ?? 0),
                'agent_name'    => (string) ($session['agent_name'] ?? ''),
                'today'         => $usageStore->today($adminId),
                'limits'        => $usageStore->limits(),
            ]);
        } catch (\Throwable $e) {
            // 有进度时标记中断（界面可继续），没有进度判失败；浏览器断开也走这里
            try {
                $runStore->abort($runId, $saved, $e->getMessage());
            } catch (\Throwable) {
                // 运行记录写不进去不能掩盖原始错误
            }
            // 浏览器已断开时输出会再次失败，这里静默退出，避免二次异常
            if (connection_aborted()) {
                exit;
            }
            try {
                $this->sseSend(['type' => 'error', 'message' => $e->getMessage()]);
            } catch (\Throwable) {
                // 连接已不可写：忽略
            }
        }

        exit;
    }

    /**
     * 开启 SSE 响应：关闭所有输出缓冲并即时 flush，保证增量实时到达浏览器。
     */
    private function sseStart(): void
    {
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        @ini_set('implicit_flush', '1');

        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        ob_implicit_flush(true);

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
    }

    private function sseSend(array $event): void
    {
        $payload = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($payload === false) {
            $payload = '{"type":"error","message":"事件编码失败"}';
        }

        echo 'data: ' . $payload . "\n\n";
        flush();

        // 用户点了「停止」或关了页面：继续跑只会白烧 token，工具还可能接着改代码。
        // 必须在 flush 之后判断——PHP 只有真正尝试写过一次，才会更新断连状态。
        if (connection_aborted()) {
            throw new \RuntimeException('客户端已断开连接，已停止生成');
        }
    }

    /**
     * 放宽 PHP 执行时长：单轮对话可能包含多次工具调用，需与 max_run_seconds 对齐。
     * 注意：Web 服务器（nginx / php-fpm 的 request_terminate_timeout）自身的超时仍需同步调整。
     */
    private function extendTimeLimit(): void
    {
        $seconds = max(60, (int) $this->config('max_run_seconds', 1800)) + 60;
        @set_time_limit($seconds);
    }

    /**
     * 断点续跑开关（插件配置，缺省开启）。
     */
    private function resumeEnabled(): bool
    {
        return (int) $this->config('run_resume_enabled', 1) === 1;
    }

    /**
     * 心跳超过多少秒视为进程中断：应大于最慢一次工具调用的耗时才不会被误判。
     */
    private function staleSeconds(): int
    {
        return max(60, (int) $this->config('run_stale_seconds', 120));
    }

    /**
     * 检查点回调：每完成一个工具轮把新增消息落库，并刷新运行记录心跳。
     *
     * 以整个工具轮为单位：assistant(tool_calls) 必须和它的 tool 结果成对入库，
     * 中途写入会在进程被杀时留下模型无法继续的残缺结构。落库失败时停止后续
     * 检查点，避免 msg_index 错位，剩余部分由收尾逻辑从该位置整段补写。
     */
    private function progressCallback(
        ChatStore $store,
        RunStore $runStore,
        int $sessionId,
        int $adminId,
        int $runId,
        int $historyCount,
        array $context,
        int &$saved
    ): callable {
        $broken = false;

        return function (array $slice, int $round) use ($store, $runStore, $sessionId, $adminId, $runId, $historyCount, $context, &$saved, &$broken): void {
            if ($broken || $slice === []) {
                return;
            }
            try {
                // 起始序号 = 压缩前历史条数 + 已落库条数，保证 msg_index 连续不重复
                $store->appendMessages(
                    $sessionId,
                    $adminId,
                    $slice,
                    $historyCount + $saved,
                    $saved === 0 ? $context : []
                );
                $saved += count($slice);
                $runStore->touch($runId, $round, $saved);
            } catch (\Throwable $e) {
                $broken = true;
                Log::warning('[aiassistant] checkpoint_failed session={session_id} error={error}', [
                    'session_id' => $sessionId,
                    'error'      => $e->getMessage(),
                ]);
            }
        };
    }

    /**
     * 切换会话时拉取该会话的历史消息。
     */
    public function messages()
    {
        $this->assertAllowed();

        $adminId   = $this->adminId();
        $store     = new ChatStore();
        $sessionId = (int) $this->request->get('session_id', 0);

        // session_id<=0 = 「打开最近一次会话」：悬浮面板点图标时用它，一次请求同时拿到
        // 最近一次会话的消息与侧边会话下拉列表；一条会话都没有时返回空壳，面板按新对话展示
        $session = $sessionId > 0
            ? $store->findSession($sessionId, $adminId)
            : $store->latestSession($adminId);
        if (!$session) {
            if ($sessionId > 0) {
                $this->error('会话不存在或无权访问');
            }
            $this->success('ok', null, [
                'session_id' => 0,
                'title'      => '',
                'agent_id'   => 0,
                'agent_name' => '',
                'messages'   => [],
                'sessions'   => $store->sessions($adminId),
                'resumable'  => null,
            ]);
        }

        $this->success('ok', null, [
            'session_id' => (int) $session['id'],
            'title'      => (string) $session['title'],
            'agent_id'   => (int) ($session['agent_id'] ?? 0),
            'agent_name' => (string) ($session['agent_name'] ?? ''),
            // list_only=1 只拿会话下拉用的元信息，不回放消息（悬浮面板每轮结束后刷新下拉时用，避免拖整段历史）
            'messages'   => (int) $this->request->get('list_only', 0) === 1 ? [] : $store->detailMessages((int) $session['id']),  // 不传参＝瘦身版，同上
            'sessions'   => $store->sessions($adminId),
            'resumable'  => $this->resumeEnabled()
                ? (new RunStore())->pending((int) $session['id'], $adminId, $this->staleSeconds())
                : null,
        ]);
    }

    /**
     * 长期记忆：只列当前管理员自己的（超级管理员也看不到别人的）。
     */
    public function memory_list()
    {
        $this->assertAllowed();

        $adminId = $this->adminId();
        $store   = new MemoryStore();
        $this->success('ok', null, [
            'enabled' => (int) $this->config('memory_enabled', 1) === 1,
            'count'   => $store->countFor($adminId),
            'limit'   => MemoryStore::MAX_PER_ADMIN,
            'items'   => $store->listFor($adminId),
        ]);
    }

    /**
     * 长期记忆：手工添加一条。
     */
    public function memory_save()
    {
        $this->assertAllowed();
        $this->checkPostRequest();
        if ((int) $this->config('memory_enabled', 1) !== 1) {
            $this->error('长期记忆已关闭');
        }

        $result = (new MemoryStore())->save(
            $this->adminId(),
            (string) $this->request->post('content', ''),
            (string) $this->request->post('keywords', ''),
            'manual'
        );
        if (!$result['ok']) {
            $this->error($result['message']);
        }

        $this->success($result['message'], null, $result);
    }

    /**
     * 长期记忆：删除自己的一条。
     */
    public function memory_delete()
    {
        $this->assertAllowed();
        $this->checkPostRequest();

        $ok = (new MemoryStore())->delete($this->adminId(), (int) $this->request->post('id', 0));
        if (!$ok) {
            $this->error('记忆不存在或无权删除');
        }

        $this->success('已删除');
    }

    /**
     * 清空对话 = 开启新会话（历史会话仍保留在「对话记录」中）。
     */
    public function reset()
    {
        $this->assertAllowed();
        $this->checkPostRequest();

        $adminId = $this->adminId();
        $store   = new ChatStore();
        $agent   = $this->resolveAgent((int) $this->request->post('agent_id', 0));
        $session = $store->createSession(
            $adminId,
            $this->modelName($agent),
            '',
            (int) ($agent['id'] ?? 0),
            (string) ($agent['name'] ?? '')
        );

        $this->success('已开启新对话', null, [
            'session_id' => (int) $session['id'],
            'agent_id'   => (int) ($session['agent_id'] ?? 0),
            'agent_name' => (string) ($session['agent_name'] ?? ''),
            'sessions'   => $store->sessions($adminId),
        ]);
    }

    /**
     * 连接自检：发一条极短请求，验证「地址 + Key + 模型」三件事真的能用。
     *
     * 只读：不改配置、不写会话、不计入用量限额；失败时把后端原始错误直接给前端，方便对着改。
     */
    public function test_llm()
    {
        $this->assertAllowed();
        $this->checkPostRequest();

        $agentId = (int) $this->request->post('agent_id', 0);
        $agent   = $agentId > 0
            ? ((new AgentStore())->findVisible($agentId, $this->adminId(), $this->isSuper()) ?: [])
            : [];

        // 测试当前选中智能体实际会用的模型：改了智能体模型却没生效时，这里能比对话更快暴露
        $options = [];
        if (trim((string) ($agent['model'] ?? '')) !== '') {
            $options['model'] = (string) $agent['model'];
        }
        if (isset($agent['temperature']) && $agent['temperature'] !== null && $agent['temperature'] !== '') {
            $options['temperature'] = (float) $agent['temperature'];
        }

        $client = new LlmClient();
        if (!$client->isConfigured()) {
            $this->error('接口地址或 API Key 未配置：请在「插件管理 → AI快搭助手 → 设置」里填写');
        }

        $start = microtime(true);
        try {
            $reply = $client->chat([
                ['role' => 'system', 'content' => '这是一次连通性测试，只回答两个字：正常'],
                ['role' => 'user', 'content' => 'ping'],
            ], [], $options);
        } catch (\Throwable $e) {
            $this->error('连接失败：' . $e->getMessage());
        }
        $elapsed = (int) round((microtime(true) - $start) * 1000);

        $this->success('连接正常', null, [
            'model'      => (string) ($options['model'] ?? $this->modelName($agent)),
            'elapsed_ms' => $elapsed,
            'reply'      => mb_substr(trim((string) ($reply['content'] ?? '')), 0, 60),
            'usage'      => $client->lastUsage(),
        ]);
    }

    public function confirm()
    {
        $this->assertAllowed();
        $this->checkPostRequest();

        $planId = trim((string) $this->request->post('plan_id', ''));
        if ($planId === '') {
            $this->error('plan_id 必填');
        }

        // 按 plan 类型分发：代码修改（code_*）→ CodeEditService，数据清空（db_*）→ DbClearService，其余建模类 → ModelingService
        $plan = \app\service\modeling\PlanStore::peek($planId);
        if ($plan === null) {
            $this->error('plan_id 无效、已过期或已执行，请重新生成');
        }

        try {
            $action = (string) ($plan['action'] ?? '');
            $result = match (true) {
                str_starts_with($action, 'code_') => (new \app\service\ai\CodeEditService())->applyCodeEdit($planId),
                str_starts_with($action, 'db_')   => (new \app\service\ai\DbClearService())->apply($planId),
                default                           => (new \app\service\modeling\ModelingService())->applyPlan($planId),
            };
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('执行成功', null, $result);
    }

    /**
     * 首屏快捷提问：插件配置一行一条「标题|提示词」，省略竖线时标题与提示词相同。
     * 最多 8 条，标题限 24 字（按钮放不下会被挤成多行），提示词限 500 字。
     */
    private function quickQuestions(): array
    {
        $raw = trim((string) $this->config('quick_questions', ''));
        if ($raw === '') {
            return [];
        }

        $items = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $pos   = strpos($line, '|');
            $title = $pos === false ? $line : trim(substr($line, 0, $pos));
            $ask   = $pos === false ? $line : trim(substr($line, $pos + 1));
            if ($ask === '') {
                $ask = $title;
            }
            if ($title === '' || $ask === '') {
                continue;
            }
            $items[] = ['title' => mb_substr($title, 0, 24), 'prompt' => mb_substr($ask, 0, 500)];
            if (count($items) >= 8) {
                break;
            }
        }

        return $items;
    }

    /**
     * 清洗页面上下文：键白名单 + 逐项长度上限 + 总量上限，非法一律返回空数组。
     *
     * 上下文来自浏览器（前台页面可能被访客注入内容），不能信前端：这里限长后，
     * 才会被拼进 LLM 消息并落库。
     */
    private function parseContext(string $raw): array
    {
        if ($raw === '' || strlen($raw) > 16384) {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }

        $limits = [
            'url' => 600, 'surface' => 20, 'module' => 40, 'controller' => 80,
            'action' => 80, 'jspath' => 120, 'selector' => 400, 'tag' => 40,
            'text' => 600, 'html' => 4000,
        ];
        $out = [];
        foreach ($limits as $key => $max) {
            if (isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '') {
                $out[$key] = mb_substr($data[$key], 0, $max);
            }
        }
        if (isset($data['attrs']) && is_array($data['attrs'])) {
            $attrs = [];
            foreach (array_slice($data['attrs'], 0, 20, true) as $k => $v) {
                if (is_scalar($v)) {
                    $attrs[(string) $k] = mb_substr((string) $v, 0, 200);
                }
            }
            if ($attrs !== []) {
                $out['attrs'] = $attrs;
            }
        }

        return strlen((string) json_encode($out, JSON_UNESCAPED_UNICODE)) > 8192 ? [] : $out;
    }

    /**
     * 工具调用审计：P0 先写运行日志（谁、会话、工具、状态、耗时），不新增表。
     */
    private function logToolAudit(array $audit, int $adminId, int $sessionId): void
    {
        if ($audit === []) {
            return;
        }

        try {
            foreach ($audit as $item) {
                Log::info(
                    '[aiassistant] tool_audit admin={admin_id} session={session_id} tool={tool} status={status} duration_ms={duration_ms} call_id={call_id}',
                    [
                        'admin_id'    => $adminId,
                        'session_id'  => $sessionId,
                        'tool'        => (string) ($item['name'] ?? ''),
                        'call_id'     => (string) ($item['call_id'] ?? ''),
                        'status'      => (string) ($item['status'] ?? ''),
                        'duration_ms' => (int) ($item['duration_ms'] ?? 0),
                    ]
                );
            }
        } catch (\Throwable) {
            // 日志不可用不影响主流程
        }
    }

    private function agent(array $agent = []): AiAgent
    {
        // adminId 只用于长期记忆的读写隔离，与业务工具的调用权限无关
        return new AiAgent(new LlmClient(), $this->app, $agent, $this->adminId());
    }

    /**
     * 解析并校验前端选择的智能体；0 表示默认助手。
     */
    private function resolveAgent(int $agentId): array
    {
        if ($agentId <= 0) {
            return [];
        }

        $agent = (new AgentStore())->findVisible($agentId, $this->adminId(), $this->isSuper());
        if ($agent === null) {
            $this->error('智能体不存在或无权使用');
        }

        return $agent;
    }

    private function adminId(): int
    {
        return (int) ($this->admin['admin_id'] ?? 0);
    }

    /**
     * 超级管理员：group_id = 1（与后台其余模块的判定保持一致）。
     */
    private function isSuper(): bool
    {
        return (int) ($this->admin['group_id'] ?? 0) === 1;
    }

    /**
     * 会话展示用模型名：智能体覆盖优先，否则跟随插件配置。
     */
    private function modelName(array $agent = []): string
    {
        $model = trim((string) ($agent['model'] ?? ''));
        if ($model !== '') {
            return $model;
        }

        return (string) $this->config('model', 'deepseek-chat');
    }

    private function assertAllowed(): void
    {
        $allow = (int) $this->config('allow_group_id', 1);
        if ($allow > 0 && (int) ($this->admin['group_id'] ?? 0) !== $allow) {
            $this->error('无权限使用 AI 快搭助手');
        }
    }

    /**
     * 读取插件配置项；函数不可用时回退默认值。
     */
    private function config(string $key, mixed $default): mixed
    {
        if (!function_exists('get_addons_config_value')) {
            return $default;
        }
        $value = get_addons_config_value('aiassistant', $key, $default);
        return ($value === null || $value === '') ? $default : $value;
    }
}
