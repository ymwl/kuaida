<?php

declare(strict_types=1);

namespace app\service\ai;

use think\helper\Str;

/**
 * 页面元素定位服务（只读，无副作用）
 *
 * 输入：浏览器端页面上下文（page_url / module / controller / action / selector / html / text / attrs）
 * 输出：
 *   - candidates：按路由与命名约定推导出的「应改文件」（控制器 / 视图 / JS / layout / 插件模板与资源）
 *   - matches：特征串（id / class / data-* / 可见文本）在白名单目录内的 file:line 命中
 *
 * 检索范围：app/ addons/ route/ public/static/；跳过 vendor、runtime、第三方资源与二进制文件。
 * 与 think8-mcp 内置的 explain_url（只到 class_exists）互补：本服务直接把页面上下文落到文件路径。
 */
class UiLocateService
{
    /** 检索根（相对项目根） */
    private const SCAN_ROOTS = ['app', 'addons', 'route', 'public/static'];

    /** 跳过的目录名（任意层级命中即跳过） */
    private const SKIP_DIRS = [
        'vendor', 'runtime', 'node_modules', '.git', '.idea', '.codegraph',
        '.codeartsdoer', '.qoder', '.tmp_verify', 'upload', 'temp',
    ];

    /** 跳过的扩展名（二进制、字体、压缩包等） */
    private const SKIP_EXT = [
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'ico', 'svg',
        'woff', 'woff2', 'ttf', 'eot', 'otf', 'map',
        'mp3', 'mp4', 'avi', 'zip', 'rar', '7z', 'gz', 'pdf', 'psd',
        'xls', 'xlsx', 'doc', 'docx', 'ppt', 'pptx', 'exe', 'dll', 'so', 'bin', 'lock',
    ];

    /** 参与特征串检索的扩展名 */
    private const SCAN_EXT = ['php', 'html', 'htm', 'js', 'css', 'json', 'sql'];

    /** 单文件读取上限（超过则跳过，防大文件拖慢） */
    private const MAX_FILE_SIZE = 1572864;

    /** 最多扫描文件数 / 最多命中数 / 最多特征串数 */
    private const MAX_FILES  = 20000;
    private const MAX_HITS   = 60;
    private const MAX_TOKENS = 10;

    /** 命中行上下文：默认行数 / 上限 / 整次输出字符预算 */
    private const CTX_DEFAULT     = 2;
    private const CTX_MAX         = 20;
    private const CTX_CHAR_BUDGET = 12000;

    /** 过于通用的特征串，命中也没有定位价值 */
    private const TOKEN_STOPLIST = [
        'layui', 'layui-btn', 'layui-form', 'layui-input', 'layui-table', 'layui-card',
        'container', 'row', 'col', 'active', 'hide', 'show', 'block', 'flex', 'clearfix',
        'btn', 'form', 'input', 'item', 'list', 'box', 'wrap', 'main', 'content', 'body',
    ];

    /**
     * 定位入口。
     *
     * @param array $args 页面上下文（见类注释；全部可选，越全越准）
     * @return array{page:array, candidates:array, tokens:array, matches:array, notes:array}
     */
    public function locate(array $args): array
    {
        $page   = $this->parsePage($args);
        $cands  = $this->candidates($page);
        $tokens = $this->tokens($args);

        $matches = [];
        // 每个命中附带的上下文行数：由调用方指定，缺省 2 行，最多 20 行
        $ctxLines  = (int) ($args['context_lines'] ?? self::CTX_DEFAULT);
        $ctxLines  = max(0, min($ctxLines, self::CTX_MAX));
        $ctxBudget = self::CTX_CHAR_BUDGET;
        if ($tokens !== []) {
            // 先只搜候选文件（命中率高、成本低）；命中不足再扩大到全量扫描
            $candidateFiles = [];
            foreach ($cands as $item) {
                if (!empty($item['exists']) && $this->scannable($item['path'])) {
                    $candidateFiles[] = $item['path'];
                }
            }
            $scanned = 0;
            $matches = $this->search($candidateFiles, $tokens, $scanned, self::MAX_HITS, 'candidate', $ctxLines, $ctxBudget);
            if (count($matches) < 5) {
                $scanFiles = $this->scanFiles();
                $matches   = array_merge(
                    $matches,
                    $this->search($scanFiles, $tokens, $scanned, self::MAX_HITS - count($matches), 'scan', $ctxLines, $ctxBudget)
                );
            }
        }

        return [
            'page'       => $page,
            'candidates' => $cands,
            'tokens'     => $tokens,
            'matches'    => $matches,
            'notes'      => [
                '检索范围：app/ addons/ route/ public/static/（已跳过 vendor、runtime 等）',
                'candidates = 按路由与命名约定推导的应改文件；matches = 特征串命中的 file:line',
                'context_lines 控制每个命中的上下文行数（默认 ' . self::CTX_DEFAULT . '，最大 ' . self::CTX_MAX . '）；要看整份文件请用 read_file',
            ],
        ];
    }

    /**
     * 解析页面身份：优先用显式参数（后台 window.CONFIG），其次从 URL 推导。
     */
    private function parsePage(array $args): array
    {
        $url        = trim((string) ($args['page_url'] ?? ''));
        $module     = trim((string) ($args['module'] ?? ''));
        $controller = trim((string) ($args['controller'] ?? ''));
        $action     = trim((string) ($args['action'] ?? ''));

        $parts = [];
        if ($url !== '') {
            $path  = (string) (parse_url($url, PHP_URL_PATH) ?: '');
            $parts = array_values(array_filter(explode('/', $path), 'strlen'));
            // 剥掉入口脚本段（admin.php / index.php / api.php）
            if ($parts && preg_match('/\.php$/i', $parts[0])) {
                array_shift($parts);
            }
        }

        $surface = 'unknown';
        if ($module === '' && $controller === '' && $parts) {
            if ($parts[0] === 'addons' && count($parts) >= 2) {
                // /addons/{addon}/{controller}/{action}
                $surface    = 'front';
                $module     = 'addons';
                $controller = (string) ($parts[1] ?? '');
                $action     = (string) ($parts[2] ?? '');
            } elseif (strpos((string) $parts[0], '.') !== false) {
                // /admin.php/{控制器}.{子级}/{动作}
                $surface    = 'admin';
                $module     = 'admin';
                $controller = (string) $parts[0];
                $action     = (string) ($parts[1] ?? '');
            } elseif (count($parts) >= 2) {
                $surface    = 'index';
                $module     = (string) $parts[0];
                $controller = (string) $parts[1];
                $action     = (string) ($parts[2] ?? '');
            }
        } elseif ($controller !== '') {
            $surface = $module === 'addons' ? 'front' : 'admin';
        }

        return [
            'url'        => $url,
            'surface'    => $surface,
            'module'     => $module,
            'controller' => $controller,
            'action'     => $action,
        ];
    }

    /**
     * 推导候选文件（角色 + 相对路径 + 是否存在）。
     */
    private function candidates(array $page): array
    {
        $root       = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR;
        $controller = (string) $page['controller'];
        $action     = (string) $page['action'];
        $out        = [];

        $add = function (string $role, string $path, string $note = '') use (&$out, $root): void {
            $path = str_replace('\\', '/', $path);
            $out[] = [
                'role'   => $role,
                'path'   => $path,
                'exists' => is_file($root . str_replace('/', DIRECTORY_SEPARATOR, $path)),
                'note'   => $note,
            ];
        };

        if ($page['surface'] === 'admin' && $controller !== '') {
            // 形如 aiassistant.index / addon（点分多级或单段控制器）
            $segs      = array_values(array_filter(explode('.', str_replace(['/', '\\'], '.', $controller)), 'strlen'));
            $last      = (string) array_pop($segs);
            $dirs      = array_map(static fn($s) => parse_name((string) $s), $segs);
            $ctrlRel   = 'app/admin/controller/' . ($dirs ? implode('/', $dirs) . '/' : '') . Str::studly($last) . '.php';
            $jsPath    = implode('/', array_map(static fn($s) => parse_name((string) $s), array_merge($segs, [$last])));
            $viewDir   = 'app/admin/view/' . ($dirs ? implode('/', $dirs) . '/' : '') . parse_name($last) . '/';

            $add('controller', $ctrlRel, '后台控制器');
            if ($action !== '') {
                $add('view', $viewDir . parse_name($action) . '.html', '后台视图模板（优先改这里）');
            }
            $add('js', 'public/static/admin/js/' . $jsPath . '.js', '后台控制器 JS（交互逻辑）');
            $add('layout', 'app/admin/view/layout/default.html', '现代后台页公共外壳');
        } elseif ($page['surface'] === 'front') {
            // 插件前台：/addons/{addon}/{controller}/{action}（伪静态形态无法反推，交给特征串检索）
            $path     = (string) (parse_url((string) $page['url'], PHP_URL_PATH) ?: '');
            $segments = array_values(array_filter(explode('/', $path), 'strlen'));
            if ($segments && preg_match('/\.php$/i', $segments[0])) {
                array_shift($segments);
            }
            $addon = ($segments[0] ?? '') === 'addons' ? (string) ($segments[1] ?? '') : $controller;
            $ctrl  = (string) ($segments[2] ?? 'index');
            $act   = (string) ($segments[3] ?? 'index');

            $add('controller', 'addons/' . $addon . '/controller/' . Str::studly($ctrl) . '.php', '插件前台控制器');
            if ($addon !== '') {
                // 视图：插件模板目录层级不一，跨目录 glob 同名模板
                $pattern = $root . 'addons' . DIRECTORY_SEPARATOR . $addon . DIRECTORY_SEPARATOR . 'view'
                    . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . ($act !== '' ? $act : '*') . '.html';
                foreach (glob($pattern) ?: [] as $file) {
                    $add('view', $this->relative($file), '插件前台模板（优先改这里）');
                }
                // 插件前台静态资源（js/css），最多列 20 个
                $assetDir = $root . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR . 'addons'
                    . DIRECTORY_SEPARATOR . $addon;
                if (is_dir($assetDir)) {
                    $count = 0;
                    foreach ($this->scanFiles('public/static/addons/' . $addon, ['js', 'css']) as $rel) {
                        $add('asset', $rel, '插件前台静态资源');
                        if (++$count >= 20) {
                            break;
                        }
                    }
                }
            }
        }

        return $out;
    }

    /**
     * 从上下文提取特征串（id / class / data-* / 可见文本），去重并过滤通用词。
     */
    private function tokens(array $args): array
    {
        $raw = [];

        $attrs = $args['attrs'] ?? [];
        if (is_array($attrs)) {
            foreach ($attrs as $key => $value) {
                $key   = (string) $key;
                $value = (string) $value;
                if ($key === 'id' || $key === 'name') {
                    $raw[] = $value;
                } elseif ($key === 'class' || strpos($key, 'data-') === 0) {
                    foreach (preg_split('/\s+/', $value) ?: [] as $piece) {
                        $raw[] = $piece;
                    }
                }
            }
        }

        // 选择器形态：div#id.a.b:nth-of-type(2)
        $selector = (string) ($args['selector'] ?? '');
        if ($selector !== '') {
            if (preg_match_all('/#([A-Za-z0-9_\-]+)/', $selector, $m)) {
                $raw = array_merge($raw, $m[1]);
            }
            if (preg_match_all('/\.([A-Za-z_-][A-Za-z0-9_\-]*)/', $selector, $m)) {
                $raw = array_merge($raw, $m[1]);
            }
        }

        // HTML 片段里的 id/class/data-*
        $html = (string) ($args['html'] ?? '');
        if ($html !== '') {
            if (preg_match_all('/\s(?:id|name)="([^"]{3,60})"/i', $html, $m)) {
                $raw = array_merge($raw, $m[1]);
            }
            if (preg_match_all('/\sclass="([^"]{3,120})"/i', $html, $m)) {
                foreach ($m[1] as $group) {
                    foreach (preg_split('/\s+/', (string) $group) ?: [] as $piece) {
                        $raw[] = $piece;
                    }
                }
            }
            if (preg_match_all('/\sdata-[a-z0-9_\-]+="([^"]{3,60})"/i', $html, $m)) {
                $raw = array_merge($raw, $m[1]);
            }
        }

        // 可见文本：取较长的一句做特征（过短无区分度）
        $text = trim((string) ($args['text'] ?? ''));
        if ($text !== '') {
            $text = (string) preg_replace('/\s+/u', ' ', $text);
            if (mb_strlen($text) >= 4 && mb_strlen($text) <= 60) {
                $raw[] = $text;
            }
        }

        $tokens = [];
        foreach ($raw as $value) {
            $value = trim((string) $value);
            $len   = strlen($value);
            if ($len < 3 || $len > 80) {
                continue;
            }
            if (in_array(strtolower($value), self::TOKEN_STOPLIST, true)) {
                continue;
            }
            if (preg_match('/^[\d\W_]+$/', $value)) {
                continue;
            }
            $tokens[$value] = true;
            if (count($tokens) >= self::MAX_TOKENS) {
                break;
            }
        }

        return array_keys($tokens);
    }

    /**
     * 在给定文件集合中检索特征串，返回命中列表（file:line + 摘要 + 可选上下文）。
     *
     * @param string[] $files     相对路径集合
     * @param string[] $tokens    特征串
     * @param int      $scanned   已扫描文件数（引用传递，跨轮累计）
     * @param int      $limit     本轮最多返回条数
     * @param string   $stage     来源标记（candidate=候选文件内命中 / scan=全量扫描命中）
     * @param int      $ctxLines  每个命中的上下文行数（0 表示不附）
     * @param int      $ctxBudget 上下文输出字符预算（引用传递，跨两轮共享）
     */
    private function search(array $files, array $tokens, int &$scanned, int $limit, string $stage, int $ctxLines = 0, int &$ctxBudget = 0): array
    {
        $root  = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR;
        $hits  = [];
        $tokenFiles = [];
        if ($limit <= 0) {
            return [];
        }

        foreach ($files as $rel) {
            if (count($hits) >= $limit || $scanned >= self::MAX_FILES) {
                break;
            }
            $abs = $root . str_replace('/', DIRECTORY_SEPARATOR, (string) $rel);
            if (!$this->scannable((string) $rel) || !is_file($abs)) {
                continue;
            }
            $size = (int) @filesize($abs);
            if ($size <= 0 || $size > self::MAX_FILE_SIZE) {
                continue;
            }
            $content = (string) @file_get_contents($abs);
            if ($content === '') {
                continue;
            }
            $scanned++;

            foreach ($tokens as $token) {
                // 单个特征串最多命中 8 个文件：通用 class（如 layui-btn）不会刷屏
                if (($tokenFiles[$token] ?? 0) >= 8) {
                    continue;
                }
                $offset = 0;
                $found = 0;
                while ($found < 3) {
                    $pos = strpos($content, $token, $offset);
                    if ($pos === false) {
                        break;
                    }
                    $tokenFiles[$token] = ($tokenFiles[$token] ?? 0) + 1;
                    $line = substr_count(substr($content, 0, $pos), "\n") + 1;
                    $hit  = [
                        'path'    => (string) $rel,
                        'line'    => $line,
                        'token'   => $token,
                        'stage'   => $stage,
                        'excerpt' => $this->excerpt($content, $pos, strlen($token)),
                    ];
                    if ($ctxLines > 0) {
                        $block = $this->contextBlock($content, $line, $ctxLines);
                        if ($ctxBudget - mb_strlen($block) < 0) {
                            $hit['context'] = '(省略：本次输出已达上限；要看整段请用 read_file 读该文件)';
                        } else {
                            $ctxBudget -= mb_strlen($block);
                            $hit['context'] = $block;
                        }
                    }
                    $hits[] = $hit;
                    $offset = $pos + strlen($token);
                    $found++;
                    if (count($hits) >= $limit) {
                        break 2;
                    }
                }
            }
        }

        return $hits;
    }

    /**
     * 收集待扫描文件（相对项目根）。
     *
     * @param string|null $subRoot 限定子目录（相对项目根），null 表示遍历 SCAN_ROOTS
     * @param string[]|null $exts  限定扩展名，null 表示用 SCAN_EXT
     * @return string[]
     */
    private function scanFiles(?string $subRoot = null, ?array $exts = null): array
    {
        $root  = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR;
        $exts  = $exts ?? self::SCAN_EXT;
        $roots = $subRoot !== null ? [$subRoot] : self::SCAN_ROOTS;
        $files = [];

        foreach ($roots as $scanRoot) {
            $base = $root . str_replace('/', DIRECTORY_SEPARATOR, $scanRoot);
            if (!is_dir($base)) {
                continue;
            }
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );
                foreach ($iterator as $file) {
                    if (count($files) >= self::MAX_FILES) {
                        break 2;
                    }
                    if (!$file->isFile()) {
                        continue;
                    }
                    $path  = $file->getPathname();
                    $lower = str_replace('\\', '/', $path);
                    $skip  = false;
                    foreach (self::SKIP_DIRS as $dir) {
                        if (stripos($lower, '/' . $dir . '/') !== false) {
                            $skip = true;
                            break;
                        }
                    }
                    if ($skip) {
                        continue;
                    }
                    if (!in_array(strtolower($file->getExtension()), $exts, true)) {
                        continue;
                    }
                    $files[] = $this->relative($path);
                }
            } catch (\Throwable $e) {
                // 目录不可读时跳过
            }
        }

        return $files;
    }

    /**
     * 判断相对路径是否值得扫描（扩展名白名单 + 非二进制品）。
     */
    private function scannable(string $rel): bool
    {
        $ext = strtolower((string) pathinfo($rel, PATHINFO_EXTENSION));
        if (in_array($ext, self::SKIP_EXT, true)) {
            return false;
        }

        return in_array($ext, self::SCAN_EXT, true);
    }

    /**
     * 取命中位置前后各一小段作为片段（单行、去多余空白）。
     */
    private function excerpt(string $content, int $pos, int $len): string
    {
        $start  = max(0, $pos - 60);
        $snippet = substr($content, $start, $len + 120);
        $snippet = (string) preg_replace('/\s+/u', ' ', $snippet);

        return mb_substr(trim($snippet), 0, 160);
    }

    /**
     * 取命中行前后各若干行（带行号，命中行用 > 标记，超长行截到 240 字）。
     */
    private function contextBlock(string $content, int $line, int $ctxLines): string
    {
        $lines = preg_split('/\R/', $content) ?: [];
        $from  = max(1, $line - $ctxLines);
        $to    = min(count($lines), $line + $ctxLines);
        $out   = [];
        for ($i = $from; $i <= $to; $i++) {
            $text = (string) ($lines[$i - 1] ?? '');
            if (mb_strlen($text) > 240) {
                $text = mb_substr($text, 0, 240) . '…';
            }
            $out[] = sprintf('%5d%s| %s', $i, $i === $line ? '>' : ' ', $text);
        }

        return implode("\n", $out);
    }

    /**
     * 绝对路径 → 项目相对路径（统一用 /）。
     */
    private function relative(string $path): string
    {
        $root = str_replace('\\', '/', rtrim(root_path(), '/\\')) . '/';
        $path = str_replace('\\', '/', $path);

        return strpos($path, $root) === 0 ? substr($path, strlen($root)) : $path;
    }
}
