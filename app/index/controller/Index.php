<?php
//技术支持微信：zrwx978
namespace app\index\controller;

use app\BaseController;
use think\facade\View;

class Index  extends BaseController{
    /**
     * 首页
     *
     * 品牌信息全部取自后台「系统设置 → 基础配置」：同一份模板在官方演示站显示产品首页，
     * 在客户部署的站点显示自家系统首页。页面不输出任何后台地址，后台入口由管理员另行告知。
     */
    public function index(){
        View::assign([
            'name'      => setting('name', '符号象快搭系统'),
            'favicon'   => (string)setting('favicon', ''),
            'notice'    => (string)setting('notice', ''),
            'copyright' => (string)setting('copyright', ''),
            // 备案号没有内置配置项，后台「系统设置」自行加一条 field=icp 即可显示
            'icp'       => (string)setting('icp', ''),
        ]);
        return View::fetch();
    }
}