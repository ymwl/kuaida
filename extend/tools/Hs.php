<?php

namespace tools;
/**
 * 技术 zrwx978
 **/

/**
 * 函数工具类
 */
class Hs
{
//格式化连续时间段
    static function format_lx_time($starttime, $endtime)
    {
        $totalseconds = $endtime - $starttime;
        if ($totalseconds > 86400 * 30 * 2) {
            $format = '%Y-%m';
        } else {
            if ($totalseconds > 86400) {
                $format = '%Y-%m-%d';
            } else {
                $format = '%H:00';
            }
        }
        if ($totalseconds > 84600 * 30 * 2) {
            $starttime = strtotime('last month', $starttime);
            while (($starttime = strtotime('next month', $starttime)) <= $endtime) {
                $column[] = date('Y-m', $starttime);
            }
        } else {
            if ($totalseconds > 86400) {
                for ($time = $starttime; $time <= $endtime;) {
                    $column[] = date("Y-m-d", $time);
                    $time += 86400;
                }
            } else {
                for ($time = $starttime; $time <= $endtime;) {
                    $column[] = date("H:00", $time);
                    $time += 3600;
                }
            }
        }
        return [$format, $column];
    }

    public static function lineToHump($str)
    {
        $str = preg_replace_callback('/([-_]+([a-z]{1}))/i', function ($matches) {
            return strtoupper($matches[2]);
        }, $str);
        return $str;
    }

    /**
     * 驼峰转下划线
     * @param $str
     * @return null|string|string[]
     */
    public static function humpToLine($str)
    {
        $str = preg_replace_callback('/([A-Z]{1})/', function ($matches) {
            return '_' . strtolower($matches[0]);
        }, $str);
        return $str;
    }
    /**
     * 模板值替换
     * @param $string
     * @param $array
     * @return mixed
     */
    public static function replaceTemplate( $string, $array)
    {
        foreach ($array as $key => $val) {
            $string = str_replace("{{" . $key . "}}", $val, $string);
        }
        return $string;
    }

    /**
     * 检查系统命令是否存在
     */
    public static function command_exists($cmd) {
        $where = (PHP_OS_FAMILY === 'Windows') ? 'where' : 'which';
        exec("$where $cmd", $output, $return);
        return $return === 0;
    }

    /**
     * 定位外部命令（如 csso、node）的可执行位置
     * 依次尝试：项目本地 node_modules/.bin → 系统 PATH（返回绝对路径）→ npx 调用已安装的包
     * 找不到时返回 false，由调用方给出安装提示，避免直接抛致命错误
     * @param string $cmd 命令名，如 csso
     * @param string|null $pkg 命令所属 npm 包名，为空时按 [命令名, 命令名-cli] 依次猜测
     * @return string|false 可直接拼接进 shell 命令的字符串（含路径时已带引号）
     */
    public static function findCommand($cmd, $pkg = null)
    {
        $isWin = (PHP_OS_FAMILY === 'Windows');
        $binSuffix = $isWin ? '.cmd' : '';
        // 命令名与包名可能不一致，例如 csso 命令由 csso-cli 包提供
        $pkgNames = array_values(array_unique(array_filter([$pkg, $cmd, $cmd . '-cli'])));
        $rootPath = function_exists('app') ? app()->getRootPath() : '';

        // 1. 项目本地依赖
        if ($rootPath) {
            $localBin = rtrim($rootPath, '\\/').DS.'node_modules'.DS.'.bin'.DS.$cmd.$binSuffix;
            if (is_file($localBin)) {
                return '"'.$localBin.'"';
            }
        }

        // 2. 系统 PATH（全局安装），取绝对路径以免受 exec 的环境差异影响
        $probe = $isWin ? 'where' : 'which';
        $output = [];
        $return = 1;
        exec($probe.' '.escapeshellarg($cmd), $output, $return);
        if ($return === 0) {
            $paths = array_values(array_filter(array_map('trim', $output)));
            if ($isWin) {
                // where 会同时列出无扩展名的 shell 脚本，Windows 下优先取 .cmd/.exe
                foreach ($paths as $path) {
                    if (preg_match('/\.(cmd|exe|bat)$/i', $path)) {
                        return '"'.$path.'"';
                    }
                }
            }
            if (isset($paths[0]) && is_file($paths[0])) {
                return '"'.$paths[0].'"';
            }
        }

        // 3. 本地装了包但 .bin 缺失（或权限异常），交给 npx 在同一份依赖里取
        if ($rootPath && self::command_exists('npx')) {
            foreach ($pkgNames as $name) {
                if (is_dir(rtrim($rootPath, '\\/').DS.'node_modules'.DS.$name)) {
                    return 'npx --no-install '.$name;
                }
            }
        }

        return false;
    }

    /**
     * 复制文件夹
     * @param string $source 源文件夹
     * @param string $dest   目标文件夹
     */
    public static function copydirs($source, $dest)
    {
        if (!is_dir($dest)) {
            mkdir($dest, 0755, true);
        }
        foreach (
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            ) as $item
        ) {
            if ($item->isDir()) {
                $sontDir = $dest . DS . $iterator->getSubPathName();
                if (!is_dir($sontDir)) {
                    mkdir($sontDir, 0755, true);
                }
            } else {
                copy($item, $dest . DS . $iterator->getSubPathName());
            }
        }
    }

    public static function sql($file){
        $sql=file_get_contents($file);
        $prefix=getDataBaseConfig('prefix');
        $sql = str_replace(" `ymwl_", " `{$prefix}", $sql);
        \think\facade\Db::connect('mysql')->getPdo()->exec($sql);
    }

    /**
     * 链接放行判断：不是可执行脚本的链接原样返回，有执行脚本风险的返回空串
     *
     * 默认放行，只挡浏览器里能执行脚本的协议：javascript:、vbscript:、livescript:，
     * 以及 data: 里除图片之外的可执行内容。相对路径、//host、mailto:、tel: 原样返回；
     * 不带协议但看起来是域名的（www.xxx.com）补上 https:// 再返回。
     * 调用方按「返回空串 = 没链接」处理（例如不渲染按钮）。
     *
     * 判断前先还原 HTML 实体并去掉控制字符与空白：浏览器解析协议时同样会做这一步，
     * 所以 &#106;avascript: 与 java\tscript: 都照样会被执行，归一之后才拦得住。
     *
     * @param mixed $url
     * @return string
     */
    public static function safeLink($url)
    {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }

        $probe = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $probe));

        if (strpos($probe, 'javascript:') === 0
            || strpos($probe, 'vbscript:') === 0
            || strpos($probe, 'livescript:') === 0) {
            return '';
        }

        // data: 只有图片能安全当链接用（点开显示一张图），text/html、xhtml、svg 都会执行脚本
        if (strpos($probe, 'data:') === 0
            && !preg_match('#^data:image/(png|jpe?g|gif|webp|bmp|avif);#', $probe)) {
            return '';
        }

        // 不带协议的域名（www.xxx.com、xxx.com/shop）补上 https://：
        // 原样放行的话浏览器会当成站内相对路径，点开就是 404，按钮等于坏的
        if (!preg_match('#^[a-z][a-z0-9+\-.]*:#i', $url)
            && $url[0] !== '/' && $url[0] !== '#' && $url[0] !== '?'
            && preg_match('~^[a-z0-9\-]+(\.[a-z0-9\-]+)*\.[a-z]{2,}([/?#]|$)~i', $url)) {
            return 'https://' . $url;
        }

        return $url;
    }

}

