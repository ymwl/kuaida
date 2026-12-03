<?php
// 浏览器上报 MIME 白名单（客户端自报值，兼容 Windows 等环境上报的变体 MIME）
$allowMime = 'image/gif,image/jpeg,video/x-msvideo,text/plain,image/png,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/x-zip-compressed,application/x-rar-compressed,application/vnd.rar,application/vnd.android,application/vnd.android.package-archive,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/pdf,image/x-icon,image/vnd.microsoft.icon,video/mp4,image/avif,audio/mpeg,text/csv,application/x-pkcs12,application/x-pem-file';

return [
    'upload_type'=>'local',
    'upload_allow_ext'=>'doc,docx,gif,ico,icon,jpg,mp3,mp4,p12,pem,png,rar,jpeg,csv,xls,xlsx,zip,apk,txt,pdf,avif',
    'upload_allow_size'=>'204800000',
    // 浏览器上报 MIME 白名单（type 字段校验用）
    'upload_allow_mime'=>$allowMime,
    // 真实 MIME（finfo 内容探测，fileMime 校验用）：在上报白名单基础上补充探测差异值——
    // 部分环境 libmagic 无法识别 zip/avif，会返回 application/octet-stream；rar 返回 application/x-rar；
    // 空文件返回 application/x-empty；OLE 系文档（doc/xls）可能返回 cdfv2 变体
    'upload_allow_realmime'=>$allowMime . ',application/octet-stream,application/x-rar,application/x-empty,inode/x-empty,application/x-ole-storage,application/cdfv2',
    'upload_allow_type'=>'local,alioss,qnoss,txcos',
    'alioss_access_key_id'=>'填你的',
    'alioss_access_key_secret'=>'填你的',
    'alioss_endpoint'=>'填你的',
    'alioss_bucket'=>'填你的',
    'alioss_domain'=>'填你的',
    'txcos_secret_id'=>'填你的',
    'txcos_secret_key'=>'填你的',
    'txcos_region'=>'填你的',
    'tecos_bucket'=>'填你的',
    'qnoss_access_key'=>'填你的',
    'qnoss_secret_key'=>'填你的',
    'qnoss_bucket'=>'填你的',
    'qnoss_domain'=>'填你的',
];
