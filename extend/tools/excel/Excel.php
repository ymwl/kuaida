<?php
namespace tools\excel;

use Exception;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Html;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style as XlsxStreamStyle;
use OpenSpout\Writer\XLSX\Options as XlsxStreamOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxStreamWriter;

/**
 * 导出导入Excel
 *
 * Class Excel
 * @package jianyan\excel
 * @author jianyan74 <751393839@qq.com>
 */
class Excel
{
    /**
     * 导出Excel
     *
     * @param array $list
     * @param array $header
     * @param string $filename
     * @param string $title
     * @return bool
     * @throws \PhpOffice\PhpSpreadsheet\Exception
     * @throws \PhpOffice\PhpSpreadsheet\Writer\Exception
     */
    public static function exportData($list = [], $header = [], $filename = '', $suffix = 'xlsx', $path = '')
    {
        if (!is_array ($list) || !is_array ($header)) {
            return false;
        }

        // 清除之前的错误输出
        ob_end_clean();
        ob_start();

        !$filename && $filename = time();

        // 初始化
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        // 写入头部
        $hk = 1;
        foreach ($header as $k => $v) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($hk) . '1', $v[0]);
            $hk += 1;
        }

        // 开始写入内容
        $column = 2;
        $size = ceil(count($list) / 500);
        for($i = 0; $i < $size; $i++) {
            $buffer = array_slice($list, $i * 500, 500);

            foreach($buffer as $k => $row) {
                $span = 1;

                foreach($header as $key => $value) {
                    // 解析字段（先转成字符串再去空格：字段值为 null 时不再报 trim() 参数废弃提示，数组值也不会直接抛致命错误）
                    $realData = self::formatting($header[$key], trim((string) self::formattingField($row, $value[1])), $row);
                    // 写入excel（强制按字符串类型写入，防止纯数字内容被转成数值/科学计数法、丢失前导零，也避免以 = 开头被当成公式执行）
                    $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($span) . $column, (string) $realData, DataType::TYPE_STRING);
                    $span++;
                }

                $column++;
                unset($buffer[$k]);
            }
        }

        // 直接输出下载
        switch ($suffix)
        {
            case 'xlsx' :
                $writer = new Xlsx($spreadsheet);
                if (!empty($path)) {
                    $writer->save($path);
                } else {
                    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet;charset=utf-8;");
                    header("Content-Disposition: inline;filename=\"{$filename}.xlsx\"");
                    header('Cache-Control: max-age=0');
                    $writer->save('php://output');
                }
                exit();

                break;
            case 'xls' :
                $writer = new Xls($spreadsheet);
                if (!empty($path)) {
                    $writer->save($path);
                } else {
                    header("Content-Type:application/vnd.ms-excel;charset=utf-8;");
                    header("Content-Disposition:inline;filename=\"{$filename}.xls\"");
                    header('Cache-Control: max-age=0');
                    $writer->save('php://output');
                }
                exit();

                break;
            case 'csv' :
                $writer = new Csv($spreadsheet);
                if (!empty($path)) {
                    $writer->save($path);
                } else {
                    header("Content-type:text/csv;charset=utf-8;");
                    header("Content-Disposition:attachment; filename={$filename}.csv");
                    header('Cache-Control: max-age=0');
                    $writer->save('php://output');
                }
                exit();

                break;
            case 'html' :
                $writer = new Html($spreadsheet);
                if (!empty($path)) {
                    $writer->save($path);
                } else {
                    header("Content-Type:text/html;charset=utf-8;");
                    header("Content-Disposition:attachment;filename=\"{$filename}.{$suffix}\"");
                    header('Cache-Control: max-age=0');
                    $writer->save('php://output');
                }
                exit();

                break;
        }

        return true;
    }

    /**
     * 流式导出 Excel（数据量大时用它，内存占用不随行数增长）
     *
     * 与 exportData 的区别：$rows 可以是生成器（如 ORM 的 cursor()），
     * 取一行写一行，不在内存里攒完整数据，也不建整本表格的内存模型；
     * 表头规则与 exportData 完全一致（text / date / selectd / function）。
     *
     * $style 可选样式，不传就用默认值（表头无底色、Calibri 12）：
     *   'width'     => [1 => 120, 2 => 90]  各列宽度，键从 1 开始，值单位像素
     *   'font_name' => 'Microsoft Yahei'    全表字体
     *   'font_size' => 11                   全表字号
     *   'header_bg' => 'CDF79E'             表头底色（六位/八位十六进制）
     *
     * @param iterable $rows     数据行，数组或生成器，每行一条记录
     * @param array    $header   表头规则，格式同 exportData
     * @param string   $filename 文件名（不含扩展名）
     * @param string   $path     保存路径；为空则直接下载
     * @param array    $style    样式参数，见上方说明
     * @return bool
     * @throws \OpenSpout\Common\Exception\IOException
     * @throws \OpenSpout\Writer\Exception\WriterNotOpenedException
     */
    public static function exportStream($rows, $header = [], $filename = '', $path = '', array $style = [])
    {
        if (!is_array($header)) {
            return false;
        }

        !$filename && $filename = time();

        // 清掉可能存在的残留输出，避免污染文件内容（没有开缓冲区时跳过，否则 ob_end_clean 会报错）
        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        $options = new XlsxStreamOptions();
        if (!empty($style['font_name'])) {
            $options->DEFAULT_ROW_STYLE->setFontName($style['font_name']);
        }
        if (!empty($style['font_size'])) {
            $options->DEFAULT_ROW_STYLE->setFontSize((int) $style['font_size']);
        }
        // 列宽只能按字符设置，用 Excel 里「1 字符 ≈ 7 像素 + 5」换算，够用但不保证像素级一致
        foreach ((array) ($style['width'] ?? []) as $index => $px) {
            $index = (int) $index;
            $px    = (int) $px;
            if ($index >= 1 && $px > 0) {
                $options->setColumnWidth(max(1, round(($px - 5) / 7, 1)), $index);
            }
        }

        $writer = new XlsxStreamWriter($options);
        if (!empty($path)) {
            $writer->openToFile($path);
        } else {
            $writer->openToBrowser($filename . '.xlsx');
        }

        // 写入头部（底色只改背景，字体字号由默认行样式合并进来）
        $title = [];
        foreach ($header as $value) {
            $title[] = self::cellText($value[0]);
        }
        $headerStyle = !empty($style['header_bg']) ? (new XlsxStreamStyle())->setBackgroundColor($style['header_bg']) : null;
        $writer->addRow(Row::fromValues($title, $headerStyle));

        // 逐行取、逐行写：$rows 是生成器时，任何时刻内存里只有当前这一行
        foreach ($rows as $row) {
            $line = [];
            foreach ($header as $key => $value) {
                // 解析字段（先转成字符串再去空格：字段值为 null 时不再报 trim() 参数废弃提示）
                $realData = self::formatting($header[$key], trim((string)self::formattingField($row, $value[1])), $row);
                $line[]   = self::cellText($realData);
            }
            $writer->addRow(Row::fromValues($line));
        }

        $writer->close();

        // 写到指定文件时交回控制权（方便脚本/命令行直接生成文件核对）；下载模式结束响应
        if (!empty($path)) {
            return true;
        }

        exit();
    }

    /**
     * 单元格文本：统一转成字符串，并遵守 Excel 单元格最长 32767 字符的限制
     *
     * @param mixed $value
     * @return string
     */
    protected static function cellText($value): string
    {
        // 日期对象转成常规时间字符串，否则直接转字符串会抛致命错误
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        $text = (string)$value;

        // 字节数都没超 32767 就肯定没超字符数，避免逐格算字符数
        if (strlen($text) > 32767 && mb_strlen($text) > 32767) {
            $text = mb_substr($text, 0, 32767);
        }

        return $text;
    }

    /**
     * 导出的另外一种形式(不建议使用)
     *
     * @param array $list
     * @param array $header
     * @param string $filename
     * @return bool
     */
    public static function exportCsvData($list = [], $header = [], $filename = '')
    {
        if (!is_array ($list) || !is_array ($header)) {
            return false;
        }

        // 清除之前的错误输出
        ob_end_clean();
        ob_start();

        !$filename && $filename = time();

        $html = "\xEF\xBB\xBF";
        foreach($header as $k => $v) {
            $html .= $v[0] . "\t ,";
        }

        $html .= "\n";

        if (!empty($list)) {
            $info = [];
            $size = ceil(count($list) / 500);

            for($i = 0; $i < $size; $i++) {
                $buffer = array_slice($list, $i * 500, 500);

                foreach($buffer as $k => $row) {
                    $data = [];

                    foreach($header as $key => $value) {
                        // 解析字段
                        $realData = self::formatting($header[$key], trim(self::formattingField($row, $value[1])), $row);
                        $data[] = str_replace(PHP_EOL, '', $realData);
                    }

                    $info[] = implode("\t ,", $data) . "\t ,";
                    unset($data, $buffer[$k]);
                }
            }

            $html .= implode("\n", $info);
        }

        header("Content-type:text/csv");
        header("Content-Disposition:attachment; filename={$filename}.csv");
        echo $html;
        exit();
    }

    /**
     * 导入
     *
     * @param $filePath
     * @param int $startRow
     * @return array|mixed
     * @throws Exception
     * @throws \PhpOffice\PhpSpreadsheet\Exception
     * @throws \PhpOffice\PhpSpreadsheet\Reader\Exception
     */
    public static function import($filePath, $startRow = 1)
    {
        $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
        $reader->setReadDataOnly(true);
        if (!$reader->canRead($filePath)) {
            $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xls();
            // setReadDataOnly Set read data only 只读单元格的数据，不格式化 e.g. 读时间会变成一个数据等
            $reader->setReadDataOnly(true);

            if (!$reader->canRead($filePath)) {
                throw new Exception('不能读取Excel');
            }
        }

        $spreadsheet = $reader->load($filePath);
        $sheetCount = $spreadsheet->getSheetCount();// 获取sheet的数量

        // 获取所有的sheet表格数据
        $excleDatas = [];
        $emptyRowNum = 0;
        for ($i = 0; $i < $sheetCount; $i++) {
            $currentSheet = $spreadsheet->getSheet($i); // 读取excel文件中的第一个工作表
            $allColumn = $currentSheet->getHighestColumn(); // 取得最大的列号
            $allColumn = Coordinate::columnIndexFromString($allColumn); // 由列名转为列数('AB'->28)
            $allRow = $currentSheet->getHighestRow(); // 取得一共有多少行

            $arr = [];
            for ($currentRow = $startRow; $currentRow <= $allRow; $currentRow++) {
                // 从第1列开始输出
                for ($currentColumn = 1; $currentColumn <= $allColumn; $currentColumn++) {
                    $val = $currentSheet->getCellByColumnAndRow($currentColumn, $currentRow)->getValue();
                    $arr[$currentRow][] = trim($val);
                }

                // $arr[$currentRow] = array_filter($arr[$currentRow]);
                // 统计连续空行
                if (empty($arr[$currentRow]) && $emptyRowNum <= 50) {
                    $emptyRowNum++ ;
                } else {
                    $emptyRowNum = 0;
                }
                // 防止坑队友的同事在excel里面弄出很多的空行，陷入很漫长的循环中，设置如果连续超过50个空行就退出循环，返回结果
                // 连续50行数据为空，不再读取后面行的数据，防止读满内存
                if ($emptyRowNum > 50) {
                    break;
                }
            }

            $excleDatas[$i] = $arr; // 多个sheet的数组的集合
        }

        // 这里我只需要用到第一个sheet的数据，所以只返回了第一个sheet的数据
        $returnData = $excleDatas ? array_shift($excleDatas) : [];

        // 第一行数据就是空的，为了保留其原始数据，第一行数据就不做array_fiter操作；
        $returnData = $returnData && isset($returnData[$startRow]) && !empty($returnData[$startRow])  ? array_filter($returnData) : $returnData;
        return $returnData;
    }

    /**
     * 格式化内容
     *
     * @param array $array 头部规则
     * @return false|mixed|null|string 内容值
     */
    protected static function formatting(array $array, $value, $row)
    {
        !isset($array[2]) && $array[2] = 'text';

        switch ($array[2])
        {
            // 文本
            case 'text' :
                return $value;
                break;
            // 日期：模型访问器可能已把秒值转成日期文字，再当秒数传给 date() 会抛 TypeError，原样输出
            case  'date' :
                if (empty($value)) {
                    return null;
                }
                return is_numeric($value) ? date($array[3], (int) $value) : (string) $value;
            // 选择框
            case  'selectd' :
                return  $array[3][$value] ?? null ;
                break;
            // 匿名函数
            case  'function' :
                return isset($array[3]) ? call_user_func($array[3], $row) : null;
                break;
            // 默认
            default :

                break;
        }

        return null;
    }

    /**
     * 解析字段
     *
     * @param $row
     * @param $field
     * @return mixed
     */
    protected static function formattingField($row, $field)
    {
        // 没给字段名（如 function 类型只靠回调取值）直接返回空，不能拿空键去取数
        if (null === $field || '' === $field) {
            return null;
        }

        $newField = explode('.', $field);
        if (count($newField) == 1) {
            return $row[$field];
        }

        foreach ($newField as $item) {
            if (isset($row[$item])) {
                $row = $row[$item];
            } else {
                break;
            }
        }

        return is_array($row) ? false : $row;
    }
}