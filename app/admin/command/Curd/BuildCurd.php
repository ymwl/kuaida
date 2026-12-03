<?php



namespace app\admin\command\Curd;

use app\admin\command\Curd\exceptions\TableException;
use think\exception\FileException;
use think\facade\Db;

/**
 * 快速构建系统CURD
 * Class BuildCurd

 */
class BuildCurd
{

    /**
     * 当前目录
     * @var string
     */
    protected $dir;

    /**
     * 应用目录
     * @var string
     */
    protected $rootDir;

    /**
     * 分隔符
     * @var string
     */
    protected $DS = DIRECTORY_SEPARATOR;

    /**
     * 数据库名
     * @var string
     */
    protected $dbName;

    /**
     *  表前缀
     * @var string
     */
    protected $tablePrefix = 'ymwl_';

    /**
     * 主表
     * @var string
     */
    protected $table;

    /**
     * 表注释名
     * @var string
     */
    public $tableComment;

    /**
     * 主表列信息
     * @var array
     */
    protected $tableColumns;

    /**
     * 数据列表可见字段
     * @var string
     */
    protected $fields;

    /**
     * 是否软删除模式
     * @var bool
     */
    protected $delete = false;

    /**
     * 是否强制覆盖
     * @var bool
     */
    protected $force = false;

    /**
     * 关联模型
     * @var array
     */
    protected $relationArray = [];

    /**
     * 控制器对应的URL
     * @var string
     */
    public $controllerUrl;

    /**
     * 生成的控制器名
     * @var string
     */
    protected $controllerFilename;


    /**
     * 控制器命名
     * @var string
     */
    protected $controllerName;

    /**
     * 控制器命名空间
     * @var string
     */
    protected $controllerNamespace;

    /**
     * 视图名
     * @var string
     */
    protected $viewFilename;

    /**
     * js文件名
     * @var string
     */
    protected $jsFilename;

    /**
     * 生成的模型文件名
     * @var string
     */
    protected $modelFilename;

    /**
     * 主表模型命名
     * @var string
     */
    protected $modelName;

    /**
     * 复选框字段后缀
     * @var array
     */
    protected $checkboxFieldSuffix = [];

    /**
     * 单选框字段后缀
     * @var array
     */
    protected $radioFieldSuffix = [];

    /**
     * 单图片字段后缀
     * @var array
     */
    protected $imageFieldSuffix = ['image', 'logo', 'photo', 'icon'];

    /**
     * 多图片字段后缀
     * @var array
     */
    protected $imagesFieldSuffix = ['images', 'photos', 'icons'];

    /**
     * 单文件字段后缀
     * @var array
     */
    protected $fileFieldSuffix = ['file'];

    /**
     * 多文件字段后缀
     * @var array
     */
    protected $filesFieldSuffix = ['files'];

    /**
     * 时间字段后缀
     * @var array
     */
    protected $dateFieldSuffix = ['time', 'date'];

    /**
     * 开关组件字段
     * @var array
     */
    protected $switchFields = ['status'];

    /**
     * 下拉选择字段
     * @var array
     */
    protected $selectFileds = [];

    /**
     * 富文本字段
     * @var array
     */
    protected $editorFields = [];

    /**
     * 排序字段
     * @var array
     */
    protected $sortFields = [];

    /**
     * 忽略字段
     * @var array
     */
    protected $ignoreFields = ['update_time', 'delete_time'];

    /**
     * 外键字段
     * @var array
     */
    protected $foreignKeyFields = [];

    /**
     * 相关生成文件
     * @var array
     */
    protected $fileList = [];

    /**
     * 表单类型
     * @var array
     */
    protected $formTypeArray = ['text', 'image', 'images', 'file', 'files', 'select', 'switch', 'date', 'editor', 'textarea', 'checkbox', 'radio'];

    /**
     * 识别出的外键字段：字段名 => 关联配置（table/pk/display/source/cols/label/syncField）
     * @var array
     */
    protected $relationFields = [];

    /**
     * 列表数据范围字段：owner_admin_id（负责人）/ admin_id（创建人或接收人）/ 空
     * 两列都在时以 owner_admin_id 为准，不再拿 admin_id 叠加限制
     * @var string
     */
    protected $dataScopeField = '';

    /**
     * 初始化
     * BuildCurd constructor.
     */
    public function __construct()
    {
        $this->tablePrefix = config('database.connections.mysql.prefix');
        $this->dbName = config('database.connections.mysql.database');
        $this->dir = __DIR__;
        $this->rootDir = root_path();
        return $this;
    }

    /**
     * 设置主表
     * @param $table
     * @return $this
     * @throws TableException
     */
    public function setTable($table)
    {
        $this->table = $table;
        try {

            // 获取表列注释
            $colums = Db::query("SHOW FULL COLUMNS FROM {$this->tablePrefix}{$this->table}");
            foreach ($colums as $vo) {

                $colum = [
                    'type'     => $vo['Type'],
                    'comment'  => !empty($vo['Comment']) ? $vo['Comment'] : $vo['Field'],
                    'required' => $vo['Null'] == "NO" ? true : false,
                    'default'  => $vo['Default'],
                ];

                // 格式化列数据
                $this->buildColum($colum);

                $this->tableColumns[$vo['Field']] = $colum;

                if ($vo['Field'] == 'delete_time') {
                    $this->delete = true;
                }

            }

            // 获取表名注释
            $tableSchema = Db::query("SELECT table_name,table_comment FROM information_schema.TABLES WHERE table_schema = '{$this->dbName}' AND table_name = '{$this->tablePrefix}{$this->table}'");
            $this->tableComment = (isset($tableSchema[0]['table_comment']) && !empty($tableSchema[0]['table_comment'])) ? $tableSchema[0]['table_comment'] : $this->table;
        } catch (\Exception $e) {
            throw new TableException($e->getMessage());
        }

        // 初始化默认控制器名
        $nodeArray = explode('_', $this->table);
        if (count($nodeArray) == 1) {
            $this->controllerFilename = ucfirst($nodeArray[0]);
        } else {
            foreach ($nodeArray as $k => $v) {
                if ($k == 0) {
                    $this->controllerFilename = "{$v}{$this->DS}";
                } else {
                    $this->controllerFilename .= ucfirst($v);
                }
            }
        }

        // 初始化默认模型名
        $this->modelFilename = ucfirst(\tools\Hs::lineToHump($this->table));

        // 识别外键字段：注释里声明了 [join_table:..,foreign_key:..]，或字段名 xxx_id 在全库唯一命中一张表
        $this->detectRelations();

        // 识别列表数据范围字段：owner_admin_id 优先于 admin_id
        $this->detectDataScope();

        $this->buildViewJsUrl();

        // 构建数据
        $this->buildStructure();

        return $this;
    }

    /**
     * 设置关联表
     * @param $relationTable
     * @param $foreignKey
     * @param null $primaryKey
     * @param null $modelFilename
     * @param array $onlyShowFileds
     * @param null $bindSelectField
     * @return $this
     * @throws TableException
     */
    public function setRelation($relationTable, $foreignKey, $primaryKey = null, $modelFilename = null, $onlyShowFileds = [], $bindSelectField = null)
    {
        if (!isset($this->tableColumns[$foreignKey])) {
            throw new TableException("主表不存在外键字段：{$foreignKey}");
        }
        if (!empty($modelFilename)) {
            $modelFilename = str_replace('/', $this->DS, $modelFilename);
        }
        try {
            $colums = Db::query("SHOW FULL COLUMNS FROM {$this->tablePrefix}{$relationTable}");
            $formatColums = [];
            $delete = false;
            if (!empty($bindSelectField) && !in_array($bindSelectField, array_column($colums, 'Field'))) {
                throw new TableException("关联表{$relationTable}不存在该字段: {$bindSelectField}");
            }
            foreach ($colums as $vo) {
                if (empty($primaryKey) && $vo['Key'] == 'PRI') {
                    $primaryKey = $vo['Field'];
                }
                if (!empty($onlyShowFileds) && !in_array($vo['Field'], $onlyShowFileds)) {
                    continue;
                }
                $colum = [
                    'type'    => $vo['Type'],
                    'comment' => $vo['Comment'],
                    'default' => $vo['Default'],
                ];

                $this->buildColum($colum);

                $formatColums[$vo['Field']] = $colum;
                if ($vo['Field'] == 'delete_time') {
                    $delete = true;
                }
            }

            $modelFilename = empty($modelFilename) ? ucfirst(\tools\Hs::lineToHump($relationTable)) : $modelFilename;
            $modelArray = explode($this->DS, $modelFilename);
            $modelName = array_pop($modelArray);

            $relation = [
                'modelFilename'   => $modelFilename,
                'modelName'       => $modelName,
                'foreignKey'      => $foreignKey,
                'primaryKey'      => $primaryKey,
                'bindSelectField' => $bindSelectField,
                'delete'          => $delete,
                'tableColumns'    => $formatColums,
            ];
            if (!empty($bindSelectField)) {
                $relationArray = explode('\\', $modelFilename);
                $this->tableColumns[$foreignKey]['bindSelectField'] = $bindSelectField;
                $this->tableColumns[$foreignKey]['bindRelation'] = end($relationArray);
            }
            // 命令行 / 手工声明了关联表，以它为准：撤掉按字段名自动认出来的弹窗选择
            $this->tableColumns[$foreignKey]['formType'] = 'select';
            unset($this->relationFields[$foreignKey], $this->tableColumns[$foreignKey]['relation']);
            $this->relationArray[$relationTable] = $relation;
            $this->selectFileds[] = $foreignKey;
        } catch (\Exception $e) {
            throw new TableException($e->getMessage());
        }
        return $this;
    }

    /**
     * 设置控制器名
     * @param $controllerFilename
     * @return $this
     */
    public function setControllerFilename($controllerFilename)
    {
        $this->controllerFilename = str_replace('/', $this->DS, $controllerFilename);
        $this->buildViewJsUrl();
        return $this;
    }

    /**
     * 设置模型名
     * @param $modelFilename
     * @return $this
     */
    public function setModelFilename($modelFilename)
    {
        $this->modelFilename = str_replace('/', $this->DS, $modelFilename);
        $this->buildViewJsUrl();
        return $this;
    }

    /**
     * 设置显示字段
     * @param $fields
     * @return $this
     */
    public function setFields($fields)
    {
        $this->fields = $fields;
        return $this;
    }

    /**
     * 设置删除模式
     * @param $delete
     * @return $this
     */
    public function setDelete($delete)
    {
        $this->delete = $delete;
        return $this;
    }

    /**
     * 设置是否强制替换
     * @param $force
     * @return $this
     */
    public function setForce($force)
    {
        $this->force = $force;
        return $this;
    }

    /**
     * 设置复选框字段后缀
     * @param $array
     * @return $this
     */
    public function setCheckboxFieldSuffix($array)
    {
        $this->checkboxFieldSuffix = array_merge($this->checkboxFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置单选框字段后缀
     * @param $array
     * @return $this
     */
    public function setRadioFieldSuffix($array)
    {
        $this->radioFieldSuffix = array_merge($this->radioFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置单图片字段后缀
     * @param $array
     * @return $this
     */
    public function setImageFieldSuffix($array)
    {
        $this->imageFieldSuffix = array_merge($this->imageFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置多图片字段后缀
     * @param $array
     * @return $this
     */
    public function setImagesFieldSuffix($array)
    {
        $this->imagesFieldSuffix = array_merge($this->imagesFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置单文件字段后缀
     * @param $array
     * @return $this
     */
    public function setFileFieldSuffix($array)
    {
        $this->fileFieldSuffix = array_merge($this->fileFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置多文件字段后缀
     * @param $array
     * @return $this
     */
    public function setFilesFieldSuffix($array)
    {
        $this->filesFieldSuffix = array_merge($this->filesFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置时间字段后缀
     * @param $array
     * @return $this
     */
    public function setDateFieldSuffix($array)
    {
        $this->dateFieldSuffix = array_merge($this->dateFieldSuffix, $array);
        return $this;
    }

    /**
     * 设置开关字段
     * @param $array
     * @return $this
     */
    public function setSwitchFields($array)
    {
        $this->switchFields = array_merge($this->switchFields, $array);
        return $this;
    }

    /**
     * 设置下拉选择字段
     * @param $array
     * @return $this
     */
    public function setSelectFileds($array)
    {
        $this->selectFileds = array_merge($this->selectFileds, $array);
        return $this;
    }

    /**
     * 设置排序字段
     * @param $array
     * @return $this
     */
    public function setSortFields($array)
    {
        $this->sortFields = array_merge($this->sortFields, $array);
        return $this;
    }

    /**
     * 设置忽略字段
     * @param $array
     * @return $this
     */
    public function setIgnoreFields($array)
    {
        $this->ignoreFields = array_merge($this->ignoreFields, $array);
        return $this;
    }

    /**
     * 获取相关的文件
     * @return array
     */
    public function getFileList()
    {
        return $this->fileList;
    }

    /**
     * 构建基础视图、JS、URL
     * @return $this
     */
    protected function buildViewJsUrl()
    {
        $nodeArray = explode($this->DS, $this->controllerFilename);
        $formatArray = [];
        foreach ($nodeArray as $vo) {
            $formatArray[] = \tools\Hs::humpToLine(lcfirst($vo));
        }
        $this->controllerUrl = implode('.', $formatArray);
        $this->viewFilename = implode($this->DS, $formatArray);
        $this->jsFilename = $this->viewFilename;

        // 控制器命名空间
        $namespaceArray = $nodeArray;
        $this->controllerName = array_pop($namespaceArray);
        $namespaceSuffix = implode('\\', $namespaceArray);
        $this->controllerNamespace = empty($namespaceSuffix) ? "app\admin\controller" : "app\admin\controller\\{$namespaceSuffix}";

        // 主表模型命名
        $modelArray = explode($this->DS, $this->modelFilename);

        $this->modelName = array_pop($modelArray);

        return $this;
    }

    /**
     * 构建字段
     * @return $this
     */
    protected function buildStructure()
    {
        foreach ($this->tableColumns as $key => $val) {

            // 排序
            if (in_array($key, ['sort'])) {
                $this->sortFields[] = $key;
            }

            // 富文本
            if (in_array($key, ['describe', 'content', 'details'])) {
                $this->editorFields[] = $key;
            }

        }
        return $this;
    }

    /**
     * 构建必填
     * @param $require
     * @return string
     */
    protected function buildRequiredHtml($require)
    {
        return $require ? 'lay-verify="required"' : "";
    }

    /**开关表单的两态文案：注释里写了两个选项就用它（如「开启|关闭」），否则给默认文案
     * 多于两项的开关会被 renderData() 改成下拉，不会走到这里
     * @param array $define
     * @return string
     */
    protected function buildSwitchText($define): string
    {
        if (is_array($define) && count($define) === 2) {
            return implode('|', array_map('strval', array_values($define)));
        }

        return '开启|关闭';
    }

    /**从自然语言注释里读「值 + 文字」选项（如「0没跟 1在跟 2成交」）
     * 两个选项用作开关文案，三个以上把多态 status 降级成下拉；解析不出时返回空数组
     * @param string $comment
     * @return array
     */
    protected function parseCommentOptions(string $comment): array
    {
        $plain = (string)preg_replace(['/\{[^}]*\}/', '/\[[^\]]*\]/'], '', $comment);
        if (!preg_match_all('/(\d+)\s*[:：.、]?\s*([\x{4e00}-\x{9fa5}A-Za-z]+)/u', $plain, $m, PREG_SET_ORDER)) {
            return [];
        }

        $options = [];
        foreach ($m as $one) {
            $options[trim($one[1])] = trim($one[2]);
        }

        return count($options) >= 2 ? $options : [];
    }

    /**
     * 构建初始化字段信息
     * @param $colum
     * @return mixed
     */
    protected function buildColum(&$colum)
    {

        $string = $colum['comment'];

        // 处理定义类型
        preg_match('/{[\s\S]*?}/i', $string, $formTypeMatch);
        if (!empty($formTypeMatch) && isset($formTypeMatch[0])) {
            $colum['comment'] = str_replace($formTypeMatch[0], '', $colum['comment']);
            $formType = trim(str_replace('}', '', str_replace('{', '', $formTypeMatch[0])));
            if (in_array($formType, $this->formTypeArray)) {
                $colum['formType'] = $formType;
            }
        }

        // 处理默认定义
        preg_match('/\([\s\S]*?\)/i', $string, $defineMatch);
        if (!empty($formTypeMatch) && isset($defineMatch[0])) {
            $colum['comment'] = str_replace($defineMatch[0], '', $colum['comment']);
            if (isset($colum['formType']) && in_array($colum['formType'], ['images', 'files', 'select', 'switch', 'radio', 'checkbox', 'date'])) {
                $define = str_replace(')', '', str_replace('(', '', $defineMatch[0]));
                if (in_array($colum['formType'], ['select', 'switch', 'radio', 'checkbox'])) {
                    $formatDefine = [];
                    $explodeArray = explode(',', $define);
                    foreach ($explodeArray as $vo) {
                        $voExplodeArray = explode(':', $vo);
                        if (count($voExplodeArray) == 2) {
                            $formatDefine[trim($voExplodeArray[0])] = trim($voExplodeArray[1]);
                        }
                    }
                    !empty($formatDefine) && $colum['define'] = $formatDefine;
                } else {
                    $colum['define'] = $define;
                }
            }
        }

        // 处理登记项：字段管理把[list:1,edit:1,search:0]写在注释末尾，它不是标题，剥掉
        // 同一条注释里可能还写了联表声明 [join_table:表,foreign_key:显示列]，先取出来再剥
        preg_match('/\[[\s\S]*?\]/i', $string, $bracketMatch);
        if (!empty($bracketMatch) && isset($bracketMatch[0])) {
            foreach (explode(',', trim($bracketMatch[0], '[]')) as $pair) {
                $kv = explode(':', $pair, 2);
                if (count($kv) != 2) {
                    continue;
                }
                $key = strtolower(trim($kv[0]));
                $joinValue = trim($kv[1]);
                if ($joinValue === '') {
                    continue;
                }
                if ($key == 'join_table') {
                    $colum['joinTable'] = $joinValue;
                } elseif ($key == 'foreign_key' || $key == 'join_field') {
                    // foreign_key 是字段管理里「被关联表显示哪一列」的写法，join_field 是同一件事的别名
                    $colum['joinField'] = $joinValue;
                } elseif ($key == 'relationship_primary_key') {
                    $colum['joinPk'] = $joinValue;
                }
            }
            $colum['comment'] = str_replace($bracketMatch[0], '', $colum['comment']);
        }

        $colum['comment'] = trim($colum['comment']);

        return $colum;
    }

    /**
     * 识别外键字段，登记成「弹窗选表格」表单类型
     *
     * 两路识别，都没认出来就保持普通文本框，不猜：
     * 1. 注释里写了 [join_table:表,foreign_key:显示列]（写法与字段管理的联表字段一致）；
     * 2. 字段名 xxx_id 在全库唯一命中一张 xxx / *_xxx 表。
     * 关联表还没有后台列表页时不生成选择控件：生成出来的地址会 404，
     * AI 建模的体检会提示「先补那张表的页面再重新生成本页」。
     *
     * @return $this
     */
    protected function detectRelations()
    {
        $tables = $this->tableNames();
        if (empty($tables)) {
            return $this;
        }
        $sources = $this->relationSources();

        foreach ($this->tableColumns as $field => $val) {
            $declared = !empty($val['joinTable']);
            $isForeignKey = substr($field, -3) === '_id' && $field !== 'parent_id';
            if (!$declared && !$isForeignKey) {
                continue;
            }

            $base = $isForeignKey ? substr($field, 0, -3) : $field;
            $tableName = $declared
                ? $this->matchTable((string)$val['joinTable'], $tables)
                : $this->guessTable($base, $tables);
            // 找不到关联表，或那张表还没有后台列表页：保持文本框，宁可不给也不生成死链
            if ($tableName === '' || empty($sources[$tableName])) {
                continue;
            }

            $relation = $this->relationColumnInfo((string)$field, $val, $tableName, $sources[$tableName], $base);
            if (empty($relation)) {
                continue;
            }

            $this->relationFields[$field] = $relation;
            $this->tableColumns[$field]['formType'] = 'relation';
            $this->tableColumns[$field]['relation'] = $relation;
            $this->tableColumns[$field]['comment'] = $relation['label'];
            if ($relation['syncField'] !== '') {
                $this->tableColumns[$relation['syncField']]['syncFrom'] = $relation['label'];
            }
        }

        return $this;
    }

    /**
     * 全库表名（已剥掉前缀），键值同名；建模工具与模型里的表名一律不带前缀
     * @return array
     */
    protected function tableNames()
    {
        $tables = [];
        foreach (Db::query("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$this->dbName}'") as $vo) {
            $name = (string)($vo['name'] ?? '');
            if ($name === '') {
                continue;
            }
            if ($this->tablePrefix !== '' && strpos($name, $this->tablePrefix) === 0) {
                $name = substr($name, strlen($this->tablePrefix));
            }
            $tables[$name] = $name;
        }

        return $tables;
    }

    /**
     * 扫后台控制器，得出「表名 => 列表页地址」
     * 只认继承 AdminController 的（列表动作来自它的 Curd trait，控制器自己不写 index）
     * @return array
     */
    protected function relationSources()
    {
        $sources = [];
        $controllerDir = "{$this->rootDir}app{$this->DS}admin{$this->DS}controller{$this->DS}";
        if (!is_dir($controllerDir)) {
            return $sources;
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($controllerDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $content = (string)file_get_contents($file->getPathname());
            // 列表动作来自 AdminController 的 Curd trait：生成的控制器本身不写 index，只要继承了它就能出列表
            if (strpos($content, 'extends AdminController') === false) {
                continue;
            }
            // 生成的控制器一律是 new \app\admin\model\xxx\Yyy()
            if (!preg_match('/new\s+(?:\\\\+)?app\\\\+admin\\\\+model\\\\+([A-Za-z0-9_\\\\]+)/', $content, $modelMatch)) {
                continue;
            }
            $modelFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}model{$this->DS}" . str_replace('\\', $this->DS, $modelMatch[1]) . '.php';
            if (!is_file($modelFile)) {
                continue;
            }
            $modelContent = (string)file_get_contents($modelFile);
            if (!preg_match('/\$name\s*=\s*[\'\"]([^\'\"]+)[\'\"]/', $modelContent, $nameMatch)) {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($controllerDir));
            $relative = substr(str_replace($this->DS, '/', $relative), 0, -4);
            $segments = [];
            foreach (explode('/', $relative) as $segment) {
                $segments[] = \tools\Hs::humpToLine(lcfirst($segment));
            }
            $sources[$nameMatch[1]] = implode('.', $segments) . '/index';
        }

        return $sources;
    }

    /**
     * 注释里声明的关联表名（可能带前缀）换成库里的表名
     * @param string $name
     * @param array $tables
     * @return string
     */
    protected function matchTable($name, array $tables)
    {
        $name = trim($name);
        if ($this->tablePrefix !== '' && strpos($name, $this->tablePrefix) === 0) {
            $name = substr($name, strlen($this->tablePrefix));
        }

        return isset($tables[$name]) ? $tables[$name] : '';
    }

    /**
     * 按字段名猜关联表：customer_id 只认全库唯一一张 customer / *_customer，多命中就放弃
     * 同名表不止一张时（如 addon_erp_goods 与 addon_source_goods），优先本表同一命名空间下的那张，
     * 仍然分不出来就放弃——猜错了比不给选更麻烦
     * @param string $base 去掉 _id 后的前半段
     * @param array $tables
     * @return string
     */
    protected function guessTable($base, array $tables)
    {
        if ($base === '') {
            return '';
        }
        $hits = [];
        foreach ($tables as $name => $real) {
            if ($name === $this->table) {
                continue;
            }
            if ($name === $base || substr($name, -strlen($base) - 1) === "_{$base}") {
                $hits[] = $real;
            }
        }
        if (count($hits) === 1) {
            return $hits[0];
        }
        if (count($hits) > 1) {
            $namespace = substr($this->table, 0, strrpos($this->table, '_') + 1);
            $same = [];
            if ($namespace !== '') {
                foreach ($hits as $one) {
                    if (strpos($one, $namespace) === 0) {
                        $same[] = $one;
                    }
                }
            }
            if (count($same) === 1) {
                return $same[0];
            }
        }

        return '';
    }

    /**
     * 拼一个外键字段的关联配置：主键、显示列、列表地址、弹窗列，以及主表里自动带出的 *_name 字段
     * @param string $field
     * @param array $val 字段信息
     * @param string $tableName 关联表名（不带前缀）
     * @param string $source 关联表列表页地址
     * @param string $base 去掉 _id 后的前半段
     * @return array
     */
    protected function relationColumnInfo($field, array $val, $tableName, $source, $base)
    {
        try {
            $columns = Db::query("SHOW FULL COLUMNS FROM {$this->tablePrefix}{$tableName}");
        } catch (\Exception $e) {
            return [];
        }

        $fields = [];
        $comments = [];
        $pk = '';
        foreach ($columns as $vo) {
            $fields[] = $vo['Field'];
            $comments[$vo['Field']] = (string)$vo['Comment'];
            if ($pk === '' && !empty($vo['Key']) && $vo['Key'] === 'PRI') {
                $pk = $vo['Field'];
            }
        }
        if ($pk === '') {
            if (!in_array('id', $fields, true)) {
                return [];
            }
            $pk = 'id';
        }
        if (!empty($val['joinPk']) && in_array($val['joinPk'], $fields, true)) {
            $pk = $val['joinPk'];
        }

        // 显示列：注释里点名的优先，其次 name / title，再不行找第一个字符型列
        $display = '';
        if (!empty($val['joinField']) && in_array($val['joinField'], $fields, true)) {
            $display = $val['joinField'];
        }
        foreach (['name', 'title'] as $guess) {
            if ($display === '' && in_array($guess, $fields, true)) {
                $display = $guess;
            }
        }
        if ($display === '') {
            foreach ($columns as $vo) {
                if (stripos($vo['Type'], 'char') !== false && $vo['Field'] !== $pk && substr($vo['Field'], -3) !== '_id') {
                    $display = $vo['Field'];
                    break;
                }
            }
        }
        if ($display === '') {
            $display = $pk;
        }

        // 标签：「所属客户ID」去掉尾巴的 ID，标签就是「所属客户」
        $label = trim((string)preg_replace('/\s*ID$/i', '', (string)$val['comment']));
        if ($label === '') {
            $label = $field;
        }

        // 弹窗里除显示列再带 1~2 列，方便按编码 / 规格认出是哪一行
        $cols = [$display . ':' . ($comments[$display] !== '' ? $comments[$display] : $display)];
        foreach (['code', 'spec', 'phone', 'mobile', 'short_name'] as $extra) {
            if ($extra !== $display && in_array($extra, $fields, true) && count($cols) < 3) {
                $cols[] = $extra . ':' . ($comments[$extra] !== '' ? $comments[$extra] : $extra);
            }
        }

        // 主表里常有同名的 xxx_name 冗余列：选了外键就自动带出，不再让人手打
        $syncField = '';
        $nameField = $base . '_name';
        if (isset($this->tableColumns[$nameField]) && stripos((string)$this->tableColumns[$nameField]['type'], 'char') !== false) {
            $syncField = $nameField;
        }

        return [
            'table'        => $tableName,
            'pk'           => $pk,
            'display'      => $display,
            'displayLabel' => $comments[$display] !== '' ? $comments[$display] : $display,
            'source'       => $source,
            'cols'         => implode('|', $cols),
            'label'        => $label,
            'syncField'    => $syncField,
        ];
    }

    /**
     * 构建下拉控制器
     * @param $field
     * @return mixed
     */
    protected function buildSelectController($field)
    {
        $field = \tools\Hs::lineToHump(ucfirst($field));
        $name = "get{$field}List";
        $selectCode = \tools\Hs::replaceTemplate(
            $this->getTemplate("controller{$this->DS}select"),
            [
                'name' => $name,
            ]);
        return $selectCode;
    }

    /**
     * 构架下拉模型
     * @param $field
     * @param $array
     * @return mixed
     */
    protected function buildSelectModel($field, $array)
    {
        $field = \tools\Hs::lineToHump(ucfirst($field));
        $name = "get{$field}List";
        $values = '[';
        foreach ($array as $k => $v) {
            $values .= "'{$k}'=>'{$v}',";
        }
        $values .= ']';
        $selectCode = \tools\Hs::replaceTemplate(
            $this->getTemplate("model{$this->DS}select"),
            [
                'name'   => $name,
                'values' => $values,
            ]);
        return $selectCode;
    }

    /**
     * 构架日期字段的类型转换（只给整型存秒值的列；时间戳一律 bigint，int 到 2038 年溢出）
     *
     * 生成器按列类型配了日期控件之后，bigint(20) 这类存秒值的列收到的是「2026-11-28」字符串：
     * 直接入库会报 Incorrect integer value 或被截成 2026；回显时又把 1795795200 原样塞进控件。
     * 这里成对生成访问器 / 修改器，读写两个方向各转一次。DATE / DATETIME 列本身就能存日期
     * 字符串，varchar 存的是日期文本（转成秒值反而坏事），都不生成。老表的 int 秒值列同样认，新表一律 bigint。
     *
     * @return string
     */
    protected function buildDateTransformModel()
    {
        // 控件精度 => [回显格式, 提交值要补的尾巴]（"2026" / "2026-11" 不是完整日期，补全再交给 strtotime）
        $formatMap = [
            'year'     => ['Y', '-01-01'],
            'month'    => ['Y-m', '-01'],
            'date'     => ['Y-m-d', ''],
            'time'     => ['H:i:s', ''],
            'datetime' => ['Y-m-d H:i:s', ''],
        ];

        $code = '';
        foreach ($this->tableColumns as $field => $val) {
            // add / edit 视图本来就不出 id、create_time 的控件，模型里也不必转
            if (in_array($field, ['id', 'create_time'])) {
                continue;
            }
            if (!isset($val['formType']) || $val['formType'] !== 'date') {
                continue;
            }
            if (!preg_match('/^(tinyint|smallint|mediumint|bigint|int)\b/', strtolower((string)($val['type'] ?? '')))) {
                continue;
            }

            $define = (isset($val['define']) && !empty($val['define'])) ? $val['define'] : '';
            if (!isset($formatMap[$define])) {
                $define = $this->dateDefineByType($val['type'] ?? '');
                if (!isset($formatMap[$define])) {
                    $define = 'datetime';
                }
            }
            list($format, $suffix) = $formatMap[$define];

            $hump = \tools\Hs::lineToHump(ucfirst($field));
            // 空值：NOT NULL 列存 0，可空列存 NULL，跟着列的默认值口径走
            $empty = empty($val['required']) ? 'null' : '0';
            $timeExpr = $suffix === '' ? '(string) $value' : "(string) \$value . '{$suffix}'";

            $code .= "\n    // {$val['comment']}：{$val['type']} 存秒值，表单提交的是日期字符串，这里管两个方向的转换\n";
            $code .= "    public function get{$hump}Attr(\$value)\n";
            $code .= "    {\n";
            $code .= "        return \$value ? date('{$format}', (int) \$value) : '';\n";
            $code .= "    }\n\n";
            $code .= "    public function set{$hump}Attr(\$value)\n";
            $code .= "    {\n";
            $code .= "        if (\$value === null || \$value === '') {\n";
            $code .= "            return {$empty};\n";
            $code .= "        }\n";
            $code .= "        // 已经是 10 位以上的时间戳就直接用，别再 strtotime 一次\n";
            $code .= "        if (is_numeric(\$value) && strlen((string) \$value) >= 10) {\n";
            $code .= "            return (int) \$value;\n";
            $code .= "        }\n";
            $code .= "        return (int) strtotime({$timeExpr});\n";
            $code .= "    }\n";
        }

        return $code;
    }

    /**
     * 构架关联下拉模型
     * @param $relation
     * @param $filed
     * @return mixed
     */
    protected function buildRelationSelectModel($relation, $filed)
    {
        $relationArray = explode('\\', $relation);
        $name = end($relationArray);
        $name = "get{$name}List";
        $selectCode = \tools\Hs::replaceTemplate(
            $this->getTemplate("model{$this->DS}relationSelect"),
            [
                'name'     => $name,
                'relation' => $relation,
                'values'   => $filed,
            ]);
        return $selectCode;
    }

    /**
     * 构建下拉框视图
     * @param $field
     * @param string $select
     * @return mixed
     */
    protected function buildOptionView($field, $select = '')
    {
        $field = \tools\Hs::lineToHump(ucfirst($field));
        $name = "get{$field}List";
        $optionCode = \tools\Hs::replaceTemplate(
            $this->getTemplate("view{$this->DS}module{$this->DS}option"),
            [
                'name'   => $name,
                'select' => $select,
            ]);
        return $optionCode;
    }

    /**
     * 构建单选框视图
     * @param $field
     * @param string $select
     * @return mixed
     */
    protected function buildRadioView($field, $select = '')
    {
        $formatField = \tools\Hs::lineToHump(ucfirst($field));
        $name = "get{$formatField}List";
        $optionCode = \tools\Hs::replaceTemplate(
            $this->getTemplate("view{$this->DS}module{$this->DS}radioInput"),
            [
                'field'  => $field,
                'name'   => $name,
                'select' => $select,
            ]);
        return $optionCode;
    }

    /**
     * 构建多选框视图
     * @param $field
     * @param string $select
     * @return mixed
     */
    protected function buildCheckboxView($field, $select = '')
    {
        $formatField = \tools\Hs::lineToHump(ucfirst($field));
        $name = "get{$formatField}List";
        $optionCode = \tools\Hs::replaceTemplate(
            $this->getTemplate("view{$this->DS}module{$this->DS}checkboxInput"),
            [
                'field'  => $field,
                'name'   => $name,
                'select' => $select,
            ]);
        return $optionCode;
    }

    /**
     * 初始化
     * @return $this
     */
    public function render()
    {

        // 初始化数据
        $this->renderData();

        // 控制器
        $this->renderController();

        // 模型
        $this->renderModel();

        // 视图
        $this->renderView();

        // JS
        $this->renderJs();

        return $this;
    }

    /**
     * 初始化数据
     * @return $this
     */
    protected function renderData()
    {

        // 主表
        foreach ($this->tableColumns as $field => $val) {

            // 过滤字段
            if (in_array($field, $this->ignoreFields)) {
                unset($this->tableColumns[$field]);
                continue;
            }

            // 判断是否已初始化
            if (isset($this->tableColumns[$field]['formType'])) {
                continue;
            }

            // 判断图片
            if ($this->checkContain($field, $this->imageFieldSuffix)) {
                $this->tableColumns[$field]['formType'] = 'image';
                continue;
            }
            if ($this->checkContain($field, $this->imagesFieldSuffix)) {
                $this->tableColumns[$field]['formType'] = 'images';
                continue;
            }

            // 判断文件
            if ($this->checkContain($field, $this->fileFieldSuffix)) {
                $this->tableColumns[$field]['formType'] = 'file';
                continue;
            }
            if ($this->checkContain($field, $this->filesFieldSuffix)) {
                $this->tableColumns[$field]['formType'] = 'files';
                continue;
            }

            // 判断时间
            if ($this->checkContain($field, $this->dateFieldSuffix)) {
                $this->tableColumns[$field]['formType'] = 'date';
                continue;
            }

            // 判断时间（按列类型）：DATE / DATETIME / TIMESTAMP 列即使字段名和注释都没提也配日期控件。
            // 名字推断只认 time / date 开头（checkContain 实为前缀比较），start_date、end_date
            // 这类常见命名全都落空，日期列在表单里就退化成纯文本框。
            if ($this->dateDefineByType($this->tableColumns[$field]['type'] ?? '') !== null) {
                $this->tableColumns[$field]['formType'] = 'date';
                continue;
            }

            // 判断开关：字段名撞上默认开关名单时，若注释里写着三个以上选项（如「0没跟 1在跟 2成交」），
            // 开关表达不了第三态，改按下拉处理，选项直接取注释里的文字；两个选项就拿来做开关文案
            if (in_array($field, $this->switchFields)) {
                $options = $this->parseCommentOptions((string)($this->tableColumns[$field]['comment'] ?? ''));
                if (count($options) >= 3) {
                    $this->tableColumns[$field]['formType'] = 'select';
                    $this->tableColumns[$field]['define']   = $options;
                } else {
                    $this->tableColumns[$field]['formType'] = 'switch';
                    if (count($options) === 2 && empty($this->tableColumns[$field]['define'])) {
                        $this->tableColumns[$field]['define'] = $options;
                    }
                }
                continue;
            }

            // 判断富文本
            if (in_array($field, $this->editorFields)) {
                $this->tableColumns[$field]['formType'] = 'editor';
                continue;
            }

            // 判断排序
            if (in_array($field, $this->sortFields)) {
                $this->tableColumns[$field]['formType'] = 'sort';
                continue;
            }

            // 判断下拉选择
            if (in_array($field, $this->selectFileds)) {
                $this->tableColumns[$field]['formType'] = 'select';
                continue;
            }

            $this->tableColumns[$field]['formType'] = 'text';
        }

        // 关联表
        foreach ($this->relationArray as $table => $tableVal) {
            foreach ($tableVal['tableColumns'] as $field => $val) {

                // 过滤字段
                if (in_array($field, $this->ignoreFields)) {
                    unset($this->relationArray[$table]['tableColumns'][$field]);
                    continue;
                }

                // 判断是否已初始化
                if (isset($this->relationArray[$table]['tableColumns'][$field]['formType'])) {
                    continue;
                }

                // 判断图片
                if ($this->checkContain($field, $this->imageFieldSuffix)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'image';
                    continue;
                }
                if ($this->checkContain($field, $this->imagesFieldSuffix)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'images';
                    continue;
                }

                // 判断文件
                if ($this->checkContain($field, $this->fileFieldSuffix)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'file';
                    continue;
                }
                if ($this->checkContain($field, $this->filesFieldSuffix)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'files';
                    continue;
                }

                // 判断时间
                if ($this->checkContain($field, $this->dateFieldSuffix)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'date';
                    continue;
                }

                // 判断时间（按列类型），口径同主表
                if ($this->dateDefineByType($this->relationArray[$table]['tableColumns'][$field]['type'] ?? '') !== null) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'date';
                    continue;
                }

                // 判断开关
                if (in_array($field, $this->switchFields)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'switch';
                    continue;
                }

                // 判断富文本
                if (in_array($field, $this->editorFields)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'editor';
                    continue;
                }

                // 判断排序
                if (in_array($field, $this->sortFields)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'sort';
                    continue;
                }

                // 判断下拉选择
                if (in_array($field, $this->selectFileds)) {
                    $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'select';
                    continue;
                }

                $this->relationArray[$table]['tableColumns'][$field]['formType'] = 'text';
            }
        }

        return $this;

    }

    /**
     * 识别列表数据范围字段：两列都在时以负责人 owner_admin_id 为准
     * @return void
     */
    protected function detectDataScope()
    {
        if (isset($this->tableColumns['owner_admin_id'])) {
            $this->dataScopeField = 'owner_admin_id';
        } elseif (isset($this->tableColumns['admin_id'])) {
            $this->dataScopeField = 'admin_id';
        } else {
            $this->dataScopeField = '';
        }
    }

    /**
     * 列表接口里套数据范围条件（indexMethod 模板的占位）
     * @return string
     */
    protected function buildDataScopeCode()
    {
        if (empty($this->dataScopeField)) {
            return '';
        }
        return "            \$where = \$this->buildDataScopeWhere(\$where);\n";
    }

    /**
     * 列表页的数据范围页签（view/index 模板的占位），只有负责人列才出页签
     * @return string
     */
    protected function buildDataScopeTab()
    {
        if ($this->dataScopeField !== 'owner_admin_id') {
            return '';
        }

        $tab = <<<'CODE'
        <div class="layui-tab" lay-filter="nav-tabs-index">
            <ul class="layui-tab-title">
                <li class="layui-this" data-value="1" data-field="scope">我的</li>
                <li data-value="2" data-field="scope">团队的</li>
                <li data-value="3" data-field="scope">全部</li>
            </ul>
        </div>
CODE;
        return $tab . "\n";
    }

    /**
     * 数据范围相关方法块：条件、新增默认负责人、编辑/删除越权校验、导出同源
     * @return string
     */
    protected function buildDataScopeMethod()
    {
        if (empty($this->dataScopeField)) {
            return '';
        }

        $field = $this->dataScopeField;

        if ($field === 'owner_admin_id') {
            $whereCode = <<<'CODE'
        $scope = (int) $this->request->get('scope', 1);
        $adminModel = new \app\admin\model\Admin();
        if ($scope === 2) {
            // 团队的：下属（不含自己）
            $adminIds = $adminModel->getViewAdminIds($this->admin);
            if (empty($adminIds)) {
                $where[] = ['owner_admin_id', '<', 0];
            } elseif ($adminIds === 'ALL') {
                // 权限是「全部」时，团队 = 除自己以外的所有人
                $where[] = ['owner_admin_id', '<>', $this->admin['admin_id']];
            } else {
                $where[] = ['owner_admin_id', 'in', $adminIds];
            }
        } elseif ($scope === 3) {
            // 全部：我和我的团队
            $adminIds = $adminModel->getViewAdminIds($this->admin, true);
            if (empty($adminIds)) {
                $where[] = ['owner_admin_id', '<', 0];
            } elseif ($adminIds !== 'ALL') {
                $where[] = ['owner_admin_id', 'in', $adminIds];
            }
        } else {
            // 我的（默认）
            $where[] = ['owner_admin_id', '=', $this->admin['admin_id']];
        }
CODE;
            $whereCode .= "\n";
            $comment = '我的(1) / 团队的(2) / 全部(3)：负责人列存在时只按 owner_admin_id 过滤，不再叠 admin_id 限制';
            $addMethod = "\n" . <<<'CODE'
    /**
     * @NodeAnotation(title="添加")
     */
    public function add()
    {
        // 负责人没指定就归当前登录人，保证新数据在「我的」里能看到
        if ($this->request->isPost() && !$this->request->post('owner_admin_id')) {
            $post = $this->request->post();
            $post['owner_admin_id'] = $this->admin['admin_id'];
            $this->request->withPost($post);
        }
        return parent::add();
    }
CODE;
            $addMethod .= "\n";
        } else {
            $whereCode = <<<'CODE'
        // 用户组 1 是超级用户组，不加范围；其余按本人和可见下属限制
        if ($this->admin['group_id'] > 1) {
            $adminIds = (new \app\admin\model\Admin())->getViewAdminIds($this->admin, true);
            if (empty($adminIds)) {
                $where[] = ['admin_id', '<', 0];
            } elseif ($adminIds !== 'ALL') {
                $where[] = ['admin_id', 'in', $adminIds];
            }
        }
CODE;
            $whereCode .= "\n";
            $comment = '只有创建人列：不带页签，只按登录人「本人 + 可见下属」限制 admin_id';
            // 创建人列同样要自动落值，否则新增记录归属为空，提交人在列表里也看不到
            $addMethod = "\n" . <<<'CODE'
    /**
     * @NodeAnotation(title="添加")
     */
    public function add()
    {
        // 创建人没指定就归当前登录人，保证新数据在列表里能看到
        if ($this->request->isPost() && !$this->request->post('admin_id')) {
            $post = $this->request->post();
            $post['admin_id'] = $this->admin['admin_id'];
            $this->request->withPost($post);
        }
        return parent::add();
    }
CODE;
            $addMethod .= "\n";
        }

        // 没有任何关联字段时，编辑页的越权校验要自己写（有关联时这条在 buildRelationMethods 里生成）
        $editMethod = '';
        if (empty($this->relationFields)) {
            $editMethod = "\n" . <<<CODE
    /**
     * @NodeAnotation(title="编辑")
     */
    public function edit(\$id = null)
    {
        \$row = \$this->model->find(\$id);
        empty(\$row) && \$this->error(fy('The data does not exist'));
        // 数据范围：越权记录直接改 URL 也要拦住
        \$this->modifyPermissionsByIds(\$row['{$field}']);
        if (\$this->request->isPost()) {
            return parent::edit(\$id);
        }
        \$this->assign('row', \$row);
        return \$this->fetch();
    }
CODE;
            $editMethod .= "\n";
        }

        return <<<CODE


    /**
     * 列表数据范围条件（列表、导出共用）
     * {$comment}
     */
    protected function buildDataScopeWhere(\$where)
    {
{$whereCode}        return \$where;
    }

    /**
     * 导出跟列表同源，带上同一套数据范围
     */
    protected function buildExportQuery(\$where, \$sort)
    {
        return parent::buildExportQuery(\$this->buildDataScopeWhere(\$where), \$sort);
    }
{$addMethod}{$editMethod}
    /**
     * @NodeAnotation(title="删除")
     */
    public function delete()
    {
        \$id = \$this->request->param('id');
        \$rows = \$this->model->whereIn('id', \$id)->column('{$field}');
        empty(\$rows) && \$this->error(fy('The data does not exist'));
        \$this->modifyPermissionsByIds(\$rows);
        return parent::delete();
    }
CODE;
    }

    /**
     * 列表接口里补关联名称的那一行（indexMethod 模板的占位）
     * @return string
     */
    protected function buildRelationTextCode()
    {
        if (empty($this->relationFields)) {
            return '';
        }

        return "            \$list = \$this->relationListText(\$list);\n";
    }

    /**
     * 控制器里补关联名称用的两个方法，外加编辑页回显名称的 edit 覆盖
     * 不做逐行查询：列表每个外键只查一次关联表，详情一次 where
     * @return string
     */
    protected function buildRelationMethods()
    {
        if (empty($this->relationFields)) {
            return '';
        }
        $map = '';
        foreach ($this->relationFields as $field => $relation) {
            $map .= "            '{$field}' => ['{$relation['table']}', '{$relation['pk']}', '{$relation['display']}'],\n";
        }

        // 表里同时有数据范围字段时，编辑页顺带拦住越权记录
        $editCheck = '';
        if (!empty($this->dataScopeField)) {
            $editCheck = "        // 数据范围：越权记录直接改 URL 也要拦住\n        \$this->modifyPermissionsByIds(\$row['{$this->dataScopeField}']);\n";
        }

        return <<<CODE

    /**
     * @NodeAnotation(title="编辑")
     */
    public function edit(\$id = null)
    {
        \$row = \$this->model->find(\$id);
        empty(\$row) && \$this->error(fy('The data does not exist'));
{$editCheck}        if (\$this->request->isPost()) {
            return parent::edit(\$id);
        }
        \$this->assign('row', \$this->relationRowText(\$row));
        return \$this->fetch();
    }

    /**
     * 关联名称回填（列表）：每个外键只查一次关联表，不做逐行查询
     */
    protected function relationListText(\$list)
    {
        \$map = [
{$map}        ];
        foreach (\$map as \$field => \$conf) {
            \$ids = [];
            foreach (\$list as \$row) {
                \$value = \$row[\$field];
                if (\$value !== null && \$value !== '' && \$value != 0) {
                    \$ids[\$value] = \$value;
                }
            }
            \$texts = [];
            if (!empty(\$ids)) {
                \$texts = \\think\\facade\\Db::name(\$conf[0])->whereIn(\$conf[1], array_values(\$ids))->column(\$conf[2], \$conf[1]);
            }
            foreach (\$list as \$row) {
                \$value = \$row[\$field];
                \$row[\$field . '_text'] = isset(\$texts[\$value]) ? \$texts[\$value] : '';
            }
        }
        return \$list;
    }

    /**
     * 关联名称回显（编辑页单条）
     */
    protected function relationRowText(\$row)
    {
        \$map = [
{$map}        ];
        foreach (\$map as \$field => \$conf) {
            \$value = \$row[\$field];
            \$row[\$field . '_text'] = (\$value === null || \$value === '') ? '' : (string)\\think\\facade\\Db::name(\$conf[0])->where(\$conf[1], \$value)->value(\$conf[2]);
        }
        return \$row;
    }

CODE;
    }

    /**
     * 初始化控制器
     * @return $this
     */
    protected function renderController()
    {
        $controllerFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}controller{$this->DS}{$this->controllerFilename}.php";
        if (empty($this->relationArray) && empty($this->relationFields) && empty($this->dataScopeField)) {
            $controllerIndexMethod = '';
        } else {
            $relationCode = '';
            foreach ($this->relationArray as $key => $val) {
                $relation = \tools\Hs::lineToHump($key);
                $relationCode = "->withJoin('{$relation}', 'LEFT')\r";
            }
            $controllerIndexMethod = \tools\Hs::replaceTemplate(
                $this->getTemplate("controller{$this->DS}indexMethod"),
                [
                    'relationIndexMethod' => $relationCode,
                    'relationTextCode'    => $this->buildRelationTextCode(),
                    'dataScopeCode'       => $this->buildDataScopeCode(),
                ]);
        }
        $selectList = '';
        foreach ($this->relationArray as $relation) {
            if (!empty($relation['bindSelectField'])) {
                $relationArray = explode('\\', $relation['modelFilename']);
                $selectList .= $this->buildSelectController(end($relationArray));
            }
        }
        foreach ($this->tableColumns as $field => $val) {
            if (isset($val['formType']) && in_array($val['formType'], ['select', 'switch', 'radio', 'checkbox']) && isset($val['define'])) {
                $selectList .= $this->buildSelectController($field);
            }
        }

        $modelFilenameExtend = str_replace($this->DS,'\\',$this->modelFilename);

        $controllerValue = \tools\Hs::replaceTemplate(
            $this->getTemplate("controller{$this->DS}controller"),
            [
                'controllerName'       => $this->controllerName,
                'controllerNamespace'  => $this->controllerNamespace,
                'controllerAnnotation' => $this->tableComment,
                'dataScopeField'       => !empty($this->dataScopeField) ? "protected \$dataScopeField = '{$this->dataScopeField}';" : '',
                'modelFilename'        => "\app\admin\model\\{$modelFilenameExtend}",
                'indexMethod'          => $controllerIndexMethod,
                'dataScopeMethod'      => $this->buildDataScopeMethod(),
                'relationMethod'       => $this->buildRelationMethods(),
                'selectList'           => $selectList,
            ]);
        $this->fileList[$controllerFile] = $controllerValue;
        return $this;
    }

    /**
     * 初始化模型
     * @return $this
     */
    protected function renderModel()
    {
        // 主表模型
        $modelFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}model{$this->DS}{$this->modelFilename}.php";
        if (empty($this->relationArray)) {
            $relationList = '';
        } else {
            $relationList = '';
            foreach ($this->relationArray as $key => $val) {
                $relation = \tools\Hs::lineToHump($key);
                $relationCode = \tools\Hs::replaceTemplate(
                    $this->getTemplate("model{$this->DS}relation"),
                    [
                        'relationMethod' => $relation,
                        'relationModel'  => "\app\admin\model\\{$val['modelFilename']}",
                        'foreignKey'     => $val['foreignKey'],
                        'primaryKey'     => $val['primaryKey'],
                    ]);
                $relationList .= $relationCode;
            }
        }

        $selectList = '';
        foreach ($this->relationArray as $relation) {
            if (!empty($relation['bindSelectField'])) {
                $selectList .= $this->buildRelationSelectModel($relation['modelFilename'], $relation['bindSelectField']);
            }
        }
        foreach ($this->tableColumns as $field => $val) {
            if (isset($val['formType']) && in_array($val['formType'], ['select', 'switch', 'radio', 'checkbox']) && isset($val['define'])) {
                $selectList .= $this->buildSelectModel($field, $val['define']);
            }
        }

        $extendNamespaceArray = explode($this->DS, $this->modelFilename);
        $extendNamespace = null;
        if (count($extendNamespaceArray) > 1) {
            array_pop($extendNamespaceArray);
            $extendNamespace = '\\' . implode('\\', $extendNamespaceArray);
        }

        $modelValue = \tools\Hs::replaceTemplate(
            $this->getTemplate("model{$this->DS}model"),
            [
                'modelName'      => $this->modelName,
                'modelNamespace' => "app\admin\model{$extendNamespace}",
                'table'          => $this->table,
                'deleteTime'     => $this->delete ? '"delete_time"' : 'false',
                'relationList'   => $relationList,
                'selectList'     => $selectList,
                'dateTransform'  => $this->buildDateTransformModel(),
            ]);
        $this->fileList[$modelFile] = $modelValue;

        // 关联模型
        foreach ($this->relationArray as $key => $val) {
            $relationModelFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}model{$this->DS}{$val['modelFilename']}.php";

            // todo 判断关联模型文件是否存在, 存在就不重新生成文件, 防止关联模型文件被覆盖
            $relationModelClass = "\\app\\admin\\model\\{$val['modelFilename']}";
            if (class_exists($relationModelClass) && method_exists(new $relationModelClass, 'getName')) {
                $tableName = (new $relationModelClass)->getName();
                if (\tools\Hs::humpToLine(lcfirst($tableName)) == \tools\Hs::humpToLine(lcfirst($key))) {
                    continue;
                }
            }

            $extendNamespaceArray = explode($this->DS, $val['modelFilename']);
            $extendNamespace = null;
            if (count($extendNamespaceArray) > 1) {
                array_pop($extendNamespaceArray);
                $extendNamespace = '\\' . implode('\\', $extendNamespaceArray);
            }

            $relationModelValue = \tools\Hs::replaceTemplate(
                $this->getTemplate("model{$this->DS}model"),
                [
                    'modelName'      => $val['modelName'],
                    'modelNamespace' => "app\admin\model{$extendNamespace}",
                    'table'          => $key,
                    'deleteTime'     => $val['delete'] ? '"delete_time"' : 'false',
                    'relationList'   => '',
                    'selectList'     => '',
                ]);
            $this->fileList[$relationModelFile] = $relationModelValue;
        }
        return $this;
    }

    /**
     * 初始化视图
     * @return $this
     */
    protected function renderView()
    {
        // 列表页面
        $viewIndexFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}view{$this->DS}{$this->viewFilename}{$this->DS}index.html";
        $viewIndexValue = \tools\Hs::replaceTemplate(
            $this->getTemplate("view{$this->DS}index"),
            [
                'controllerUrl' => $this->controllerUrl,
                'dataScopeTab'  => $this->buildDataScopeTab(),
            ]);
        $this->fileList[$viewIndexFile] = $viewIndexValue;

        // 添加页面
        $viewAddFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}view{$this->DS}{$this->viewFilename}{$this->DS}add.html";
        $addFormList = '';
        foreach ($this->tableColumns as $field => $val) {

            if (in_array($field, ['id', 'create_time'])) {
                continue;
            }

            $templateFile = "view{$this->DS}module{$this->DS}input";
            $define = '';
            $relation = isset($val['relation']) ? $val['relation'] : [];

            // 关联外键：弹窗选表格，提交 ID、显示名称；*_name 冗余列不再单独占一行，改为隐藏域随选择回填
            if (!empty($val['syncFrom'])) {
                $templateFile = "view{$this->DS}module{$this->DS}sync";
            } elseif (!empty($relation)) {
                $templateFile = "view{$this->DS}module{$this->DS}relation";
            } elseif ($val['formType'] == 'image') {
                $templateFile = "view{$this->DS}module{$this->DS}image";
            } elseif ($val['formType'] == 'images') {
                $templateFile = "view{$this->DS}module{$this->DS}images";
                $define = isset($val['define']) ? $val['define'] : '|';
            } elseif ($val['formType'] == 'file') {
                $templateFile = "view{$this->DS}module{$this->DS}file";
            } elseif ($val['formType'] == 'files') {
                $templateFile = "view{$this->DS}module{$this->DS}files";
                $define = isset($val['define']) ? $val['define'] : '|';
            } elseif ($val['formType'] == 'editor') {
                $templateFile = "view{$this->DS}module{$this->DS}editor";
            } elseif ($val['formType'] == 'date') {
                $templateFile = "view{$this->DS}module{$this->DS}date";
                // 注释里显式写了 (year|month|date|time|datetime) 以注释为准；没写或写了非法值时
                // 按列类型收敛：DATE 只选日期，DATETIME / TIMESTAMP 带时间，不再一律 datetime
                $define = (isset($val['define']) && !empty($val['define'])) ? $val['define'] : '';
                if (!in_array($define, ['year', 'month', 'date', 'time', 'datetime'])) {
                    $define = $this->dateDefineByType($val['type'] ?? '');
                }
                if ($define === null) {
                    $define = 'datetime';
                }
            } elseif ($val['formType'] == 'radio') {
                $templateFile = "view{$this->DS}module{$this->DS}radio";
                if (isset($val['define']) && !empty($val['define'])) {
                    $define = $this->buildRadioView($field, '{in name="k" value="' . $val['default'] . '"}checked=""{/in}');
                }
            } elseif ($val['formType'] == 'checkbox') {
                $templateFile = "view{$this->DS}module{$this->DS}checkbox";
                if (isset($val['define']) && !empty($val['define'])) {
                    $define = $this->buildCheckboxView($field, '{in name="k" value="' . $val['default'] . '"}checked=""{/in}');
                }
            } elseif ($val['formType'] == 'select') {
                $templateFile = "view{$this->DS}module{$this->DS}select";
                if (isset($val['bindRelation'])) {
                    $define = $this->buildOptionView($val['bindRelation']);
                } elseif (isset($val['define']) && !empty($val['define'])) {
                    $define = $this->buildOptionView($field);
                }
            } elseif ($val['formType'] == 'switch') {
                $templateFile = "view{$this->DS}module{$this->DS}switch";
                $define = $this->buildSwitchText($val['define'] ?? []);
            } elseif (in_array($field, ['remark']) || $val['formType'] == 'textarea') {
                $templateFile = "view{$this->DS}module{$this->DS}textarea";
            }

            $addFormList .= \tools\Hs::replaceTemplate(
                $this->getTemplate($templateFile),
                [
                    'comment'      => $val['comment'],
                    'field'        => $field,
                    'required'     => $this->buildRequiredHtml($val['required']),
                    'value'        => empty($relation) ? (string)$val['default'] : '',
                    'define'       => $define,
                    'checked'      => (string)($val['default'] ?? '') === '1' ? 'checked' : '',
                    'syncFrom'     => isset($val['syncFrom']) ? $val['syncFrom'] : '',
                    'source'       => empty($relation) ? '' : $relation['source'],
                    'displayField' => empty($relation) ? '' : $relation['display'],
                    'displayLabel' => empty($relation) ? '' : $relation['displayLabel'],
                    'pk'           => empty($relation) ? '' : $relation['pk'],
                    'cols'         => empty($relation) ? '' : $relation['cols'],
                    'syncField'    => empty($relation) ? '' : $relation['syncField'],
                    'valueText'    => '',
                ]);
        }
        $viewAddValue = \tools\Hs::replaceTemplate(
            $this->getTemplate("view{$this->DS}form"),
            [
                'formList' => $addFormList,
                // 新增页没有主键：占位必须给空串，漏传会把 {{primaryKeyInput}} 原样渲染到页面上
                'primaryKeyInput' => '',
            ]);
        $this->fileList[$viewAddFile] = $viewAddValue;


        // 编辑页面
        $viewEditFile = "{$this->rootDir}app{$this->DS}admin{$this->DS}view{$this->DS}{$this->viewFilename}{$this->DS}edit.html";
        $editFormList = '';
        foreach ($this->tableColumns as $field => $val) {

            if (in_array($field, ['id', 'create_time'])) {
                continue;
            }

            $templateFile = "view{$this->DS}module{$this->DS}input";

            $define = '';
            $value = '{$row.' . $field . '|default=\'\'}';
            $relation = isset($val['relation']) ? $val['relation'] : [];

            // 关联外键：弹窗选表格；*_name 冗余列不展示（选择框已显示名称），只留隐藏域回填
            if (!empty($val['syncFrom'])) {
                $templateFile = "view{$this->DS}module{$this->DS}sync";
            } elseif (!empty($relation)) {
                $templateFile = "view{$this->DS}module{$this->DS}relation";
            } elseif ($val['formType'] == 'image') {
                $templateFile = "view{$this->DS}module{$this->DS}image";
            } elseif ($val['formType'] == 'images') {
                $templateFile = "view{$this->DS}module{$this->DS}images";
            } elseif ($val['formType'] == 'file') {
                $templateFile = "view{$this->DS}module{$this->DS}file";
            } elseif ($val['formType'] == 'files') {
                $templateFile = "view{$this->DS}module{$this->DS}files";
            } elseif ($val['formType'] == 'editor') {
                $templateFile = "view{$this->DS}module{$this->DS}editor";
                $value = '{$row.' . $field . '|raw|default=\'\'}';
            } elseif ($val['formType'] == 'date') {
                $templateFile = "view{$this->DS}module{$this->DS}date";
                // 口径同 add.html：注释显式写了的以注释为准，没写按列类型收敛
                $define = (isset($val['define']) && !empty($val['define'])) ? $val['define'] : '';
                if (!in_array($define, ['year', 'month', 'date', 'time', 'datetime'])) {
                    $define = $this->dateDefineByType($val['type'] ?? '');
                }
                if ($define === null) {
                    $define = 'datetime';
                }
            } elseif ($val['formType'] == 'radio') {
                $templateFile = "view{$this->DS}module{$this->DS}radio";
                if (isset($val['define']) && !empty($val['define'])) {
                    $define = $this->buildRadioView($field, '{in name="k" value="$row.' . $field . '"}checked=""{/in}');
                }
            } elseif ($val['formType'] == 'checkbox') {
                $templateFile = "view{$this->DS}module{$this->DS}checkbox";
                if (isset($val['define']) && !empty($val['define'])) {
                    $define = $this->buildCheckboxView($field, '{in name="k" value="$row.' . $field . '"}checked=""{/in}');
                }
            } elseif ($val['formType'] == 'select') {
                $templateFile = "view{$this->DS}module{$this->DS}select";
                if (isset($val['bindRelation'])) {
                    $define = $this->buildOptionView($val['bindRelation'], '{in name="k" value="$row.' . $field . '"}selected=""{/in}');
                } elseif (isset($val['define']) && !empty($val['define'])) {
                    $define = $this->buildOptionView($field, '{in name="k" value="$row.' . $field . '"}selected=""{/in}');
                }
            } elseif ($val['formType'] == 'switch') {
                $templateFile = "view{$this->DS}module{$this->DS}switch";
                $define = $this->buildSwitchText($val['define'] ?? []);
            } elseif (in_array($field, ['remark']) || $val['formType'] == 'textarea') {
                $templateFile = "view{$this->DS}module{$this->DS}textarea";
                $value = '{$row.' . $field . '|raw|default=\'\'}';
            }

            $editFormList .= \tools\Hs::replaceTemplate(
                $this->getTemplate($templateFile),
                [
                    'comment'      => $val['comment'],
                    'field'        => $field,
                    'required'     => $this->buildRequiredHtml($val['required']),
                    'value'        => $value,
                    'define'       => $define,
                    'checked'      => '{if condition="$row.' . $field . ' eq 1"}checked{/if}',
                    'syncFrom'     => isset($val['syncFrom']) ? $val['syncFrom'] : '',
                    'source'       => empty($relation) ? '' : $relation['source'],
                    'displayField' => empty($relation) ? '' : $relation['display'],
                    'displayLabel' => empty($relation) ? '' : $relation['displayLabel'],
                    'pk'           => empty($relation) ? '' : $relation['pk'],
                    'cols'         => empty($relation) ? '' : $relation['cols'],
                    'syncField'    => empty($relation) ? '' : $relation['syncField'],
                    'valueText'    => empty($relation) ? '' : ('{$row.' . $field . '_text|default=\'\'}'),
                ]);
        }
        $viewEditValue = \tools\Hs::replaceTemplate(
            $this->getTemplate("view{$this->DS}form"),
            [
                'formList' => $editFormList,
                // 编辑页必须带主键：表单没被 JS 接管时会走原生提交，原有 ?id= 会丢，控制器拿不到主键
                'primaryKeyInput' => '<input type="hidden" name="id" value="{$row.id|default=\'\'}">',
            ]);
        $this->fileList[$viewEditFile] = $viewEditValue;

        return $this;
    }

    /**
     * 初始化JS
     * @return $this
     */
    protected function renderJs()
    {
        $jsFile = "{$this->rootDir}public{$this->DS}static{$this->DS}admin{$this->DS}js{$this->DS}{$this->jsFilename}.js";

        $indexCols = "    {type: 'checkbox'},\r";

        // 主表字段
        foreach ($this->tableColumns as $field => $val) {

            // 冗余名称列（如 customer_name）：外键列已经显示名称，列表不再重复出一列；值仍随表单隐藏域提交
            if (!empty($val['syncFrom'])) {
                continue;
            }

            if (isset($val['relation'])) {
                // 列表显示关联名称：控制器已把 {字段}_text 补进每一行，取不到时退回原始 ID
                $templateValue = "{field: '{$field}', title: '{$val['comment']}', templet: function(d){return d.{$field}_text || d.{$field};}}";
            } elseif ($val['formType'] == 'image') {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}', templet: ea.table.image}";
            } elseif ($val['formType'] == 'images') {
                continue;
            } elseif ($val['formType'] == 'file') {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}', templet: ea.table.url}";
            } elseif ($val['formType'] == 'files') {
                continue;
            } elseif ($val['formType'] == 'editor') {
                continue;
            } elseif (in_array($val['formType'], ['select', 'checkbox', 'radio']) && isset($val['define']) && !empty($val['define'])) {
                // 注释里写明的控件标记优先于按字段名猜的开关：status 写了 {select} 就按下拉显示
                $values = json_encode($val['define'], JSON_UNESCAPED_UNICODE);
                $templateValue = "{field: '{$field}', search: 'select', selectList: {$values}, title: '{$val['comment']}'}";
            } elseif (in_array($field, $this->switchFields)) {
                if (isset($val['define']) && !empty($val['define'])) {
                    $values = json_encode($val['define'], JSON_UNESCAPED_UNICODE);
                    $templateValue = "{field: '{$field}', search: 'select', selectList: {$values}, title: '{$val['comment']}', templet: ea.table[\"switch\"]}";
                } else {
                    $templateValue = "{field: '{$field}', title: '{$val['comment']}', templet: ea.table[\"switch\"]}";
                }
            } elseif ($val['formType'] === 'switch') {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}', templet: ea.table[\"switch\"]}";
            } elseif (in_array($val['formType'], ['select', 'checkbox', 'radio'])) {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}'}";
            } elseif (in_array($field, ['remark'])) {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}', templet: ea.table.text}";
            } elseif (in_array($field, $this->sortFields)) {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}', edit: 'text'}";
            } elseif($field=='id') {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}',width: 80}";
            }else {
                $templateValue = "{field: '{$field}', title: '{$val['comment']}'}";
            }

            $indexCols .= $this->formatColsRow("{$templateValue},\r");
        }

        // 关联表
        foreach ($this->relationArray as $table => $tableVal) {
            $table = \tools\Hs::lineToHump($table);
            foreach ($tableVal['tableColumns'] as $field => $val) {
                if ($val['formType'] == 'image') {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}', templet: ea.table.image}";
                } elseif ($val['formType'] == 'images') {
                    continue;
                } elseif ($val['formType'] == 'file') {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}', templet: ea.table.url}";
                } elseif ($val['formType'] == 'files') {
                    continue;
                } elseif ($val['formType'] == 'editor') {
                    continue;
                } elseif ($val['formType'] == 'select') {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}'}";
                } elseif (in_array($field, ['remark'])) {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}', templet: ea.table.text}";
                } elseif (in_array($field, $this->switchFields)) {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}', templet: ea.table[\"switch\"]}";
                } elseif (in_array($field, $this->sortFields)) {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}', edit: 'text'}";
                } else {
                    $templateValue = "{field: '{$table}.{$field}', title: '{$val['comment']}'}";
                }

                $indexCols .= $this->formatColsRow("{$templateValue},\r");
            }
        }

        $indexCols .= $this->formatColsRow("{width: 150, title: '操作', templet: ea.table.tool},\r");

        $jsValue = \tools\Hs::replaceTemplate(
            $this->getTemplate("static{$this->DS}js"),
            [
                'controllerUrl' => $this->controllerUrl,
                'indexCols'     => $indexCols,
            ]);
        $this->fileList[$jsFile] = $jsValue;
        return $this;
    }

    /**
     * 检测文件
     * @return $this
     */
    protected function check()
    {
        // 是否强制性
        if ($this->force) {
            return $this;
        }
        foreach ($this->fileList as $key => $val) {
            if (is_file($key)) {
                throw new FileException("文件已存在：{$key}");
            }
        }
        return $this;
    }

    /**
     * 开始生成
     * @return array
     */
    public function create()
    {
        $this->check();
        foreach ($this->fileList as $key => $val) {

            // 判断文件夹是否存在,不存在就创建
            $fileArray = explode($this->DS, $key);
            array_pop($fileArray);
            $fileDir = implode($this->DS, $fileArray);
            if (!is_dir($fileDir)) {
                mkdir($fileDir, 0775, true);
            }

            // 写入
            file_put_contents($key, $val);
        }
        return array_keys($this->fileList);
    }

    /**
     * 开始删除
     * @return array
     */
    public function delete()
    {
        $deleteFile = [];
        foreach ($this->fileList as $key => $val) {
            if (is_file($key)) {
                unlink($key);
                $deleteFile[] = $key;
            }
        }
        return $deleteFile;
    }

    /**
     * 检测字段后缀
     * @param $string
     * @param $array
     * @return bool
     */
    protected function checkContain($string, $array)
    {
        foreach ($array as $vo) {
            if (substr($string, 0, strlen($vo)) === $vo) {
                return true;
            }
        }
        return false;
    }

    /**
     * 按列类型推日期控件的精度（注释里没写 (define) 时用）
     * @param string $type SHOW FULL COLUMNS 的 Type，如 date / datetime(3) / timestamp / time / year
     * @return string|null null 表示不是日期列（varchar、int 等靠字段名或注释认成日期的，仍按 datetime）
     */
    protected function dateDefineByType($type)
    {
        $type = strtolower(trim((string)$type));
        // datetime 必须先于 date 判断（strpos('datetime', 'date') === 0），timestamp 同理
        if (strpos($type, 'datetime') === 0 || strpos($type, 'timestamp') === 0) {
            return 'datetime';
        }
        if (strpos($type, 'date') === 0) {
            return 'date';
        }
        if (strpos($type, 'time') === 0) {
            return 'time';
        }
        if (strpos($type, 'year') === 0) {
            return 'year';
        }
        return null;
    }

    /**
     * 格式化表单行
     * @param $value
     * @return string
     */
    protected function formatColsRow($value)
    {
        return "                    {$value}";
    }

    /**
     * 获取对应的模板信息
     * @param $name
     * @return false|string
     */
    protected function getTemplate($name)
    {
        return file_get_contents("{$this->dir}{$this->DS}templates{$this->DS}{$name}.code");
    }

}