<?php
namespace fhx;

use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Label\Font\Font;
use Endroid\QrCode\Label\Label;
use Endroid\QrCode\Label\LabelAlignment;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\RoundBlockSizeMode;

/**
* 技术 zrwx978
 **/

/**
 * 内容转二维吗
 */
 
class Qrcode {
    public static $config=[
        'foreground'=>'#000000',
        'background'=>'#ffffff',
    ];
    /**
     * 生成二维码
     * @param $params
     * @return \Endroid\QrCode\QrCode
     * @throws \Endroid\QrCode\Exception\InvalidPathException
     */
    public static function qrcode($params)
    {
        $config = self::$config;
        $params = is_array($params) ? $params : [$params];
        $params = array_merge($config, $params);

//        $params['labelfontpath'] = isset($params['labelfontpath']) && is_file($params['labelfontpath']) ? $params['labelfontpath'] : app()->getRootPath() . 'public' . $config['labelfontpath'];
//        $params['logopath'] = isset($params['logopath']) && is_file($params['logopath']) ? $params['logopath'] : app()->getRootPath() . 'public' . $config['logopath'];




        // endroid/qr-code v6：QrCode 已改为不可变对象，所有选项只能在构造时一次传入，
        // 旧的 setSize/setMargin/setEncoding/setForegroundColor 等方法均已被删除
        $size   = isset($params['size']) && $params['size'] > 0 ? (int) $params['size'] : 300;
        $margin = isset($params['padding']) ? (int) $params['padding'] : 10;

        return new \Endroid\QrCode\QrCode(
            data: (string) $params['text'],
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Low,
            size: $size,
            margin: $margin,
            roundBlockSizeMode: RoundBlockSizeMode::None,
            foregroundColor: self::makeColor($params['foreground'], '#000000'),
            backgroundColor: self::makeColor($params['background'], '#ffffff')
        );
    }

    /**
     * 生成 Logo 对象（无 logo 时返回 null）
     * v6 中 Logo 不再挂在 QrCode 上，需在 $writer->write() 时单独传入
     */
    public static function logo($params)
    {
        $params = is_array($params) ? $params : [$params];
        if (empty($params['logo']) || empty($params['logopath'])) {
            return null;
        }
        $size = !empty($params['logosize']) ? (int) $params['logosize'] : null;

        return new Logo(
            path: $params['logopath'],
            resizeToWidth: $size,
            resizeToHeight: $size
        );
    }

    /**
     * 生成标签对象（无标签时返回 null）
     */
    public static function label($params)
    {
        $params = is_array($params) ? $params : [$params];
        if (empty($params['label'])) {
            return null;
        }
        $fontPath = !empty($params['labelfontpath'])
            ? $params['labelfontpath']
            : dirname(__DIR__, 2) . '/vendor/endroid/qr-code/assets/open_sans.ttf';
        $fontSize = !empty($params['labelfontsize']) ? (int) $params['labelfontsize'] : 16;

        return new Label(
            text: (string) $params['label'],
            font: new Font($fontPath, $fontSize),
            alignment: self::alignment(isset($params['labelalignment']) ? $params['labelalignment'] : 'center')
        );
    }

    /**
     * 把 #rrggbb 颜色转换成 v6 的 Color 对象
     */
    private static function makeColor($hex, $default)
    {
        $rgb = sscanf((string) $hex, "#%02x%02x%02x");
        if (!is_array($rgb) || count($rgb) !== 3) {
            $rgb = sscanf($default, "#%02x%02x%02x");
        }

        return new Color((int) $rgb[0], (int) $rgb[1], (int) $rgb[2]);
    }

    /**
     * 标签对齐方式（v6 中为枚举）
     */
    private static function alignment($value)
    {
        switch (strtolower((string) $value)) {
            case 'left':
                return LabelAlignment::Left;
            case 'right':
                return LabelAlignment::Right;
            default:
                return LabelAlignment::Center;
        }
    }
}

//\fhx\Qrcode::qrcode([]);
