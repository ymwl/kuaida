<?php

namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

/**
 * 手册体检（只读）
 *
 * 用法：
 *   php think doc:check                          全量体检
 *   php think doc:check --only=link              只跑某一类检查
 *   php think doc:check -p docs/addons -p WIKI.md 限定扫描范围
 *
 * 六类检查：
 *   link      手册里指向仓库文件的相对链接是否存在
 *   line      #L123 / #L12-L34 的行号是否超出目标文件实际行数
 *   anchor    #锚点 在目标手册里是否真的存在
 *   section   「见第 X 节」这类正文序引用是否指得准（详见 checkSectionRefs）
 *   snapshot  易变断言（目录清单、记录条数、副本现状、带日期的实测结论）——只提示，需人工现场复核
 *   plugin    链接指向的文件属于某个插件（装/卸会在插件目录与项目根之间搬动）——只提示，
 *             提示把引用改成不依赖安装状态的纯文本写法
 *
 * 本命令不写任何文件、不连数据库、不访问网络。
 */
class DocCheck extends Command
{
    /**
     * 默认扫描范围（相对项目根，可填文件或目录）
     * @var array
     */
    protected $defaultScope = ['WIKI.md', 'AGENTS.md', 'docs', 'addons'];

    /**
     * 可用检查项
     * @var array
     */
    protected $checkNames = ['link', 'line', 'anchor', 'section', 'snapshot', 'plugin'];

    /**
     * 遍历目录时跳过的子目录
     * @var array
     */
    protected $skipDirs = ['vendor', 'runtime', 'node_modules', '_dist', '.git', '.idea', '.qoder', '.dsh'];

    /**
     * 易变断言模式：命中只提示，不判错
     * @var array
     */
    protected $snapshotPatterns = [
        '目录清单断言'   => '/(目录(下)?(目前|当前)?(只有|仅有)|只有\s*`?README)/u',
        '数量快照'       => '/(共|计|有|是)\s*\d+\s*(行|条)(记录|插件|数据)?/u',
        '安装状态快照'   => '/(全部|都|一个都)\s*(未安装|没装)/u',
        '副本存在性断言' => '/本(工作)?副本/u',
        '带日期的实测'   => '/(实测|复核|只读)[^\n]{0,20}20\d{2}-\d{2}-\d{2}|20\d{2}-\d{2}-\d{2}[^\n]{0,20}(实测|复核)/u',
    ];

    /**
     * 单行豁免标记：在该行写 <!-- doccheck:ignore --> 即整行跳过
     */
    protected const IGNORE_MARK = 'doccheck:ignore';

    /**
     * 项目根路径
     * @var string
     */
    protected $rootPath = '';

    /**
     * 目标文件行数缓存
     * @var array
     */
    protected $lineCountCache = [];

    /**
     * 目标手册锚点缓存
     * @var array
     */
    protected $anchorCache = [];

    /**
     * 手册的编号节表缓存：文件 => [节序号 => 节标题]
     * @var array
     */
    protected $sectionCache = [];

    /**
     * 手册的锚点到节序号缓存：文件 => [锚点 => 节序号]
     * @var array
     */
    protected $sectionAnchorCache = [];

    /**
     * 各类命中计数
     * @var array
     */
    protected $stats = ['link' => 0, 'line' => 0, 'anchor' => 0, 'section' => 0, 'snapshot' => 0, 'plugin' => 0];

    protected function configure()
    {
        $this->setName('doc:check')
            ->addOption('path', 'p', Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, '限定扫描范围（文件或目录，可重复）', [])
            ->addOption('only', 'o', Option::VALUE_REQUIRED, '只跑某类检查：link|line|anchor|section|snapshot|plugin', '')
            ->setDescription('手册体检：链接/行号/锚点/节号是否有效，易变断言提示（只读，不改任何文件）');
    }

    protected function execute(Input $input, Output $output)
    {
        $only = (string) $input->getOption('only');
        if ('' !== $only && !in_array($only, $this->checkNames, true)) {
            $output->error('--only 只能是：' . implode('|', $this->checkNames));
            return 1;
        }
        $checks = '' !== $only ? [$only] : $this->checkNames;

        $this->rootPath = str_replace('\\', '/', rtrim($this->app->getRootPath(), '/\\'));
        $scope          = $input->getOption('path') ?: $this->defaultScope;
        $files          = $this->collectFiles($scope);

        if (!$files) {
            $output->error('扫描范围内没有 .md 文件，请检查 --path');
            return 1;
        }

        $output->writeln('<info>手册体检（只读）</info>  范围：' . implode('、', $scope) . '  文件数：' . count($files));
        $output->writeln('');

        $errorCount = 0;
        foreach ($files as $file) {
            $findings = $this->checkFile($file, $checks);
            if (!$findings) {
                continue;
            }
            $output->writeln('<comment>' . $this->relative($file) . '</comment>');
            foreach ($findings as $item) {
                [$lineNo, $type, $message] = $item;
                $this->stats[$type]++;
                $isHint = in_array($type, ['snapshot', 'plugin'], true);
                if (!$isHint) {
                    $errorCount++;
                }
                $output->writeln(sprintf('  L%d [%s] %s  %s', $lineNo, $isHint ? '提示' : '错误', $type, $message));
            }
            $output->writeln('');
        }

        $output->writeln(sprintf(
            '汇总：扫描 %d 个文件｜链接失效 %d｜行号越界 %d｜锚点缺失 %d｜节号指错 %d｜易变断言提示 %d｜插件产物提示 %d',
            count($files),
            $this->stats['link'],
            $this->stats['line'],
            $this->stats['anchor'],
            $this->stats['section'],
            $this->stats['snapshot'],
            $this->stats['plugin']
        ));
        $output->writeln($errorCount > 0
            ? '<error>存在 ' . $errorCount . ' 处硬错误，请逐条核实后修正</error>'
            : '<info>无硬错误</info>（易变断言提示需人工现场复核，不代表一定有问题）');

        return $errorCount > 0 ? 1 : 0;
    }

    /**
     * 收集范围内的 md 文件
     * @param array $scope
     * @return array
     */
    protected function collectFiles(array $scope): array
    {
        $files    = [];
        $skipDirs = $this->skipDirs;

        foreach ($scope as $item) {
            $item = trim(str_replace('\\', '/', (string) $item), '/');
            if ('' === $item) {
                continue;
            }
            $abs = $this->rootPath . '/' . $item;
            if (is_file($abs)) {
                if ('md' === strtolower(pathinfo($abs, PATHINFO_EXTENSION))) {
                    $files[] = $abs;
                }
                continue;
            }
            if (!is_dir($abs)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($abs, \FilesystemIterator::SKIP_DOTS),
                    fn($current) => !($current->isDir() && in_array($current->getFilename(), $skipDirs, true))
                )
            );
            foreach ($iterator as $entry) {
                if ($entry->isFile() && 'md' === strtolower($entry->getExtension())) {
                    $files[] = str_replace('\\', '/', $entry->getPathname());
                }
            }
        }

        $files = array_values(array_unique($files));
        sort($files);
        return $files;
    }

    /**
     * 体检单个手册，返回 [行号, 类型, 说明] 列表
     * @param string $file
     * @param array  $checks
     * @return array
     */
    protected function checkFile(string $file, array $checks): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if (false === $lines) {
            return [];
        }

        $findings = [];
        $inFence  = false;
        $dir      = str_replace('\\', '/', dirname($file));

        foreach ($lines as $index => $line) {
            $lineNo = $index + 1;

            // 代码块里是示例，不当正文校验
            if (preg_match('/^\s*(```|~~~)/', $line)) {
                $inFence = !$inFence;
                continue;
            }
            if ($inFence || false !== strpos($line, self::IGNORE_MARK)) {
                continue;
            }

            // 变更记录的数据行属历史正文，按约定不改写，跳过易变断言检查
            $isChangelog = (bool) preg_match('/^\|\s*20\d{2}-\d{2}-\d{2}\s*\|/', $line);
            if (in_array('snapshot', $checks, true) && !$isChangelog) {
                foreach ($this->snapshotPatterns as $label => $pattern) {
                    if (preg_match($pattern, $line)) {
                        $findings[] = [$lineNo, 'snapshot', $label . '：疑似把易变状态写成事实，请现场复核，或改成「判据 + 现场查法」'];
                        break;
                    }
                }
            }

            // 节号引用不依赖行内有没有链接（裸写「见第六节」也要核对），所以要在下面 continue 之前跑
            if (in_array('section', $checks, true)) {
                $findings = array_merge($findings, $this->checkSectionRefs($file, $dir, $lineNo, $line));
            }

            if (!preg_match_all('/\[[^\]]*\]\(\s*([^)\s]+)[^)]*\)/u', $line, $matches)) {
                continue;
            }
            foreach ($matches[1] as $target) {
                $findings = array_merge($findings, $this->checkTarget($dir, $file, $lineNo, $target, $checks));
            }
        }

        return $findings;
    }

    /**
     * 校验一个链接目标
     * @param string $dir    当前手册所在目录
     * @param string $file   当前手册绝对路径
     * @param int    $lineNo
     * @param string $target
     * @param array  $checks
     * @return array
     */
    protected function checkTarget(string $dir, string $file, int $lineNo, string $target, array $checks): array
    {
        // 网址、邮箱、协议相对地址不在体检范围
        if (preg_match('#^(https?:|mailto:|tel:|data:|//)#i', $target)) {
            return [];
        }

        // 纯锚点：指向本文件内部
        if (0 === strpos($target, '#')) {
            if (!in_array('anchor', $checks, true)) {
                return [];
            }
            $fragment = substr($target, 1);
            return $this->hasAnchor($file, $fragment)
                ? []
                : [[$lineNo, 'anchor', '本文件内找不到锚点 #' . $fragment]];
        }

        $parts    = explode('#', $target, 2);
        $path     = rawurldecode($parts[0]);
        $fragment = $parts[1] ?? '';
        $abs      = $this->resolve($dir, $path);

        if (!file_exists($abs)) {
            $wantLink   = in_array('link', $checks, true);
            // 插件产物识别依附于 link：只查链接时也要把「随装/卸搬动」这类单独区分开
            $wantPlugin = $wantLink || in_array('plugin', $checks, true);
            if (!$wantLink && !$wantPlugin) {
                return [];
            }
            if ($wantPlugin) {
                $shipped = $this->pluginShippingNote($abs);
                if ('' !== $shipped) {
                    return [[$lineNo, 'plugin', $shipped]];
                }
            }
            return $wantLink ? [[$lineNo, 'link', '指向不存在的路径：' . $path]] : [];
        }

        if ('' === $fragment || !is_file($abs)) {
            return [];
        }

        // 行号引用
        if (preg_match('/^L(\d+)(?:-L?(\d+))?$/', $fragment, $m)) {
            if (!in_array('line', $checks, true)) {
                return [];
            }
            $total = $this->lineCountOf($abs);
            $from  = (int) $m[1];
            $to    = isset($m[2]) ? (int) $m[2] : $from;
            if ($from < 1 || $to < $from || $to > $total) {
                return [[$lineNo, 'line', sprintf('行号 %s 越界：%s 实际只有 %d 行', $fragment, $this->relative($abs), $total)]];
            }
            return [];
        }

        // 其余锚点只对 md 目标校验
        if (!in_array('anchor', $checks, true) || 'md' !== strtolower(pathinfo($abs, PATHINFO_EXTENSION))) {
            return [];
        }
        return $this->hasAnchor($abs, $fragment)
            ? []
            : [[$lineNo, 'anchor', $this->relative($abs) . ' 里找不到锚点 #' . $fragment]];
    }

    /**
     * 体检「见第 X 节」这类正文序引用
     *
     * 只能核对两件可机械判定的事：
     *   1. 目标手册里到底有没有第 X 节——章节被删、序号写大了都能抓到；
     *   2. 引用本身包成锚点链接时（[第X节](#锚点) 或 [标题](手册.md#锚点)），
     *      锚点落在的那一节序号是否就是 X——章节插队、标题改名都能抓到。
     *
     * 判不了的：编号确实存在，但内容指错了另一节（“见第七节”而实际该看第六节）。
     * 机器无从判断这种事，只能靠引用时带上锚点来规避。
     *
     * 为了不误报，归属按下面顺序定，定不下来就不判：
     *   1. 引用自己被包成链接时，目标就是那条链接；
     *   2. 否则看它前面最近的一个目标（链接目标，或正文里裸写的 `xxx.md`）；
     *   3. 正文写「下面第十节」「本文第十节」这类就近指示的，算当前手册；
     *   4. 一行里出现两本以上手册时，只校对锚点，不判越界——这种行靠位置猜归属必然猜错。
     *
     * 只有带中文序号节标题（`## 一、…`）的手册才参与核对，用 1.2.3 这类数字编号的不报。
     *
     * @param string $file   当前手册绝对路径
     * @param string $dir    当前手册所在目录
     * @param int    $lineNo
     * @param string $line
     * @return array
     */
    protected function checkSectionRefs(string $file, string $dir, int $lineNo, string $line): array
    {
        if (!preg_match_all('/第([一二三四五六七八九十百]+)节/u', $line, $refs, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        $targets  = $this->sectionTargets($dir, $file, $line);
        $distinct = [];
        foreach ($targets as $one) {
            if (null !== $one['owner']) {
                $distinct[$one['owner']] = true;
            }
        }

        $findings = [];
        foreach ($refs[0] as $i => $hit) {
            $pos = $hit[1];
            $num = $this->cnNumber($refs[1][$i][0]);
            if ($num < 1) {
                continue;
            }

            $owner   = $file;
            $anchor  = '';
            $wrapped = false;
            $local   = false;

            // 1. 引用自己被包成链接
            foreach ($targets as $one) {
                if ($pos >= $one['from'] && $pos < $one['to']) {
                    $owner   = $one['owner'];
                    $anchor  = $one['anchor'];
                    $wrapped = true;
                    break;
                }
            }

            // 2./3. 裸写：就近指示词算当前手册，否则归给前面最近的一个目标
            if (!$wrapped) {
                $head = substr($line, max(0, $pos - 30), min(30, $pos));
                if (preg_match('/(下面|下文|上面|上文|本节|本文|本文件|本手册|同一?文件)/u', $head)) {
                    $local = true;
                } else {
                    for ($k = count($targets) - 1; $k >= 0; $k--) {
                        if ($targets[$k]['to'] > $pos || null === $targets[$k]['owner']) {
                            continue;
                        }
                        $owner  = $targets[$k]['owner'];
                        $anchor = $targets[$k]['anchor'];
                        break;
                    }
                }
            }

            if (null === $owner || !is_file($owner)
                || 'md' !== strtolower(pathinfo($owner, PATHINFO_EXTENSION))) {
                continue;
            }

            $map = $this->sectionMap($owner);
            if (!$map) {
                continue;
            }

            // 引用号跑到本文节号范围之外一大截，几乎肯定指的是配对的另一本（如 README 说 CHANGELOG 第三十六节），不报
            $min = min(array_keys($map));
            $max = max(array_keys($map));
            if ($num < $min - 5 || $num > $max + 5) {
                continue;
            }

            // 一行里出现两本以上手册且不靠锚点定位时，越界无从判断，不报
            $checkExist = $wrapped || $local || count($distinct) <= 1;

            if ($checkExist && !isset($map[$num])) {
                $findings[] = [$lineNo, 'section', sprintf(
                    '第%d节：%s 里没有这一节（该手册共 %d 节，最大第 %d 节）',
                    $num,
                    $this->relative($owner),
                    count($map),
                    max(array_keys($map))
                )];
                continue;
            }

            // 带了锚点就要求锚点所在节的序号与引用号一致
            if (isset($map[$num]) && '' !== $anchor && 0 !== strpos($anchor, 'L')) {
                $at = $this->sectionNumberOfAnchor($owner, $anchor);
                if ($at > 0 && $at !== $num) {
                    $findings[] = [$lineNo, 'section', sprintf(
                        '第%d节与锚点不符：#%s 落在第%d节「%s」（%s）',
                        $num,
                        $anchor,
                        $at,
                        $map[$at],
                        $this->relative($owner)
                    )];
                }
            }
        }

        return $findings;
    }

    /**
     * 一行里所有可能被「第 X 节」指向的手册目标（链接，或正文里裸写的 xxx.md）
     *
     * @param string $dir  当前手册所在目录
     * @param string $file 当前手册绝对路径
     * @param string $line
     * @return array 每项：from / to（行内偏移）、owner（绝对路径或 null）、anchor
     */
    protected function sectionTargets(string $dir, string $file, string $line): array
    {
        $items = [];

        if (preg_match_all('/\[[^\]]*\]\(\s*([^)\s]+)[^)]*\)/u', $line, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as $i => $full) {
                [$owner, $anchor] = $this->sectionOwner($dir, $file, $m[1][$i][0]);
                $items[]          = [
                    'from'   => $full[1],
                    'to'     => $full[1] + strlen($full[0]),
                    'owner'  => $owner,
                    'anchor' => $anchor,
                ];
            }
        }

        // 裸写的文件名（如「见 CHANGELOG.md 第二十四节」）也当目标认，但已在链接里的不重复算
        if (preg_match_all('/(?<![\w\/])([A-Za-z0-9_\-.\/]+\.md)/u', $line, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $i => $one) {
                $start = $m[0][$i][1];
                $inLink = false;
                foreach ($items as $item) {
                    if ($start >= $item['from'] && $start < $item['to']) {
                        $inLink = true;
                        break;
                    }
                }
                if ($inLink) {
                    continue;
                }
                $items[] = [
                    'from'   => $start,
                    'to'     => $start + strlen($one[0]),
                    'owner'  => $this->resolve($dir, $one[0]),
                    'anchor' => '',
                ];
            }
        }

        usort($items, fn($a, $b) => $a['from'] <=> $b['from']);

        return $items;
    }

    /**
     * 节号引用的归属目标；网址、邮箱等返回 null 表示“不算指向任何手册”
     * @param string $dir
     * @param string $file
     * @param string $target
     * @return array [绝对路径|null, 锚点]
     */
    protected function sectionOwner(string $dir, string $file, string $target): array
    {
        if (preg_match('#^(https?:|mailto:|tel:|data:|//)#i', $target)) {
            return [null, ''];
        }
        if (0 === strpos($target, '#')) {
            return [$file, substr($target, 1)];
        }
        $parts = explode('#', $target, 2);
        return [$this->resolve($dir, rawurldecode($parts[0])), $parts[1] ?? ''];
    }

    /**
     * 手册的编号节表：`## 一、标题` / `### 一、标题`，返回 [节序号 => 节标题]
     * @param string $file
     * @return array
     */
    protected function sectionMap(string $file): array
    {
        if (isset($this->sectionCache[$file])) {
            return $this->sectionCache[$file];
        }

        $map = [];
        foreach ((array) @file($file, FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^#{1,4}[ \t]+([一二三四五六七八九十百]+)、[ \t]*(.+?)[ \t]*$/u', $line, $m)) {
                $num = $this->cnNumber($m[1]);
                if ($num > 0 && !isset($map[$num])) {
                    $map[$num] = trim($m[2]);
                }
            }
        }

        return $this->sectionCache[$file] = $map;
    }

    /**
     * 锚点落在第几节（显式 <a id> 与标题生成的锚点都算）；对不上返回 0
     * @param string $file
     * @param string $fragment
     * @return int
     */
    protected function sectionNumberOfAnchor(string $file, string $fragment): int
    {
        if (!isset($this->sectionAnchorCache[$file])) {
            $lines = (array) @file($file, FILE_IGNORE_NEW_LINES);

            // 先记下每个标题在第几行、属于第几节
            $heads = [];
            $index = [];
            foreach ($lines as $i => $line) {
                if (preg_match('/^#{1,4}[ \t]+([一二三四五六七八九十百]+)、[ \t]*(.+?)[ \t]*$/u', $line, $m)) {
                    $num = $this->cnNumber($m[1]);
                    if ($num > 0) {
                        $heads[$i] = $num;
                        $slug      = $this->slug(trim($m[2]));
                        if ('' !== $slug) {
                            $index[$slug] = $num;
                        }
                    }
                }
            }

            // 显式 <a id> 归它后面最近的那个标题（手册习惯把锚点写在标题上一行）；
            // 写在标题行里的取到的是同一行，自然归本节。
            foreach ($lines as $i => $line) {
                if (!preg_match_all('/<a\s+(?:id|name)\s*=\s*["\']([^"\']+)["\']/i', $line, $am)) {
                    continue;
                }
                $seq = 0;
                foreach ($heads as $at => $num) {
                    if ($at >= $i) {
                        $seq = $num;
                        break;
                    }
                }
                if (0 === $seq && $heads) {
                    $seq = max($heads);
                }
                if (0 === $seq) {
                    continue;
                }
                foreach ($am[1] as $id) {
                    $index[strtolower($id)] = $seq;
                }
            }

            $this->sectionAnchorCache[$file] = $index;
        }

        return $this->sectionAnchorCache[$file][strtolower($fragment)] ?? 0;
    }

    /**
     * 中文序号转数字（只认 1~99，超出或写错返回 0）
     * @param string $text
     * @return int
     */
    protected function cnNumber(string $text): int
    {
        $digits = [
            '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
            '六' => 6, '七' => 7, '八' => 8, '九' => 9,
        ];
        $text = str_replace(['〇', '零', ' '], '', $text);
        if ('' === $text) {
            return 0;
        }
        if (isset($digits[$text])) {
            return $digits[$text];
        }
        if (preg_match('/^([一二三四五六七八九])?十([一二三四五六七八九])?$/u', $text, $m)) {
            $tens = (isset($m[1]) && '' !== $m[1]) ? $digits[$m[1]] : 1;
            $ones = (isset($m[2]) && '' !== $m[2]) ? $digits[$m[2]] : 0;
            return $tens * 10 + $ones;
        }

        return 0;
    }

    /**
     * 目标文件属于某个插件时的说明。
     *
     * 插件代码的安装是「从 addons/{name}/ 搬到项目根」，卸载是「按账本搬回去」，
     * 同一条路径只在其中一种安装状态下存在——写成链接必然随装/卸变坏，故降为提示。
     *
     * @param string $abs 解析后的绝对路径
     * @return string 说明文字；不属于插件产物返回空串
     */
    protected function pluginShippingNote(string $abs): string
    {
        $rel = $this->relative($abs);

        // 方向一：引用的是宿主路径（app/… 或 public/…），文件还在插件包里说明尚未搬过来
        if (preg_match('#^(app|public)/#', $rel)) {
            $name = $this->findInAddonPackages($rel);
            if ('' !== $name) {
                return '插件产物：该文件当前在插件包 addons/' . $name . '/' . $rel
                    . '，不在项目根（未安装或已卸载）；装/卸会把它搬来搬去，链接只在一种状态下成立，请改成纯文本说明';
            }

            return '';
        }

        // 方向二：引用的是插件包路径（addons/{name}/app|public/…），文件已被安装流程搬到项目根
        if (preg_match('#^addons/([A-Za-z0-9_]+)/((?:app|public)/.+)$#', $rel, $m)
            && is_file($this->rootPath . '/' . $m[2])) {
            return '插件产物：该文件当前在项目根 ' . $m[2] . '，插件包 addons/' . $m[1]
                . '/ 里没有（已被安装流程搬走）；卸载会搬回去，链接只在一种状态下成立，请改成纯文本说明';
        }

        return '';
    }

    /**
     * 在各插件包里找同名文件，命中即返回插件名（用于判断「宿主缺失是否只是因为插件没装」）
     *
     * @param string $rel 相对项目根的路径
     * @return string
     */
    protected function findInAddonPackages(string $rel): string
    {
        $base = $this->rootPath . '/addons/';
        foreach ((array) @scandir($base) as $name) {
            if (!is_string($name) || '' === $name || '.' === $name[0]) {
                continue;
            }
            if (is_file($base . $name . '/' . $rel)) {
                return $name;
            }
        }

        return '';
    }

    /**
     * 把相对路径解析成绝对路径（自行处理 .. ，不依赖 realpath 以免符号链接干扰）
     * @param string $dir
     * @param string $path
     * @return string
     */
    protected function resolve(string $dir, string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if ('' === $path) {
            return $dir;
        }
        $base  = 0 === strpos($path, '/') ? $this->rootPath : $dir;
        $stack = [];
        foreach (explode('/', $base . '/' . $path) as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }
            if ('..' === $segment) {
                array_pop($stack);
                continue;
            }
            $stack[] = $segment;
        }
        $prefix = 0 === strpos($base, '/') ? '/' : '';
        return $prefix . implode('/', $stack);
    }

    /**
     * 目标文件行数（流式读取，避免大文件占内存）
     * @param string $file
     * @return int
     */
    protected function lineCountOf(string $file): int
    {
        if (!isset($this->lineCountCache[$file])) {
            $count  = 0;
            $handle = fopen($file, 'rb');
            if ($handle) {
                while (!feof($handle)) {
                    if (false !== fgets($handle)) {
                        $count++;
                    }
                }
                fclose($handle);
            }
            $this->lineCountCache[$file] = $count;
        }
        return $this->lineCountCache[$file];
    }

    /**
     * 目标手册里是否存在该锚点（显式 <a id> 或标题生成的锚点）
     * @param string $file
     * @param string $fragment
     * @return bool
     */
    protected function hasAnchor(string $file, string $fragment): bool
    {
        if ('' === $fragment) {
            return true;
        }
        if (!isset($this->anchorCache[$file])) {
            $ids     = [];
            $content = (string) file_get_contents($file);
            if (preg_match_all('/<a\s+(?:id|name)\s*=\s*["\']([^"\']+)["\']/i', $content, $matches)) {
                foreach ($matches[1] as $id) {
                    $ids[strtolower($id)] = true;
                }
            }
            if (preg_match_all('/^#{1,6}\s+(.+)$/m', $content, $matches)) {
                foreach ($matches[1] as $title) {
                    $ids[$this->slug($title)] = true;
                }
            }
            $this->anchorCache[$file] = $ids;
        }
        return isset($this->anchorCache[$file][strtolower($fragment)]);
    }

    /**
     * 标题转锚点（与常见 md 渲染口径一致：去标点、空格转连字符、保留中英文与数字）
     * @param string $title
     * @return string
     */
    protected function slug(string $title): string
    {
        $title = str_replace(['`', '*'], '', trim($title));
        $title = mb_strtolower($title, 'UTF-8');
        $title = (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $title);
        return (string) preg_replace('/\s+/u', '-', trim($title));
    }

    /**
     * 转成相对项目根的路径，便于阅读
     * @param string $file
     * @return string
     */
    protected function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        return 0 === strpos($file, $this->rootPath . '/') ? substr($file, strlen($this->rootPath) + 1) : $file;
    }
}