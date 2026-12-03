<?php

namespace app\admin\controller;


use app\admin\service\RemotePackage;
use app\admin\service\UpgradeBackup;
use app\common\controller\AdminController;

//技术支持 w w w . 8 0 z x . c o m
class Cloud extends AdminController
{
    public function update(){
        if (!function_exists('fsockopen')) {
            $this->error('本站：PHP环境不支持fsockopen，升级失败');
        }
        // 执行下载文件
        $version=config('version');
        $tempPath=app()->getRuntimePath().'temp';

        if(!is_dir($tempPath)){
            mkdir($tempPath,0777,true);
        }



        set_time_limit(0);

        $domain=$_SERVER['HTTP_HOST'];
        $license=$this->system['license_key'];
        if(empty($license)){
            $this->error('自动升级需要购买授权：请到「系统设置 - 基础配置」填写授权秘钥，或联系服务商微信 zrwx978');
        }
//        domain={$domain}&license={$license}&build={$version['build']}&php=".PHP_VERSION."&no={$version['no']}
        $data=[
            'domain'=>$domain,
            'license'=>$license,
            'build'=>$version['build'],
            'php'=>PHP_VERSION,
            'email'=>\think\facade\Db::name('admin')->cache('admin_email')->where('email','<>','')->order('admin_id','asc')->value('email')?:'',
            'no'=>$version['no']
        ];
        $res=httpRequest('https://cloud.laikephp.com/index/fhx.version/upgrade','POST',$data);
        $res_arr=json_decode($res,true);
        if($res_arr){
            if($res_arr['code']==1){
                $url=isset($res_arr['url'])?$res_arr['url']:'';
                if($url){
//进入文件下载
                    $fileName = basename((string)parse_url($url, PHP_URL_PATH));
                    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
                        $fileName = 'update.zip';
                    }
                    $localFile = $tempPath.DIRECTORY_SEPARATOR.$fileName; // 临时存储路径

                    // 只认自家 https 域名并校验证书，证书不过就地停下，不再继续解压
                    try {
                        RemotePackage::download($url, $localFile);
                    } catch (\Exception $e) {
                        $this->error($e->getMessage());
                    }

                    //下载完成执行解压
                    if (!class_exists('ZipArchive')) {
                        $this->error('PHP环境解压类ZipArchive没有开启，升级失败');
                    }

                    $zip = new \ZipArchive;//新建一个ZipArchive的对象
                    /*
                    通过ZipArchive的对象处理zip文件
                    $zip->open这个方法的参数表示处理的zip文件名。
                    如果对zip文件对象操作成功，$zip->open这个方法会返回TRUE
                    */
                    if ($zip->open($localFile) === TRUE) {
                        // 解压前：先校验条目路径，再把即将被覆盖的旧文件留底。
                        // 留底不成功就中止，不带着“没备份”的风险往下走。
                        try {
                            $rootPath = app()->getRootPath();
                            RemotePackage::assertEntries($zip, $rootPath);
                            $backup = UpgradeBackup::create($zip, $rootPath, [
                                'admin_id' => (int) ($this->admin['admin_id'] ?? 0),
                                'from'     => (string) ($version['version'] ?? ''),
                                'to'       => (string) ($res_arr['version'] ?? ''),
                            ]);
                        } catch (\Exception $e) {
                            $zip->close();//关闭处理的zip文件
                            @unlink($localFile);
                            $this->error($e->getMessage());
                        }

                        try {
                            // 解压前逐条校验路径，防 zip slip 把文件写到项目根之外
                            RemotePackage::extract($zip, app()->getRootPath());
                        } catch (\Exception $e) {
                            $zip->close();//关闭处理的zip文件
                            @unlink($localFile);
                            $this->error($e->getMessage() . '。旧文件已备份在 ' . $backup['dir'] . '，可点"还原上次整包升级"退回');
                        }
                        $zip->close();//关闭处理的zip文件
                        $updateSql=app()->getRootPath().'update/'.$res_arr['version'].'.sql';
                        if(is_file($updateSql)){
                            // 数据库不做整库备份，只把本次 SQL 涉及的表留一份结构底稿（不含数据）
                            try {
                                $tables = UpgradeBackup::tablesFromSql($updateSql);
                                if ($tables) {
                                    UpgradeBackup::dumpSchema($backup['abs'], $tables);
                                }
                            } catch (\Throwable $e) {
                                // 结构底稿失败不阻断升级
                            }
                            \tools\Hs::sql($updateSql);
                        }
                        @unlink($localFile);
                        $msg='升级完成';
                        if($res_arr['count']>1){
                            $msg="升级到版本{$res_arr['version']}成功";
                        }
                        $msg .= '；旧文件已留底 ' . $backup['dir'] . '（覆盖 ' . $backup['overwritten'] . ' 个、新增 ' . $backup['added'] . ' 个，' . UpgradeBackup::humanBytes($backup['bytes']) . '）';
                        $this->success($msg,null,['count'=>$res_arr['count'],'version'=>$res_arr['version'],'backup'=>$backup['dir']]);
                    }else{
                        @unlink($localFile);
                        $this->error('打开升级包失败');
                    }

                }
                $this->success($res_arr['msg']);
            }else{
                $this->error($res_arr['msg']);
            }
        }else{
            $this->error($res);
        }

    }

    /**
     * 还原上一次在线升级覆盖过的文件（只退文件，数据库不还原）
     *
     * 升级炸掉最常见的原因是旧文件被覆盖（客户二开被盖、版本不兼容直接 500），
     * 这类事故把文件退回去就能恢复，不需要数据库备份。
     */
    public function restore(){
        if ((int) ($this->admin['group_id'] ?? 0) !== 1) {
            $this->error('只有超级管理员可以还原升级');
        }

        try {
            $res = UpgradeBackup::restore(
                (string) input('post.backup', ''),
                app()->getRootPath(),
                (int) ($this->admin['admin_id'] ?? 0)
            );
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }

        $msg = '已还原 ' . $res['restored'] . ' 个文件，删掉升级新增的 ' . $res['removed'] . ' 个文件（数据库未改动）';
        if ($res['skipped']) {
            $msg .= '；' . count($res['skipped']) . ' 个没处理成功：' . implode('、', array_slice($res['skipped'], 0, 5));
        }
        $msg .= '。还原前的当前内容另存在 ' . $res['stamp'];

        $this->success($msg, null, $res);
    }
}
