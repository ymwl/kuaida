<?php
/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 2021/5/2 0002
 * Time: 09:22
 */
namespace app\admin\controller\system;
use app\admin\model\publicuse\PublicUse;
use app\common\model\SystemField;
use app\admin\model\traits\TablHandle;
use app\common\controller\AdminController;

use think\App;
use think\Exception;
use think\facade\Db;
/**
 * @ControllerAnnotation(title="字段管理")
 * Class Fields
 * @package app\admin\controller\system
 */
class Fields extends AdminController
{
    private $AllData;

    protected $allowModifyFields = [
        'list',
        'require',
        'edit',
        'form',
        'search',
        'total',
        'export',
        'status',
        'unique',
        'is_key',
        'xsname','required','sort','width','list_sort'
    ];
    protected $sort = [
        'sort' => 'ASC',
        'id'   => 'ASC',
    ];
    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new SystemField();

        $this->AllData = json_decode(file_get_contents($this->app->getAppPath().'controller/system/field/Fields.json'),true);

    }

    public function index()
    {
//        $id = request()->param('id',null);
//        $field = request()->param('field',null);
        $table = request()->get('table','','trim');
        $filter=$this->request->get('filter', '{}','trim');
        $filter=json_decode($filter,true);

        if(empty($table)){
            $this->error(fy('Parameter error'));
        }
        if ($this->request->isAjax()) {
            
            $where=[];
            list($page, $limit, $where,$sort)= $this->buildTableParames();
            if(!empty($filter['name'])){
                $where[]=['name|xsname','like','%'.$filter['name'].'%'];
            }
            $where[]=['table','=',$table];
            $count = $this->model
                ->where($where)
                ->count();
            $list = $this->model
                ->where($where)
                ->page($page, $limit)
                ->order($sort)
                ->select()->toArray();
            $data = [
                'code'  => 1,
                'msg'   => '',
                'count' => $count,
                'data'  => $list,
            ];
            return json($data);
        }
        $this->assign('parameter','?table='.$table);
        return $this->fetch();
    }
    public function add()
    {

        if ($this->request->isAjax()) {
            $post = $this->request->post();
            $rule = [
                'name|字段名称'    => 'require',
                'field|字段名'    => 'regex:[A-Za-z][A-Za-z0-9_]+'
            ];
            $this->validater($post, $rule);
//            field  [^A-Za-z][^A-Za-z0-9_]+
            if(isset($this->AllData['field'])&&!empty($this->AllData['field'])){
                $post = PublicUse::Conversion($post,$this->AllData['field']);
            }
            $post['rule'] = field_rule_merge('', $post['rule'] ?? '', array_keys(config('regex')));
            // 自定义正则并入 rule（regex:pattern），为空则仅清除旧段
            $post['rule'] = field_rule_set_regex($post['rule'], $post['regex'] ?? '');
            unset($post['regex']);
            if(isset($post['is_key'])&&$post['is_key']=='on'){
                $post['is_key'] = 1;
            }else{
                $post['is_key'] = 0;
            }
            if(isset($post['list'])&&$post['list']=='on'){
                $post['list'] = 1;
            }else{
                $post['list'] = 0;
            }
            if(isset($post['list_sort'])&&$post['list_sort']=='on'){
                $post['list_sort'] = 1;
            }else{
                $post['list_sort'] = 0;
            }
            try
            {
//    抛出异常信息和异常代码
                $bool = TablHandle::AddField($post);
            }
            catch (\Throwable $t)
            {
                $msg=$t->getMessage();
                if(strpos($msg,'Column already exists')!==false){
                    $msg='字段已存在';
                }
                $this->error($msg);

            }



            if(!$bool){
                $this->error('创建字段失败');
            }

            $save = $this->model->save($post);
            if($save){
                // 只刷新本表字段缓存；整池清会连带清掉权限与系统配置缓存
                clear_table_fields_cache($post['table'] ?? '');
                $this->success(fy('Save successfully'));
            }else{
                $this->error(fy('Save failed'));
            }


        }
        // 表单默认行：与 _form.html 中 $row 表达式配套（新增时展示默认值，URL 参数优先）
        $data = array_merge([
            'table' => '', 'name' => '', 'icon' => '', 'xsname' => '', 'field' => '',
            'sort' => 100, 'type' => 'varchar', 'field_length' => '255', 'default' => '',
            'formtype' => '', 'option' => '', 'href' => myurl('ajax/ajaxselect'),
            'join_table' => '', 'foreign_key' => 'name', 'relationship_primary_key' => 'id',
            'describe' => '', 'list' => 1, 'search' => 0, 'export' => 0, 'list_sort' => 0,
            'width' => '100', 'grid' => 'layui-col-md12', 'msg' => '', 'regex' => '',
        ], request()->param());
        $this->assignFormCommon();
        $this->assign('is_edit', false);
        $this->assign('formSwitchName', 'edit');
        $this->assign('formSwitchChecked', 1);
        $this->assign('ruleSelected', '');
        $this->assignconfig('ruleLst',$this->get_rule_list());
        $this->assign('alldata',$this->AllData);
        $this->assign('row',$data);
        $this->assign('getTableList',$this->model->getTableList());
        return $this->fetch();
    }
    public function edit($id)
    {
        $row = $this->model->find($id);
        empty($row) && $this->error(fy('The data does not exist'));
        if($row['issystem']){
            $this->error('系统字段禁止修改！');
        }
        if ($this->request->isAjax()) {
            $post = $this->request->post();
            $rule = [
                'name|字段名称'    => 'require',
                'field|字段名'    => 'regex:[A-Za-z][A-Za-z0-9_]+'
            ];
            $this->validater($post, $rule);
            if(isset($this->AllData['field'])&&!empty($this->AllData['field'])){
                $post = PublicUse::Conversion($post,$this->AllData['field']);
            }
            // 表单只管理 config('regex') 中的规则，保留 in:/between: 等参数化规则，避免保存时被清空
            $post['rule'] = field_rule_merge($row['rule'], $post['rule'] ?? '', array_keys(config('regex')));
            // 自定义正则并入 rule（regex:pattern），为空则仅清除旧段
            $post['rule'] = field_rule_set_regex($post['rule'], $post['regex'] ?? '');
            unset($post['regex']);
            if(isset($post['is_key'])&&$post['is_key']=='on'){
                $post['is_key'] = 1;
            }else{
                $post['is_key'] = 0;
            }
            if(isset($post['list'])&&$post['list']=='on'){
                $post['list'] = 1;
            }else{
                $post['list'] = 0;
            }
            if(isset($post['list_sort'])&&$post['list_sort']=='on'){
                $post['list_sort'] = 1;
            }else{
                $post['list_sort'] = 0;
            }

            try {
                $bool = TablHandle::UpdateField($row->toArray(),$post);

                if(!$bool){
                    throw new \Exception('修改字段失败', 0);
                }
                $save = $row->save($post);
            } catch (\Throwable $e) {
                $msg=$e->getMessage();
                if(strpos($msg,'Column already exists')!==false){
                    $msg='字段已存在';
                }
                $this->error($msg);
            }
            if($save){
                // 改列名/列类型后字段缓存必须失效，否则仍按旧列名拼 SQL
                clear_table_fields_cache($row['table'] ?? '');
                $this->success(fy('Save successfully'));
            }
            $this->error(fy('Save failed'));
        }


        // 自定义正则回显：rule 中的 regex:pattern 展示为 /pattern/ 形式
        $regex = field_rule_regex($row['rule']);
        $row['regex'] = $regex === '' ? '' : '/' . $regex . '/';
        $this->assignFormCommon();
        $this->assign('is_edit', true);
        $this->assign('formSwitchName', 'edit');
        $this->assign('formSwitchChecked', (int)$row['edit'] === 1 ? 1 : 0);
        $this->assignconfig('ruleLst',$this->get_rule_list($row['rule']));
        // selectPage 多选回显：只回填表单可管理的规则名，in:/between: 等参数化规则由 field_rule_merge 保留
        $this->assign('ruleSelected', $this->get_rule_selected($row['rule']));
        $this->assign('row', $row);
        $this->assign('alldata',$this->AllData);
        $this->assign('getTableList',$this->model->getTableList());
        return $this->fetch();
    }
    protected function get_rule_list($rule=''){
        // 规则集与表单设计器共用框架层 field_rule_options()，避免两处不同步
        return field_rule_options($rule);
    }
    /**
     * 取出规则串中可管理的规则名，返回逗号分隔串（供 selectPage 多选回显）
     * @param string $rule
     * @return string
     */
    protected function get_rule_selected($rule=''){
        return field_rule_names_csv($rule);
    }
    /**
     * 字段表单视图公共变量（add/edit 共用）
     */
    protected function assignFormCommon()
    {
        $this->assign('is_dev', is_dev_mode());
        // formtype 选项：高级控件类型仅开发环境可选（原模板内 PHP 判断迁移至此）
        $formtypeOptions = $this->AllData['field']['formtype']['option'] ?? [];
        if (!is_dev_mode()) {
            $exclude = ['video','color','none','password','optgroup','json','lradio','lselect','lselects','treecheckbox','aselect','selectgroup','popup_selection'];
            $formtypeOptions = array_diff_key($formtypeOptions, array_flip($exclude));
        }
        $this->assign('formtypeOptions', $formtypeOptions);
    }
    public function delete()
    {
        $id=$this->request->param('id');
        $row = $this->model->whereIn('id', $id)->select();
        $row->isEmpty() && $this->error(fy('The data does not exist'));

        // 先全部校验再动手：DROP COLUMN 不可回滚，批量里混进一个系统字段不能已经删掉别的列
        $tables = [];
        foreach ($row as $v){
            if($v['issystem']){
                $this->error('系统字段禁止删除！');
            }
            $tables[$v['table']] = true;
        }

        try {
            TablHandle::DeleteField($row->toArray());
            // 删列后字段缓存必须失效，否则查询仍按旧列名拼 SQL
            foreach (array_keys($tables) as $table) {
                clear_table_fields_cache($table);
            }

            $save = $row->delete();
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $save ? $this->success(fy('Delete succeeded')) : $this->error(fy('Delete failed'));
    }

    /**
     * @NodeAnotation(title="属性修改")
     */
    public function modify()
    {
        $this->checkPostRequest();
        $post = $this->request->post();
        $rule = [
            'id|ID'    => 'require',
            'field|字段' => 'require'
        ];
        $this->validater($post, $rule);

        $row = \think\facade\Db::name('system_field')->find($post['id']);
        if (!$row) {
            $this->error(fy('The data does not exist'));
        }
        if (!in_array($post['field'], $this->allowModifyFields)) {
            $this->error(fy('This field is not allowed to be modified').':' . $post['field']);
        }
        $row[$post['field']]= $post['value'];
        // required 联动：开启时同步打开列表显示与表单编辑
        if($post['field']=='required' && $post['value']==1){
            $row['list']=1;
            $row['edit']=1;
        }
        // require / unique 通过统一规则函数增删，保留 in: 等参数化规则及其参数
        if(in_array($post['field'], ['require','unique'], true)){
            $row['rule']=field_rule_toggle($row['rule'],$post['field'],intval($post['value'])===1);
        }
        $row=array_intersect_key($row, array_flip($this->model->getTableFields()));
        \think\facade\Db::name('system_field')->where('id','=',$post['id'])->update($row);
        // 这里只改 system_field 的元数据（显示/搜索/校验/排序），不动数据库列结构，无需刷新字段缓存
        $this->success(fy('Save successfully'));
    }
}
