<?php
namespace fhx;

/**
 * 条形码生成
 *
 * 当前只实现 Code 128 的 Code C 子集：只能编码「纯数字且长度为偶数」的内容，
 * 每两个数字压成一个符号，同样长度下条码更短更紧凑，扫码枪识别率也更高。
 * 核销码即按此规则生成（16 位纯数字），条码下方同时打印数字便于人工核对。
 *
 * 数字排版：字号按「条纹区宽度」（不含左右静区）自动收缩，永远画在条纹区里并居中。
 * 早先用固定的 5 号位图字体，16 位数字要 144px，而 1 倍宽的条纹区只有 125px，
 * 数字会顶出条码、压进静区，既难看又影响扫码枪定位起始符。
 *
 * 用法：
 *   $png = \fhx\Barcode::code128Png('7110520160505022', ['height' => 60]);
 *   echo \fhx\Barcode::code128Svg('7110520160505022');
 */
class Barcode
{
    /**
     * Code 128 符号的宽度模式表（值 0-106）
     *
     * 每项按「黑条、白空、黑条、白空……」交替给出模块宽度，
     * 0-105 是 11 模块的普通符号，106（Stop）是 13 模块的停止符。
     */
    protected static $patterns = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /** 起始符 Start C 的值 */
    const START_C = 105;

    /** 停止符的值 */
    const STOP = 106;

    /**
     * 渲染规则版本
     *
     * 数字排版规则变更后必须 +1：调用方（证书条形码图片缓存）把它拼进缓存 key，
     * 历史缓存图才会自动失效重生成，否则旧版溢出的图会一直被复用。
     */
    const RENDER_VERSION = 2;

    /**
     * 数字最多可占条纹区宽度的比例
     *
     * 留 6% 余量，避免字形边缘（TTF 抗锯齿的灰边）贴到最外侧条纹上。
     */
    const TEXT_FIT_RATIO = 0.94;

    /**
     * 调用方没指定字体时按顺序探测的系统字体
     *
     * 只用来画数字，任何含 ASCII 数字的 TTF 都行；全部落空则退回 GD 位图字体。
     */
    protected static $fontCandidates = [
        'C:/Windows/Fonts/arial.ttf',
        'C:/Windows/Fonts/tahoma.ttf',
        'C:/Windows/Fonts/verdana.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        '/usr/share/fonts/liberation/LiberationSans-Regular.ttf',
    ];

    /**
     * 把纯数字串编码成 Code 128 Code C 的模块位串
     *
     * 返回的字符串只含 0/1（1=黑条），不含左右静区；调用方自行决定静区宽度。
     *
     * @param string $digits 纯数字，长度必须为偶数
     * @return string
     * @throws \InvalidArgumentException 内容不是纯数字或长度不是偶数
     */
    public static function encodeCode128C($digits)
    {
        $digits = (string) $digits;
        if ($digits === '' || !preg_match('/^[0-9]+$/', $digits)) {
            throw new \InvalidArgumentException('Code 128 Code C 只支持纯数字内容');
        }
        if (strlen($digits) % 2 !== 0) {
            throw new \InvalidArgumentException('Code 128 Code C 的数字长度必须为偶数');
        }

        // 起始符 + 每两位一个数据符号
        $values = [self::START_C];
        $sum    = self::START_C;
        $pos    = 1;
        foreach (str_split($digits, 2) as $pair) {
            $value    = (int) $pair;
            $values[] = $value;
            // 校验位：起始符值 + Σ(数据值 × 序号)，序号从 1 开始
            $sum += $value * $pos;
            $pos++;
        }
        $values[] = $sum % 103;
        $values[] = self::STOP;

        $bits = '';
        foreach ($values as $value) {
            $bits .= self::patternToBits(self::$patterns[$value]);
        }
        // 停止符后还需补一个 2 模块的终止条
        return $bits . '11';
    }

    /**
     * 宽度序列转模块位串，如 212222 → 11011001100
     *
     * @param string $widths
     * @return string
     */
    protected static function patternToBits($widths)
    {
        $bits = '';
        $bar  = true;
        $len  = strlen($widths);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_repeat($bar ? '1' : '0', (int) $widths[$i]);
            $bar = !$bar;
        }
        return $bits;
    }

    /**
     * 生成 PNG 图片（GD），条形下方居中打印原始数字
     *
     * @param string $digits  纯数字，长度偶数
     * @param array  $options module_width 单模块像素宽、height 条高、quiet_zone 静区模块数、
     *                        show_text 是否打印数字、padding 上下留白、
     *                        text_size 期望字号（放不进条纹区会自动缩）、text_font 数字用的 TTF 路径
     * @return string PNG 二进制内容
     */
    public static function code128Png($digits, array $options = [])
    {
        $bits        = self::encodeCode128C($digits);
        $moduleWidth = max(1, (int) ($options['module_width'] ?? 2));
        $barHeight   = max(10, (int) ($options['height'] ?? 60));
        $quietZone   = max(0, (int) ($options['quiet_zone'] ?? 10));
        $showText    = !isset($options['show_text']) || $options['show_text'];
        $padding     = max(0, (int) ($options['padding'] ?? 2));

        // 条纹区（不含左右静区）的起点与宽度：数字只能画在这个区间里
        $barStart = $quietZone * $moduleWidth;
        $barWidth = strlen($bits) * $moduleWidth;

        // 字号自动收缩，同时按实际字体算出行高，不再写死 15px
        $text = $showText ? self::textLayout($digits, $barWidth, $options) : null;

        $width  = ($quietZone * 2 + strlen($bits)) * $moduleWidth;
        $height = $padding * 2 + $barHeight + ($text ? $text['height'] + 2 : 0);

        $image = imagecreatetruecolor($width, $height);
        if (!$image) {
            throw new \RuntimeException('条形码图片创建失败');
        }
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $white);

        // 逐模块绘制黑条；相同颜色的连续模块合并成一个矩形，减少绘制次数
        $x    = $barStart;
        $len  = strlen($bits);
        for ($i = 0; $i < $len; $i++) {
            if ($bits[$i] !== '1') {
                $x += $moduleWidth;
                continue;
            }
            $run = 1;
            while ($i + $run < $len && $bits[$i + $run] === '1') {
                $run++;
            }
            imagefilledrectangle(
                $image,
                $x,
                $padding,
                $x + $run * $moduleWidth - 1,
                $padding + $barHeight - 1,
                $black
            );
            $x += $run * $moduleWidth;
            $i += $run - 1;
        }

        if ($text) {
            self::drawText($image, $text, $digits, $barStart, $barWidth, $padding + $barHeight + 2, $black);
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    /**
     * 算出数字能用多大的字
     *
     * 优先 TTF（可测量可缩放），从期望字号往下找第一个能塞进条纹区宽度的；
     * 没有可用 TTF（服务器未编译 FreeType 或字体缺失）时退回 GD 位图字体，
     * 同样从 5 号往下挑放得下的。两种路径都保证文字不溢出条纹区。
     *
     * @param string $digits   要打印的数字
     * @param int    $barWidth 条纹区像素宽（不含静区）
     * @param array  $options  text_size 期望字号、text_font TTF 路径
     * @return array font(TTF 路径或 null)/size/width/height/left/top
     */
    protected static function textLayout($digits, $barWidth, array $options)
    {
        $maxWidth = max(1, (int) floor($barWidth * self::TEXT_FIT_RATIO));
        $wantSize = max(6, (int) ($options['text_size'] ?? 16));
        $font     = self::resolveFont($options);

        if ($font !== null) {
            for ($size = $wantSize; $size >= 6; $size--) {
                $box = imagettfbbox($size, 0, $font, $digits);
                if ($box === false) {
                    break;
                }
                $left   = (int) floor(min($box[0], $box[2], $box[4], $box[6]));
                $right  = (int) ceil(max($box[0], $box[2], $box[4], $box[6]));
                $top    = (int) floor(min($box[1], $box[3], $box[5], $box[7]));
                $bottom = (int) ceil(max($box[1], $box[3], $box[5], $box[7]));
                if ($right - $left <= $maxWidth) {
                    return [
                        'font'   => $font,
                        'size'   => $size,
                        'width'  => $right - $left,
                        'height' => max(1, $bottom - $top),
                        'left'   => $left,
                        'top'    => $top,
                    ];
                }
            }
        }

        for ($bitmap = 5; $bitmap >= 1; $bitmap--) {
            $width = imagefontwidth($bitmap) * strlen($digits);
            if ($width <= $maxWidth) {
                return self::bitmapLayout($bitmap, $width);
            }
        }

        // 理论上走不到（条纹区宽度随位数同步增长）：保底按最小位图字体输出，
        // 需要更大的字由调用方抬高 module_width 解决，这里不压缩条纹
        return self::bitmapLayout(1, imagefontwidth(1) * strlen($digits));
    }

    /**
     * 位图字体排版结果
     *
     * @param int $bitmap GD 内置字体序号 1-5
     * @param int $width  文字像素宽
     * @return array
     */
    protected static function bitmapLayout($bitmap, $width)
    {
        return [
            'font'   => null,
            'size'   => $bitmap,
            'width'  => $width,
            'height' => imagefontheight($bitmap),
            'left'   => 0,
            'top'    => 0,
        ];
    }

    /**
     * 定位可用的 TTF 字体
     *
     * 调用方指定的优先；指定了但文件不存在时继续往下探测系统字体，
     * 全都没有或没编译 FreeType 就返回 null，由调用方退回位图字体。
     *
     * 探测一律用 @is_file()：服务器开了 open_basedir 时，检查允许目录之外的
     * 绝对路径会抛 E_WARNING，而本类常在「已经发出图片 Content-Type」之后被调用，
     * 警告文字会混进 PNG/SVG 字节流，导致图片损坏。找不到字体退回位图即可。
     *
     * @param array $options
     * @return string|null
     */
    protected static function resolveFont(array $options)
    {
        if (!function_exists('imagettftext')) {
            return null;
        }
        $wanted = (string) ($options['text_font'] ?? '');
        if ($wanted !== '' && @is_file($wanted)) {
            return $wanted;
        }
        foreach (self::$fontCandidates as $path) {
            if (@is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * 把数字居中画在条纹区内
     *
     * 对齐基准是条纹区而不是整张图，静区保持纯白。
     *
     * @param \GdImage|resource $image
     * @param array      $text     textLayout() 的返回值
     * @param string     $digits
     * @param int        $barStart 条纹区起点 x
     * @param int        $barWidth 条纹区宽度
     * @param int        $top      文字区顶部 y
     * @param int        $black
     */
    protected static function drawText($image, array $text, $digits, $barStart, $barWidth, $top, $black)
    {
        $x = $barStart + (int) (($barWidth - $text['width']) / 2);
        if ($text['font'] !== null) {
            // imagettftext 的坐标是基线，要把包围盒左上角对齐到 (x, top)
            imagettftext($image, $text['size'], 0, $x - $text['left'], $top - $text['top'], $black, $text['font'], $digits);
        } else {
            imagestring($image, $text['size'], $x, $top, $digits, $black);
        }
    }

    /**
     * 生成 SVG（矢量，网页打印更清晰）
     *
     * @param string $digits  纯数字，长度偶数
     * @param array  $options module_width 单模块宽、height 条高、quiet_zone 静区模块数、
     *                        show_text 是否打印数字、text_size 期望字号
     * @return string SVG 文本
     */
    public static function code128Svg($digits, array $options = [])
    {
        $bits        = self::encodeCode128C($digits);
        $moduleWidth = max(1, (int) ($options['module_width'] ?? 2));
        $barHeight   = max(10, (int) ($options['height'] ?? 60));
        $quietZone   = max(0, (int) ($options['quiet_zone'] ?? 10));
        $showText    = !isset($options['show_text']) || $options['show_text'];

        $barStart = $quietZone * $moduleWidth;
        $barWidth = strlen($bits) * $moduleWidth;

        // SVG 在服务器测不了浏览器真实字体度量，按等宽字体 0.6em 估字号，
        // 再用 textLength 把整行宽度锁死在条纹区内：即使浏览器字体比估算宽，
        // 也只会在条纹区内压缩，不会溢出到静区
        $maxTextWidth = $showText ? max(1, (int) floor($barWidth * self::TEXT_FIT_RATIO)) : 0;
        $wantSize     = max(6, (int) ($options['text_size'] ?? 14));
        $textSize     = $showText ? min($wantSize, max(6, (int) floor($maxTextWidth / (0.6 * strlen($digits))))) : 0;
        $textWidth    = $showText ? min($maxTextWidth, (int) round(0.6 * $textSize * strlen($digits))) : 0;

        $textHeight = $showText ? $textSize + 5 : 0;
        $width      = ($quietZone * 2 + strlen($bits)) * $moduleWidth;
        $height     = $barHeight + $textHeight;

        // 合并连续黑条，输出为单条 path
        $path = '';
        $x    = $barStart;
        $len  = strlen($bits);
        for ($i = 0; $i < $len; $i++) {
            if ($bits[$i] !== '1') {
                $x += $moduleWidth;
                continue;
            }
            $run = 1;
            while ($i + $run < $len && $bits[$i + $run] === '1') {
                $run++;
            }
            $path .= 'M' . $x . ' 0h' . ($run * $moduleWidth) . 'v' . $barHeight . 'h-' . ($run * $moduleWidth) . 'z';
            $x += $run * $moduleWidth;
            $i += $run - 1;
        }

        $svg  = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">';
        $svg .= '<rect width="100%" height="100%" fill="#ffffff"/>';
        $svg .= '<path d="' . $path . '" fill="#000000"/>';
        if ($showText) {
            // 以条纹区中心对齐，textLength 锁定行宽，不用 text-anchor="middle" 以免字体度量变化时跑偏
            $svg .= '<text x="' . ($barStart + (int) (($barWidth - $textWidth) / 2)) . '" y="' . ($barHeight + 2 + $textSize) . '" '
                . 'textLength="' . $textWidth . '" lengthAdjust="spacingAndGlyphs" '
                . 'font-family="monospace" font-size="' . $textSize . '" fill="#000000">'
                . htmlspecialchars($digits, ENT_QUOTES, 'UTF-8') . '</text>';
        }
        $svg .= '</svg>';

        return $svg;
    }
}
