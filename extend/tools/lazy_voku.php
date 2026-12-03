<?php
/**
 * 命令行脚本（非自动加载的类文件）：把 voku/portable-utf8 的 bootstrap.php
 * 从 composer 的“每请求无条件载入”清单里摘掉。
 *
 * 背景：vendor/voku/portable-utf8/bootstrap.php 只做两件事——
 *   Bootup::initAll()        设 default_charset，等价代码已移到 app/common.php；
 *   UTF8::checkForSupport()  会把 456.7 KB 的 UTF8.php 读进内存。
 * 后者实测每请求 10～26 毫秒、约 460 KB，而本站在 GET 请求里根本不调用 XSS 过滤，
 * 属于白付的成本。字符集初始化改由 app/common.php 承担，运行时自检改由
 * xss_clean() 在真正净化前补一次（详见 app/common/functions/security.php）。
 *
 * composer.json 的 post-autoload-dump 会调用本脚本，避免 composer dump-autoload
 * 或 composer install 之后被重新生成、悄悄复原。
 *
 * 用法：php extend/tools/lazy_voku.php
 */

$root = dirname(__DIR__, 2);
$needle = '/voku/portable-utf8/bootstrap.php';
$targets = [
    $root . '/vendor/composer/autoload_files.php',
    $root . '/vendor/composer/autoload_static.php',
];

$removedTotal = 0;
foreach ($targets as $file) {
    $short = str_replace('\\', '/', substr($file, strlen($root) + 1));
    if (!is_file($file)) {
        echo "跳过（文件不存在）：{$short}\n";
        continue;
    }

    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        fwrite(STDERR, "读取失败：{$short}\n");
        exit(1);
    }

    $kept = [];
    $removed = 0;
    foreach ($lines as $line) {
        // 只掐 autoload 清单里指向该 bootstrap 的那一行，其余内容原样保留
        if (strpos($line, $needle) !== false && strpos($line, '=>') !== false) {
            $removed++;
            continue;
        }
        $kept[] = $line;
    }

    if ($removed === 0) {
        continue;
    }

    if (file_put_contents($file, implode("\n", $kept) . "\n") === false) {
        fwrite(STDERR, "写入失败：{$short}\n");
        exit(1);
    }
    $removedTotal += $removed;
    echo "已摘除 {$removed} 行：{$short}\n";
}

if ($removedTotal === 0) {
    echo "voku/portable-utf8 的 bootstrap 已不在 autoload 清单里，无需处理\n";
} else {
    echo "提示：composer 生成的格式若有变化（例如改成短数组语法），请检查上面两个文件里是否还残留该 bootstrap\n";
}
