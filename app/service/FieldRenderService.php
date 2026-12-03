<?php
namespace app\service;

use think\facade\Db;
use app\admin\model\publicuse\PublicUse;

/**
 * 字段渲染内核
 *
 * 替代原 app\admin\model\traits\TablHandle 中的三个"生成模板字符串"方法：
 *   - create_add_input()  → form($field, 'add', $vars)
 *   - create_edit_input() → form($field, 'edit', $vars)
 *   - create_js_col()     → column($field)
 *
 * 设计要点：
 *   1. 单入口合并 add/edit 两棵分支树，两者的差异集中在 6 处：
 *      值来源、只读(disabled)、日期格式化(mydate)、勾选判断、lselect 传值、input-{formtype} 类名；
 *   2. PHP 内直接产出最终 HTML / 列定义数组，不再生成"含模板标记的字符串"，
 *      不再需要 display() 二次编译与 str_replace JSON 修补；
 *   3. $vars 约定：['row' => 数据行(数组/Model)] + 其它关联视图变量
 *      （如 popup_selection 的 {$关联表名驼峰} 变量）。
 */
class FieldRenderService
{
    /**
     * 原 create_js_col 的"基础列" formtype 白名单（原样保留）
     */
    protected static $columnFormtypes = [
        'input', 'textarea', 'editor', 'none', 'video', 'checkbox', 'json', 'datetime',
        'lcheckbox', 'lradio', 'color', 'selectgroup', 'treecheckbox', 'date', 'time', 'month',
    ];

    // =====================================================================
    // 对外 API
    // =====================================================================

    /**
     * 渲染单个字段的表单控件（替代 create_add_input / create_edit_input）
     *
     * @param array  $field 字段配置行（system_field 记录）
     * @param string $mode  add|edit
     * @param array  $vars  视图变量：['row' => 数据行] + 关联变量
     * @return string 最终 HTML
     */
    public static function form(array $field, string $mode = 'add', array $vars = []): string
    {
        $mode = $mode === 'edit' ? 'edit' : 'add';
        $fieldName = (string)$field['field'];
        $row = isset($vars['row']) ? $vars['row'] : [];
        $rowValue = self::rowValue($row, $fieldName);

        if (!empty($field['is_key'])) {
            if ($mode === 'add') {
                return '';
            }
            return '<input type="hidden" name="' . $fieldName . '" value="' . ($rowValue ?? '') . '" lay-filter="' . $fieldName . '">';
        }

        $default = isset($field['default']) ? $field['default'] : '';

        if ((string)$field['formtype'] === 'none') {
            if ($mode === 'edit') {
                return '<input type="hidden" lay-filter="' . $fieldName . '" name="' . $fieldName . '" value="' . ($rowValue ?? '') . '">';
            }
            return '<input type="hidden" name="' . $fieldName . '" value="' . $default . '">';
        }

        return self::renderControl($field, $mode, $vars, $default, $rowValue);
    }

    /**
     * 批量渲染字段集合为 HTML 串（替代消费端循环拼接 addinput/editinput 再 display 渲染）
     *
     * @param array  $fields 字段配置行集合
     * @param string $mode   add|edit
     * @param array  $vars   视图变量
     */
    public static function formHtml(array $fields, string $mode = 'add', array $vars = []): string
    {
        $str = '';
        foreach ($fields as $field) {
            $str .= self::form($field, $mode, $vars);
        }
        return $str;
    }

    /**
     * 渲染单个字段的列表列定义（替代 create_js_col，返回数组）
     */
    public static function column(array $field): array
    {
        $formtype = trim((string)$field['formtype']);
        $fieldName = (string)$field['field'];
        $rawName = empty($field['xsname']) ? ($field['name'] ?? '') : $field['xsname'];
        $title = fy((string)$rawName);

        $col = [];
        $col['field'] = $fieldName;
        $col['title'] = $title;

        if (!empty($field['list_sort'])) {
            $col['sort'] = true;
        }

        if (isset($field['search']) && $field['search'] == 1) {
            $col['search'] = true;
        } else {
            $col['search'] = false;
        }

        if (!empty($field['width'])) {
            $col['width'] = $field['width'];
        }

        if ($formtype === 'datetime') {
            $col['templet'] = 'ea.table.datetime';
        } elseif ($formtype === 'date') {
            $col['templet'] = 'ea.table.date';
        } elseif ($formtype === 'month') {
            $col['templet'] = 'ea.table.month';
        }

        if (in_array($formtype, self::$columnFormtypes)) {
            if ($fieldName === 'id') {
                $col['totalRowText'] = '合计';
            } else {
                if (in_array($formtype, ['lradio', 'aselectgroup', 'selectgroup'])) {
                    // 关联展示：字段名映射为 getXxxfield.外键，标题拼接关联字段名（取外键列表最后一个）
                    $foreignKeyword = explode(',', (string)($field['foreign_key'] ?? ''));
                    $newfields = 'get' . str_replace('_', '', $fieldName) . 'field';
                    foreach ($foreignKeyword as $vs) {
                        $fieldNames = Db::name('system_field')
                            ->where('table', $field['join_table'])
                            ->where('field', $vs)
                            ->value('name');
                        $col['field'] = $newfields . '.' . $vs;
                        $col['title'] = $title . '.' . $fieldNames;
                    }
                } elseif (isset($field['search']) && $field['search'] == 1) {
                    if ($formtype === 'checkbox' || $formtype === 'lcheckbox') {
                        $col['search'] = true;
                        if (isset($field['total']) && $field['total'] == 1) {
                            $col['totalRow'] = true;
                        }
                    } elseif ($formtype === 'datetime' || $formtype === 'date' || $formtype === 'month') {
                        $col['search'] = 'range';
                        if (isset($field['total']) && $field['total'] == 1) {
                            $col['totalRow'] = true;
                        }
                    } elseif ($formtype === 'input' && in_array($field['type'] ?? '', [
                        'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint',
                        'double', 'float', 'decimal', 'numeric',
                    ])) {
                        $col['search'] = 'between';
                        if (isset($field['total']) && $field['total'] == 1) {
                            $col['totalRow'] = true;
                        }
                    } else {
                        if (isset($field['total']) && $field['total'] == 1) {
                            $col['totalRow'] = true;
                        }
                    }
                } else {
                    $col['search'] = false;
                    if (isset($field['total']) && $field['total'] == 1) {
                        $col['totalRow'] = true;
                    }
                }
            }
        } elseif ($formtype === 'aselect') {
            // 关联字段映射（驼峰表名.外键）：展示值由列表数据查询端的关联对象提供
            $col['field'] = PublicUse::UnderlineToHump($field['join_table']) . '.' . $field['foreign_key'];
        } elseif ($formtype === 'lselect') {
            if (isset($field['search']) && $field['search'] == 1) {
                $col['search'] = 'select';
                $col['selectList'] = self::selectListMap($field['join_table'], $field['relationship_primary_key'], $field['foreign_key']);
            }
        } elseif ($formtype === 'radio' || $formtype === 'select') {
            if (isset($field['search']) && $field['search'] == 1) {
                $col['search'] = 'select';
            } else {
                $col['search'] = false;
            }
            $col['selectList'] = self::optionToMap($field['option'] ?? '');
            $col['templet'] = 'ea.table.select';
        } elseif ($formtype === 'switch') {
            // option 兼容 "1:是,0:否"：1 为开启文本，0 为关闭文本
            $optionMap = self::optionToMap((string)($field['option'] ?? ''));
            $closeText = $optionMap[0] ?? fy('Close');
            $openText  = $optionMap[1] ?? fy('Open');
            $col['tips'] = $openText . '|' . $closeText;
            $col['templet'] = 'ea.table.switch';
            if (isset($field['search']) && $field['search'] == 1) {
                $col['search'] = 'select';
                $col['selectList'] = [0 => $closeText, 1 => $openText];
            }
        } elseif ($formtype === 'city' || $formtype === 'district') {
            if (isset($field['search']) && $field['search'] == 1) {
                $col['search'] = 'city';
            }
        } elseif ($formtype === 'tel') {
            $col['templet'] = 'ea.table.tel';
        } elseif ($formtype === 'url') {
            $col['templet'] = 'ea.table.url';
        } elseif ($formtype === 'image' || $formtype === 'images') {
            $col['search'] = false;
            $col['templet'] = 'ea.table.image';
        } elseif ($formtype === 'file' || $formtype === 'files') {
            $col['search'] = false;
            $col['templet'] = 'ea.table.file';
        } elseif ($formtype === 'popup_selection') {
            $col['field'] = PublicUse::UnderlineToHump($field['join_table']) . '.' . $field['foreign_key'];
        }

        return $col;
    }

    /**
     * 批量渲染列表列定义（替代消费端 jscol 拼接 + display 渲染 + str_replace + json_decode）
     */
    public static function columns(array $fields): array
    {
        $list = [];
        foreach ($fields as $field) {
            $list[] = self::column($field);
        }
        return $list;
    }

    // =====================================================================
    // 表单控件渲染
    // =====================================================================

    /**
     * 渲染控件主体（合并旧 create_add_input / create_edit_input 全部分支）
     */
    protected static function renderControl(array $field, string $mode, array $vars, $default, $rowValue): string
    {
        $fieldName = (string)$field['field'];
        $formtype = trim((string)$field['formtype']);
        $rawName = empty($field['xsname']) ? ($field['name'] ?? '') : $field['xsname'];
        $title = fy((string)$rawName);

        $isRequired = isset($field['rule']) && strpos((string)$field['rule'], 'require') !== false;
        $required = $isRequired ? ' lay-verify="required" ' : '';
        $labelRequired = $isRequired ? ' required' : '';
        if ($mode === 'edit' && isset($field['edit']) && $field['edit'] < 1) {
            $required .= ' disabled="disabled" ';
        }

        $tip = !empty($field['describe']) ? '<tip>' . fy($field['describe']) . '</tip>' : '';
        $default = $default ?? '';

        $str = '';
        if (!empty($field['grid'])) {
            $str .= '<div class="' . $field['grid'] . '">';
        }
        $str .= '<div class="layui-form-item">';
        $str .= '<label class="layui-form-label' . $labelRequired . '">' . $title . '</label>';

        if ($formtype === 'city') {
            $str .= '<div class="layui-input-block">';
            $str .= '<input type="text" data-toggle="city-picker" data-level="city" data-placeholder="请选择省/市" id="' . $fieldName . '" name="' . $fieldName . '" ' .
                ($mode === 'edit' ? 'lay-filter="' . $fieldName . '" class="layui-input" ' . $required . ' value="' . ($rowValue ?? '') . '"' : 'value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input" ' . $required) . '>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'district') {
            $str .= '<div class="layui-input-block">';
            $str .= '<input type="text" data-toggle="city-picker" data-level="district" data-placeholder="请选择省/市/区" id="' . $fieldName . '" name="' . $fieldName . '" ' .
                ($mode === 'edit' ? 'lay-filter="' . $fieldName . '" class="layui-input" ' . $required . ' value="' . ($rowValue ?? '') . '"' : 'value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input" ' . $required) . '>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'json') {
            $str .= '<div class="layui-input-block">';
            $str .= $tip;
            if ($mode === 'edit') {
                $str .= self::renderJsonEdit($fieldName, $rowValue);
            } else {
                $str .= '<div class="layui-row">';
                $str .= '<div class="layui-form-mid">' . fy('Key') . '：</div><input class="layui-input layui-input-inline" style="width: 100px" name="' . $fieldName . '[key][]" value="' . $default . '">';
                $str .= '<div class="layui-form-mid">' . fy('Value') . '：</div><input class="layui-input layui-input-inline" style="width: 150px" name="' . $fieldName . '[value][]" lay-filter="' . $fieldName . '[value][]" value="' . $default . '">';
                $str .= '<div class="layui-form-mid"><input type="button" data-type="tianjia" data-value="' . $fieldName . '" class="layui-btn layui-btn-sm layui-btn-primary layui-border-blue" value="+"></div>';
                $str .= '</div>';
            }
            $str .= '</div>';
        } elseif ($formtype === 'textarea') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<textarea ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-textarea textarea" placeholder="' . fy('Please enter') . $title . '">' . ($rowValue ?? '') . '</textarea>';
            } else {
                $str .= '<textarea ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-textarea" placeholder="' . fy('Please enter') . $title . '">' . $default . '</textarea>';
            }
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'file' || $formtype === 'files') {
            $uploadConfig = config('upload');
            $upCfg   = self::parseUploadOption($field);
            $number  = $upCfg['upload_max'] ?? ($formtype === 'files' ? '100' : 'one');
            $number  = $number === 1 ? 'one' : (string)$number;
            $exts    = !empty($upCfg['upload_exts']) ? $upCfg['upload_exts'] : $uploadConfig['upload_allow_ext'];
            $str .= '<div class="layui-input-block layuimini-upload">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input layui-col-xs6 ' . $formtype . '" placeholder="' . fy('Please') . fy('Upload') . $title . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input ' . $required . ' name="' . $fieldName . '" value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input layui-col-xs6 ' . $formtype . '" placeholder="' . fy('Please') . fy('Upload') . $title . '">';
            }
            $str .= '<div class="layuimini-upload-btn">';
            $str .= '<a class="layui-btn" data-upload="' . $fieldName . '" data-upload-number="' . $number . '" data-upload-exts="' . $exts . '" data-upload-icon="image"><i class="fa fa-upload"></i> ' . fy('Upload') . '</a>';
            $str .= '</div>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'image' || $formtype === 'images') {
            $upCfg   = self::parseUploadOption($field);
            $number  = $upCfg['upload_max'] ?? ($formtype === 'images' ? '100' : 'one');
            $number  = $number === 1 ? 'one' : (string)$number;
            $exts    = !empty($upCfg['upload_exts']) ? $upCfg['upload_exts'] : 'png,jpg,jpeg,gif';
            $cls     = $formtype === 'image' ? 'img' : 'imgs';
            $str .= '<div class="layui-input-block layuimini-upload">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input layui-col-xs6 ' . $cls . '" placeholder="' . fy('Please') . fy('Upload') . $title . '" value="' . ($rowValue ?? '') . '">';
            } else {
                // 旧代码中 images 在 class 后重复拼了一次 required，image 没有——逐字符保持一致
                $extraRequired = $formtype === 'images' ? $required : '';
                $str .= '<input ' . $required . ' name="' . $fieldName . '" value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input layui-col-xs6 ' . $cls . '" ' . $extraRequired . 'placeholder="' . fy('Please') . fy('Upload') . $title . '">';
            }
            $str .= '<div class="layuimini-upload-btn">';
            $str .= '<a class="layui-btn" data-upload="' . $fieldName . '" data-upload-number="' . $number . '" data-upload-exts="' . $exts . '" data-upload-icon="image"><i class="fa fa-upload"></i> ' . fy('Upload') . '</a>';
            $str .= '</div>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'video') {
            // add 与 edit 的上传扩展名不同（旧代码历史差异，原样保留）
            $videoExts = $mode === 'edit'
                ? 'png,jpg,ico,jpeg,apk,xls,xlsx,txt,doc,docx,ppt,pptx,video'
                : 'mp4|video';
            $str .= '<div class="layui-input-block layuimini-upload">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input layui-col-xs6 video" placeholder="' . fy('Please') . fy('Upload') . $title . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input name="' . $fieldName . '" value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input layui-col-xs6 video" ' . $required . ' placeholder="' . fy('Please') . fy('Upload') . $title . '">';
            }
            $str .= '<div class="layuimini-upload-btn">';
            $str .= '<a class="layui-btn" data-upload="' . $fieldName . '" data-upload-number="one" data-upload-exts="' . $videoExts . '" data-upload-icon="image"><i class="fa fa-upload"></i> ' . fy('Upload') . '</a>';
            $str .= '</div>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'select') {
            $str .= '<div class="layui-input-block">';
            $str .= '<select ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-select" lay-search>';
            $str .= '<option value="">' . fy('Please select') . '</option>';
            $options = trim((string)($field['option'] ?? ''));
            if ($mode === 'edit') {
                $options = explode(',', (string)($field['option'] ?? ''));
                foreach ($options as $v) {
                    $vv = explode(':', $v);
                    if ($vv) {
                        $vv[1] = isset($vv[1]) ? $vv[1] : $vv[0];
                        $selected = (isset($rowValue) && $rowValue == trim($vv[0])) ? 'selected' : '';
                        $str .= '<option value="' . trim($vv[0]) . '" ' . $selected . '>' . trim($vv[1]) . '</option>';
                    }
                }
            } else {
                $options = trim($options);
                if (!empty($options)) {
                    $options = explode(',', $options);
                    foreach ($options as $v) {
                        $vv = explode(':', $v);
                        if ($vv) {
                            $vv[1] = isset($vv[1]) ? $vv[1] : $vv[0];
                            $selected = $default == trim($vv[0]) ? ' selected' : '';
                            $str .= '<option value="' . trim($vv[0]) . '"' . $selected . '>' . trim($vv[1]) . '</option>';
                        }
                    }
                }
            }
            $str .= '</select>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'aselect') {
            if ($mode === 'edit') {
                $str .= '<div class="layui-input-block">';
                $str .= '<input ' . $required . ' name="' . $fieldName . '" data-toggle="selectPage" class="layui-input"  lay-filter="' . $fieldName . '" data-source="' . ($field['href'] ?? 'ajax/ajaxselect') . '" data-field="' . ($field['foreign_key'] ?? 'name') . '"   data-primary-key="' . ($field['relationship_primary_key'] ?? 'id') . '"  value="' . ($rowValue ?? '') . '" placeholder="请选择' . $title . '"  >';
                $str .= $tip;
                $str .= '</div>';
            } else {
                $str .= '<div class="layui-input-block">';
                $str .= '<input ' . $required . ' name="' . $fieldName . '" data-toggle="selectPage" class="layui-input"  lay-filter="' . $fieldName . '" data-source="' . ($field['href'] ?? 'ajax/ajaxselect') . '" data-field="' . ($field['foreign_key'] ?? 'name') . '"   data-primary-key="' . ($field['relationship_primary_key'] ?? 'id') . '" placeholder="请选择' . $title . '"  >';
                $str .= $tip;
                $str .= '</div>';
            }
        } elseif ($formtype === 'treecheckbox') {
            $str .= '<div class="layui-input-block">';
            $str .= '<div id="' . $fieldName . '" class="demo-tree-more" data-url="' . ($field['href'] ?? 'ajax/ajaxselect') . '" data-name="' . ($field['foreign_key'] ?? 'name') . '" data-contentid="' . $fieldName . '" data-table="' . $field['join_table'] . '" data-relationship="' . ($field['relationship_primary_key'] ?? 'id') . '"' . ($mode === 'edit' ? ' data-value="' . ($rowValue ?? '') . '"' : '') . '></div>';
            $str .= '</div>';
        } elseif ($formtype === 'lselect') {
            $str .= '<div class="layui-input-block">';
            $str .= '<select ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-select" lay-search>';
            $str .= '<option value="">' . fy('Please select') . '</option>';
            $str .= self::optionInput($field['join_table'], $field['relationship_primary_key'], $field['foreign_key'], $mode === 'edit' ? $rowValue : $default);
            $str .= '</select>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'selectgroup') {
            $name = isset($field['foreign_key']) ? explode(',', $field['foreign_key']) : ['name'];
            $str .= '<div class="layui-input-block">';
            $str .= '<select ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-select" lay-search>';
            $str .= '<option value="">' . fy('Please select') . '</option>';
            $str .= self::selectGroupOptions($field, $name, $mode === 'edit' ? $rowValue : $default);
            $str .= '</select>';
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'aselectgroup') {
            $str .= '<div class="layui-input-block">';
            $str .= '<select ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-select aselectgroup" lay-search>';
            $str .= '<option value="">' . fy('Please select') . '</option>';
            $str .= '</select>';
            $str .= $tip;
            $str .= '</div>';
        } else {
            $str .= self::renderThird($field, $mode, $required, $default, $rowValue, $title, $tip, $vars);
        }

        if (!empty($field['grid'])) {
            $str .= '</div>';
        }
        $str .= '</div>';

        return $str;
    }

    /**
     * 后半分支（radio 起至默认 input，单独方法控制篇幅）
     */
    protected static function renderThird(array $field, string $mode, string $required, $default, $rowValue, string $title, string $tip, array $vars): string
    {
        $fieldName = (string)$field['field'];
        $formtype = trim((string)$field['formtype']);
        $str = '';

        if ($formtype === 'radio') {
            $str .= '<div class="layui-input-block">';
            $options = explode(',', (string)($field['option'] ?? ''));
            foreach ($options as $v) {
                $vv = explode(':', $v);
                $vv[1]=empty($vv[1])?$vv[0]:$vv[1];
                if ($vv) {
                    if ($mode === 'edit') {
                        $checked = (trim($vv[0]) == $rowValue) ? 'checked' : '';
                        $str .= '<input type="radio" name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="' . trim($vv[0]) . '" title="' . trim($vv[1]) . '" ' . ($checked ? 'checked' : '') . '>';
                    } else {
                        $checked = ($default == trim($vv[0])) ? ' checked' : '';
                        $str .= '<input type="radio" name="' . $fieldName . '" ' . $checked . ' lay-filter="' . $fieldName . '" value="' . trim($vv[0]) . '" title="' . trim($vv[1]) . '">';
                    }
                }
            }
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'lradio') {
            $name = isset($field['foreign_key']) ? explode(',', $field['foreign_key']) : ['name'];
            $str .= '<div class="layui-input-block">';
            $str .= self::lradioOptions($field, $name, $mode === 'edit' ? $rowValue : $default);
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'checkbox') {
            $str .= '<div class="layui-input-block">';
            $options = trim((string)($field['option'] ?? ''));
            if (!empty($options)) {
                $options = explode(',', $options);
                foreach ($options as $v) {
                    $vv = explode(':', $v);
                    $vv[1]=empty($vv[1])?$vv[0]:$vv[1];
                    if ($vv) {
                        if ($mode === 'edit') {
                            $vv[0] = trim($vv[0]);
                            $checked = (isset($rowValue) && strpos((string)$rowValue, $vv[0]) !== false) ? 'checked' : '';
                            $str .= '<input type="checkbox" name="' . $fieldName . '[]" lay-filter="' . $fieldName . '[]" lay-skin="primary" value="' . $vv[0] . '" title="' . trim($vv[1]) . '" ' . ($checked ? 'checked' : '') . '>';
                        } else {
                            $checked = ($default == trim($vv[0])) ? ' checked' : '';
                            $str .= '<input type="checkbox" name="' . $fieldName . '[]" ' . $checked . ' lay-filter="' . $fieldName . '[]" lay-skin="primary" value="' . trim($vv[0]) . '" title="' . trim($vv[1]) . '">';
                        }
                    }
                }
            }
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'lcheckbox') {
            $str .= '<div class="layui-input-block">';
            $str .= self::checkboxInput($field['join_table'], $field['relationship_primary_key'], $field['foreign_key'], $fieldName, $mode === 'edit' ? $rowValue : $default);
            $str .= $tip;
            $str .= '</div>';
        } elseif ($formtype === 'color') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . 'type="hidden" name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="' . ($rowValue ?? '') . '">';
                $str .= '<div id="' . $fieldName . '" value="' . ($rowValue ?? '') . '" class="color"></div>';
            } else {
                $str .= '<input type="hidden" name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="' . $default . '">';
                $str .= '<div id="' . $fieldName . '" class="color"></div>';
            }
            $str .= '</div>';
        } elseif ($formtype === 'icon') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<div id="' . $fieldName . '" value="' . ($rowValue ?? '') . '" class="icon"></div>';
            } else {
                $str .= '<div id="' . $fieldName . '" class="icon"></div>';
            }
            $str .= '</div>';
        } elseif ($formtype === 'popup_selection') {
            $joinTableHump = PublicUse::UnderlineToHump($field['join_table']);
            if ($mode === 'edit' && isset($field['edit']) && $field['edit'] < 1) {
                $required = ' disabled="disabled" ';
            }
            $linkValue = self::rowValue(isset($vars[$joinTableHump]) ? $vars[$joinTableHump] : [], $field['relationship_primary_key']);
            $linkText = self::rowValue(isset($vars[$joinTableHump]) ? $vars[$joinTableHump] : [], $field['foreign_key']);
            $str .= '<div class="layui-input-block">';
            $str .= '<input type="hidden" name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="' . ($linkValue ?? $default) . '"><a href="javascript:void(0)"' . ($mode === 'edit' ? ' ' . $required . ' ' : ' ') . 'data-id="' . $fieldName . '" data-field="' . $field['foreign_key'] . ',' . $field['relationship_primary_key'] . '" data-title="' . $title . '" data-name="' . $field['foreign_key'] . '" open-select="' . $field['href'] . '" class="layui-input" >' . ($linkText ?? '【请点击选择】') . '</a>';
            $str .= '</div>';
        } elseif ($formtype === 'editor') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<textarea ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="editor" style="height: 500px" placeholder="' . fy('Please enter') . $title . '">' . ($rowValue ?? '') . '</textarea>';
            } else {
                $str .= '<textarea ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="editor" style="height: 500px" placeholder="' . fy('Please enter') . $title . '">' . $default . '</textarea>';
            }
            $str .= '</div>';
        } elseif ($formtype === 'password') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' type="password" id="' . $fieldName . '" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input" lay-reqtext="' . fy('Please enter') . $fieldName . '" placeholder="' . fy('Please enter') . $fieldName . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input ' . $required . ' type="password" id="' . $fieldName . '" name="' . $fieldName . '" value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input" lay-reqtext="' . fy('Please enter') . $fieldName . '" placeholder="' . fy('Please enter') . $fieldName . '" >';
            }
            $str .= '</div>';
        } elseif ($formtype === 'switch') {
            // option 兼容 "1:是,0:否"：1 为开启文本，0 为关闭文本
            $optionMap = self::optionToMap((string)($field['option'] ?? ''));
            $closeText = $optionMap[0] ?? fy('Close');
            $openText  = $optionMap[1] ?? fy('Open');
            $layText = $openText . '|' . $closeText;
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $checked = ($rowValue == 1) ? 'checked=""' : '';
                $str .= '<input ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="1" type="checkbox" class="switch" lay-skin="switch" lay-text="' . $layText . '" ' . $checked . '>';
            } else {
                $checked = ($default == 1) ? 'checked=""' : '';
                $str .= '<input name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="switch" value="1" type="checkbox" lay-skin="switch" lay-text="' . $layText . '" ' . $checked . '>';
            }
            $str .= '</div>';
        } elseif ($formtype === 'datetime') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input type="text" autocomplete="off" data-date="yyyy-MM-dd HH:mm:ss" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input datetime" id="' . $fieldName . '" ' . self::dateAttr($rowValue, 'Y-m-d H:i:s') . '>';
            } else {
                $str .= '<input ' . $required . ' type="text" data-date="yyyy-MM-dd HH:mm:ss" name="' . $fieldName . '" class="layui-input datetime" lay-filter="' . $fieldName . '" id="' . $fieldName . '" value="' . $default . '" autocomplete="off">';
            }
            $str .= '</div>';
        } elseif ($formtype === 'date') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' type="text"  autocomplete="off" data-date="yyyy-MM-dd" data-date-type="date" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input date" id="' . $fieldName . '" ' . self::dateAttr($rowValue, 'Y-m-d') . '>';
            } else {
                $str .= '<input ' . $required . ' type="text" data-date="yyyy-MM-dd" data-date-type="date" name="' . $fieldName . '" class="layui-input date" id="' . $fieldName . '" value="' . $default . '" autocomplete="off" lay-filter="' . $fieldName . '" >';
            }
            $str .= '</div>';
        } elseif ($formtype === 'year') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' type="text"  autocomplete="off" data-date="yyyy" data-date-type="year" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input year" id="' . $fieldName . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input ' . $required . ' type="text" data-date="yyyy" data-date-type="year" name="' . $fieldName . '" class="layui-input year" id="' . $fieldName . '" value="' . $default . '" autocomplete="off" lay-filter="' . $fieldName . '">';
            }
            $str .= '</div>';
        } elseif ($formtype === 'month') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' type="text"  autocomplete="off" data-date="yyyy-MM" data-date-type="month" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input month" id="' . $fieldName . '" ' . self::dateAttr($rowValue, 'Y-m') . '>';
            } else {
                $str .= '<input ' . $required . ' type="text" data-date="yyyy-MM" data-date-type="month" name="' . $fieldName . '" class="layui-input month" id="' . $fieldName . '" value="' . $default . '" autocomplete="off" lay-filter="' . $fieldName . '">';
            }
            $str .= '</div>';
        } elseif ($formtype === 'time') {
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input ' . $required . ' type="text" autocomplete="off" data-date="HH:mm:ss" data-date-type="time" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input time" id="' . $fieldName . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input ' . $required . ' type="text" data-date="HH:mm:ss" data-date-type="time" name="' . $fieldName . '" class="layui-input time" id="' . $fieldName . '" value="' . $default . '" autocomplete="off" lay-filter="' . $fieldName . '">';
            }
            $str .= '</div>';
        } elseif ($formtype === 'rate') {
            $str .= '<div class="layui-input-block">';
            $str .= '<div data-toggle="rate" data-field="' . $fieldName . '" lay-options=\'' . self::rateLayOptions($field) . '\'></div>';
            if ($mode === 'edit') {
                $str .= '<input type="hidden" ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input type="hidden" ' . $required . ' name="' . $fieldName . '" lay-filter="' . $fieldName . '" value="' . $default . '">';
            }
            $str .= $tip;
            $str .= '</div>';
        } else {
            // 默认文本输入（input/number/tel/url 等未列出类型）
            $str .= '<div class="layui-input-block">';
            if ($mode === 'edit') {
                $str .= '<input type="text" id="' . $fieldName . '" name="' . $fieldName . '" lay-filter="' . $fieldName . '" class="layui-input input-' . $formtype . '" ' . $required . 'lay-reqtext="' . fy('Please enter') . $title . '" placeholder="' . fy('Please enter') . $title . '" value="' . ($rowValue ?? '') . '">';
            } else {
                $str .= '<input type="text" id="' . $fieldName . '" name="' . $fieldName . '" value="' . $default . '" lay-filter="' . $fieldName . '" class="layui-input" ' . $required . 'lay-reqtext="' . fy('Please enter') . $title . '" placeholder="' . fy('Please enter') . $title . '">';
            }
            $str .= $tip;
            $str .= '</div>';
        }

        return $str;
    }

    // =====================================================================
    // 工具方法
    // =====================================================================

    /**
     * 从 system_field.option 中解析字段级上传限制（仅 image/file 类型写入的 JSON）
     *
     * @param array $field system_field 记录
     * @return array 含 upload_max/upload_exts/upload_size_mb 的配置数组，无限制时返回空数组
     */
    protected static function parseUploadOption(array $field): array
    {
        $raw = trim((string)($field['option'] ?? ''));
        if ($raw === '' || $raw[0] !== '{') {
            return [];
        }
        $cfg = json_decode($raw, true);
        if (!is_array($cfg) || (!isset($cfg['upload_max']) && !isset($cfg['upload_exts']) && !isset($cfg['upload_size_mb']))) {
            return [];
        }
        return $cfg;
    }

    /**
     * 从数据行（数组/Model）取值；未定义返回 null
     */
    protected static function rowValue($row, string $fieldName)
    {
        if (is_object($row)) {
            if ($row instanceof \ArrayAccess) {
                return isset($row[$fieldName]) ? $row[$fieldName] : null;
            }
            return isset($row->$fieldName) ? $row->$fieldName : null;
        }
        if (is_array($row)) {
            return isset($row[$fieldName]) ? $row[$fieldName] : null;
        }
        return null;
    }

    /**
     * 编辑态日期值：数字时间戳按格式转换（旧模板此分支带尾空格），其余原样输出
     */
    protected static function dateAttr($value, string $format): string
    {
        if (is_numeric($value)) {
            return 'value="' . mydate($format, $value) . '" ';
        }
        return 'value="' . ($value ?? '') . '"';
    }

    /**
     * rate 组件选项：system_field.option 按 JSON 配置
     * （如 {"length":5,"half":true,"text":true,"theme":"#FF8000"}），
     * 仅接受白名单键与合法取值，转 JSON 字面量作为 lay-options 输出
     * （layui 以 new Function 解析该属性，内容必须完全可控）
     */
    protected static function rateLayOptions(array $field): string
    {
        $raw  = json_decode((string)($field['option'] ?? ''), true);
        $opts = [];
        if (is_array($raw)) {
            if (isset($raw['length'])) {
                $len = (int)$raw['length'];
                $opts['length'] = ($len >= 2 && $len <= 10) ? $len : 5;
            }
            if (!empty($raw['half'])) { $opts['half'] = true; }
            if (!empty($raw['text'])) { $opts['text'] = true; }
            if (isset($raw['theme']) && is_string($raw['theme']) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $raw['theme'])) {
                $opts['theme'] = $raw['theme'];
            }
        }
        if (!isset($opts['length'])) { $opts = array_merge(['length' => 5], $opts); }
        return htmlspecialchars(json_encode($opts), ENT_QUOTES);
    }

    /**
     * json 控件（编辑态）：按行数据渲染 Key/Value 组
     */
    protected static function renderJsonEdit(string $fieldName, $value): string
    {
        $str = '';
        if ($value) {
            if (is_array($value) || is_object($value)) {
                foreach ($value as $ke => $va) {
                    $key = is_object($va) ? ($va->key ?? '') : ($va['key'] ?? '');
                    $val = is_object($va) ? ($va->value ?? '') : ($va['value'] ?? '');
                    if ($ke == 0) {
                        $str .= '<div class="layui-row">';
                        $str .= '<div class="layui-form-mid">' . fy('Key') . '：</div><input class="layui-input layui-input-inline" style="width: 100px" name="' . $fieldName . '[key][]" value="' . $key . '">';
                        $str .= '<div class="layui-form-mid">' . fy('Value') . '：</div><input class="layui-input layui-input-inline" style="width: 150px" name="' . $fieldName . '[value][]" lay-filter="' . $fieldName . '[value][]" value="' . $val . '">';
                        $str .= '<div class="layui-form-mid"><input type="button" data-type="tianjia" data-value="' . $fieldName . '" class="layui-btn layui-btn-sm layui-btn-primary layui-border-blue" value="+"></div>';
                        $str .= '</div>';
                    } else {
                        $str .= '<div class="layui-row">';
                        $str .= '<div class="layui-form-mid">' . fy('Key') . '：</div><input class="layui-input layui-input-inline" style="width: 100px" name="' . $fieldName . '[key][]" lay-filter="' . $fieldName . '[key][]" value="' . $key . '">';
                        $str .= '<div class="layui-form-mid">' . fy('Value') . '：</div><input class="layui-input layui-input-inline" style="width: 150px" name="' . $fieldName . '[value][]" lay-filter="' . $fieldName . '[value][]" value="' . $val . '">';
                        $str .= '<div class="layui-form-mid"><input type="button" data-type="jian"  class="layui-btn layui-btn-sm layui-btn-primary layui-border-red" value="-"></div>';
                        $str .= '</div>';
                    }
                }
            }
        } else {
            $str .= '<div class="layui-row">';
            $str .= '<div class="layui-form-mid">' . fy('Key') . '：</div><input class="layui-input layui-input-inline" style="width: 100px" name="' . $fieldName . '[key][]" lay-filter="' . $fieldName . '[key][]" value="">';
            $str .= '<div class="layui-form-mid">' . fy('Value') . '：</div><input class="layui-input layui-input-inline" style="width: 150px" name="' . $fieldName . '[value][]" lay-filter="' . $fieldName . '[value][]" value="">';
            $str .= '<div class="layui-form-mid"><input type="button" data-type="tianjia" data-value="' . $fieldName . '" class="layui-btn layui-btn-sm layui-btn-primary layui-border-blue" value="+"></div>';
            $str .= '</div>';
        }
        return $str;
    }

    /**
     * 选项串转关联数组（"0:关闭,1:开启" → ['0' => '关闭', ...]）
     */
    protected static function optionToMap(string $option): array
    {
        $selectList = [];
        foreach (explode(',', $option) as $v) {
            $vv = explode(':', $v);
            if ($vv) {
                $vv[1] = isset($vv[1]) ? $vv[1] : $vv[0];
                $selectList[trim($vv[0])] = trim($vv[1]);
            }
        }
        return $selectList;
    }

    /**
     * 关联下拉：优先复用 admin 公共函数 build_option_input（全局可用时），否则等价内联实现
     */
    protected static function optionInput($table, $primaryKey, $foreignKey, $value): string
    {
        if (function_exists('build_option_input')) {
            return build_option_input($table, $primaryKey, $foreignKey, $value);
        }
        $res = Db::name($table)->field($primaryKey . ',' . $foreignKey)->where('status', '=', 1)->order('sort ASC,id DESC')->cache($table)->select();
        $str = '';
        foreach ($res as $v) {
            $selected = ($v[$primaryKey] == $value) ? 'selected' : '';
            $str .= '<option value="' . $v[$primaryKey] . '" ' . $selected . '>' . $v[$foreignKey] . '</option>';
        }
        return $str;
    }

    /**
     * 关联多选：优先复用 admin 公共函数 build_checkbox_input
     */
    protected static function checkboxInput($table, $primaryKey, $foreignKey, $field, $value): string
    {
        if (function_exists('build_checkbox_input')) {
            return build_checkbox_input($table, $primaryKey, $foreignKey, $field, $value);
        }
        $order = 'id DESC';
        $where = [['status', '=', 1]];
        if ($table == 'admin') {
            $order = 'admin_id ASC';
            $where = [['is_open', '=', 1]];
        } else {
            // 有 sort 字段的表按 sort 排序；没有的（如门店表）按 id 倒序，避免 SQL 报错
            $prefix = getDataBaseConfig('prefix');
            if (in_array('sort', Db::getTableFields($prefix . $table))) {
                $order = 'sort ASC,id DESC';
            }
        }
        $res = Db::name($table)->field($primaryKey . ',' . $foreignKey)->where($where)->order($order)->select();
        // 多选值：编辑时是英文逗号分隔的字符串，新增时可能是数组或空串
        $values = is_array($value) ? $value : explode(',', (string)$value);
        $values = array_map('trim', $values);
        $str = '';
        foreach ($res as $v) {
            $checked = in_array((string)$v[$primaryKey], $values, true) ? 'checked' : '';
            $str .= '<input lay-skin="primary" type="checkbox" name="' . $field . '[]" title="' . $v[$foreignKey] . '" value="' . $v[$primaryKey] . '" ' . $checked . '>';
        }
        return $str;
    }

    /**
     * 关联下拉映射（搜索下拉数据源）：优先复用 build_select_list，返回数组
     */
    protected static function selectListMap($table, $primaryKey, $foreignKey): array
    {
        if (function_exists('build_select_list')) {
            $json = build_select_list($table, $primaryKey, $foreignKey);
            $decoded = json_decode($json, true);
            return is_array($decoded) ? $decoded : [];
        }
        $res = Db::name($table)->field($primaryKey . ',' . $foreignKey)->where('status', '=', 1)->order('sort ASC,id DESC')->column($foreignKey, $primaryKey);
        return $res ?: [];
    }

    /**
     * 关联单选（lradio）：从关联表查数据渲染（原依赖 $alldata，动态渲染场景下失效，此处按语义实现）
     */
    protected static function lradioOptions(array $field, array $name, $value): string
    {
        $res = Db::name($field['join_table'])
            ->field($field['relationship_primary_key'] . ',' . $field['foreign_key'])
            ->where('status', '=', 1)
            ->order('sort ASC,id DESC')
            ->select();
        $str = '';
        foreach ($res as $vo) {
            $checked = ($vo[$field['relationship_primary_key']] == $value) ? 'checked=""' : '';
            $str .= '<input name="' . $field['field'] . '" lay-filter="' . $field['field'] . '" value="' . $vo[$field['relationship_primary_key']] . '" type="radio" title="' . $vo[$name[0]] . '" ' . $checked . '>';
        }
        return $str;
    }

    /**
     * 分组下拉（selectgroup）：从关联表查数据渲染（原依赖 $alldata，动态渲染场景下失效，此处按语义实现）
     * 数据含 child 子级时渲染 optgroup
     */
    protected static function selectGroupOptions(array $field, array $name, $value): string
    {
        $res = Db::name($field['join_table'])
            ->where('status', '=', 1)
            ->order('sort ASC,id DESC')
            ->select();
        $pk = $field['relationship_primary_key'] ?? 'id';
        $str = '';
        foreach ($res as $vo) {
            if (isset($vo['child']) && count($vo['child'])) {
                $str .= '<optgroup label="' . $vo[$name[0]] . '">';
                foreach ($vo['child'] as $v) {
                    $selected = (isset($value) && $value == $v[$pk]) ? ' selected' : '';
                    $str .= '<option value="' . $v[$pk] . '"' . $selected . '>' . $v[$name[0]] . '</option>';
                }
                $str .= '</optgroup>';
            } else {
                $selected = (isset($value) && $value == $vo[$pk]) ? ' selected' : '';
                $str .= '<option value="' . $vo[$pk] . '"' . $selected . '>' . $vo[$name[0]] . '</option>';
            }
        }
        return $str;
    }
}
