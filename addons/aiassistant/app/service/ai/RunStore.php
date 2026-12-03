<?php

declare(strict_types=1);

namespace app\service\ai;

use think\facade\Db;

/**
 * AI快搭助手-单轮执行记录（断点续跑）
 *
 * 每次发起对话（含续跑）先建一条运行记录，每完成一个工具轮更新心跳与
 * 已落库条数。进程被杀、浏览器断网时记录会停在「运行中」，心跳超时后
 * 视为中断，界面据此给出「继续」。续跑成功后把旧记录标为「已接续」，
 * 避免同一条中断记录反复弹提示。
 */
class RunStore
{
    private const TABLE = 'addon_aiassistant_run';

    public const STATUS_RUNNING     = 0;
    public const STATUS_DONE        = 1;
    public const STATUS_INTERRUPTED = 2;
    public const STATUS_FAILED      = 3;
    public const STATUS_RESUMED     = 4;

    /** 运行记录保留天数：每天第一次发起对话时顺带清理更早的 */
    private const KEEP_DAYS = 30;

    public function start(int $sessionId, int $adminId, int $agentId): int
    {
        $now = time();

        try {
            // 顺手清理旧记录，表不会无限长；失败不影响主流程
            Db::name(self::TABLE)->where('update_time', '<', $now - self::KEEP_DAYS * 86400)->delete();

            return (int) Db::name(self::TABLE)->insertGetId([
                'session_id'     => $sessionId,
                'admin_id'       => $adminId,
                'agent_id'       => $agentId,
                'status'         => self::STATUS_RUNNING,
                'rounds'         => 0,
                'saved'          => 0,
                'heartbeat_time' => $now,
                'error'          => '',
                'create_time'    => $now,
                'update_time'    => $now,
            ]);
        } catch (\Throwable) {
            // 未执行 1.6.0 升级时表不存在：降级为不记录进度，对话照常可跑
            return 0;
        }
    }

    /**
     * 每完成一个工具轮：记录轮数、已落库条数，并刷新心跳。
     */
    public function touch(int $runId, int $rounds, int $saved): void
    {
        if ($runId <= 0) {
            return;
        }

        $now = time();
        try {
            Db::name(self::TABLE)->where('id', $runId)->update([
                'rounds'         => max(0, $rounds),
                'saved'          => max(0, $saved),
                'heartbeat_time' => $now,
                'update_time'    => $now,
            ]);
        } catch (\Throwable) {
            // 进度记录失败不影响对话
        }
    }

    public function finish(int $runId): void
    {
        $this->mark($runId, self::STATUS_DONE, '');
    }

    /**
     * 有进度时标记「中断」（界面可继续），没有进度时标记「失败」。
     */
    public function abort(int $runId, int $saved, string $error): void
    {
        $this->mark($runId, $saved > 0 ? self::STATUS_INTERRUPTED : self::STATUS_FAILED, $error);
    }

    /**
     * 把待续跑的中断记录标为「已接续」。
     */
    public function claim(int $runId): void
    {
        $this->mark($runId, self::STATUS_RESUMED, '');
    }

    /**
     * 当前会话是否有可续跑的进度。
     *
     * @return array{running:bool,id:int,rounds:int,saved:int,error:string,time_text:string}|null
     */
    public function pending(int $sessionId, int $adminId, int $staleSeconds = 120): ?array
    {
        if ($sessionId <= 0 || $adminId <= 0) {
            return null;
        }

        try {
            return $this->findPending($sessionId, $adminId, $staleSeconds);
        } catch (\Throwable) {
            // 未执行 1.6.0 升级时表不存在：不提供续跑
            return null;
        }
    }

    private function findPending(int $sessionId, int $adminId, int $staleSeconds): ?array
    {
        $row = Db::name(self::TABLE)
            ->where('session_id', $sessionId)
            ->where('admin_id', $adminId)
            ->order('id', 'desc')
            ->find();
        if (!$row) {
            return null;
        }

        $status = (int) $row['status'];
        if ($status === self::STATUS_RUNNING) {
            // 心跳还新：可能另一个标签页正在跑，提示但不再给「继续」，避免重复执行
            if ((int) $row['heartbeat_time'] >= time() - max(30, $staleSeconds)) {
                return $this->shape($row, true);
            }

            if ((int) $row['saved'] > 0) {
                $this->mark((int) $row['id'], self::STATUS_INTERRUPTED, '进程中断（心跳超时）');
                $row['status'] = (string) self::STATUS_INTERRUPTED;
                $row['error']  = '进程中断（心跳超时）';
            } else {
                // 一个工具轮都没完成，没有任何可续的进度：直接判失败，不弹「继续」
                $this->mark((int) $row['id'], self::STATUS_FAILED, '进程中断，本轮未产生可续跑的进度');

                return null;
            }
        }

        if ((int) $row['status'] !== self::STATUS_INTERRUPTED || (int) $row['saved'] <= 0) {
            return null;
        }

        return $this->shape($row, false);
    }

    private function shape(array $row, bool $running): array
    {
        return [
            'running'   => $running,
            'id'        => (int) $row['id'],
            'rounds'    => (int) $row['rounds'],
            'saved'     => (int) $row['saved'],
            'error'     => (string) ($row['error'] ?? ''),
            'time_text' => (int) ($row['update_time'] ?? 0) > 0
                ? date('Y-m-d H:i', (int) $row['update_time'])
                : '',
        ];
    }

    private function mark(int $runId, int $status, string $error): void
    {
        if ($runId <= 0) {
            return;
        }

        $now = time();
        Db::name(self::TABLE)->where('id', $runId)->update([
            'status'         => $status,
            'error'          => mb_substr($error, 0, 500, 'UTF-8'),
            'heartbeat_time' => $now,
            'update_time'    => $now,
        ]);
    }
}
