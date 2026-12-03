<?php

namespace app\admin\traits;

use app\service\FieldRenderService;
use think\facade\Db;

/**
 * 薄壳 CURD：增删改查逻辑沿用 Curd trait，控件与列定义每次请求现读「字段管理」
 *
 * 用法：控制器里 use ThinCurd，并给它一个 $this->model；
 * 字段显示名、控件类型、列表/表单/搜索开关都从 system_field 实时取——
 * 加字段、换控件只要在「字段管理」里改，本类和生成的页面文件都不用重新生成。
 *
 * 与静态页的分工：复杂业务（多表联查、自定义按钮、特殊保存逻辑）照旧手写控制器与视图，
 * 本 trait 只覆盖「一张表 + 常规字段」这类占绝大多数的页面。
 */
trait ThinCurd
{
    /**
     * 当前表的字段配置（system_field 记录），一次请求只查一次
     * @var array|null
     */
    protected $thinFieldRows = null;

    /**
     * 当前表名（不含前缀，如 crm_customer）
     * @return string
     */
    protected function thinTable()
    {
        return (string) $this->model->getName();
    }

    /**
     * 取当前表的全部字段配置，按「字段管理」里看到的顺序
     * @return array
     */
    protected function thinFields()
    {
        if ($this->thinFieldRows === null) {
            $this->thinFieldRows = Db::name('system_field')
                ->where('table', $this->thinTable())
                ->order('sort ASC,id ASC')
                ->select()->toArray();
        }
        return $this->thinFieldRows;
    }

    /**
     * 列表列用到的字段：勾了「到表格」的才显示，软删除列永远不显示
     * @return array
     */
    protected function thinListFields()
    {
        $list = [];
        foreach ($this->thinFields() as $row) {
            if ((string) $row['field'] === 'delete_time') {
                continue;
            }
            if ((int) $row['list'] !== 1) {
                continue;
            }
            $list[] = $row;
        }
        return $list;
    }

    /**
     * 表单用到的字段：勾了「表单」的才显示；主键和隐藏框由渲染内核自行处理成隐藏域
     * @return array
     */
    protected function thinFormFields()
    {
        $list = [];
        foreach ($this->thinFields() as $row) {
            if ((string) $row['field'] === 'delete_time') {
                continue;
            }
            if ((int) $row['form'] !== 1 && (int) $row['is_key'] !== 1) {
                continue;
            }
            $list[] = $row;
        }
        return $list;
    }

    /**
     * 列表页：把列定义交给模板，其余交给 Curd trait
     */
    public function index()
    {
        if (!$this->request->isAjax()) {
            $this->assign('pageCols', $this->thinColsJson());
        }
        return parent::index();
    }

    /**
     * 新增页：表单控件实时渲染后再交给 Curd trait 处理提交
     */
    public function add()
    {
        if (!$this->request->isPost()) {
            $this->assign('formHtml', FieldRenderService::formHtml($this->thinFormFields(), 'add', ['row' => []]));
        }
        return parent::add();
    }

    /**
     * 编辑页：先取行数据供控件回显，再交给 Curd trait 处理提交
     *
     * @param int $id
     */
    public function edit($id)
    {
        if (!$this->request->isPost()) {
            $row = $this->model->find($id);
            empty($row) && $this->error(fy('The data does not exist'));
            $this->assign('formHtml', FieldRenderService::formHtml($this->thinFormFields(), 'edit', ['row' => $row]));
        }
        return parent::edit($id);
    }

    /**
     * 行内开关：列表里的开关列同样是「字段管理」配出来的，不能每次都改控制器白名单；
     * 只放行本表里配置成 switch 控件的字段，其它字段照旧受 allowModifyFields 限制
     */
    public function modify()
    {
        $field = (string) $this->request->post('field', '');
        foreach ($this->thinFields() as $row) {
            if ((string) $row['field'] === $field && trim((string) $row['formtype']) === 'switch') {
                if (!in_array($field, $this->allowModifyFields, true)) {
                    $this->allowModifyFields[] = $field;
                }
                break;
            }
        }
        return parent::modify();
    }

    /**
     * 列定义转 JSON 供页面内联输出
     *
     * 输出要落进 <script>，用 HEX 标记防字段名/选项里出现 < > & 时截断脚本
     * @return string
     */
    protected function thinColsJson()
    {
        $cols = FieldRenderService::columns($this->thinListFields());
        return json_encode($cols, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
