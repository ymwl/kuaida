<?php

declare(strict_types=1);

namespace app\service\ai;

use think\facade\Db;

/**
 * AI快搭助手-对话会话仓储
 *
 * 取代原先只存 session('ai_modeling_history') 的做法，把一次对话完整落到
 * 两张表：
 *   - addon_aiassistant_session：会话（谁、标题、模型、智能体、消息数、时间）
 *   - addon_aiassistant_message：会话内每条 user/assistant/tool 消息
 * 好处：刷新/换设备可续聊、支持多会话、后台可查看与删除。
 *
 * 说明：system 提示词不入库（由 AiAgent 每轮动态拼接），因此这里只
 * 负责 user/assistant/tool 三类消息的读写与还原。
 */
class ChatStore
{
    private const SESSION_TABLE = 'addon_aiassistant_session';
    private const MESSAGE_TABLE = 'addon_aiassistant_message';

    /**
     * 取回会话；不存在或不属于该管理员时新建一个。
     * $agentId 为 null 表示不改变会话绑定；传 0 表示切换回默认助手。
     */
    public function ensureSession(
        int $sessionId,
        int $adminId,
        string $model,
        string $firstMessage = '',
        ?int $agentId = null,
        string $agentName = ''
    ): array {
        if ($sessionId > 0) {
            $row = $this->findSession($sessionId, $adminId);
            if ($row) {
                if ($agentId !== null && (int) ($row['agent_id'] ?? 0) !== $agentId) {
                    $now = time();
                    Db::name(self::SESSION_TABLE)->where('id', (int) $row['id'])->update([
                        'agent_id'    => $agentId,
                        'agent_name'  => $agentName,
                        'model'       => $model,
                        'update_time' => $now,
                    ]);
                    $row['agent_id']    = $agentId;
                    $row['agent_name']  = $agentName;
                    $row['model']       = $model;
                    $row['update_time'] = $now;
                }

                return $row;
            }
        }

        return $this->createSession($adminId, $model, $firstMessage, $agentId ?? 0, $agentName);
    }

    public function createSession(
        int $adminId,
        string $model,
        string $firstMessage = '',
        int $agentId = 0,
        string $agentName = ''
    ): array {
        $now = time();
        $id  = Db::name(self::SESSION_TABLE)->insertGetId([
            'admin_id'      => $adminId,
            'title'         => $this->makeTitle($firstMessage),
            'model'         => $model,
            'agent_id'      => $agentId,
            'agent_name'    => $agentName,
            'message_count' => 0,
            'status'        => 1,
            'create_time'   => $now,
            'update_time'   => $now,
        ]);

        return $this->findSession((int) $id, $adminId) ?: [];
    }

    /**
     * 查找会话（限定归属管理员，避免越权续聊）。
     */
    public function findSession(int $id, int $adminId, bool $ignoreOwner = false): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $query = Db::name(self::SESSION_TABLE)->where('id', $id)->where('status', 1);
        if (!$ignoreOwner) {
            $query->where('admin_id', $adminId);
        }
        $row = $query->find();

        return $row ?: null;
    }

    /**
     * 该管理员最近一个会话（用于主界面默认打开）。
     */
    public function latestSession(int $adminId): ?array
    {
        $row = Db::name(self::SESSION_TABLE)
            ->where('admin_id', $adminId)
            ->where('status', 1)
            ->order('update_time', 'desc')
            ->order('id', 'desc')
            ->find();

        return $row ?: null;
    }

    /**
     * 某管理员的会话下拉列表。
     */
    public function sessions(int $adminId, int $limit = 50): array
    {
        $rows = Db::name(self::SESSION_TABLE)
            ->where('admin_id', $adminId)
            ->where('status', 1)
            ->order('update_time', 'desc')
            ->order('id', 'desc')
            ->limit($limit)
            ->select()
            ->toArray();

        foreach ($rows as &$row) {
            $row['title']       = $row['title'] !== '' ? $row['title'] : ('会话 #' . $row['id']);
            $row['update_text'] = $row['update_time'] > 0 ? date('Y-m-d H:i', (int) $row['update_time']) : '';
            $row['agent_name']  = (string) ($row['agent_name'] ?? '');
            $row['agent_text']  = $row['agent_name'] !== '' ? $row['agent_name'] : AgentStore::DEFAULT_NAME;
        }
        unset($row);

        return $rows;
    }

    /**
     * 还原会话历史为 LLM 可用的 messages（不含 system）。
     */
    public function history(int $sessionId): array
    {
        if ($sessionId <= 0) {
            return [];
        }
        $rows = Db::name(self::MESSAGE_TABLE)
            ->where('session_id', $sessionId)
            ->order('msg_index', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $messages = [];
        foreach ($rows as $row) {
            $role = (string) $row['role'];
            if ($role !== 'user' && $role !== 'assistant' && $role !== 'tool') {
                continue;
            }
            $message = [
                'role'    => $role,
                'content' => (string) ($row['content'] ?? ''),
            ];
            if (!empty($row['tool_calls'])) {
                $calls = json_decode((string) $row['tool_calls'], true);
                if (is_array($calls) && !empty($calls)) {
                    $message['tool_calls'] = $calls;
                }
            }
            if ($role === 'tool') {
                $message['tool_call_id'] = (string) ($row['tool_call_id'] ?? '');
            }
            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * 追加本轮新增消息（由 AiAgent 返回的 new_messages，不含 system）。
     *
     * @param array $messages    本轮新增消息（含 user/assistant/tool）
     * @param int   $startIndex  起始序号（会话已有消息数）
     * @param array $context     页面上下文（JSON 落库，仅写入本轮第一条 user 消息；由控制器侧清洗）
     * @return int 会话累计消息数
     */
    public function appendMessages(int $sessionId, int $adminId, array $messages, int $startIndex = 0, array $context = []): int
    {
        $now   = time();
        $index = max(0, $startIndex);
        $contextJson = $context === [] ? '' : (string) json_encode($context, JSON_UNESCAPED_UNICODE);

        // 先建立 tool_call_id => 工具名 映射，供 tool 结果消息回填工具名
        $toolNames = [];
        foreach ($messages as $message) {
            foreach ((array) ($message['tool_calls'] ?? []) as $call) {
                $callId = (string) ($call['id'] ?? '');
                if ($callId !== '') {
                    $toolNames[$callId] = (string) ($call['function']['name'] ?? '');
                }
            }
        }

        $rows = [];
        foreach ($messages as $message) {
            $role = (string) ($message['role'] ?? '');
            if ($role !== 'user' && $role !== 'assistant' && $role !== 'tool') {
                continue;
            }

            $row = [
                'session_id'   => $sessionId,
                'admin_id'     => $adminId,
                'msg_index'    => $index,
                'role'         => $role,
                'content'      => (string) ($message['content'] ?? ''),
                'context'      => '',
                'tool_calls'   => '',
                'tool_call_id' => '',
                'tool_name'    => '',
                'plan_id'      => '',
                'create_time'  => $now,
            ];

            if (!empty($message['tool_calls'])) {
                $row['tool_calls'] = (string) json_encode($message['tool_calls'], JSON_UNESCAPED_UNICODE);
            }

            if ($role === 'tool') {
                $callId              = (string) ($message['tool_call_id'] ?? '');
                $row['tool_call_id'] = $callId;
                $row['tool_name']    = $toolNames[$callId] ?? '';

                $decoded = json_decode((string) $row['content'], true);
                if (is_array($decoded)) {
                    $row['plan_id'] = (string) ($decoded['plan_id'] ?? '');
                    if ($row['tool_name'] === '') {
                        $row['tool_name'] = (string) ($decoded['action'] ?? '');
                    }
                }
            }

            // 页面上下文只挂在第一条 user 消息上（面板每次提交都会带最新上下文）
            if ($role === 'user' && $contextJson !== '') {
                $row['context'] = $contextJson;
                $contextJson    = '';
            }

            $rows[] = $row;
            $index++;
        }

        if (!empty($rows)) {
            Db::name(self::MESSAGE_TABLE)->insertAll($rows);
        }

        $count = (int) Db::name(self::MESSAGE_TABLE)->where('session_id', $sessionId)->count();
        $update = ['message_count' => $count, 'update_time' => $now];
        // 标题固定取会话里的第一条提问：按本批消息重算会被后面的「确认」「你应该解决…」覆盖掉
        // （会话 #3 的标题就变成了最后一句话）；顺带把历史错标题在这次保存时纠正回来
        $firstAsk = Db::name(self::MESSAGE_TABLE)
            ->where('session_id', $sessionId)
            ->where('role', 'user')
            ->order('msg_index', 'asc')
            ->order('id', 'asc')
            ->value('content');
        $title = $this->makeTitle((string) $firstAsk);
        if ($title !== '' && $title !== '新会话') {
            $update['title'] = $title;
        }
        Db::name(self::SESSION_TABLE)->where('id', $sessionId)->update($update);

        return $count;
    }

    /**
     * 会话消息条数（作为下一轮 msg_index 起始）。
     */
    public function messageCount(int $sessionId): int
    {
        return (int) Db::name(self::MESSAGE_TABLE)->where('session_id', $sessionId)->count();
    }

    /**
     * 重新生成：丢掉最后一条提问之后的全部回复与工具结果，并把提问原文交回调用方重跑。
     *
     * 只删提问之后的记录，不删提问本身：标题、页面上下文都挂在提问上，删了就得让用户重说一遍。
     *
     * @return array{ok:bool,message:string,context:string,dropped:int}
     */
    public function rewindToLastUser(int $sessionId): array
    {
        if ($sessionId <= 0) {
            return ['ok' => false, 'message' => '会话不存在或无权访问', 'context' => '', 'dropped' => 0];
        }

        $rows = Db::name(self::MESSAGE_TABLE)
            ->where('session_id', $sessionId)
            ->order('msg_index', 'asc')
            ->order('id', 'asc')
            ->field('id,role,content,context,msg_index')
            ->select()
            ->toArray();

        $lastUser = null;
        foreach ($rows as $row) {
            if ((string) $row['role'] === 'user') {
                $lastUser = $row;
            }
        }
        if ($lastUser === null) {
            return ['ok' => false, 'message' => '这个会话还没有提问，没有可重新生成的内容', 'context' => '', 'dropped' => 0];
        }

        $ids = [];
        foreach ($rows as $row) {
            if ((int) $row['msg_index'] > (int) $lastUser['msg_index']) {
                $ids[] = (int) $row['id'];
            }
        }
        if ($ids !== []) {
            Db::name(self::MESSAGE_TABLE)->whereIn('id', $ids)->delete();
        }

        Db::name(self::SESSION_TABLE)->where('id', $sessionId)->update([
            'message_count' => $this->messageCount($sessionId),
            'update_time'   => time(),
        ]);

        return [
            'ok'      => true,
            'message' => (string) $lastUser['content'],
            'context' => (string) ($lastUser['context'] ?? ''),
            'dropped' => count($ids),
        ];
    }

    /**
     * 后台查看用的消息明细（附展示字段）。
     *
     * 默认不回传工具结果原文：对话页与悬浮球只用它画历史计划卡，
     * 而工具输出实测占整段历史的九成以上（会话 5 共 69 万字符，其中 68.8 万是工具结果）。
     * 需要看完整记录时（对话记录详情页）显式传 true。
     *
     * @param bool $withToolContent 是否回传工具结果原文与工具调用参数
     */
    public function detailMessages(int $sessionId, bool $withToolContent = false): array
    {
        $rows = Db::name(self::MESSAGE_TABLE)
            ->where('session_id', $sessionId)
            ->order('msg_index', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $roleTexts = ['user' => '提问', 'assistant' => 'AI 回复', 'tool' => '工具结果'];
        $result    = [];
        foreach ($rows as $row) {
            $toolCalls = [];
            if (!empty($row['tool_calls'])) {
                $decoded = json_decode((string) $row['tool_calls'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $call) {
                        $toolCalls[] = [
                            'name' => (string) ($call['function']['name'] ?? ''),
                            'args' => (string) ($call['function']['arguments'] ?? ''),
                        ];
                    }
                }
            }
            $row['role']       = (string) $row['role'];
            $row['role_text']  = $roleTexts[$row['role']] ?? $row['role'];
            $row['tool_calls'] = $toolCalls;
            $row['time_text']  = $row['create_time'] > 0 ? date('Y-m-d H:i:s', (int) $row['create_time']) : '';
            if (!$withToolContent && $row['role'] === 'tool') {
                $row['plan']    = $this->planBrief((string) ($row['content'] ?? ''));
                $row['content'] = '';
            }
            if (!$withToolContent && $toolCalls !== []) {
                // 对话页要知道「调用了哪个工具、对哪个文件/表/第几行」，但参数原文一条就可能上万字（整份文件内容），
                // 只带回路径、行号、表名这类短的定位字段（规则统一在 ToolArgs）
                $brief = [];
                foreach ($toolCalls as $call) {
                    $brief[] = [
                        'name' => $call['name'],
                        'args' => ToolArgs::briefFromJson((string) $call['args']),
                    ];
                }
                $row['tool_calls'] = $brief;
            }
            $result[]          = $row;
        }

        return $result;
    }

    /**
     * 从工具结果里只摘出历史计划卡要展示的字段。
     *
     * 工具原始结果还带 hash、检查项、逐文件明细等，历史卡片一律不显示；
     * 已执行（applied=true）的计划在历史里也没有卡片，直接返回空数组省体积。
     *
     * @return array<string, mixed>
     */
    private function planBrief(string $content): array
    {
        if ($content === '') {
            return [];
        }
        $data = json_decode($content, true);
        if (!is_array($data) || empty($data['plan_id']) || ($data['applied'] ?? null) !== false) {
            return [];
        }
        $brief = [];
        foreach (['applied', 'plan_id', 'action', 'table', 'file', 'mode', 'ddl', 'diff', 'files', 'menus'] as $key) {
            if (array_key_exists($key, $data)) {
                $brief[$key] = $data[$key];
            }
        }

        return $brief;
    }

    /**
     * 删除会话及其全部消息。
     */
    public function delete(int $sessionId): void
    {
        Db::name(self::MESSAGE_TABLE)->where('session_id', $sessionId)->delete();
        Db::name(self::SESSION_TABLE)->where('id', $sessionId)->delete();
    }

    /**
     * 用首条提问生成会话标题。
     */
    private function makeTitle(string $message): string
    {
        // 悬浮面板提交的消息带着【页面上下文】块（发给模型定位用），标题只取用户自己写的那句
        if (strpos($message, '【页面上下文】') === 0) {
            $pos = strpos($message, "\n\n");
            if ($pos !== false) {
                $message = substr($message, $pos + 2);
            }
        }
        $message = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
        if ($message === '') {
            return '新会话';
        }

        return mb_substr($message, 0, 40);
    }
}
