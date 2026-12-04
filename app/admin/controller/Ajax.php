<?php
namespace app\admin\controller;
use app\common\controller\AdminController;
use app\common\service\UploadService;
use think\db\Query;
use think\facade\Db;
use think\facade\Filesystem;
use think\facade\Lang;


class Ajax extends AdminController{
    public function getRegion(){
        $Region=\think\facade\Db::name("region");
        $map['pid']=input("pid");
        $map['type']=input("type");
        $list=$Region->where($map)->select();
        echo json_encode($list);

    }

    /**
     * 加载语言包
     */
    public function lang()
    {

        $header = ['Content-Type' => 'application/javascript'];
        if (!env('APP_DEBUG', false)) {
            $offset = 30 * 60 * 60 * 24; // 缓存一个月
            $header['Cache-Control'] = 'public';
            $header['Pragma'] = 'cache';
            $header['Expires'] = gmdate("D, d M Y H:i:s", time() + $offset) . " GMT";
        }

        $controller = $this->request->get('controller');

        //默认只加载了控制器对应的语言名，你还根据控制器名来加载额外的语言包
        $this->loadlang($controller);
        return jsonp(Lang::get(), 200, $header, ['json_encode_param' => JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE]);
    }

    public function initAdmin(){
        $lang = Lang::getLangSet();
        $cache_key='initAdmin_' .$this->admin['admin_id'].$lang;
        $cacheData = cache($cache_key);
        if (!empty($cacheData)) {
            return json($cacheData);
        }
        $where=[];
        $where[]=['menustatus','=','1'];
        $where[]=['status','=','1'];
        if($this->admin['group_id']>1){
            $rules=\think\facade\Db::name('auth_group')->where('id','=',$this->admin['group_id'])->value('rules');
            if(!$rules){
                $rules='';
            }
            $rules=trim($rules,',');
            $where[]=['id','in',$rules];
        }
        $authRule = \think\facade\Db::name('auth_rule')->field('id,title,icon,href,pid,target')->where($where)->order('sort ASC,id ASC')->select()->toArray();
        // 后台固定页：指向的菜单节点不存在（例如所属插件已卸载、出厂包没预置插件）时回退到欢迎页，
        // 否则 iframe 会去加载一个不存在的地址，登录后第一眼就是错误页
        $fixedPage  = trim((string)($this->system['fixedpage'] ?? ''));
        $home_title = $fixedPage !== '' ? \think\facade\Db::name('auth_rule')->where('href','=',$fixedPage)->value('title') : '';
        $home_href  = $home_title ? myurl($fixedPage) : myurl('index/main');
        $data = [
            'homeInfo' => ['title'=>$home_title?$home_title:fy('Home'), 'icon'=>"fa fa-home",'href'=> $home_href],
            'menuInfo' => $this->getMenu(0,$authRule),
        ];
        cache($cache_key,$data);
        return json($data);
    }

    protected function getMenu($pid, $authRule)
    {
        // O(n) 构建：先按pid分组，再迭代构建树
        $grouped = [];
        foreach ($authRule as $v) {
            // 权限检查
            if (!empty($v['href']) && $this->admin['group_id'] != 1) {
                if ($this->adminRules && !in_array($v['id'], $this->adminRules)) {
                    continue; // 无权限，跳过
                }
            }
            // 处理URL和标题
            if (!empty($v['href'])) {
                $v['href'] = myurl($v['href']);
            }
            $v['title'] = fy($v['title']);
            $grouped[$v['pid']][] = $v;
        }

        if (!isset($grouped[$pid])) {
            return [];
        }

        $treeList = [];
        foreach ($grouped[$pid] as $node) {
            $child = $this->getMenu($node['id'], []) ?: [];
            // 递归查找子节点时直接从grouped中取
            if (isset($grouped[$node['id']])) {
                $child = [];
                foreach ($grouped[$node['id']] as $childNode) {
                    $grandChild = isset($grouped[$childNode['id']]) ? $this->buildChildTree($childNode['id'], $grouped) : [];
                    if (!empty($grandChild)) {
                        $childNode['child'] = $grandChild;
                    }
                    if (!empty($childNode['href']) || !empty($grandChild)) {
                        $child[] = $childNode;
                    }
                }
                if (!empty($child)) {
                    $node['child'] = $child;
                }
            }
            if (!empty($node['href']) || !empty($child)) {
                $treeList[] = $node;
            }
        }
        return $treeList;
    }

    /**
     * 递归构建子树（利用已分组的索引）
     */
    private function buildChildTree($pid, &$grouped)
    {
        if (!isset($grouped[$pid])) return [];
        $tree = [];
        foreach ($grouped[$pid] as $node) {
            $child = $this->buildChildTree($node['id'], $grouped);
            if (!empty($child)) {
                $node['child'] = $child;
            }
            if (!empty($node['href']) || !empty($child)) {
                $tree[] = $node;
            }
        }
        return $tree;
    }


    /**
     * 上传文件
     */
    public function upload()
    {
        $this->checkPostRequest();
        $post = $this->request->post();
        $file = $this->request->file('file');

        try {
            if (!empty($post['zoneTotalCount'])) {
                // 分片接收（zone 参数校验、跳过真实 MIME 与图片结构校验均在服务层处理）
                $result = UploadService::saveChunk($file, $post, [
                    'source'     => 'admin',
                    'check_type' => true,
                    'type'       => $post['type'] ?? null,
                ]);
            } else {
                $result = UploadService::save($file, [
                    'source'     => 'admin',
                    'check_type' => true,
                    'type'       => $post['type'] ?? null,
                    'record'     => true,
                    'instant'    => true,
                    'context'    => ['admin_id' => $this->admin['admin_id']],
                ]);
            }
            return json($result);

        } catch (\Exception $e) {
            \think\facade\Log::error('Upload error: '.$e->getMessage(), ['file'=>$e->getFile(), 'line'=>$e->getLine()]);
            // 生产环境不暴露文件路径
            $msg = env('APP_DEBUG', false) ? $e->getMessage().'。'.$e->getFile().':'.$e->getLine() : '上传失败，请稍后重试';
            return json(['code'=>0,'msg' => $msg]);

        }
    }


    public function uploadUeditor()
    {
        $action = (string)$this->request->get('action', '');

        // 图片/涂鸦/视频/附件四个动作改走框架统一上传服务：登记 system_uploadfile、
        // 同文件秒传返回既有地址，白名单与大小沿用 config/upload.php
        if (in_array($action, ['uploadimage', 'uploadscrawl', 'uploadvideo', 'uploadfile'], true)) {
            return $this->uploadUeditorSave($action);
        }

        // 在线管理 / 在线附件 / 在线视频三个列表已从编辑器界面移除；接口一并拒绝，
        // 避免有人直接调 URL 枚举目录、批量拿到文件地址。返回空列表而不是报错，
        // 这样即使某处缓存了旧前端也只是看不到东西，不会弹错
        if (in_array($action, ['listimage', 'listfile'], true)) {
            return json(['state' => 'SUCCESS', 'list' => [], 'start' => 0, 'total' => 0]);
        }

        // config / 远程抓图仍走 UEditor 原生逻辑
        require $this->app->getRootPath().'public/static/ueditor/php/controller.php';
    }

    /**
     * UEditor 上传动作转交 UploadService，并把结果转成 UEditor 约定的 JSON 结构
     *
     * @param string $action uploadimage / uploadscrawl / uploadvideo / uploadfile
     */
    private function uploadUeditorSave($action)
    {
        $tmpPath = '';
        $originalName = '';

        try {
            if ($action === 'uploadscrawl') {
                // 涂鸦提交的是 data:image/xxx;base64,... 字符串，先落成临时文件再交给上传服务
                $file = $this->scrawlToFile();
                if (is_array($file)) {
                    return json($file);
                }
                $tmpPath = $file->getPathname();
                $originalName = $file->getOriginalName();
            } else {
                $file = $this->request->file('upfile');
                if (empty($file)) {
                    return json(['state' => '未找到上传文件']);
                }
                $originalName = $file->getOriginalName();
            }

            // 不传 allow_ext / allow_size，后缀、大小、真实 MIME 全部按 config/upload.php
            $result = UploadService::save($file, [
                'source'  => 'ueditor',
                'record'  => true,
                'instant' => true,
                'context' => ['admin_id' => $this->admin['admin_id']],
            ]);

            if (empty($result['code'])) {
                return json(['state' => $result['msg'] ?? '上传失败']);
            }

            $url = attrUrl((string)$result['url']);
            $ext = strtolower(pathinfo($url, PATHINFO_EXTENSION));

            return json([
                'state'    => 'SUCCESS',
                'url'      => $url,
                'title'    => basename($url),
                'original' => $originalName,
                'type'     => $ext === '' ? '' : '.' . $ext,
                'size'     => $file->getSize(),
            ]);
        } catch (\think\exception\ValidateException $e) {
            // 校验失败（后缀/大小/类型不允许）直接把中文原因交给编辑器展示
            return json(['state' => $e->getMessage()]);
        } catch (\Exception $e) {
            \think\facade\Log::error('UEditor upload error: '.$e->getMessage(), ['file'=>$e->getFile(), 'line'=>$e->getLine()]);
            $msg = env('APP_DEBUG', false) ? $e->getMessage().'。'.$e->getFile().':'.$e->getLine() : '上传失败，请稍后重试';
            return json(['state' => $msg]);
        } finally {
            if ($tmpPath !== '' && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * 涂鸦 base64 转临时文件（不写 public，交给 UploadService 统一落盘与登记）
     *
     * @return \think\file\UploadedFile|array 成功返回文件对象，失败返回 UEditor 错误结构
     */
    private function scrawlToFile()
    {
        $data = (string)$this->request->post('upfile', '');
        if (!preg_match('/^data:image\/(png|jpeg|jpg|gif);base64,/', $data, $m)) {
            return ['state' => '涂鸦数据格式不正确'];
        }

        $raw = base64_decode(substr($data, strlen($m[0])), true);
        if ($raw === false || $raw === '') {
            return ['state' => '涂鸦数据为空'];
        }

        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $tmp = tempnam(sys_get_temp_dir(), 'fhx_scrawl_');
        if ($tmp === false) {
            return ['state' => '临时文件创建失败'];
        }

        // tempnam 不带后缀，改名后 UploadService 才能识别扩展名并分流存储目录
        $tmpPath = $tmp . '.' . $ext;
        if (!rename($tmp, $tmpPath) || file_put_contents($tmpPath, $raw) === false) {
            @unlink($tmp);
            return ['state' => '涂鸦临时文件写入失败'];
        }

        return new \think\file\UploadedFile($tmpPath, 'scrawl.' . $ext, 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext), UPLOAD_ERR_OK, true);
    }

    /**
     * 汉字转拼音
     */
    public function pinyin(){
        if($this->request->isPost()){
            $name=$this->request->post('name','','trim');
            $res=\fhx\Pinyin::result($name);
            $this->success('转换成功','',$res);
        }
    }


}
