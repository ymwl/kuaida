<?php

declare(strict_types=1);

namespace app\service\ai;

use think\facade\Db;

/**
 * AI 快搭助手-每日用量与限额
 *
 * 按「管理员 + 智能体 + 日期」累计请求次数、token 与工具调用次数；
 * 限额按管理员当天汇总判断，避免单个智能体绕过总额度。
 */
class UsageStore
{
    private const TABLE = 'addon_aiassistant_usage';

    private const FIELDS = ['requests', 'prompt_tokens', 'completion_tokens', 'total_tokens', 'tool_calls'];

    /**
     * 当前管理员今天的汇总用量。
     *
     * @return array{requests:int,prompt_tokens:int,completion_tokens:int,total_tokens:int,tool_calls:int}
     */
    public function today(int $adminId): array
    {
        $sum = array_fill_keys(self::FIELDS, 0);

        try {
            $rows = Db::name(self::TABLE)
                ->where('admin_id', $adminId)
                ->where('day', date('Y-m-d'))
                ->select()
                ->toArray();
        } catch (\Throwable) {
            return $sum; // 未执行 1.4.0 升级时降级为“不统计”
        }

        foreach ($rows as $row) {
            foreach (self::FIELDS as $field) {
                $sum[$field] += (int) ($row[$field] ?? 0);
            }
        }

        return $sum;
    }

    /**
     * 每日限额（0 = 不限制）。
     *
     * @return array{daily_request_limit:int,daily_token_limit:int}
     */
    public function limits(): array
    {
        return [
            'daily_request_limit' => max(0, (int) $this->config('daily_request_limit', 0)),
            'daily_token_limit'   => max(0, (int) $this->config('daily_token_limit', 0)),
        ];
    }

    /**
     * 本轮开始前检查限额；超限抛异常，由控制器转成用户可读提示。
     */
    public function assertWithinLimits(int $adminId): void
    {
        $limits = $this->limits();
        $today  = $this->today($adminId);

        if ($limits['daily_request_limit'] > 0 && $today['requests'] >= $limits['daily_request_limit']) {
            throw new \RuntimeException("今日请求次数已达上限（{$limits['daily_request_limit']} 次），请明天再试或联系管理员");
        }

        if ($limits['daily_token_limit'] > 0 && $today['total_tokens'] >= $limits['daily_token_limit']) {
            throw new \RuntimeException("今日 token 用量已达上限（{$limits['daily_token_limit']}），请明天再试或联系管理员");
        }
    }

    /**
     * 记录一轮用量。写失败不能影响对话主流程。
     */
    public function record(int $adminId, int $agentId, array $usage, int $toolCalls = 0): void
    {
        $day = date('Y-m-d');
        $now = time();

        $inc = [
            'requests'          => 1,
            'prompt_tokens'     => max(0, (int) ($usage['prompt_tokens'] ?? 0)),
            'completion_tokens' => max(0, (int) ($usage['completion_tokens'] ?? 0)),
            'total_tokens'      => max(0, (int) ($usage['total_tokens'] ?? 0)),
            'tool_calls'        => max(0, $toolCalls),
        ];

        try {
            $row = Db::name(self::TABLE)
                ->where('admin_id', $adminId)
                ->where('agent_id', $agentId)
                ->where('day', $day)
                ->find();

            if ($row) {
                $this->increment((int) $row['id'], $inc, $now);

                return;
            }

            try {
                Db::name(self::TABLE)->insert(array_merge($inc, [
                    'admin_id'    => $adminId,
                    'agent_id'    => $agentId,
                    'day'         => $day,
                    'create_time' => $now,
                    'update_time' => $now,
                ]));
            } catch (\Throwable) {
                // 并发插入撞唯一键：改为累加已存在行
                $row = Db::name(self::TABLE)
                    ->where('admin_id', $adminId)
                    ->where('agent_id', $agentId)
                    ->where('day', $day)
                    ->find();
                if ($row) {
                    $this->increment((int) $row['id'], $inc, $now);
                }
            }
        } catch (\Throwable) {
            // 未执行升级或数据库异常时静默降级
        }
    }

    /**
     * 原子累加，避免并发覆盖。
     */
    private function increment(int $id, array $inc, int $now): void
    {
        $update = ['update_time' => $now];
        foreach ($inc as $field => $value) {
            if ($value > 0) {
                $update[$field] = Db::raw($field . ' + ' . $value);
            }
        }

        Db::name(self::TABLE)->where('id', $id)->update($update);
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
