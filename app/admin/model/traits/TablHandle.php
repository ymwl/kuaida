<?php
/**
 * Created by PhpStorm.
 * User: Administrator
 * Date: 2021-04-28
 * Time: 21:42
 */
namespace app\admin\model\traits;
use app\admin\model\publicuse\PublicUse;
use think\facade\Db;

class TablHandle
{
    /**字段注释里 [...] 段允许写进字段登记的键
     * 历史注释用的是旧列名（show，现行列名是 list），也常随手多写 status、describe 这类
     * 不在提交清单内的键；它们一旦进了 insert/update 就抛「fields not exists」，整张表的
     * 同步随之中断（新建表、表更新都是这个下场），所以在此统一改名 + 过滤，表里不认识的直接丢弃
     * @var array
     */
    protected static $commentKeyMap = [
        'show' => 'list',
    ];

    /**与 updatetable() 的提交清单保持一致：只放注释解析得出来、且系统字段表真有的列
     * join_table/foreign_key 属于联表配置（联动下拉框取值的来源表与显示列），手工建表时直接
     * 在注释里写 [join_table:ymwl_customer] 就能点“表更新”自动登记，必须认
     * @var array
     */
    protected static $commentKeyAllow = [
        'name','type','field_length','formtype','option','list','edit','search','total','export',
        'sort','width','default','is_null','is_key','join_table','foreign_key',
    ];

    /**过滤注释解析出的键，只留登记表认识的列
     * @param array $newdata
     * @return array
     */
    protected static function CommentKeyFilter(array $newdata){
        $data = [];
        foreach ($newdata as $key => $value){
            $key = strtolower((string)$key);
            $key = isset(self::$commentKeyMap[$key])?self::$commentKeyMap[$key]:$key;
            if(in_array($key,self::$commentKeyAllow,true)){
                $data[$key] = $value;
            }
        }
        return $data;
    }

    /**处理表字段
     * @param array $data
     * @param string $table
     * @return array
     */
    public static function CommentToTabl(array $data,string $table=''){
//        echo '<pre>';
//        print_r($data);
//        exit;
        foreach ($data as $key=>$value){
            if(isset($value['Comment'])){
                $newdata = self::CommentKeyFilter(self::CommentConversionField($value['Comment']));
            }elseif (isset($value['comment'])){
                $newdata = self::CommentKeyFilter(self::CommentConversionField($value['comment']));
            }
            if(isset($value['Type'])){
                $newdata = array_merge($newdata,self::TypeToField($value['Type']));
            }elseif (isset($value['type'])){
                $newdata = array_merge($newdata,self::TypeToField($value['type']));
            }
            if(isset($value['Field'])){
                $newdata['field'] = $value['Field'];
            }elseif (isset($value['field'])){
                $newdata['field'] = $value['field'];
            }
            if(isset($value['Null'])){
                $newdata['is_null'] = $value['Null']=='YES'?1:0;
            }else{
                $newdata['is_null'] = $value['null']==0;
            }
//            $newdata['field'] = $value['Field'];
            $newdata['table'] = $table;
            $data[$key] = $newdata;
        }
        return $data;
    }

    /**更新单表
     * @param $dan_table
     * @throws \think\db\exception\DbException  updatetable($table,$prefix,$database)
     */
    public static function updatetable( $table,$prefix='',$database=''){

        $fullTable = $prefix . $table;
        // 表名将拼接进原生 SQL（INFORMATION_SCHEMA 查询、show full fields），必须为合法标识符
        if (!is_db_identifier($fullTable)) {
            return false;
        }
//            没有前缀的表

        // 必须限定 TABLE_SCHEMA：同实例其他库有同名表时会拿到别库的主键列；按列序排序保证联合主键取第一列结果稳定
        $zhujian = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_KEY='PRI' ORDER BY ORDINAL_POSITION";
        $zhujian = Db::query($zhujian,[$database ?: getDataBaseConfig('database'),$fullTable]);
        $zhujian = $zhujian[0]['COLUMN_NAME']??'';
        $models = Db::name('system_model')
            ->where('table',$table)
            ->findOrEmpty();
//                获取当前更新表信息
        $sql="select TABLE_NAME  AS 'table',TABLE_COMMENT as 'name',engine as 'engine' from information_schema.tables where table_schema=? AND TABLE_NAME =?";
        $value =Db::query($sql,[$database,$fullTable]);
        $value=$value[0];


        if(empty($models)){
            $newsql = 'show full fields from '.$fullTable;
            $newarray = Db::query($newsql);
            $newarray = TablHandle::CommentToTabl($newarray,$table);
            $field_array = array_column($newarray,'field');
            // 只清掉数据库里已不存在的列的登记；现存列保留原记录，字段管理里手工配的验证规则/栅格/描述不再被冲掉
            self::dropMissingFields($table,$field_array);

            foreach ($newarray as $key=>$va){
                if($va['field']=='create_time'||$va['field']=='update_time'||$va['field']=='status'){
                    if($va['field']=='status'||$va['field']=='create_time'||$va['field']=='id'){
                        $va['list'] = 1;
                        if($va['field']=='status'){
                            $va['edit'] = 1;
                        }
                    }
                    if($va['field']=='create_time'||$va['field']=='update_time'){
                        $va['width'] = 200;
                    }
                }
                if($va['field']=='id'){
                    $va['list'] = 1;
                    $va['is_key'] = 1;
                    $va['width'] = 80;
                }
                if($va['field']==$zhujian){
                    $va['is_key'] = 1;
                }
                if($va['field']=='status'){
                    $va['default'] = 1;
                }
                $field = Db::name('system_field')
                    ->where('table',$table)
                    ->where('field',$va['field'])
                    ->findOrEmpty();

                if(empty($field)){
                    // 注释里没声明控件类型时，新登记的行落单行文本（库默认是空串，字段管理下拉会是空白）
                    if(!isset($va['formtype'])||$va['formtype']===''){
                        $va['formtype'] = 'input';
                    }
                    // 排序按这一列在数据库里的先后位置落库：读取端（字段管理页、动态表单与列表列）
                    // 一律按 sort ASC, id ASC 正序取，首列 id 自然排在最前，status/create_time/update_time/
                    // delete_time 建表时就在末尾自然排到最后，不再给具体列名写死排序值。
                    // 列注释里显式带了 sort 的（在字段管理里手工调过序）保持原值不覆盖。
                    if(empty($va['sort'])){
                        $va['sort'] = $key + 1;
                    }
                    $va['create_time'] = time();
                    $va['update_time'] = time();
                    $ids = Db::name('system_field')
                        ->insertGetId($va);
                }else{
                    $va['update_time'] = time();
                    Db::name('system_field')
                        ->where('id',$field['id'])
                        ->update($va);
                }
                $newarray[$key] = $va;
            }
            $model = [
                'name'=>$value['name'],
                'table'=>$table,
                'engine'=>$value['engine'],
                'tabletype'=>'ordinary',
                'is_page'=>1,
                'create_time'=>time(),
                'update_time'=>time(),
                'status'=>1,
            ];
            $bo = Db::name('system_model')
                ->insert($model);
            $value['model'] = $newarray;
        }else{
            $newarray=[];
            $newarray['engine'] = $value['engine'];
            $newarray['name'] = $value['name'];
            $newarray['update_time'] = time();
            Db::name('system_model')
                ->where('id',$models['id'])
                ->update($newarray);
            $newsql = 'show full fields from '.$fullTable;
            $newarray = Db::query($newsql);
            $newarray = TablHandle::CommentToTabl($newarray,$table);
            $field_array = array_column($newarray,'field');
            // 同上：按列名做差集删除，不再整表清空重建
            self::dropMissingFields($table,$field_array);
            foreach ($newarray as $key=>$va){
                $field = Db::name('system_field')
                    ->where('table',$table)
                    ->where('field',$va['field'])
                    ->findOrEmpty();

                if(empty($field)){
                    // 同上：未声明控件类型时新登记落单行文本，已登记的列不提交控件类型
                    if(!isset($va['formtype'])||$va['formtype']===''){
                        $va['formtype'] = 'input';
                    }
                    if($va['field']==$zhujian){
                        $va['is_key'] = 1;
                    }
                    if($va['field']=='id'){
                        $va['list'] = 1;
                        $va['is_key'] = 1;
                    }
                    if($va['field']=='create_time'||$va['field']=='status'){
                        $va['list'] = 1;
                    }
                    if($va['field']=='status'){
                        $va['edit'] = 1;
                        $va['default'] = 1;
                    }
                    // 同上：新登记的列按数据库里的先后位置落 sort，注释里带了 sort 的不覆盖
                    if(empty($va['sort'])){
                        $va['sort'] = $key + 1;
                    }
                    $va['create_time'] = time();
                    $va['update_time'] = time();
                    Db::name('system_field')
                        ->insert($va);
                }else{
                    if($va['field']==$zhujian){
                        $va['is_key'] = 1;
                    }
                    if($va['field']=='id'){
                        $va['list'] = 1;
                    }
                    $va['update_time'] = time();
                    Db::name('system_field')
                        ->where('id',$field['id'])
                        ->update($va);
                }
                $newarray[$key] = $va;
            }
            $value['model'] = $newarray;
        }


        return true;
    }
    /**只删「数据库里已不存在的列」的字段登记
     * 旧写法是登记条数或列名集合与实际列不一致就把整表登记清空重建，等于把字段管理里手工配的
     * 验证规则、栅格布局、描述、「系统字段不可删」标记一并冲掉。现存列的记录保留，后续逐列
     * update 只提交由列类型与字段注释解析出的属性，未提交的列原样不动。
     * @param string $table 不含前缀的表名
     * @param array $field_array 数据库当前实际列名
     * @return int 被删除的登记条数
     */
    protected static function dropMissingFields(string $table,array $field_array): int
    {
        if(empty($field_array)){
            // 实际列清单为空（多为表已不存在或查询异常），此时删登记等于整表丢失，直接跳过
            return 0;
        }
        $exists = Db::name('system_field')
            ->where('table',$table)
            ->column('field');
        $missing = array_values(array_diff($exists,$field_array));
        if(empty($missing)){
            return 0;
        }
        return Db::name('system_field')
            ->where('table',$table)
            ->where('field','in',$missing)
            ->delete();
    }

    /**将type转化成字段
     * @param string $type
     * @return mixed
     */
    protected static function TypeToField(string $type=''){
        $type_start = mb_stripos($type,'(');
        $type_end = mb_stripos($type,')');
//        $newtype = '';
        $length = '';
        if(($type_start!==false)&&($type_end!==false)){
            $length = mb_substr($type,$type_start+1,($type_end-$type_start-1));
            $newtype = mb_substr($type,0,$type_start);
        }else{
            $newtype = $type;
        }
        $newdata['field_length'] = $length;
        $newdata['type'] = $newtype;
        return $newdata;
    }

    /**comment转化成表字段
     * @param string $comment
     * @param string $filed
     * @return mixed
     */
    protected static function CommentConversionField(string $comment='',$filed = ''){
        if(empty($comment)){
            // 注释为空就是「没表态」：控件类型、选项、开关一概不进登记数据，
            // 新登记时由插入分支补默认（控件按单行文本），已登记的列在「表更新」时保持原值
            if($filed=='id'){
                $newdata['name'] = 'ID';
            }else{
                $newdata['name'] = '';
            }
            return $newdata;
        }
        $newcomment_min = 0;
        $newdata = [];
        //处理表单类型（注释里没写 {控件} 就不提交控件类型，插入时另补默认，
        // 否则字段管理里改成下拉框、多行文本的字段会被一次表更新刷回单行文本）
        $type_start = mb_stripos($comment,'{');
        $type_end = mb_stripos($comment,'}');
        if(($type_start!==false)&&($type_end!==false)){
            if($newcomment_min==0){
                $newcomment_min = $type_start;
            }
            $str = mb_substr($comment,$type_start+1,($type_end-$type_start-1));
            $newdata['formtype'] = $str;
        }

        //处理选项
        $option_start = mb_stripos($comment,'(');
        $option_end = mb_stripos($comment,')');
        if(($option_start!==false)&&($option_end!==false)){
            if($newcomment_min==0){
                $newcomment_min = $option_start;
            }else{
                $newcomment_min = $newcomment_min<$option_start?$newcomment_min:$option_start;
            }
            $option = mb_substr($comment,$option_start+1,($option_end-$option_start-1));
            $array = explode(',',$option);
            $option = '';
            foreach ($array as $value){
                if($value){
                    $option_array = explode(':',$value);
                    if(count($option_array)==1){
                        if(!empty($option_array[0])){
                            $option .= $option_array[0].':'.$option_array[0].',';
                        }

                    }elseif(count($option_array)==2){
                        $option .= $option_array[0].':'.$option_array[1].',';
                    }
                }
            }
            $newdata['option'] = $option;
        }
        //处理
        $s_start = mb_stripos($comment,'[');
        $s_end = mb_stripos($comment,']');
        if(($s_start!==false)&&($s_end!==false)){
            if($newcomment_min==0){
                $newcomment_min = $s_start;
            }else{
                $newcomment_min = $newcomment_min<$s_start?$newcomment_min:$s_start;
            }
            $newstr = mb_substr($comment,$s_start+1,($s_end-$s_start-1));
            $newstr_array = explode(',',$newstr);
            foreach ($newstr_array as $value){
                if(!empty($value)){
                    $value_array = explode(':',$value);
                    // 只写键名不写值（如 [list]）按开启处理，直接取下标 1 会得到 null，写库会报非空列错误
                    $newdata[$value_array[0]] = isset($value_array[1])?$value_array[1]:1;
                }
            }
        }
        // 列表/编辑/搜索/合计/导出开关：只把注释里真正写了的键放进登记数据。
        // 注释没写的开关不再补 0，否则「表更新」会把字段管理里手工打开的开关刷回 0；
        // 新登记时这些键缺席，由 system_field 的列默认值兜底（均为 0）。
//        echo $newcomment_min;exit;
        if($newcomment_min==0){
            $newdata['name'] = $comment;
        }else{
            $newdata['name'] = mb_substr($comment,0,$newcomment_min);
        }
        return $newdata;
    }

    /**获取当前名
     * @param $name
     * @return array
     */
    public static function getClassName($name){
        $array = explode('\\',$name);
        return $array;
    }

    /**将option的str转化成数组
     * @param string $str
     * @return array
     */
    public static function strToArray(string $str = ''){
        $newdata = [];
        $array = explode(',',$str);
        $num = 0;
        foreach ($array as $value){
            if($value){
                $newarray = explode(':',$value);
                if(count($newarray)==1){
                    if($newarray[0]){
                        $newdata[$newarray[0]] = [
                            'name'=>$newarray[0],
                            'num'=>$num
                        ];
                        $num++;
                    }
                }elseif (count($newarray)==2){
                    $newdata[$newarray[0]] = [
                        'name'=>$newarray[1],
                        'num'=>$num
                    ];
                    $num++;
                }
            }
        }
        return $newdata;
    }

    /**option转array
     * @param string $str
     * @return array
     */
    public static function optionToArray(string $str = ''){
        $newdata = [];
        $array = explode(',',$str);
        $num = 0;
        foreach ($array as $value){
            if($value){
                $newarray = explode(':',$value);
                if(count($newarray)==1){
                    if($newarray[0]){
                        $newdata[$newarray[0]] = $newarray[0];
                        $num++;
                    }
                }elseif (count($newarray)==2){
                    $newdata[$newarray[0]] = $newarray[1];
                    $num++;
                }
            }
        }
        return $newdata;
    }

    /**将table字段转化成字符串
     * @param string $table_name
     * @param string $table_id
     * @return string
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function TableToFile($table_name='',$table_id=''){
        if(empty($table_name)&&empty($table_id)){
            return '';
        }
        if(isset($table_name)&&$table_name){
            $data = Db::name('system_model')
                ->where('table',$table_name)
                ->field('name,table,engine,tabletype,prefix,is_page')
                ->find();
        }
        if(isset($table_id)&&$table_id){
            $data = Db::name('system_model')
                ->where('id',$table_id)
                ->field('name,table,engine,tabletype,prefix,is_page')
                ->find();
        }
        if(empty($data)){
            return '';
        }
        $field = Db::name('system_field')
            ->where('table',$data['table'])
            ->field('name,field,type,field_length,is_null,formtype,table,list,edit,search,total,export,sort,option,join_table')
            ->select()->toArray();
        $newfield = [];
        foreach ($field as $key=>$value){
            if(isset($value['option'])&&$value['option']){
                $option = self::optionToArray($value['option']);
            }else{
                $option = [];
            }
            $value['option'] = $option;
            $newfield[$value['field']] = $value;
        }
        $data['field'] = $newfield;
        return json_encode($data,JSON_UNESCAPED_UNICODE);
    }

    /**获取转化字段类型
     * @param array $field
     * @return array
     */
    public static function conversionField($field=[]){
        foreach ($field as $key=>$value){
            if(in_array($value['formtype'],['lselect','lradio','lcheckbox'])){
                if(isset($value['table'])&&$value['table']){
                    $shuju = Db::name($value['join_table'])
                        ->where('status',1)
                        ->select()->toArray();
                    $value['option'] = $shuju;
                    if(!(isset($value['foreign_key'])&&$value['foreign_key'])){
                        $value['foreign_key'] = 'name';
                    }
                }else{
                    $value['option'] = [];
                }
            }
            $field[$key] = $value;
        }
        return $field;
    }

    /**按注释写法拼列注释：只写能反向解析回登记的键
     * 写进去的键必须是 CommentKeyFilter() 认识的（list/edit/search/total/export/sort/default/
     * join_table/foreign_key），status/describe 这些各自有自己的列但属于内部记录或长文本，写进注释既解析不回来、又白白拉长注释。
     * 另一层意义：开关类键只在开启时写入，没写的就代表「没表态」，表更新不会把它刷回去。
     * @param array $data 字段配置
     * @return string
     */
    protected static function buildColumnComment(array $data){
        $comment = (string)($data['name'] ?? '');
        if(!empty($data['formtype'])){
            $comment .= '{'.$data['formtype'].'}';
        }
        if(!empty($data['option'])){
            $comment .= '('.$data['option'].')';
        }
        $bracket = '';
        foreach (['list','edit','search','total','export','sort'] as $key){
            if(isset($data[$key])&&$data[$key]!==''&&$data[$key]!==0&&$data[$key]!=='0'){
                $bracket .= $key.':'.$data[$key].',';
            }
        }
        // 联表配置只在真的选了链接表时写：字段表单给 foreign_key 预置了默认值 name，
        // 不加这层判断，普通文本字段也会被描上 foreign_key:name，又是白白拉长注释
        if(!empty($data['join_table'])){
            $bracket .= 'join_table:'.$data['join_table'].',';
            if(!empty($data['foreign_key'])){
                $bracket .= 'foreign_key:'.$data['foreign_key'].',';
            }
        }
        if(isset($data['default'])&&$data['default']!==''&&$data['default']!==0&&$data['default']!=='0'){
            $bracket .= 'default:'.$data['default'].',';
        }
        if($bracket!==''){
            $comment .= '['.rtrim($bracket,',').']';
        }
        return $comment;
    }

    /**更新字段
     * @param array $data
     * @return bool
     */
    public static function UpdateField(array  $originaldata=[],array $newdata=[]){
        $table = getDataBaseConfig('prefix').$originaldata['table'];
        // 表名/字段名将拼接进 ALTER TABLE 原生 SQL，必须为合法标识符
        assert_db_identifier($table, '数据表名');
        $field = $originaldata['field'];
        $newfield = $newdata['field'];
        assert_db_identifier($field, '原字段名');
        assert_db_identifier($newfield, '新字段名');

        if($field==$newfield){
            $sql = "alter table `$table` modify column `$field` ";
        }else{
            $sql = "alter table `$table` change `$field` `$newfield` ";
        }

        $type = '';
        if(isset($newdata['type']) && $newdata['type']){
            if(isset($newdata['field_length']) && $newdata['field_length']  && !in_array($newdata['type'],['mediumtext','tinytext','text','longtext'])){
                $type = $newdata['type']."(".$newdata['field_length'].") ";
            }else{
                if($newdata['formtype']=='datetime' || $newdata['formtype']=='month' || $newdata['formtype']=='date'){
                    $type = "BIGINT(20) ";
                }elseif ($newdata['type']=='time'){
                    $type = $newdata['type']." ";
                }else{
                    $type = $newdata['type']." ";
                }
            }
        }
        $sql .= $type;
        $default = '';

        if(strpos($newdata['type'],'text')!==false){
//            $da = $data['default'];
//            $default .= "DEFAULT NULL ";
//            return 1;
        }elseif (in_array($newdata['type'],['varchar'])){
//            return 2;
            $default .= "DEFAULT ";
            $default .= ($newdata['default']??null)?("'".escape_sql_string($newdata['default'])."' "):"'' ";
        }elseif ((strpos($newdata['type'],'int')!==false)||in_array($newdata['type'],['float'])){
            if(isset($newdata['default'])&&$newdata['default']){
//                return 3;
                $default .= "DEFAULT ".$newdata['default']." ";
            }else{
//                return 4;
                $default .= "DEFAULT 0 ";
            }
        }elseif ($newdata['formtype']=='datetime' || $newdata['formtype']=='month' || $newdata['formtype']=='date'){
            $default .= "DEFAULT NULL ";
        }elseif ($newdata['type']=='time'){
            $default .= "DEFAULT NULL ";
        }else{
            $da = $newdata['default'];
            $default .= "DEFAULT '".escape_sql_string($da)."' ";
        }

        $sql .= $default;
        $comment = self::buildColumnComment($newdata);
//        return $comment;
//        echo $comment;exit;
        $sql .= "COMMENT '".escape_sql_string($comment)."'";

        try{
            Db::execute($sql);
        }catch (\Exception $e){
            throw new \Exception($e->getMessage(), 0);
        }
        return true;
    }

    /**添加字段
     * @param array $data
     * @return bool
     */
    public static function AddField(array $data=[]){
        $table = $data['table'];
        $table = getDataBaseConfig('prefix').$table;
        $field = $data['field'];
        // 表名/字段名将拼接进 ALTER TABLE 原生 SQL，必须为合法标识符
        assert_db_identifier($table, '数据表名');
        assert_db_identifier($field, '字段名');
        $sql = "ALTER TABLE `$table` ADD COLUMN `$field` ";
        $type = '';
        if(isset($data['type'])&&$data['type']){

            if(isset($data['field_length'])&&$data['field_length'] && !in_array($data['type'],['mediumtext','tinytext','text','longtext'])){
                $type = $data['type']."(".$data['field_length'].") ";
            }else{
                if($data['formtype']=='datetime' || $data['formtype']=='month' || $data['formtype']=='date'){
                    $type = "BIGINT(20) ";
                }elseif ($data['type']=='time'){
                    $type = $data['type']." ";
                }else{
                    $type = $data['type']." ";
                }
            }
        }
        $sql .= $type;
        $default = '';

        if(strpos($data['type'],'text')!==false){
//            $da = $data['default'];
//            $default .= "DEFAULT NULL ";
//            return 1;
        }elseif (in_array($data['type'],['varchar'])){
//            return 2;
            $default .= "DEFAULT ";
            $default .= ($data['default']??null)?("'".escape_sql_string($data['default'])."' "):"'' ";
        }elseif ((strpos($data['type'],'int')!==false)||in_array($data['type'],['float'])){
            if(isset($data['default'])&&$data['default']){
//                return 3;
                $default .= "DEFAULT ".$data['default']." ";
            }else{
//                return 4;
                $default .= "DEFAULT 0 ";
            }
        }elseif ($data['formtype']=='datetime' || $data['formtype']=='month' || $data['formtype']=='date'){
            $default .= "DEFAULT NULL ";
        }elseif ($data['type']=='time'){
            $default .= "DEFAULT NULL ";
        }else{
            $da = $data['default'];
            $default .= "DEFAULT '".escape_sql_string($da)."' ";
        }
//        return $default;
        $sql .= $default;
        $comment = self::buildColumnComment($data);
        $sql .= "COMMENT '".escape_sql_string($comment)."'";
        try{
            Db::execute($sql);
        }catch (\Exception $e){

            throw new \Exception($e->getMessage(),0);
        }catch (\Throwable $e)
        {
            throw new \Exception($e->getMessage(),0);
        }

        return true;
    }

    /**删除字段
     * @param array $data
     * @return bool
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public static function DeleteField($data){
        foreach ($data as $value){
            $table = getDataBaseConfig('prefix').$value['table'];
            $field = $value['field'];
            // 表名/字段名将拼接进 ALTER TABLE 原生 SQL，必须为合法标识符
            assert_db_identifier($table, '数据表名');
            assert_db_identifier($field, '字段名');
            $sql = "ALTER TABLE `$table` DROP COLUMN `$field`";
            try{
                Db::execute($sql);
            }catch (\Exception $e){
                $msg=$e->getMessage();
                if (preg_match("#check that column/key exists#is", $msg, $matches)) {
                    return true;
                }
                throw new \Exception($msg, 0);
            }
        }
        return true;
    }

}
