<?php
namespace app\service;

use think\event\LogWrite;

/**
 * 日志脱敏内核
 *
 * 站点根直接指向项目根时（共享虚拟主机改不了网站根），runtime 下的日志是能被
 * 网址直接下载的。日志里一旦出现明文密码、令牌、接口密钥，等于把它们挂到公网上，
 * 所以写盘前统一打码：只保留字段名，值换成 ***。
 *
 * 注册位置见 app/event.php 的 listen['think\event\LogWrite']，框架在日志落盘前
 * 触发该事件（think\log\Channel::save()），此处就地改 LogRecord::$message 即可。
 *
 * 打码范围（命中字段名才算，不按内容猜）：
 *   - 密码：password / passwd / pwd / pay_pwd / user_pass / old_password / new_password
 *   - 令牌：token / access_token / refresh_token / authorization
 *   - 密钥：api_key / apikey / app_key / app_secret / secret / secret_key /
 *           access_key_id / access_key_secret / license_key / private_key
 * 另外兜底两类「值本身就带前缀」的：Bearer ×××、sk-×××（AI 接口密钥）。
 *
 * 适用边界：只处理写进日志的字符串，不影响数据库里存的内容，也不影响接口返回；
 * 匹配要求「字段名 + = / : / =>」，普通叙述句里的“password”不会被误伤。
 */
class LogMask
{
    /**
     * 需要打码的字段名（小写，命中即遮值）
     */
    protected static $keys = [
        'password', 'passwd', 'pwd', 'pay_pwd', 'user_pass', 'old_password', 'new_password',
        'token', 'access_token', 'refresh_token', 'authorization',
        'api_key', 'apikey', 'app_key', 'app_secret', 'secret', 'secret_key',
        'access_key_id', 'access_key_secret', 'license_key', 'private_key',
    ];

    /**
     * 日志落盘前的钩子：逐条改写消息内容
     *
     * @param LogWrite $event 框架事件，$event->log 是 LogRecord 列表（对象，改了即刻生效）
     */
    public function handle(LogWrite $event): void
    {
        foreach ($event->log as $record) {
            $record->message = self::maskValue($record->message);
        }
    }

    /**
     * 递归处理数组形式的日志（context、dump 之类），字符串直接打码；
     * 数组的键名本身就叫 password / token 时，直接把值换掉（键名不进文本，正则盖不住）
     *
     * @param mixed $message
     * @return mixed
     */
    public static function maskValue($message)
    {
        if (is_array($message)) {
            foreach ($message as $k => $v) {
                $message[$k] = (is_string($k) && self::isSecretKey($k)) ? '***' : self::maskValue($v);
            }
            return $message;
        }
        if (!is_string($message) || $message === '') {
            return $message;
        }

        return self::mask($message);
    }

    /**
     * 字段名是否属于需要打码的那一类
     *
     * @param string $key
     * @return bool
     */
    protected static function isSecretKey($key)
    {
        $key = strtolower(trim((string) $key));
        if (in_array($key, self::$keys, true)) {
            return true;
        }
        foreach (['_password', '_passwd', '_pwd', '_token', '_secret'] as $suffix) {
            if (strlen($key) > strlen($suffix) && substr($key, -strlen($suffix)) === $suffix) {
                return true;
            }
        }

        return false;
    }

    /**
     * 对一段文本打码
     *
     * @param string $text
     * @return string
     */
    public static function mask($text)
    {
        $text = (string) $text;
        if ($text === '') {
            return $text;
        }

        $keys = implode('|', array_map(static function ($k) {
            return preg_quote($k, '/');
        }, self::$keys));

        // 1) 先处理值自带前缀的认证头，否则下一步会把 "Bearer" 当值吃掉、令牌反而漏出来
        $text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9\-\._~+\/=]{8,}/i', '$1 ***', $text);

        // 2) 带引号的值：password = 'abc'、{"api_key":"abc"}、['token'=>'abc']
        $text = preg_replace(
            '/((?:[\'"]?(?:' . $keys . ')[\'"]?)\s*(?:=>|[=:](?!>))\s*)([\'"])(?!\*{3}\2)(?:\\.|(?!\2).)*\2/i',
            '$1$2***$2',
            $text
        );

        // 3) 不带引号的值：password=abc123、token: abc123（SQL 绑定、地址栏参数都走这里）
        $text = preg_replace(
            '/((?:[\'"]?(?:' . $keys . ')[\'"]?)\s*(?:=>|[=:](?!>))\s*)(?![\'"])(?!(?:Bearer|Basic)\b)(?!\*{3})([^\s,;&)\]}\'"\|]+)/i',
            '$1***',
            $text
        );

        // 4) 值本身带前缀但又没经过上面两步的（如单独一个 sk-xxx）
        $text = preg_replace('/\bsk-[A-Za-z0-9\-_]{16,}/', 'sk-***', $text);

        return (string) $text;
    }
}
