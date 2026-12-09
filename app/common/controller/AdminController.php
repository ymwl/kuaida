<?php


namespace app\common\controller;



use app\admin\controller\Common;

/**
 * Class AdminController
 * @package app\common\controller
 */
class AdminController extends Common
{
    use \app\admin\traits\Curd;

    /**
     * 当前模型
     * @Model
     * @var object
     */
    protected $model;

    /**
     * 字段排序
     * @var array
     */
    protected $sort = [
        'id'   => 'DESC',
    ];
    protected $sort_by = 'id';
    protected $sort_order = 'DESC';

    /**
     * 允许修改的字段
     * @var array
     */
    protected $allowModifyFields = [
        'status',
        'sort',
        'remark',
        'is_delete',
        'is_auth',
        'title',
    ];

    /**
     * 不导出的字段信息
     * @var array
     */
    protected $noExportFields = ['delete_time', 'update_time'];

    /**
     * 下拉选择条件
     * @var array
     */
    protected $selectWhere = [];

    /**
     * 是否关联查询
     * @var bool
     */
    protected $relationSearch = false;

    /**
     * 模板布局, false取消
     * @var string|bool
     */
    protected $layout = 'layout/default';
    protected $view;


    /**
     * 初始化方法
     */
    protected function initialize()
    {
        parent::initialize();
        $this->layout && $this->app->view->engine()->layout($this->layout);

    }
    /**
     * 模板变量赋值
     * @param string|array $name 模板变量
     * @param mixed $value 变量值
     * @return mixed
     */
    protected function assign($name, $value = null)
    {
        return $this->app->view->assign($name, $value);
    }



    /**
     * 解析和获取模板内容 用于输出
     * 调试模式下自动在页面顶部显示当前模板文件路径
     * @param string $template 模板文件名
     * @param array  $vars     模板变量
     * @return string
     */
    protected function fetch($template = '', $vars = [])
    {
        if (env('APP_DEBUG')) {
            $templatePath = resolve_template_path($template);
            $this->app->view->filter(function ($content) use ($templatePath) {
                return '<!--当前页面的模板文件是：' . $templatePath . ' （本代码只在开发者模式下显示）-->' . "\n" . $content;
            });
        }
        return $this->app->view->fetch($template, $vars);
    }

    protected function display($template = '', $vars = [])
    {
        return $this->app->view->display($template, $vars);
    }

    /**
     * 重写验证规则
     * @param array $data
     * @param array|string $validate
     * @param array $message
     * @param bool $batch
     * @return array|bool|string|true
     */
    protected function validater(array $data, $validate, array $message = [], bool $batch = false)
    {
        try {
            parent::validate($data, $validate, $message, $batch);
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
        return true;
    }

    protected function transformArray($input) {
        $output = [];

        foreach ($input as $key => $value) {
            // 使用正则表达式匹配类似 ceshi[0] 这样的键
            if (preg_match('/^(.+)\[(\d+)\]$/', $key, $matches)) {
                // $matches[1] 是数组名称（例如 'ceshi'）
                // $matches[2] 是索引（例如 '0' 或 '1'）
                $arrayName = $matches[1];
                $index = intval($matches[2]);

                // 如果目标数组不存在，则初始化它
                if (!isset($output[$arrayName])) {
                    $output[$arrayName] = [];
                }

                // 将值添加到对应的数组中
                $output[$arrayName][$index] = $value;
            } else {
                // 对于不符合模式的键，直接复制到输出数组中
                $output[$key] = $value;
            }
        }

        // 移除数组中的空隙（如果有的话），确保索引连续
        foreach ($output as $key => &$subArray) {
            if (is_array($subArray)) {
                $subArray = array_values($subArray);
            }
        }

        return $output;
    }

    /**
     * 构建请求参数
     * @param array $excludeFields 忽略构建搜索的字段
     * @return array
     */
    protected function buildTableParames($excludeFields = [])
    {
        $get = $this->request->get('', null, null);
        $page = isset($get['page']) && !empty($get['page']) ? $get['page'] : 1;
        // 排序字段只放行本模型表的真实字段：sort_by 会原样进 ORDER BY，
        // 字段名合法但不存在时查询直接报错（列表页 500），手工改地址栏就能触发
        if(!empty($get['sort_by']) && !empty($get['sort_order']) && $this->isSortableField($get['sort_by'])){
            $sort = [
                $get['sort_by'] => $get['sort_order'],
            ];
        }else{
            $sort = $this->sort?:[];
        }
        $limit = isset($get['limit']) && !empty($get['limit']) ? $get['limit'] : 15;
        $limit=min($limit,1000);
        $filters = isset($get['filter']) && !empty($get['filter']) ? $get['filter'] : '{}';
        $ops = isset($get['op']) && !empty($get['op']) ? $get['op'] : '{}';
        // json转数组
        $filters = json_decode($filters, true);
        $ops = json_decode($ops, true);
        $where = [];
        $excludes = [];
        $filters=$this->transformArray($filters);


        // 判断是否关联查询
        $tableName = \tools\Hs::humpToLine(lcfirst($this->model->getName()));

        foreach ($filters as $key => $val) {
            if (in_array($key, $excludeFields)) {
                $excludes[$key] = $val;
                continue;
            }
            if(is_array($val)){
                if(isset($val[0])){
                    $where[] = [$key, '>=', $val[0]];
                }
                if(isset($val[1])){
                    $where[] = [$key, '<=', $val[1]];
                }
                continue;

            }
            $op = isset($ops[$key]) && !empty($ops[$key]) ? $ops[$key] : '%*%';
            if ($this->relationSearch && count(explode('.', $key)) == 1) {
                $key = "{$tableName}.{$key}";
            }
            /* if ($this->relationSearch && count(explode('.',  $this->sort_by )) == 2) {
                 $this->sort_by  = \tools\Hs::humpToLine(lcfirst($this->sort_by));
             }*/
            if ($this->relationSearch && count(explode('.',  $key )) == 2) {
                $key  = \tools\Hs::humpToLine(lcfirst($key));
            }

            switch (strtolower($op)) {
                case '=':
                    $where[] = [$key, '=', $val];
                    break;
                case 'in':
                    $where[] = [$key, 'in', $val];
                    break;
                case '%*%':
                    $where[] = [$key, 'LIKE', "%{$val}%"];
                    break;
                case '*%':
                    $where[] = [$key, 'LIKE', "{$val}%"];
                    break;
                case '%*':
                    $where[] = [$key, 'LIKE', "%{$val}"];
                    break;
                case 'range':
                    [$beginTime, $endTime] = explode(' - ', $val);
                    $where[] = [$key, '>=', strtotime($beginTime)];
                    $where[] = [$key, '<=', strtotime($endTime)];
                    break;
                default:
                    $where[] = [$key, $op, "%{$val}"];
            }
        }
        return [(int)$page, (int)$limit, $where, $sort, $excludes];
    }

    /**
     * 排序字段是否可放行
     *
     * 前端 sort_by 会原样进 ORDER BY：字段名合法但不存在时查询直接报错（列表页 500），
     * 手工改地址栏就能触发。这里只放行本模型表的真实字段；联表排序由各控制器
     * 自己声明 $sort 完成，不接受前端任意字段。
     *
     * @param mixed $field
     * @return bool
     */
    protected function isSortableField($field)
    {
        if (!is_string($field) || !preg_match('/^\w+$/', $field)) {
            return false;
        }
        if (!$this->model instanceof \think\Model) {
            return false;
        }

        try {
            return in_array($field, $this->model->getTableFields(), true);
        } catch (\Throwable $e) {
            // 取不到表结构（视图、多表名）时宁可回落默认排序，不让请求炸掉
            return false;
        }
    }


    /**
     * 构建请求参数（scope数据权限，pr_user字段 + sort_by/sort_order）
     * @param array $excludeFields 忽略构建搜索的字段
     * @return array
     */

    /**
     * 下拉选择列表
     * @return \think\response\Json
     */
    protected function selectList()
    {
        // 字段名会原样进入 SELECT：think-orm 对含 ( ' " < 的字段串走 fieldRaw() 直接拼接，
        // 等于把请求参数当语句执行。这里只放行字段名允许的字符（字母数字下划线、点、星号、
        // 逗号、空格），挡住注入入口；正常的下拉框写法「id,name」不受影响。
        $fields = input('selectFields');
        $fields = is_array($fields) ? implode(',', $fields) : (string) $fields;
        if ($fields === '' || strlen($fields) > 500 || !preg_match('/^[\w,\.\*\x20]+$/', $fields)) {
            $this->error('非法的字段参数');
        }
        $data = $this->model
            ->where($this->selectWhere)
            ->field($fields)
            ->select();
        $this->success(fy('Get successful'),null ,$data);
    }



    /**
     * 严格校验接口是否为POST请求
     */
    protected function checkPostRequest(){
        if (!$this->request->isPost()) {
            $this->error("当前请求不合法！");
        }
    }

    protected function param_to_str($params){
        foreach ($params as $k => $v) {
            //数组的字段处理成字符串,主要处理是自定义字段多选的值
            if (!empty($v) && is_array($v)) $params[$k] = implode(',', $v);
        }
        return $params;
    }











}
