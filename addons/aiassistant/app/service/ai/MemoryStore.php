<?php

declare(strict_types=1);

namespace app\service\ai;

use think\facade\Db;

/**
 * AI快搭助手-管理员长期记忆
 *
 * 只存「本人确认过的、跨会话仍然成立的业务事实与偏好」，按管理员隔离，
 * 超级管理员也看不到别人的记忆。写入只有两条路：对话里模型调用
 * memory_save，或后台「记忆」抽屉手工添加。读取时按关键词与本次
 * 提问的字片段重合度挑选，挑不到相关记忆就不注入，避免变成噪音。
 */
class MemoryStore
{
    private const TABLE = 'addon_aiassistant_memory';

    /** 每人最多保留条数：满了拒绝保存并提示先删旧的，不悄悄丢 */
    public const MAX_PER_ADMIN = 200;

    /** 单条内容上限（字符） */
    public const MAX_CONTENT = 500;

    /**
     * 本人的记忆列表（后台抽屉展示）。
     */
    public function listFor(int $adminId, int $limit = 200): array
    {
        if ($adminId <= 0) {
            return [];
        }

        try {
            $rows = Db::name(self::TABLE)
                ->where('admin_id', $adminId)
                ->where('status', 1)
                ->order('update_time', 'desc')
                ->order('id', 'desc')
                ->limit($limit)
                ->select()
                ->toArray();
        } catch (\Throwable) {
            // 未执行 1.6.0 升级时表不存在：当作没有记忆，不影响对话
            return [];
        }

        foreach ($rows as &$row) {
            $row['content']   = (string) ($row['content'] ?? '');
            $row['keywords']  = (string) ($row['keywords'] ?? '');
            $row['source']    = (string) ($row['source'] ?? 'tool');
            $row['time_text'] = (int) ($row['update_time'] ?? 0) > 0
                ? date('Y-m-d H:i', (int) $row['update_time'])
                : '';
        }
        unset($row);

        return $rows;
    }

    public function countFor(int $adminId): int
    {
        if ($adminId <= 0) {
            return 0;
        }

        try {
            return (int) Db::name(self::TABLE)
                ->where('admin_id', $adminId)
                ->where('status', 1)
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * 保存一条记忆。同一管理员下内容完全相同时不重复插入。
     *
     * @return array{ok:bool,id:int,message:string}
     */
    public function save(int $adminId, string $content, string $keywords = '', string $source = 'tool'): array
    {
        if ($adminId <= 0) {
            return ['ok' => false, 'id' => 0, 'message' => '没有登录用户，无法保存记忆'];
        }

        $content = trim(preg_replace('/\s+/u', ' ', $content) ?? '');
        if ($content === '') {
            return ['ok' => false, 'id' => 0, 'message' => '记忆内容不能为空'];
        }
        if (mb_strlen($content, 'UTF-8') > self::MAX_CONTENT) {
            return ['ok' => false, 'id' => 0, 'message' => '记忆内容超过 ' . self::MAX_CONTENT . ' 字，请压缩成一句话'];
        }

        $now = time();
        try {
            $exists = Db::name(self::TABLE)
                ->where('admin_id', $adminId)
                ->where('status', 1)
                ->where('content', $content)
                ->find();
            if ($exists) {
                return ['ok' => true, 'id' => (int) $exists['id'], 'message' => '这条记忆已经存在，未重复保存'];
            }

            if ($this->countFor($adminId) >= self::MAX_PER_ADMIN) {
                return [
                    'ok'      => false,
                    'id'      => 0,
                    'message' => '记忆已达 ' . self::MAX_PER_ADMIN . ' 条上限，请先在「记忆」里删掉不再需要的',
                ];
            }

            $id = Db::name(self::TABLE)->insertGetId([
                'admin_id'    => $adminId,
                'content'     => $content,
                'keywords'    => $this->normaliseKeywords($keywords),
                'source'      => $source === 'manual' ? 'manual' : 'tool',
                'status'      => 1,
                'create_time' => $now,
                'update_time' => $now,
            ]);
        } catch (\Throwable) {
            return ['ok' => false, 'id' => 0, 'message' => '长期记忆表尚未升级（缺 addon_aiassistant_memory），请先执行 1.6.0 升级'];
        }

        return ['ok' => true, 'id' => (int) $id, 'message' => '已记住'];
    }

    public function delete(int $adminId, int $id): bool
    {
        if ($adminId <= 0 || $id <= 0) {
            return false;
        }

        try {
            $affected = Db::name(self::TABLE)
                ->where('id', $id)
                ->where('admin_id', $adminId)
                ->update(['status' => 0, 'update_time' => time()]);
        } catch (\Throwable) {
            return false;
        }

        return $affected > 0;
    }

    /**
     * 挑出与本次提问最相关的记忆。
     *
     * 打分口径：关键词命中一次 3 分；内容与提问共有的「两个字片段」每段 1 分（最多 30）。
     * 全都不相关时不注入任何记忆，避免把无关旧事塞进提示词。
     *
     * @return string[] 记忆内容（按相关度倒序）
     */
    public function recall(int $adminId, string $message, int $limit = 6, int $maxBytes = 4096): array
    {
        if ($adminId <= 0 || $limit <= 0) {
            return [];
        }

        $rows = $this->listFor($adminId, self::MAX_PER_ADMIN);
        if ($rows === []) {
            return [];
        }

        $grams  = $this->grams($message);
        $scored = [];
        foreach ($rows as $row) {
            $score = 0;
            foreach ($this->splitKeywords($row['keywords']) as $keyword) {
                if (mb_stripos($message, $keyword, 0, 'UTF-8') !== false) {
                    $score += 3;
                }
            }
            if ($score === 0 && $grams !== []) {
                $score = min(30, count(array_intersect_key($this->grams($row['content']), $grams)));
            }
            $scored[] = [
                'score'   => $score,
                'time'    => (int) ($row['update_time'] ?? 0),
                'content' => $row['content'],
            ];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }

            return $b['time'] <=> $a['time'];
        });

        if (($scored[0]['score'] ?? 0) === 0) {
            return [];
        }

        $picked  = [];
        $bytes   = 0;
        foreach ($scored as $item) {
            if (count($picked) >= $limit) {
                break;
            }
            // 已按分数倒序：到 0 分说明后面都不相关，宁可少带也不塞无关旧事
            if ($item['score'] <= 0) {
                break;
            }
            $length = strlen($item['content']);
            if ($bytes + $length > $maxBytes) {
                break;
            }
            $picked[] = $item['content'];
            $bytes   += $length;
        }

        return $picked;
    }

    private function normaliseKeywords(string $keywords): string
    {
        $list = [];
        foreach ($this->splitKeywords($keywords) as $keyword) {
            $keyword = trim($keyword);
            if ($keyword !== '' && mb_strlen($keyword, 'UTF-8') <= 20 && !in_array($keyword, $list, true)) {
                $list[] = $keyword;
            }
            if (count($list) >= 8) {
                break;
            }
        }

        return implode(',', $list);
    }

    /**
     * @return string[]
     */
    private function splitKeywords(string $keywords): array
    {
        $parts = preg_split('/[,，、;；\s]+/u', $keywords) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static function (string $item): bool {
            return $item !== '';
        }));
    }

    /**
     * 取文本的「两个字片段」集合，用于中文近似匹配（中文没有空格分词）。
     *
     * @return array<string,int>
     */
    private function grams(string $text): array
    {
        $text = mb_substr(mb_strtolower(trim($text), 'UTF-8'), 0, 300, 'UTF-8');
        if ($text === '') {
            return [];
        }

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $grams = [];
        $total = count($chars);
        for ($i = 0; $i + 1 < $total; $i++) {
            $pair = $chars[$i] . $chars[$i + 1];
            if (trim($pair) === '') {
                continue;
            }
            $grams[$pair] = 1;
        }

        return $grams;
    }
}
