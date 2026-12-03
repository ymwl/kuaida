<?php
/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 2021/5/1 0001
 * Time: 17:45
 */
namespace app\admin\model\publicuse;

/**
 * 公共工具方法集。
 * 2026-11-18：已删除 MyCurd 旧生成器的配套死方法（getMessage / getParameter / getModelAndField /
 * getModeToArray / objctToModelAndField / FieldGetLianJie / getPidMenuList / buildPidMenu /
 * deleteDir / Auth / exportObjctToModelAndField / getOption）——它们全仓零调用，且依赖 system_model
 * 不存在的 databases 列；其中 Auth() 会递归删除项目根目录，属危险代码。原文件备份于
 * runtime/backup/PublicUse_20261118.php。现存方法均有调用方：getConfigDir（模型管理表单分目录）/
 * Conversion（模型、字段表单数据转换）/ UnderlineToHump（页面生成器与字段渲染器）。
 * getApp / getdir 已于同日删除——它们只服务 add/edit 里早已注释掉的「所属应用」下拉，
 * 而 app 下已没有任何 install/config.json，返回必为空数组。
 */
class PublicUse
{
    /**获取
     * @param string $class
     * @return mixed|string
     */
    public static function getConfigDir($class=''){
//        $os = DIR
        $array = explode('\\',$class);
        $newdata = [];
        if(isset($array[count($array)-1])){
            $newdata['class'] = $array[count($array)-1];
        }else{
            $newdata['class'] = '';
        }
        if(isset($array[count($array)-2])){
            $newdata['model'] = $array[count($array)-2];
        }else{
            $newdata['model'] = '';
        }
        return $newdata;
    }

    /**转化字段
     * @param array $data
     * @param null $field
     * @return array
     */
    public static function Conversion($data=[],$field=null){
        if(empty($field)){
            return $data;
        }
//        return $field['shijian'];
        foreach ($field as $key=>$value){
            if($value['edit']!=1){
                continue;
            }
            if($value['formtype']=='switch'){
                if(isset($data[$key])){
                    $data[$key] = 1;
                }else{
                    $data[$key] = 0;
                }
            }elseif ($value['formtype']=='checkbox'){
                if(isset($data[$key])){
                    $str = '';
                    foreach ($data[$key] as $k=>$va){
                        $str .= $k.',';
                    }
                    $str = trim($str,',');
                    $data[$key] = $str;
                }else{
                    $data[$key] = '';
                }
            }elseif ($value['formtype']=='lcheckbox'){
                if(isset($data[$key])){
                    $str = '';
                    foreach ($data[$key] as $k=>$va){
                        $str .= $va.',';
                    }
                    $str = trim($str,',');
                    $data[$key] = $str;
                }else{
                    $data[$key] = '';
                }
            }elseif ($value['formtype']=='datetime'){
//                $data[$key] = strtotime($data[$key]);
                if($value['type']=='int'){
                    if(isset($data[$key])&&$data[$key]){
                        $data[$key] = strtotime($data[$key]);
                    }
                }
                if(empty($data[$key])){
                    $data[$key] = null;
                }
            }elseif ($value['formtype']=='date'||$value['formtype']=='time'){
                if(empty($data[$key])){
                    $data[$key] = null;
                }
            }elseif ($value['formtype']=='editor'){
                if(isset($data[$key])&&$data[$key]){
                    $data[$key] = htmlspecialchars_decode($data[$key]);
                }
            }elseif ($value['formtype']=='json'){
                if(isset($data[$key])&&isset($data[$key])&&$data[$key]['key']&&is_array($data[$key]['key'])){
//                    dump($data[$key]);die();
                    $new_key = [];
                    foreach ($data[$key]['key'] as $ke=>$va){
                        $new_key[] = [
                            'key'=>$va,
                            'value'=>$data[$key]['value'][$ke]??''
                        ];
                    }
                    $data[$key] = $new_key;
                }
            }
        }
        return $data;
    }

    /**下划线转化驼峰
     * @param string $str
     * @return string
     */
    public static function UnderlineToHump($str=''){
        if(empty($str)){
            return '';
        }
        $array = explode('_',$str);
        $newstr = '';
        foreach ($array as $key=>$value){
            if($value){
                if($key==0){
                    $newstr .= $value;
                }else{
                    $newstr .= ucfirst($value);
                }
            }
        }
        return $newstr;
    }

}