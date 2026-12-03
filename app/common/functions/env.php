<?php

/**
 * 写入根目录 .env 的顶层键（存在则替换整行，不存在则追加）
 *
 * 为什么写在顶层而不是 [APP] 段：框架 Env::get('app.host') 会先转成
 * APP_HOST 再查数据，顶层 APP_HOST 与 [APP] 段的 host 落到的都是同一个键，
 * 顶层写法与项目现有 .env（APP_DEBUG、APP_DEV）风格一致，也便于人工核对。
 *
 * 值不加引号：框架用 parse_ini_file(INI_SCANNER_RAW) 读取，加了引号反而会把
 * 引号当成值的一部分。调用方需保证传入的是安全字符串（如已校验过的网址）。
 *
 * @param string $key   环境变量名，建议全大写，如 APP_HOST
 * @param string $value 值；空字符串表示写入空值（不是删除该行）
 * @return void
 * @throws \RuntimeException 读取失败、无写权限或写入失败时抛出
 */
function env_save(string $key, string $value): void
{
    $file = app()->getRootPath() . '.env';

    $content = is_file($file) ? @file_get_contents($file) : '';
    if ($content === false) {
        throw new \RuntimeException('.env 读取失败，请检查文件权限');
    }

    // 保留 UTF-8 BOM 与原有换行风格，避免整份文件被改写
    $bom = '';
    if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
        $bom     = "\xEF\xBB\xBF";
        $content = substr($content, 3);
    }
    $eol = strpos($content, "\r\n") !== false ? "\r\n" : "\n";

    $pattern = '/^[ \t]*' . preg_quote($key, '/') . '[ \t]*=.*$/m';
    $line    = $key . ' = ' . $value;

    if (preg_match($pattern, $content)) {
        // 用回调替换，避免值里的 $ 或反斜杠被当成正则反向引用
        $content = preg_replace_callback($pattern, function () use ($line) {
            return $line;
        }, $content, 1);
    } else {
        $content = rtrim($content, "\r\n");
        $content = ($content === '' ? '' : $content . $eol) . $line . $eol;
    }

    if (is_file($file) && !is_writable($file)) {
        throw new \RuntimeException('.env 不可写，请先给 Web 运行用户写权限');
    }
    if (@file_put_contents($file, $bom . $content, LOCK_EX) === false) {
        throw new \RuntimeException('.env 写入失败，请检查文件权限或磁盘空间');
    }
}
