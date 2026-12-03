<?php

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\console\input\Argument;
use think\console\input\Option;
use think\Exception;
use ZipArchive;

/**
 * 插件打包命令：按 file_map.json 从宿主直读源码，生成可交付的插件 ZIP
 *
 * 设计要点（与「插件目录不保留 app/、public/ 镜像」口径一致）：
 * 1. 全程不往 addons/{name}/ 写任何文件，不产生镜像副本；
 * 2. 已安装态（有账本）时，代码从宿主 app/、public/ 读取，包内路径用账本的键；
 * 3. 未安装包态（无账本）时，代码就是插件目录里的 app/、public/，原样打包；
 * 4. 包内 info.json 的 install 一律置 0，否则目标站点点安装会被「插件已安装」挡回；
 * 5. file_map.json / db_map.json 不进包，由目标站点安装时重新生成；
 * 6. 包内统一带 {name}/ 一层前缀，解压到 addons/ 即得 addons/{name}/。
 */
class AddonPack extends Command
{
    /** 插件目录内不参与打包的运行时文件 */
    protected array $excludeFiles = ['file_map.json', 'db_map.json', '.DS_Store', 'Thumbs.db'];

    /** 安装时才会被搬到项目根的两类目录，账本值的顶层只能是它们 */
    protected array $movableDirs = ['app', 'public'];

    protected string $rootPath = '';
    protected string $addonPath = '';
    protected string $name = '';

    protected function configure()
    {
        $this->setName('addon:pack')
            ->addArgument('name', Argument::REQUIRED, '插件名，如 repair')
            ->addOption('output', 'o', Option::VALUE_REQUIRED, 'ZIP 输出目录，默认 runtime/tmp/package')
            ->addOption('skip-table-check', null, Option::VALUE_NONE, '跳过 install.sql 表名前缀校验（历史插件）')
            ->setDescription('按账本从宿主直读源码打包插件 ZIP，不在插件目录留下镜像副本');
    }

    protected function execute(Input $input, Output $output)
    {
        if (!class_exists('ZipArchive')) {
            throw new Exception('PHP 未安装 zip 扩展，无法打包');
        }

        $this->rootPath  = rtrim(app()->getRootPath(), DS) . DS;
        $this->name      = trim((string) $input->getArgument('name'));
        $this->addonPath = $this->rootPath . 'addons' . DS . $this->name . DS;

        if ($this->name === '' || strpos($this->name, '/') !== false || strpos($this->name, '\\') !== false) {
            throw new Exception('插件名不合法');
        }
        if (!is_dir($this->addonPath)) {
            throw new Exception('插件目录不存在：addons/' . $this->name . '/');
        }

        // 1. 读取并校验 info.json
        $info = $this->readJson($this->addonPath . 'info.json');
        if (!$info) {
            throw new Exception('info.json 缺失或不是合法 JSON');
        }
        if (($info['name'] ?? '') !== $this->name) {
            throw new Exception('info.json 的 name 与目录名不一致：' . ($info['name'] ?? '(空)'));
        }
        $version = trim((string) ($info['version'] ?? ''));
        if ($version === '') {
            throw new Exception('info.json 的 version 为空，无法确定交付包版本');
        }

        // 2. 判定打包形态：有账本走「宿主直读」，无账本走「包内自带源码」
        $fileMap = [];
        $mapFile = $this->addonPath . 'file_map.json';
        if (is_file($mapFile)) {
            $map = $this->readJson($mapFile);
            if (!empty($map['files']) && is_array($map['files'])) {
                $fileMap = $map['files'];
            }
        }
        $mode = !empty($fileMap) ? 'installed' : 'package';

        if ($mode === 'package' && !is_dir($this->addonPath . 'app') && !is_dir($this->addonPath . 'public')) {
            throw new Exception('插件目录里既没有 file_map.json，也没有 app/ 或 public/，没有可打包的代码来源');
        }

        // 3. 账本可信性校验：每个值必须真实存在，顶层必须是安装时会搬走的目录
        $missing = [];
        $skipped = [];
        $validMap = [];
        foreach ($fileMap as $key => $rel) {
            $rel    = (string) $rel;
            $abs    = $this->rootPath . str_replace(['\\', '/'], DS, $rel);
            $top    = strtolower(explode('/', str_replace('\\', '/', $rel))[0]);
            if (!in_array($top, $this->movableDirs, true)) {
                $skipped[] = $rel . '（顶层不是 app/public，安装时不会被搬走）';
                continue;
            }
            if (!is_file($abs)) {
                $missing[] = $rel;
                continue;
            }
            $validMap[(string) $key] = $rel;
        }
        if (!empty($missing)) {
            $output->error('账本里有 ' . count($missing) . ' 条宿主文件不存在，包会缺文件，已中止：');
            foreach ($missing as $rel) {
                $output->writeln('  - ' . $rel);
            }
            throw new Exception('请先修正 file_map.json（宿主已删的文件要连账本条目一起删），再重新打包');
        }

        // 4. install.sql 表名前缀校验（与 AddonLifecycle::checkTableNaming 同口径）
        $sqlNote = $this->checkInstallSql($input->getOption('skip-table-check'));

        // 5. 打包前快照，用于证明插件目录零改动
        $before = $this->snapshotAddonDir();

        $outputDir = (string) $input->getOption('output');
        $outputDir = $outputDir !== ''
            ? rtrim(str_replace(['\\', '/'], DS, $outputDir), DS) . DS
            : $this->rootPath . 'runtime' . DS . 'tmp' . DS . 'package' . DS;
        if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
            throw new Exception('输出目录创建失败：' . $outputDir);
        }
        $zipFile = $outputDir . $this->name . '-' . $version . '-' . date('YmdHis') . '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('ZIP 创建失败：' . $zipFile);
        }

        $nativeCount   = 0;
        $mapCount      = 0;
        $secretCleared = 0;

        // 6a. 插件目录原生文件（安装时不搬的部分：info.json / menu.php / install.sql / view / library / patches 等）
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->addonPath, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $abs = $file->getRealPath();
            $rel = ltrim(str_replace(DS, '/', substr($abs, strlen($this->addonPath))), '/');
            if ($rel === '' || in_array(basename($rel), $this->excludeFiles, true)) {
                continue;
            }
            $top = strtolower(explode('/', $rel)[0]);
            // 已安装态下 app/、public/ 里的文件是镜像残留，以宿主为准，不从这里取
            if ($mode === 'installed' && in_array($top, $this->movableDirs, true)) {
                continue;
            }
            if ($rel === 'info.json') {
                // 目标站点要能点「安装」，包内 install 必须是 0
                $info['install'] = 0;
                $zip->addFromString(
                    $this->name . '/info.json',
                    json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n"
                );
                $nativeCount++;
                continue;
            }
            if ($rel === 'config.php') {
                // 密钥不进分发包：清空标记为 secret 的配置值，客户安装后自行填写
                [$configSource, $secretCount] = $this->stripSecrets($abs);
                $zip->addFromString($this->name . '/config.php', $configSource);
                $secretCleared += $secretCount;
                $nativeCount++;
                continue;
            }
            $zip->addFile($abs, $this->name . '/' . $rel);
            $nativeCount++;
        }

        // 6b. 账本登记的业务代码，从宿主直读（不复制到插件目录）
        foreach ($validMap as $key => $rel) {
            $zipRel = $this->name . '/' . str_replace('\\', '/', $key);
            if ($zip->locateName($zipRel) !== false) {
                continue;
            }
            $zip->addFile($this->rootPath . str_replace(['\\', '/'], DS, $rel), $zipRel);
            $mapCount++;
        }

        $zip->close();

        // 7. 打包后快照比对：证明插件目录没有多出任何文件
        $after = $this->snapshotAddonDir();

        $output->info('插件 ' . $this->name . ' v' . $version . ' 打包完成（' . ($mode === 'installed' ? '已安装态，代码从宿主直读' : '未安装包态，代码取自插件目录') . '）');
        $output->writeln('  原生文件 ' . $nativeCount . ' 个（info.json 已置 install=0）');
        $output->writeln('  业务代码 ' . $mapCount . ' 个（按 file_map.json 从宿主读取）');
        if ($secretCleared > 0) {
            $output->writeln('  密钥字段已清空 ' . $secretCleared . ' 个（包内不含真实密钥）');
        }
        if (!empty($skipped)) {
            $output->warning('  跳过账本条目 ' . count($skipped) . ' 条：');
            foreach ($skipped as $item) {
                $output->writeln('    - ' . $item);
            }
        }
        if ($sqlNote !== '') {
            $output->warning('  ' . $sqlNote);
        }
        $output->writeln('  包内前缀 ' . $this->name . '/，解压到 addons/ 即得 addons/' . $this->name . '/');
        $output->info('输出：' . $zipFile . '（' . $this->formatSize(filesize($zipFile)) . '）');

        if ($before === $after) {
            $output->info('插件目录零改动：' . $after['files'] . ' 个文件，未生成 app/、public/ 镜像');
        } else {
            $output->warning('插件目录在打包过程中发生变化（' . $before['files'] . ' → ' . $after['files'] . ' 个文件），请检查');
        }

        return 0;
    }

    /**
     * 打包 config.php 时清空带 'secret' => true 标记的配置值。
     * 密钥属于实施环境，不能随包分发；客户安装后在后台自行填写。
     *
     * @return array{0:string,1:int} [序列化后的 PHP 源码, 被清空的字段数]
     */
    protected function stripSecrets(string $file): array
    {
        $config = include $file;
        if (!is_array($config)) {
            return [(string) file_get_contents($file), 0];
        }

        $cleared = 0;
        foreach ($config as $field => $item) {
            if (is_array($item) && !empty($item['secret'])) {
                $config[$field]['value'] = '';
                $cleared++;
            }
        }

        // 与 Addons::setConfig() 的落盘格式保持一致
        return ["<?php \r\n return " . var_export($config, true) . ';', $cleared];
    }

    /**
     * 校验 install.sql 的建表名是否符合 addon_{name}_ 前缀（老插件可用 --skip-table-check 跳过）
     *
     * @return string 需要提示的告警文案，空串表示正常
     */
    protected function checkInstallSql(bool $skip): string
    {
        $sqlFile = $this->addonPath . 'install.sql';
        if (!is_file($sqlFile)) {
            return '';
        }
        $sql = (string) file_get_contents($sqlFile);
        if (stripos($sql, 'CREATE TABLE') === false) {
            return '';
        }
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`ymwl_([a-zA-Z0-9_]+)`/i', $sql, $matches);
        $tables = array_values(array_unique($matches[1] ?? []));
        if (empty($tables)) {
            return 'install.sql 里有 CREATE TABLE，但未解析出 ymwl_ 占位前缀的表名，请人工核对建表语句格式';
        }
        if ($skip) {
            return '';
        }
        $bad = [];
        foreach ($tables as $table) {
            if ($table !== 'addon_' . $this->name && strpos($table, 'addon_' . $this->name . '_') !== 0) {
                $bad[] = $table;
            }
        }
        if (!empty($bad)) {
            throw new Exception(
                'install.sql 有表名不符合 addon_' . $this->name . '_ 前缀，目标站点安装会被框架拒绝：'
                . implode('、', $bad)
                . '（历史插件可加 --skip-table-check，但不建议）'
            );
        }

        return '';
    }

    /**
     * 插件目录快照：文件总数 + app/public 两个镜像目录是否存在
     */
    protected function snapshotAddonDir(): array
    {
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->rootPath . 'addons' . DS . $this->name, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $count++;
            }
        }
        $mirror = [];
        foreach ($this->movableDirs as $dir) {
            $mirror[$dir] = is_dir($this->addonPath . $dir);
        }

        return ['files' => $count, 'mirror' => $mirror];
    }

    /**
     * 读取 JSON 文件，失败返回 null
     */
    protected function readJson(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    protected function formatSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }
}