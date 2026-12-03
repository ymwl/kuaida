<?php

declare(strict_types=1);

namespace app\service\ai;

/**
 * 项目技能库
 *
 * 一份技能 = 一个 Markdown 文件，文件头用 --- 包一段 key: value 声明标题与
 * 触发关键词。管理员提问命中关键词时，把该份说明拼进系统提示词，让模型按
 * 项目已有的写法办事，不必每次在对话里复述一遍规范。
 *
 * 只读文件、不落库：目录不存在或读不出来就当作没有技能，不影响对话。
 * 技能内容是项目内部维护的参考资料，与网页、日志等外部数据不同，不做注入话术过滤。
 */
class SkillStore
{
    /** 单个技能文件最大读取字节数（超过部分直接丢弃，防止误放超大文件撑爆上下文） */
    private const MAX_FILE_BYTES = 32768;

    /** 默认技能目录（相对项目根，插件自带的那一份） */
    private const DEFAULT_DIR = 'addons/aiassistant/skills';

    /** @var array<int, array{name:string,title:string,keywords:array<int,string>,content:string}>|null */
    private ?array $items = null;

    public function __construct(private string $dir = '')
    {
    }

    /**
     * 实际使用的技能目录：配置了就按配置（支持相对项目根或绝对路径），否则用默认目录。
     */
    public function dir(): string
    {
        $dir = trim($this->dir);
        if ($dir === '') {
            return rtrim(str_replace('\\', '/', root_path()), '/') . '/' . self::DEFAULT_DIR . '/';
        }

        $isAbsolute = str_starts_with($dir, '/')
            || str_starts_with($dir, '\\\\')
            || preg_match('#^[a-zA-Z]:[\\\\/]#', $dir) === 1;
        if (!$isAbsolute) {
            $dir = root_path() . $dir;
        }

        return rtrim(str_replace('\\', '/', $dir), '/') . '/';
    }

    /**
     * 技能目录里的全部技能（按文件名排序，同一请求内只扫一次）。
     *
     * @return array<int, array{name:string,title:string,keywords:array<int,string>,content:string}>
     */
    public function all(): array
    {
        if (is_array($this->items)) {
            return $this->items;
        }

        $this->items = [];
        $dir = $this->dir();
        if (!is_dir($dir)) {
            return $this->items;
        }

        foreach (glob($dir . '*.md') ?: [] as $file) {
            $item = $this->parse($file);
            if ($item !== null) {
                $this->items[] = $item;
            }
        }

        usort($this->items, static function (array $a, array $b): int {
            return strcmp($a['name'], $b['name']);
        });

        return $this->items;
    }

    /**
     * 按提问召回相关技能。
     *
     * 打分：关键词每命中一个 +3，标题整体出现在提问里 +2；0 分不召回。
     * 取分数最高的前 N 份，累计字数超过上限就停（不把无关或过长的说明塞进上下文）。
     *
     * @return array<int, array{name:string,title:string,keywords:array<int,string>,content:string}>
     */
    public function recall(string $query, int $limit, int $maxChars): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $limit    = max(1, $limit);
        $maxChars = max(200, $maxChars);

        $scored = [];
        foreach ($this->all() as $item) {
            $score = 0;
            foreach ($item['keywords'] as $keyword) {
                if ($keyword !== '' && mb_stripos($query, $keyword) !== false) {
                    $score += 3;
                }
            }
            if ($item['title'] !== '' && mb_stripos($query, $item['title']) !== false) {
                $score += 2;
            }
            if ($score <= 0) {
                continue;
            }
            $item['score'] = $score;
            $scored[]      = $item;
        }

        if ($scored === []) {
            return [];
        }

        usort($scored, static function (array $a, array $b): int {
            return $b['score'] <=> $a['score'] ?: strcmp($a['name'], $b['name']);
        });

        $picked = [];
        $used   = 0;
        foreach ($scored as $item) {
            if (count($picked) >= $limit) {
                break;
            }

            $length = mb_strlen($item['content']);
            // 已经有内容了就不再硬塞：宁可少带一份，也不把说明截成半截造成误导
            if ($picked !== [] && $used + $length > $maxChars) {
                break;
            }
            if ($length > $maxChars) {
                $item['content'] = mb_substr($item['content'], 0, $maxChars) . "\n…（内容过长已截断）";
                $length          = mb_strlen($item['content']);
            }

            unset($item['score']);
            $picked[] = $item;
            $used    += $length;
        }

        return $picked;
    }

    /**
     * 解析单个技能文件：文件头声明标题与关键词，正文原样保留。
     *
     * 文件头格式（可省略，省略时取第一个 # 标题）：
     *   ---
     *   title: 后台列表页写法
     *   keywords: 列表,表格,字段,表单
     *   ---
     *
     * @return array{name:string,title:string,keywords:array<int,string>,content:string}|null
     */
    private function parse(string $file): ?array
    {
        $raw = @file_get_contents($file, false, null, 0, self::MAX_FILE_BYTES);
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $raw   = str_replace("\r\n", "\n", $raw);
        $name  = (string) pathinfo($file, PATHINFO_FILENAME);
        $title = '';
        $words = [];
        $body  = $raw;

        if (str_starts_with($raw, "---")) {
            $end = strpos($raw, "\n---", 3);
            if ($end !== false) {
                $head = substr($raw, 3, $end - 3);
                $body = ltrim(substr($raw, $end + 4), "\n");
                foreach (explode("\n", $head) as $line) {
                    $pos = strpos($line, ':');
                    if ($pos === false) {
                        continue;
                    }
                    $key   = strtolower(trim(substr($line, 0, $pos)));
                    $value = trim(substr($line, $pos + 1));
                    if ($key === 'title') {
                        $title = $value;
                    } elseif ($key === 'keywords') {
                        $words = $this->splitKeywords($value);
                    }
                }
            }
        }

        if ($title === '' && preg_match('/^#\s+(.+)$/m', $body, $match) === 1) {
            $title = trim($match[1]);
        }
        if ($title === '') {
            $title = $name;
        }

        $body = trim($body);
        if ($body === '') {
            return null;
        }

        return [
            'name'     => $name,
            'title'    => $title,
            'keywords' => $words,
            'content'  => $body,
        ];
    }

    /**
     * 关键词分隔：中英文逗号、顿号、分号、空白都算分隔。
     *
     * @return array<int, string>
     */
    private function splitKeywords(string $value): array
    {
        $parts = preg_split('/[,，、;；\s]+/u', $value) ?: [];

        return array_values(array_filter(array_map('trim', $parts), static function (string $word): bool {
            return $word !== '';
        }));
    }
}
