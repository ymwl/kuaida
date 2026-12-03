<?php
namespace app\admin\controller;
use app\common\service\UploadService;
class UpFiles extends Common
{
    /**
     * 秒传/断点检查（校验与查询逻辑统一在 UploadService::md5Check）
     *
     * checkType=1 整文件（主表，按 zoneTotalMd5 + ext）
     * checkType=2 分块（分片表，按 zoneTotalMd5 + zoneMd5）
     */
    public function md5Check(){
        if($this->request->isPost()){
            return json(UploadService::md5Check($this->request->post()));
        }
    }

    /**
     * 合并分片（合并与登记逻辑统一在 UploadService::merge）
     */
    public function merge(){
        if($this->request->isPost()){
            return json(UploadService::merge($this->request->post('filemd5'), ['admin_id' => $this->admin['admin_id']]));
        }
        return json(['code'=>0,'msg'=>'请求不合法']);
    }
}
