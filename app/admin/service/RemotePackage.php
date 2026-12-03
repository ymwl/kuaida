<?php

declare(strict_types=1);

namespace app\admin\service;

use Exception;
use ZipArchive;

/**
 * 云端安装包下载与解压防护
 *
 * 升级包、插件包的地址来自云端响应，下载后又直接解压到站点目录：
 * 地址被改掉、或压缩包里塞一条 ../index.php，等于把任意 PHP 写进站点。
 * 本类收紧三处：只认自家 https 域名、必须校验证书、解压前逐条检查路径。
 */
class RemotePackage
{
    /** 允许下载的域名后缀（云端接口、授权站、CDN 都在这个域下） */
    public const HOST_SUFFIX = '.laikephp.com';

    /** 允许下载的裸域名 */
    public const HOST_EXACT = 'laikephp.com';

    /** 单次下载最长等待秒数 */
    public const TIMEOUT = 300;

    /**
     * 云端返回相对路径时补全为完整地址
     *
     * @throws Exception
     */
    public static function resolveUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            throw new Exception('下载地址为空');
        }

        if ($url[0] === '/') {
            $url = rtrim((string) config('fhx.api_domain'), '/') . $url;
        }

        return $url;
    }

    /**
     * 校验下载地址只指向自家 https 域名
     *
     * @throws Exception
     */
    public static function assertUrl(string $url): void
    {
        $parts = parse_url($url);

        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new Exception('下载地址格式不正确：' . $url);
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new Exception('下载地址必须使用 https：' . $url);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new Exception('下载地址不允许带账号信息：' . $url);
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new Exception('下载地址只允许 443 端口：' . $url);
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if ($host !== self::HOST_EXACT && substr($host, -strlen(self::HOST_SUFFIX)) !== self::HOST_SUFFIX) {
            throw new Exception('下载地址不在允许的域名内：' . $host . '（只允许 ' . self::HOST_EXACT . '）');
        }
    }

    /**
     * 下载到本地文件：校验地址、校验证书、重定向后再校验落地域名
     *
     * @throws Exception
     */
    public static function download(string $url, string $localFile): void
    {
        $url = self::resolveUrl($url);
        self::assertUrl($url);

        $tempFile = $localFile . '.part';
        $fp = @fopen($tempFile, 'wb');

        if (!$fp) {
            throw new Exception('无法创建临时文件，请检查 runtime 目录权限');
        }

        $options = [
            CURLOPT_FILE            => $fp,
            CURLOPT_CONNECTTIMEOUT  => 15,
            CURLOPT_TIMEOUT         => self::TIMEOUT,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
            CURLOPT_USERAGENT       => 'LaikePHP-Updater/1.0',
        ];
        // 只允许 https，避免重定向把安装包降级成明文传输
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'https';
            $options[CURLOPT_REDIR_PROTOCOLS_STR] = 'https';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        // Windows 下 PHP 常常没有系统根证书，跟着项目自带的 cacert.pem 走
        $ca = self::caFile();
        if ($ca !== '') {
            $options[CURLOPT_CAINFO] = $ca;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, $options);

        $ok    = curl_exec($ch);
        $info  = curl_getinfo($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if ($ok === false) {
            @unlink($tempFile);
            throw new Exception('下载安装包失败：' . self::curlMessage($errno, $error));
        }

        if ((int) $info['http_code'] !== 200) {
            @unlink($tempFile);
            throw new Exception('下载安装包失败：云端返回 HTTP ' . $info['http_code']);
        }

        // 跟过重定向的话，真正落地的是最后那个地址，再校验一次
        self::assertUrl((string) $info['url']);

        if (!is_file($tempFile) || filesize($tempFile) === 0) {
            @unlink($tempFile);
            throw new Exception('下载安装包失败：云端返回的内容为空');
        }

        if (!@rename($tempFile, $localFile)) {
            @unlink($tempFile);
            throw new Exception('保存安装包失败，请检查 runtime 目录权限');
        }
    }

    /**
     * 解压前逐条检查条目路径，防 zip slip（../、绝对路径、盘符、空字节）
     *
     * 单独拆出来是为了让调用方「先检查、再留底、最后解压」：
     * 路径不合法的包应该在动盘之前就被拦下，不留无用的备份。
     *
     * @throws Exception
     */
    public static function assertEntries(ZipArchive $zip, string $targetDir): void
    {
        $root = self::normalizePath($targetDir);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            self::assertEntryName($name);

            $dest = self::normalizePath($root . '/' . $name);
            if ($dest !== $root && strpos($dest . '/', $root . '/') !== 0) {
                throw new Exception('安装包里的文件跳出了目标目录：' . $name);
            }
        }
    }

    /**
     * 校验条目路径后解压
     *
     * @throws Exception
     */
    public static function extract(ZipArchive $zip, string $targetDir): void
    {
        self::assertEntries($zip, $targetDir);

        if (!$zip->extractTo($targetDir)) {
            throw new Exception('解压安装包失败，请检查目录权限');
        }
    }

    /**
     * 单条名称合法性：不许绝对路径、盘符、上级目录、空字节
     *
     * @throws Exception
     */
    protected static function assertEntryName(string $name): void
    {
        $path = str_replace('\\', '/', $name);

        $bad = $path === ''
            || strpos($name, "\0") !== false
            || $path[0] === '/'
            || preg_match('#^[A-Za-z]:#', $path)
            || preg_match('#(^|/)\.\.(/|$)#', $path);

        if ($bad) {
            throw new Exception('安装包内含有非法路径：' . $name);
        }
    }

    /**
     * 纯字符串归一化路径（消掉 . 与 ..），不碰磁盘
     */
    protected static function normalizePath(string $path): string
    {
        $out = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $segment;
        }

        return implode('/', $out);
    }

    /**
     * 项目自带的根证书包（Windows 版 PHP 十有八九没有系统证书库）
     */
    protected static function caFile(): string
    {
        $ca = app()->getRootPath() . 'extend' . DIRECTORY_SEPARATOR . 'cacert.pem';

        return is_file($ca) ? $ca : '';
    }

    /**
     * 证书类错误给一句能看懂的话，其余原样返回
     */
    protected static function curlMessage(int $errno, string $error): string
    {
        // 51/58/60/66/77/83/90/91 都是证书或 TLS 握手问题
        if (in_array($errno, [51, 58, 60, 66, 77, 83, 90, 91], true)) {
            return '云端证书没通过校验（' . $error . '）。请先核对服务器时间是否准确，仍失败请联系技术微信 zrwx978';
        }

        return $error;
    }
}
