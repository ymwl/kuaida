<?php

namespace app\admin\traits;



use think\facade\Db;

/**
 * 后台CURD复用
 * Trait Curd
 * @package app\admin\traits
 */
trait Curd
{
    protected $modelValidate=false;

    /**
     * 列表数据范围字段：owner_admin_id（负责人）/ admin_id（创建人或接收人）/ 留空
     * CURD 生成器按表字段写进子类；留空表示该模块不按人限制数据。
     * 列表过滤、导出、编辑、删除、属性修改都用它，改一处口径不用四处抄
     */
    protected $dataScopeField = '';

    protected $selectpageFields = '`id`,`name`';

    /**
     * 导出文件名前缀，留空则用模型名，后面统一拼 "_年月日时分秒"
     */
    protected $exportName = '';

    /**
     * 导出的列配置，留空则按数据表结构导出全部字段（表头取字段注释，跳过 $noExportFields）
     *
     * 每列可写：
     *   'field'     字段名（必填）
     *   'title'     表头文字，缺省用字段名
     *   'type'      text（默认）/ date / selectd / function
     *   'arg'       date 的格式串、selectd 的「值 => 文字」映射、function 的回调（参数为整行）
     *   'map'       下拉映射，等价于「翻译文字，配置里没有的值原样保留」
     *   'formatter' 回调，参数为整行，返回值即单元格内容（适合计算列、多字段拼接）
     *   'width'     列宽（像素），不填用默认列宽
     * 也支持简写：直接写字段名字符串；或 ['field' => 'status', 'map' => [0 => '禁用', 1 => '启用']]
     */
    protected $exportFields = [];

    /**
     * 导出时的内存上限，行数特别多时可在子类里调大
     */
    protected $exportMemoryLimit = '512M';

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
            $list=[];
            if($count){
                $list = $this->model
                    ->where($where)
                    ->page($page, $limit)
                    ->order($sort)
                    ->select();
            }

            $data = [
                'code'  => 1,
                'msg'   => '',
                'count' => $count,
                'data'  => $list,
            ];
            return json($data);
        }
        return $this->fetch();
    }

    /**
     * 保存前剔除主键（新增 / 编辑共用）
     *
     * 新增时提交里带着主键，ThinkPHP 会按主键走更新，等于绕过编辑权限覆盖别人那条数据；
     * 编辑时主键只认地址栏的 id。
     *
     * 表里不存在的字段不用在这里处理：`Model::save()` 的新增与编辑两条路都带 `strict(false)`，
     * 框架自己会跳过这些键（`Builder::parseData()`），提前过滤只是白查一次表结构。
     *
     * @param array $post
     * @return array
     */
    protected function stripPrimaryKey(array $post)
    {
        $pk = $this->model->getPk();
        if (is_string($pk) && $pk !== '' && isset($post[$pk])) {
            unset($post[$pk]);
        }
        return $post;
    }

    /**
     * @NodeAnotation(title="添加")
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $post = $this->request->post();
            $post = xss_clean($post);
            $post = $this->stripPrimaryKey($post);
            if ($this->modelValidate) {
                $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.add' : $name) : $this->modelValidate;
            try {
                    validate($validate)->check($post);
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
            }
            try {
                $save = $this->model->save($post);
            } catch (\Exception $e) {
                $this->error(fy('Save failed').':'.$e->getMessage());
            }
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }
        return $this->fetch();
    }

    /**
     * @NodeAnotation(title="编辑")
     */
    public function edit($id)
    {
        $row = $this->model->find($id);
        empty($row) && $this->error(fy('The data does not exist'));
        if ($this->request->isPost()) {
            $post = $this->request->post();
            $post = xss_clean($post);
            $post = $this->stripPrimaryKey($post);
            if ($this->modelValidate) {
                $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.edit' : $name) : $this->modelValidate;
                try {
                    validate($validate)->check(array_merge($post,['id'=>$id]));
                } catch (\Exception $e) {
                    $this->error($e->getMessage());
                }
            }
            try {
                $save = $row->save($post);
            } catch (\Exception $e) {
                $this->error(fy('Save failed').':'.$e->getMessage());
            }
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }
        $this->assign('row', $row);
        return $this->fetch();
    }

    /**
     * @NodeAnotation(title="删除")
     */
    public function delete()
    {
        $id=$this->request->param('id');
        $this->checkPostRequest();
        $row = $this->model->whereIn('id', $id)->select();
        $row->isEmpty() && $this->error(fy('The data does not exist'));
        try {
            $save = $row->delete();
        } catch (\Exception $e) {
            $this->error(fy('Delete failed'));
        }
        $save ? $this->success(fy('Delete succeeded')) : $this->error(fy('Delete failed'));
    }

    /**
     * @NodeAnotation(title="导出")
     */
    public function export()
    {
        // 导出走流式：cursor 逐行取数、边取边写盘，内存占用不随导出行数上涨；
        // 执行时长不限制，内存留一个上限值，避免一次导出把整台机器吃光
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', $this->exportMemoryLimit);

        list(, , $where, $sort) = $this->buildTableParames();

        // 列配置转成 Excel::exportStream 认的表头规则，顺手收集要设的列宽
        $header = [];
        $widths = [];
        foreach ($this->buildExportColumns() as $index => $column) {
            $header[] = [$column['title'], $column['field'], $column['type'], $column['arg']];
            if ($column['width'] > 0) {
                $widths[$index + 1] = $column['width'];
            }
        }
        if (empty($header)) {
            $this->error('没有可导出的列');
        }

        return \tools\excel\Excel::exportStream(
            $this->buildExportQuery($where, $sort)->cursor(),
            $header,
            $this->buildExportFilename(),
            '',
            ['width' => $widths, 'font_name' => 'Microsoft Yahei', 'header_bg' => 'CDF79E']
        );
    }

    /**
     * 构建导出列配置（改默认列、加计算列、换数据源，重写这个方法即可）
     *
     * 统一返回：[['title' => 表头, 'field' => 字段, 'type' => 类型, 'arg' => 参数, 'width' => 像素宽度], ...]
     *
     * @return array
     */
    protected function buildExportColumns()
    {
        // 控制器里声明了 $exportFields 就按声明来，什么都没声明就按数据表结构导出全部字段
        if (empty($this->exportFields)) {
            return $this->buildExportColumnsFromTable();
        }

        $columns = [];
        foreach ($this->exportFields as $item) {
            // 简写：直接写字段名，表头也用字段名
            if (is_string($item)) {
                $item = ['field' => $item];
            }

            $field = $item['field'] ?? '';
            $type  = $item['type'] ?? 'text';
            $arg   = $item['arg'] ?? null;
            // 给了 map 就按下拉映射翻译，配置里没有的值原样保留（不能直接blank掉历史数据）
            if (!empty($item['map']) && '' !== $field) {
                $map  = $item['map'];
                $key  = $field;
                $type = 'function';
                $arg  = function ($row) use ($map, $key) {
                    $value = $row[$key] ?? null;
                    return is_scalar($value) && array_key_exists($value, $map) ? $map[$value] : $value;
                };
            }
            // 给了 formatter 就整行交给回调自己取值
            if (!empty($item['formatter'])) {
                $type = 'function';
                $arg  = $item['formatter'];
            }

            $columns[] = [
                'title' => $item['title'] ?? $field,
                'field' => $field,
                'type'  => $type,
                'arg'   => $arg,
                'width' => (int) ($item['width'] ?? 0),
            ];
        }

        return $columns;
    }

    /**
     * 按数据表结构生成导出列：表头优先用字段注释，跳过 $noExportFields 里的字段
     *
     * @return array
     */
    protected function buildExportColumnsFromTable()
    {
        $tableName = \tools\Hs::humpToLine(lcfirst($this->model->getName()));
        $prefix    = config('database.connections.mysql.prefix');
        $dbList    = Db::query("show full columns from `{$prefix}{$tableName}`");

        $columns = [];
        foreach ($dbList as $vo) {
            if (in_array($vo['Field'], $this->noExportFields)) {
                continue;
            }
            $columns[] = [
                'title' => !empty($vo['Comment']) ? $vo['Comment'] : $vo['Field'],
                'field' => $vo['Field'],
                'type'  => 'text',
                'arg'   => null,
                'width' => 0,
            ];
        }

        return $columns;
    }

    /**
     * 构建导出查询（只构造不执行，取数交给 cursor 一行一行拉）
     *
     * 筛选与排序跟列表一致；要加数据权限、改取值方式，重写这个方法即可
     *
     * @param array $where 列表同款筛选条件
     * @param array $sort  列表同款排序
     * @return \think\db\Query
     */
    protected function buildExportQuery($where, $sort)
    {
        return $this->model->where($where)->order($sort);
    }

    /**
     * 导出文件名（不含扩展名）：填了 $exportName 就当前缀，没填用模型名
     *
     * @return string
     */
    protected function buildExportFilename()
    {
        $name = !empty($this->exportName) ? $this->exportName : \tools\Hs::humpToLine(lcfirst($this->model->getName()));

        return $name . '_' . date('YmdHis');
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
            'field|字段' => 'require',
            'value|值'  => 'require',
        ];
        $this->validater($post, $rule);

        $row = $this->model->find($post['id']);
        if (!$row) {
            $this->error(fy('The data does not exist'));
        }
        // 数据范围：列表里的开关也是改数据，越权记录不能靠猜 ID 改
        if (!empty($this->dataScopeField)) {
            $this->modifyPermissionsByIds($row[$this->dataScopeField]);
        }
        if (!in_array($post['field'], $this->allowModifyFields)) {
            $this->error(fy('This field is not allowed to be modified').':' . $post['field']);
        }
        try {
            $row->save([
                $post['field'] => $post['value'],
            ]);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success(fy('Save successfully'));
    }

    /**
     * Selectpage的实现方法.
     * 当前方法只是一个比较通用的搜索匹配,请按需重载此方法来编写自己的搜索逻辑,$where按自己的需求写即可
     * 这里示例了所有的参数，所以比较复杂，实现上自己实现只需简单的几行即可.
     */
    public function selectpage()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags', 'htmlspecialchars']);
        $where=[];
        //搜索关键词,客户端输入以空格分开,这里接收为数组
        $word = (array) $this->request->request('q_word/a');
        //当前页
        $page = $this->request->request('pageNumber', 1, 'int');
        //分页大小
        $pagesize = $this->request->request('pageSize');
        //搜索条件
        $andor = $this->request->request('andOr', 'and', 'strtoupper');
        //排序方式
        $orderby = (array) $this->request->request('orderBy/a');
        //显示的字段
        $field = $this->request->request('showField');
        //主键
        $primarykey = $this->request->request('keyField');
        //主键值
        $primaryvalue = $this->request->request('keyValue');
        //搜索字段
        $searchfield = (array) $this->request->request('searchField/a');
        //自定义搜索条件
        $custom = (array) $this->request->request('custom/a');


        $order = [];
        foreach ($orderby as $k => $v) {
            $order[$v[0]] = $v[1];
        }
        $field = $field ? $field : 'name';


        //如果有primaryvalue,说明当前是初始化传值
        if ($primaryvalue !== null) {
            $where = [$primarykey => explode(',', $primaryvalue)];
            $pagesize = null;
        } else {
            $where = function ($query) use ($word, $andor, $field, $searchfield, $custom) {
                $logic = $andor == ' AND ' ? ' & ' : ' | ';
                $searchfield = is_array($searchfield) ? implode($logic, $searchfield) : $searchfield;
                foreach ($word as $k => $v) {
                    $v=trim($v);
                    if($v){
                        $query->where(str_replace(',', $logic, $searchfield), 'like', "%{$v}%");
                    }
                }
                if ($custom && is_array($custom)) {
                    foreach ($custom as $k => $v) {
                        if (is_array($v) && 2 == count($v)) {
                            $query->where($k, trim($v[0]), $v[1]);
                        } else {
                            $query->where($k, '=', $v);
                        }
                    }
                }
            };
        }


        $list = [];
        $total = $this->model->where($where)->count();
        if ($total > 0) {
            $list = $this->model->where($where)
                ->order($order)
                ->page($page, $pagesize)
                ->field($this->selectpageFields)
                ->select()->toArray();
        }
        //这里一定要返回有list这个字段,total是可选的,如果total<=list的数量,则会隐藏分页按钮
        return json(['list' => $list, 'total' => $total]);
    }
//    判断是否具有修改权限
//传入被修改者的管理员ID
    public function modifyPermissions($modifiedByAdminId){
        $adminIds=(new \app\admin\model\Admin())->getViewAdminIds($this->admin,true);
        if($adminIds=='ALL'){
            return true;
        }
        if(!in_array($modifiedByAdminId,$adminIds)){
            $this->error(fy("无操作当前数据权限").'!');
        }
        return true;


    }

    //    判断是否具有修改权限
//传入被修改者的管理员用户名
 /*   public function modifyPermissionsByName($modifiedByAdminName){
        $adminNames=(new \app\admin\model\Admin())->getViewAdminName($this->admin,true);
        if($adminNames=='ALL'){
            return true;
        }
        if(!in_array($modifiedByAdminName,$adminNames)){
            $this->error(fy("无操作当前数据权限").'!');
        }
        return true;
    }*/
    //    判断是否具有修改权限
//传入被修改者的管理员用户名
    public function modifyPermissionsByName($modifiedByAdminName){
        $adminNames=(new \app\admin\model\Admin())->getViewAdminName($this->admin,true);
        if($adminNames=='ALL'){
            return true;
        }
        if(is_string($modifiedByAdminName)){
            if(!in_array($modifiedByAdminName,$adminNames)){
                $this->error(fy("无操作当前数据权限").'!');
            }
        }elseif (is_array($modifiedByAdminName)){
            $diff = array_diff($modifiedByAdminName,$adminNames);
            if (!empty($diff)) {
                $this->error(fy("无操作当前数据权限").'!');
            }
        }
        return true;
    }
    //传入被修改者的管理员用户id集合
    public function modifyPermissionsByIds($modifiedByAdminIds){
        $adminIds=(new \app\admin\model\Admin())->getViewAdminIds($this->admin,true);
        if($adminIds=='ALL'){
            return true;
        }
        if(is_numeric($modifiedByAdminIds) || is_string($modifiedByAdminIds)){
            if(!in_array($modifiedByAdminIds,$adminIds)){
                $this->error(fy("无操作当前数据权限").'!');
            }
        }elseif (is_array($modifiedByAdminIds)){
            $diff = array_diff($modifiedByAdminIds,$adminIds);
            if (!empty($diff)) {
                $this->error(fy("无操作当前数据权限").'!');
            }
        }
        return true;
    }

}
