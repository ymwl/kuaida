<?php

declare(strict_types=1);

namespace app\service\ai;

use think\facade\Db;

/**
 * AI 快搭助手-智能体仓储
 *
 * 智能体分两类：
 *  - 系统智能体（is_system=1，admin_id=0）：所有管理员可见可用，仅超级管理员（group_id=1）可增删改；
 *  - 用户智能体（is_system=0）：仅创建者可见可用，仅创建者可增删改。
 *
 * 智能体只覆盖“角色提示词 + 可选模型/温度”，不改变工具权限与安全规则：
 * 工具始终来自 config/mcp.php，提示词由 AiAgent 追加在安全规则之后。
 */
class AgentStore
{
    private const TABLE = 'addon_aiassistant_agent';

    /** tools 列是否存在（老版本未执行 1.3.3 升级时降级为“不使用工具白名单”） */
    private static ?bool $supportsTools = null;

    /** 默认助手（不落库，agent_id=0） */
    public const DEFAULT_NAME = '默认助手';

    /**
     * 当前管理员可见的智能体：系统智能体 + 自己的用户智能体。
     *
     * @return array<int, array>
     */
    public function listFor(int $adminId, bool $isSuper): array
    {
        $rows = Db::name(self::TABLE)
            ->where('status', 1)
            ->where(function ($query) use ($adminId) {
                $query->where('is_system', 1)->whereOr('admin_id', $adminId);
            })
            ->order('is_system', 'desc')
            ->order('sort', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        foreach ($rows as &$row) {
            $row = $this->present($row, $adminId, $isSuper);
            // 系统提示词只对超级管理员展示（普通管理员只用到运行时版本，不需要看全文）
            if ($row['is_system'] === 1 && !$isSuper) {
                $row['system_prompt'] = '';
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * 查找当前管理员可使用的智能体（系统智能体或自己的）。
     * 返回 null 表示不存在、已禁用或无权使用。
     */
    public function findVisible(int $id, int $adminId, bool $isSuper): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = Db::name(self::TABLE)->where('id', $id)->where('status', 1)->find();
        if (!$row) {
            return null;
        }

        if ((int) $row['is_system'] === 1 || (int) $row['admin_id'] === $adminId) {
            return $this->present($row, $adminId, $isSuper);
        }

        return null;
    }

    /**
     * 新建智能体。普通管理员只能建用户智能体；超级管理员可选择建系统智能体。
     */
    public function create(array $input, int $adminId, bool $isSuper): array
    {
        $isSystem = $isSuper && !empty($input['is_system']) ? 1 : 0;

        if ($isSystem === 0 && !$this->allowUserAgents()) {
            throw new \RuntimeException('管理员已关闭用户自建智能体，请联系超级管理员');
        }
        if ($isSystem === 0) {
            $this->assertQuota($adminId);
        }

        $now  = time();
        $data = array_merge($this->normalize($input), [
            'admin_id'    => $isSystem === 1 ? 0 : $adminId,
            'is_system'   => $isSystem,
            'status'      => 1,
            'create_time' => $now,
            'update_time' => $now,
        ]);
        if (!$this->supportsTools()) {
            unset($data['tools']);
        }

        $id = (int) Db::name(self::TABLE)->insertGetId($data);

        return $this->findVisible($id, $adminId, $isSuper) ?: [];
    }

    /**
     * 更新智能体。系统智能体仅超级管理员可改；用户智能体仅创建者可改。
     */
    public function update(int $id, array $input, int $adminId, bool $isSuper): array
    {
        $row = Db::name(self::TABLE)->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('智能体不存在');
        }

        $this->assertEditable($row, $adminId, $isSuper);

        $data = array_merge($this->normalize($input), ['update_time' => time()]);
        if (!$this->supportsTools()) {
            unset($data['tools']);
        }
        Db::name(self::TABLE)->where('id', $id)->update($data);

        return $this->findVisible($id, $adminId, $isSuper) ?: [];
    }

    /**
     * 删除智能体。系统智能体仅超级管理员可删；用户智能体仅创建者可删。
     */
    public function delete(int $id, int $adminId, bool $isSuper): void
    {
        $row = Db::name(self::TABLE)->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('智能体不存在');
        }

        $this->assertEditable($row, $adminId, $isSuper);

        Db::name(self::TABLE)->where('id', $id)->delete();
    }

    /**
     * 是否允许普通管理员自建智能体（后台配置开关）。
     */
    public function allowUserAgents(): bool
    {
        return (int) $this->config('allow_user_agents', 1) === 1;
    }

    /**
     * 每个管理员最多可建的用户智能体数；0 表示不限制。
     */
    public function maxUserAgents(): int
    {
        return max(0, (int) $this->config('max_user_agents', 10));
    }

    /**
     * 校验编辑/删除权限。
     */
    private function assertEditable(array $row, int $adminId, bool $isSuper): void
    {
        if ((int) $row['is_system'] === 1) {
            if (!$isSuper) {
                throw new \RuntimeException('系统智能体仅超级管理员可编辑');
            }

            return;
        }

        if ((int) $row['admin_id'] !== $adminId) {
            throw new \RuntimeException('只能编辑自己的智能体');
        }
    }

    /**
     * 用户智能体数量上限。
     */
    private function assertQuota(int $adminId): void
    {
        $max = $this->maxUserAgents();
        if ($max <= 0) {
            return;
        }

        $count = (int) Db::name(self::TABLE)
            ->where('admin_id', $adminId)
            ->where('is_system', 0)
            ->count();

        if ($count >= $max) {
            throw new \RuntimeException("最多创建 {$max} 个智能体，请先删除不用的");
        }
    }

    /**
     * 工具白名单是否可用（tools 列是否已升级）。
     */
    public function toolsSupported(): bool
    {
        return $this->supportsTools();
    }

    /**
     * tools 列是否存在：未执行 1.3.3 升级时降级，保证智能体仍可正常保存。
     */
    private function supportsTools(): bool
    {
        if (self::$supportsTools !== null) {
            return self::$supportsTools;
        }

        try {
            $prefix = function_exists('getDataBaseConfig') ? (string) getDataBaseConfig('prefix') : '';
            $rows   = Db::query('SHOW COLUMNS FROM `' . $prefix . self::TABLE . '`');
            $fields = array_column($rows, 'Field');
            self::$supportsTools = in_array('tools', $fields, true);
        } catch (\Throwable) {
            self::$supportsTools = false;
        }

        return self::$supportsTools;
    }

    /**
     * 输入归一化与校验。
     */
    private function normalize(array $input): array
    {
        $name        = $this->text($input['name'] ?? '', 30);
        $description = $this->text($input['description'] ?? '', 255);
        $prompt      = $this->text($input['system_prompt'] ?? '', 4000, true);
        $model       = $this->text($input['model'] ?? '', 60);
        $welcome     = $this->text($input['welcome'] ?? '', 500);
        $icon        = $this->text($input['icon'] ?? '', 40);

        if ($name === '') {
            throw new \RuntimeException('智能体名称不能为空');
        }
        if ($model !== '' && preg_match('/^[A-Za-z0-9._:\/-]{1,60}$/', $model) !== 1) {
            throw new \RuntimeException('模型名称不合法（仅允许字母、数字、点、下划线、冒号、斜杠、短横线）');
        }
        if ($icon !== '' && preg_match('/^[A-Za-z0-9 _\-]{1,40}$/', $icon) !== 1) {
            throw new \RuntimeException('图标类名不合法');
        }

        $temperature = $input['temperature'] ?? null;
        if ($temperature === null || $temperature === '') {
            $temperature = null;
        } else {
            $temperature = round((float) $temperature, 2);
            if ($temperature < 0 || $temperature > 2) {
                throw new \RuntimeException('温度必须在 0~2 之间');
            }
        }

        $sort = (int) ($input['sort'] ?? 100);
        $sort = max(-9999, min(9999, $sort));

        $toolsAll = array_key_exists('tools', $input) ? !empty($input['tools_all']) : true;
        $tools    = $this->normalizeTools($input['tools'] ?? []);

        return [
            'name'          => $name,
            'description'   => $description,
            'system_prompt' => $prompt,
            // null = 全部工具；'[]' = 明确不使用任何工具；数组 = 白名单
            'tools'         => $toolsAll ? null : json_encode($tools, JSON_UNESCAPED_UNICODE),
            'model'         => $model,
            'temperature'   => $temperature,
            'welcome'       => $welcome,
            'icon'          => $icon,
            'sort'          => $sort,
        ];
    }

    /**
     * 工具白名单归一化：字符串数组、去重、限制数量与字符集。
     */
    private function normalizeTools(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            return [];
        }

        $tools = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                continue;
            }
            $item = trim($item);
            if ($item !== '' && preg_match('/^[a-z0-9_]{1,50}$/', $item) === 1) {
                $tools[$item] = true;
            }
        }

        return array_slice(array_keys($tools), 0, 60);
    }

    /**
     * 文本清洗：去控制字符、去首尾空白、限长。
     */
    private function text(mixed $value, int $max, bool $multiline = false): string
    {
        $text = (string) $value;
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text);
        $text = trim($text);

        if (mb_strlen($text, 'UTF-8') > $max) {
            throw new \RuntimeException($multiline ? "提示词不能超过 {$max} 个字符" : "内容不能超过 {$max} 个字符");
        }

        return $text;
    }

    /**
     * 输出结构：补齐可编辑标记与展示字段。
     */
    private function present(array $row, int $adminId, bool $isSuper): array
    {
        $row['id']          = (int) $row['id'];
        $row['admin_id']    = (int) $row['admin_id'];
        $row['is_system']   = (int) $row['is_system'];
        $row['sort']        = (int) $row['sort'];
        $row['temperature'] = ($row['temperature'] === null || $row['temperature'] === '')
            ? null
            : (float) $row['temperature'];
        $row['can_edit']    = $row['is_system'] === 1 ? $isSuper : ($row['admin_id'] === $adminId);
        $row['owner_text']  = $row['is_system'] === 1 ? '系统' : '我的';

        $rawTools = $row['tools'] ?? null;
        $row['tools_all'] = ($rawTools === null || $rawTools === '');
        $row['tools']     = $this->normalizeTools($rawTools ?? '');

        return $row;
    }

    /**
     * 读取插件配置项。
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
