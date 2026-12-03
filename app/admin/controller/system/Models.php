<?php
/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 2021-05-01
 * Time: 11:31
 */
namespace app\admin\controller\system;
use app\admin\model\publicuse\PublicUse;
use app\admin\model\SystemModels;
use app\admin\model\traits\ModelHandle;
use app\admin\model\traits\TablHandle;
use app\admin\service\CrudPageService;
use app\common\controller\AdminController;
use app\Request;

use think\App;
use think\facade\Db;
/**
 * @ControllerAnnotation(title="模型管理")
 * Class Models
 * @package app\admin\controller\system
 */
class Models extends AdminController
{


    protected $sort = [
        'sort' => 'ASC',
        'id'   => 'DESC',
    ];
    protected $allowModifyFields = [
        'is_page',
        'status'
    ];
    protected $AllData = [];

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new SystemModels();
        $array = PublicUse::getConfigDir(__CLASS__);
        if(is_file(__DIR__.DIRECTORY_SEPARATOR.'field'.DIRECTORY_SEPARATOR.$array['class'].'.json')){
            $this->AllData = json_decode(file_get_contents(__DIR__.DIRECTORY_SEPARATOR.'field'.DIRECTORY_SEPARATOR.$array['class'].'.json'),true);
        }
    }
    /**
     * @NodeAnotation(title="列表")
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            if (input('selectFields')) {
                return $this->selectList();
            }
            list($page, $limit, $where,$sort) = $this->buildTableParames();
            $count = $this->model
                ->where($where)
                ->count();
            $list = $this->model
                ->where($where)
                ->page($page, $limit)
                ->order($sort)
                ->select();
            $data = [
                'code'  => 1,
                'msg'   => '',
                'count' => $count,
                'data'  => $list,
            ];
            return json($data);
        }
        // 「生成页面」按钮权限：开发模式判断收在控制器，模板不再直接读常量
        $this->assign('page_btn_auth', is_dev_mode() ? auth('system.models/page_plan') : 0);
        return $this->fetch();
    }
    /**
     * @NodeAnotation(title="添加")
     */
    public function add()
    {
        if ($this->request->isAjax()) {
            $post = $this->request->post();
            $rule = [
                'table|数据表名' => 'require|regex:[A-Za-z0-9_]+',
                'name|表名称'    => 'require',
            ];
            $this->validater($post, $rule);
            if(isset($this->AllData['field'])&&!empty($this->AllData['field'])){
                $post = PublicUse::Conversion($post,$this->AllData['field']);
            }
            try {
                ModelHandle::createTable($post);
            } catch (\Exception $e) {
                $this->error(fy('Save failed').':'.$e->getMessage());
            }
            // 建表（或重建同名表）后字段缓存里可能是旧结构，按新表刷新一次
            clear_table_fields_cache($post['table'] ?? '');
            $this->success(fy('Save successfully'));
        }
        $this->assign('getEngineList',$this->model->getEngineList());
        $this->assign('getTabletypeList',$this->model->getTabletypeList());
        $this->assign('getTableList',$this->model->getTableList());
        return $this->fetch();
    }
    /**
     * @NodeAnotation(title="编辑")
     */
    public function edit($id)
    {
        $row = $this->model->find($id);
        empty($row) && $this->error(fy('The data does not exist'));
        if ($this->request->isAjax()) {
            $post = $this->request->post();
            $rule = [
                'table|数据表名' => 'require|regex:[A-Za-z0-9_]+',
                'name|表名称'    => 'require',
            ];
            $this->validater($post, $rule);
            if(isset($this->AllData['field'])&&!empty($this->AllData['field'])){
                $post = PublicUse::Conversion($post,$this->AllData['field']);
            }
            $bool = ModelHandle::updateTable($row->toArray(),$post);
            if(!$bool){
                return $this->error(fy("Update failed"));
            }
            // 改表名/引擎/注释后字段缓存可能陈旧：刷的是新表名，旧表名的键已无人引用
            clear_table_fields_cache($post['table'] ?? '');
            try {
                $save = $row->save($post);
            } catch (\Exception $e) {
                $this->error(fy('Save failed'));
            }
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }
        $this->assign('row', $row);
        $this->assign('alldata',$this->AllData);
        $this->assign('getEngineList',$this->model->getEngineList());
        $this->assign('getTabletypeList',$this->model->getTabletypeList());
        $this->assign('getTableList',$this->model->getTableList());
        return $this->fetch();
    }
    /**
     * @NodeAnotation(title="删除")
     */
    public function delete()
    {
        $id=$this->request->param('id');
        $row = $this->model->whereIn('id', $id)->select();
        $row->isEmpty() && $this->error(fy('The data does not exist'));
        $bool = ModelHandle::deleteTable($row->toArray());
        if(!$bool){
            return $this->error('删除表失败');
        }
        // 表已删：清掉残留的字段缓存键，否则日后重建同名表会读到旧列结构
        foreach ($row as $v){
            clear_table_fields_cache($v['table']);
        }
        try {
            $save = $row->delete();
        } catch (\Exception $e) {
            $this->error(fy('Delete failed'));
        }
        $save ? $this->success(fy('Delete succeeded')) : $this->error(fy('Delete failed'));
    }
    /**
     * @NodeAnotation(title="清除表内容")
     */
    public function clieartable($id){
        $row = $this->model->find($id)->toArray();
        $prefix = getDataBaseConfig('prefix');
        $table = $prefix.$row['table'];
        // 表名将拼接进 TRUNCATE 原生 SQL，脏数据直接拒绝
        if (!is_db_identifier($table)) {
            $this->error('表名不合法，无法清空');
        }
        $sql = "truncate table `$table`";
//        dump($row);exit;
        try{
            // 模型表没有 databases 列，历史写法按它切连接只会拿到 null（退回默认连接）；表就在默认库里，直接执行
            Db::query($sql);
        }catch (\Exception $e){
            return $this->error('清空失败');
        }
        return $this->success('清除成功');
    }
    /**
     * 生成页面：核对字段与产出清单（只读，不写任何文件）
     *
     * @NodeAnotation(title="生成页面")
     */
    public function page_plan()
    {
        $table = $this->request->param('table', '', 'trim');
        if ($table === '') {
            $this->error('请先在列表里点「生成页面」并选择数据表');
        }
        try {
            $plan = (new CrudPageService())->preview($table);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $this->assign('plan', $plan);
        return $this->fetch();
    }
    /**
     * 生成页面：落字段开关、写页面文件、登记菜单与权限节点
     *
     * @NodeAnotation(title="生成页面")
     */
    public function generate_page()
    {
        $this->checkPostRequest();
        $post = $this->request->post();
        try {
            $result = (new CrudPageService())->generate($post['table'] ?? '', $post);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success('页面已生成，菜单与权限节点已登记', $result['url'], $result);
    }
    // 「全表更新」（update_all_table）已于 2026-11-18 删除：方法开头就是 exit()，从未真正执行过；
    // 批量同步入口统一走「表更新」（update_select_table，可多选）。
    /**
     * @NodeAnotation(title="获取所有的数据库表")
     */
    public function get_tables(){
        $default=config('database.default');
        $database = config('database.connections.'.$default.'.database');
        $sql = "select TABLE_NAME  AS 'table',TABLE_COMMENT as 'name' from information_schema.tables where table_schema=?";
        $array = Db::query($sql,[$database]);
        $lst=[];
        foreach ($array as $k=>$v){
            $name=$v['name']?'('.$v['name'].')':'';
            $lst[]=['name'=>$v['table'].$name,'value'=>$v['table']];
        }
        $this->success(fy('Get successful'),null,$lst);
    }
    /**
     * @NodeAnotation(title="选择表更新")
     */
    public function update_select_table(){

        if($this->request->isPost()){
            $tables=$this->request->post('tables','','trim');
            if(empty($tables)){
                $this->error('更新表没有选择');
            }
            $tables=explode(',',$tables);
            $default=config('database.default');
            $prefix = config('database.connections.'.$default.'.prefix');
            $database = config('database.connections.'.$default.'.database');
            // 前端传的是含前缀的完整表名（get_tables 返回 TABLE_NAME），而 TablHandle::updatetable
            // 内部还会再拼一次前缀，不剥掉会拼成 ymwl_ymwl_xxx 导致查不到表；先整体归一+校验再动表
            $names = [];
            foreach ($tables as $table){
                $name = ($prefix !== '' && strpos($table, $prefix) === 0) ? substr($table, strlen($prefix)) : $table;
                if (!is_db_identifier($name)) {
                    $this->error('表名不合法：' . $table);
                }
                $names[] = $name;
            }
            foreach ($names as $name){
                $bool = TablHandle::updatetable($name,$prefix,$database);
                if(!$bool){
                    $this->error(fy("Update failed"));
                }
                // 表结构同步后刷新该表字段缓存
                clear_table_fields_cache($name);
            }
            $this->success(fy("Update succeeded"));
        }
        return $this->fetch();
    }
    /**
     * @NodeAnotation(title="单表更新")
     */
    public function updateTable($id){
        $model = Db::name('system_model')
            ->where('id',$id)
            ->find();
        if(empty($model)){
            $this->error('需要更新的模型不存在');
        }
        $table = $model['table'];

        try{
            $bool = TablHandle::updatetable($table,getDataBaseConfig('prefix'),getDataBaseConfig('database'));
        }catch(\Exception $e){
            $this->error('更新失败');
        }

        if(!$bool){
             $this->error(fy("Update failed"));
        }
        // 表结构同步后刷新该表字段缓存
        clear_table_fields_cache($table);
        $this->success(fy("Update succeeded"));
    }
}