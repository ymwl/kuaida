<?php

namespace app\admin\controller\system;

use app\common\controller\AdminController;
use app\service\FieldRenderService;

use think\App;
use think\facade\Db;


class Config extends AdminController
{

    //    是否开启验证
    protected $modelValidate=true;
    protected $relationSearch=true;
//    是否开启场景验证
    protected $modelSceneValidate=false;

    public $allData=[];
    public function __construct(App $app)
    {
        parent::__construct($app);

        $this->model = new \app\admin\model\SystemConfig();

        $this->allData = [
            "input"=> "单行文本",
            "textarea"=> "多行文本",
            'password'=>'密码框',
            "file"=> "单文件",
            "files"=> "多文件",
            "image"=> "单图片",
            "images"=> "多图片",
            "radio"=> "单选框",
            "checkbox"=> "多选框",
            "select"=> "下拉框",
            "editor"=> "编辑框",
            "switch"=> "开关",
            "datetime"=> "年月日时",
            "date"=> "年月日",
            "time"=> "时间"
        ];

        $groupList=\think\facade\Db::name('system_config_group')->where('status','=',1)->order('sort ASC,id ASC')->column('name','identification');
        $this->assign('groupList',$groupList);
        $this->assignconfig('groupList',$groupList);

    }

    public function index()
    {
        if ($this->request->isAjax()) {
            if (input('selectFields')) {
                return $this->selectList();
            }
            list($page, $limit, $where,$sort) = $this->buildTableParames();
            $status=$this->request->get('status',0,'intval');

            $count = $this->model->withJoin(['group'=>['identification']], 'LEFT')
                ->where($where)
                ->count();
            $list=[];
            if($count){
                $list = $this->model->withJoin(['group'=>['identification']], 'LEFT')
                    ->where($where)
                    ->page($page, $limit)
                    ->order($sort)  //->fetchSql()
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


    public function add()
    {
        if ($this->request->isPost()) {
            $post = $this->request->post();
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
            savecache('System');
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }



        $this->assign('allData', $this->allData);
        return $this->fetch();
    }

    public function edit($id)
    {
        $row = $this->model->find($id);
        empty($row) && $this->error(fy('The data does not exist'));
        if ($this->request->isPost()) {
            $post = $this->request->post();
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
                $this->error(fy('Save failed'));
            }
            savecache('System');
            $save ? $this->success(fy('Save successfully')) : $this->error(fy('Save failed'));
        }

        $this->assign('row', $row);
        $this->assign('allData', $this->allData);
        return $this->fetch();
    }

    public function config(){

        $identification = $this->request->param('identification','basic','trim');


        if ($this->request->isPost()) {

            // 只允许更新当前分组内已启用的配置项：POST 键名必须命中白名单，避免任意键名越权改全局配置
            $allowFields = Db::name('system_config')
                ->where('identification','=',$identification)
                ->where('status','=',1)
                ->column('field');
            $post = array_intersect_key($this->request->post(), array_flip($allowFields));
            if (empty($post)) {
                $this->error('没有需要保存的配置项');
            }
            // 秘钥只存在于基础分组。框架本体 Apache-2.0 开源免费，秘钥只服务于
            // 「自动升级」与「插件下载」，因此允许留空：留空照样保存，点升级时再提示。
            // 保存时不向授权服务器验签，已填过秘钥的老站点一次性放行、断网也能保存。
            // 站点地址：唯一生效源是根目录 .env 的 APP_HOST（config/app.php 用 Env::get('app.host') 读它）
            // 留空表示不设置，网页端会回退到当前访问域名
            if (array_key_exists('app_host', $post)) {
                $post['app_host'] = $this->normalizeAppHost($post['app_host']);
                try {
                    env_save('APP_HOST', $post['app_host']);
                } catch (\RuntimeException $e) {
                    $this->error('站点地址保存失败：' . $e->getMessage());
                }
            }
            foreach ($post as $k=>$v){
                if (!is_scalar($v)) {
                    continue;
                }
                Db::name('system_config')->where('field','=',$k)->update(['value'=>$v]);
            }
            savecache('System');
            $this->success(fy('Save successfully'));
        }

        $list = $this->model->field('`name`,`field`,`value`,`describe`,`formtype`,`option`,`grid`,`sort`')->where('identification','=',$identification)->where('status','=',1)->order('sort ASC,id ASC')->select();
        $row=[];
        foreach ($list as $v){
            $row[$v['field']]=$v['value'];
        }
        // 站点地址以 .env 的 APP_HOST 为准：库里的值只是上一次保存的备份，手工改过 .env 时不展示旧值
        $row['app_host'] = (string)config('app.app_host');
        $fields_str=FieldRenderService::formHtml($list->toArray(), 'edit', ['row'=>$row]);
        $this->assign('fields_str', $fields_str);




        return $this->fetch();
    }

    public function input_list(){

        if ($this->request->isPost()) {
            $identification = $this->request->param('identification','basic','trim');
            $list = $this->model->field('`name`,`field`,`value`,`describe`,`formtype`,`option`,`grid`,`sort`')->where('identification','=',$identification)->where('status','=',1)->order('sort ASC,id ASC')->select();
            $row=[];
            foreach ($list as $v){
                $val=$v['value'];
                if($v['field']=='customer_unique'){
//                    // SELECT `field` FROM ymwl_system_field WHERE `table`='crm_customer' AND CONCAT(',',rule,',') LIKE '%,unique,%';
                    $selected_fields=Db::name('system_field')
                        ->whereRaw("`table`='crm_customer' AND CONCAT(',',rule,',') LIKE '%,unique,%'")
                        ->column('field');
                    if($selected_fields){
                        $val=implode(',',$selected_fields);
                    }else{
                        $val='';
                    }
                }
                $row[$v['field']]=$val;
            }
            // 与 config() 口径一致：站点地址以 .env 的 APP_HOST 为准
            $row['app_host'] = (string)config('app.app_host');
            $fields_str=FieldRenderService::formHtml($list->toArray(), 'edit', ['row'=>$row]);
            $this->success('获取成功',null,$fields_str);
        }
    }

    public function delete()
    {
        $id=$this->request->param('id');
        $this->checkPostRequest();
        $row = $this->model->whereIn('id', $id)->select();
        $row->isEmpty() && $this->error(fy('The data does not exist'));
        $c=$this->model->whereIn('id', $id)->where('issystem',1)->count();
        if($c>0){
            $this->error('包含系统字段不能删除!');
        }
        try {
            $save = $row->delete();
        } catch (\Exception $e) {
            $this->error(fy('Delete failed'));
        }
        $save ? $this->success(fy('Delete succeeded')) : $this->error(fy('Delete failed'));
    }

    /**
     * 站点地址归一化与校验
     *
     * 去掉首尾空格与结尾斜杠，缺少协议时补 http://，
     * 最终只接受「scheme://host[:port]」，带路径或查询串的一律拒绝（拼链接时会出错）。
     *
     * @param mixed $value 表单提交值
     * @return string 归一化后的地址，空字符串表示不设置
     */
    protected function normalizeAppHost($value): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
        $value = rtrim($value, '/');
        if (!preg_match('#^https?://#i', $value)) {
            $value = 'http://' . $value;
        }
        if (!preg_match('#^https?://[A-Za-z0-9]([A-Za-z0-9._\-]*[A-Za-z0-9])?(:[0-9]{1,5})?$#i', $value)) {
            $this->error('站点地址格式不正确，请填写形如 https://www.example.com 的地址，不要带路径');
        }
        return $value;
    }

}
