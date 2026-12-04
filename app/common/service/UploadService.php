<?php

namespace app\common\service;

use think\facade\Db;
use think\facade\Filesystem;
use think\facade\Log;

/**
 * 上传服务（框架层统一实现）
 *
 * 收敛全站文件接收链路：校验（后缀/大小/真实 MIME/图片结构）→ 存储（按来源分目录）
 * → 分片（秒传检查、分块入库、合并）→ 登记（system_uploadfile / system_zone_uploadfile）。
 * 调用端点仅保留各自差异：鉴权、字段级收紧、响应格式包装。
 *
 * 上传路径规则：/upload/{来源}/images|attach/{Ymd}/{文件名}
 *   来源=admin（后台）/ index（前台模块）/ 插件名（addons 插件，如 formcollect），
 *   未指定时回落 common；二级 images（图片扩展名）/ attach（其余）沿用既有分流约定。
 *
 * 调用方：
 *   - admin Ajax::upload            登录态接收端点（直传 + 分片；直传登记文件表并开启秒传）
 *   - admin UpFiles::md5Check/merge 秒传/断点检查与分片合并（合并登记文件表）
 *   - formcollect Index::upload     插件公开接收端点（直传；登记文件表 admin_id=0，开启秒传；字段级限制由调用方收紧）
 *
 * 秒传约定：直传命中同 md5+扩展名的既有记录时直接复用既有 URL，不新增登记行，
 * 文件归属保持第一个上传者的记录（admin_id 不变）。
 *
 * 不纳入本服务的上传入口：
 *   - UEditor 的 config / 在线管理列表 / 远程抓图（第三方原生逻辑）；
 *     图片、涂鸦、视频、附件四个上传动作已接入本服务（来源 ueditor，白名单与大小沿用全站配置）
 */
class UploadService
{
    /** 图片类扩展名（存储目录分流用；按扩展名小写比较） */
    const PIC_EXTS = ['gif', 'jpeg', 'png', 'bmp', 'jpg'];

    /** 参与图片结构校验的扩展名（getimagesize 不支持 ico/avif，不纳入） */
    const PIC_CHECK_EXTS = ['jpg', 'jpeg', 'png', 'gif'];

    /**
     * 直传接收：校验 + 存储（可选登记文件表）
     *
     * @param \think\File|\think\file\UploadedFile|null $file 上传文件
     * @param array $opts [
     *   'source'     => string 上传来源（admin / index / 插件名；缺省 common），决定存储一级目录
     *   'allow_ext'  => string 后缀白名单（逗号串；缺省取全站配置，调用方只允许收紧）
     *   'allow_size' => int    大小上限（字节；缺省取全站配置）
     *   'check_type' => bool   是否按 admin 端点校验 post type 参数（缺省 false）
     *   'type'       => string 请求 post('type')（check_type=true 时参与校验）
     *   'record'     => bool   是否登记 system_uploadfile（缺省 false）
     *   'instant'    => bool   是否开启秒传（ md5+扩展名 命中已有记录且物理文件存在时
     *                           直接复用既有 URL，不重复存储/登记；缺省 false）
     *   'context'    => array  登记时的附加字段（如 admin_id）
     * ]
     * @return array ['code'=>1|0,'msg'=>...,'url'=>...,'data'=>['url'=>...],'exist'=>0|1]
     */
    public static function save($file, array $opts = [])
    {
        $source = self::normalizeSource($opts['source'] ?? 'common');
        if ($source === '') {
            Log::warning('上传来源标识非法, 上传者IP: ' . getRealIp(), ['source' => (string)($opts['source'] ?? '')]);
            return ['code' => 0, 'msg' => '上传来源标识非法'];
        }

        $uploadConfig = config('upload');
        $allowExt  = !empty($opts['allow_ext']) ? $opts['allow_ext'] : $uploadConfig['upload_allow_ext'];
        $allowSize = intval(!empty($opts['allow_size']) ? $opts['allow_size'] : $uploadConfig['upload_allow_size']);

        $rule = [
            'file|文件' => "require|file|fileExt:{$allowExt}|fileSize:{$allowSize}|fileMime:{$uploadConfig['upload_allow_realmime']}",
        ];
        $data = ['file' => $file];
        if (!empty($opts['check_type'])) {
            $rule['type|指定上传类型有误'] = "in:{$uploadConfig['upload_allow_mime']}";
            $data['type'] = $opts['type'] ?? null;
        }
        validate($rule)->check($data);

        $fileExt = strtolower($file->getOriginalExtension());

        // 秒传：同 md5+扩展名的历史记录且物理文件存在时直接复用既有 URL
        //（既有记录入库前已过同样的内容校验，同 md5 即同内容，无需重复校验与存储）
        if (!empty($opts['instant'])) {
            $md5 = $file->md5();
            $exist = Db::name('system_uploadfile')->field('url,file_path')
                ->where('md5', '=', $md5)
                ->where('file_ext', '=', $fileExt)
                ->find();
            if ($exist && file_exists(public_path() . $exist['file_path'])) {
                return ['code' => 1, 'msg' => '上传成功', 'url' => $exist['url'], 'data' => ['url' => $exist['url']], 'exist' => 1];
            }
        }

        // 图片类扩展名追加真实图片结构校验（getimagesize 不支持 ico/avif，不纳入）
        if (in_array($fileExt, self::PIC_CHECK_EXTS, true)
            && function_exists('getimagesize') && @getimagesize($file->getRealPath()) === false) {
            Log::warning('上传图片内容校验失败, 上传者IP: ' . getRealIp(), ['file' => $file->getOriginalName()]);
            return ['code' => 0, 'msg' => '图片文件内容无效'];
        }

        $url = self::store($file, $fileExt, $source);

        if (!empty($opts['record'])) {
            $row = array_merge([
                'upload_type'   => 'local',
                'original_name' => $file->getOriginalName(),
                'mime_type'     => $file->getOriginalMime(),
                'file_ext'      => $fileExt,
                'url'           => $url,
                'file_path'     => $url,
                'file_size'     => $file->getSize(),
                'create_time'   => time(),
                'md5'           => $file->md5(),
            ], (array)($opts['context'] ?? []));
            Db::name('system_uploadfile')->insert($row);
        }

        return ['code' => 1, 'msg' => '上传成功', 'url' => $url, 'data' => ['url' => $url]];
    }

    /**
     * 分片接收：校验 zone 参数与文件本身，落分片表
     *
     * 分片不具备完整文件特征，跳过真实 MIME 与图片结构校验（沿用既有约定）；
     * zone 标识与序号限定为 32 位十六进制/纯数字，防止异常字符进入分片表并用于合并路径拼接。
     *
     * @param \think\File|\think\file\UploadedFile|null $file 分片文件
     * @param array $post 请求 post 数据（zoneMd5/zoneTotalMd5/zoneNowIndex/zoneTotalCount）
     * @param array $opts 同 save()（source/check_type/type/allow_ext/allow_size）
     * @return array ['code'=>1|0,'msg'=>...]
     */
    public static function saveChunk($file, array $post, array $opts = [])
    {
        $zoneMd5      = (string)($post['zoneMd5'] ?? '');
        $zoneTotalMd5 = (string)($post['zoneTotalMd5'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/i', $zoneMd5) || !preg_match('/^[a-f0-9]{32}$/i', $zoneTotalMd5)
            || !ctype_digit((string)($post['zoneNowIndex'] ?? '')) || !ctype_digit((string)($post['zoneTotalCount'] ?? ''))) {
            Log::warning('分片上传参数非法, 上传者IP: ' . getRealIp(), ['zoneMd5' => $zoneMd5, 'zoneTotalMd5' => $zoneTotalMd5]);
            return ['code' => 0, 'msg' => '分片参数格式非法'];
        }

        $source = self::normalizeSource($opts['source'] ?? 'common');
        if ($source === '') {
            Log::warning('上传来源标识非法, 上传者IP: ' . getRealIp(), ['source' => (string)($opts['source'] ?? '')]);
            return ['code' => 0, 'msg' => '上传来源标识非法'];
        }

        $uploadConfig = config('upload');
        $allowExt  = !empty($opts['allow_ext']) ? $opts['allow_ext'] : $uploadConfig['upload_allow_ext'];
        $allowSize = intval(!empty($opts['allow_size']) ? $opts['allow_size'] : $uploadConfig['upload_allow_size']);

        $rule = [
            'file|文件' => "require|file|fileExt:{$allowExt}|fileSize:{$allowSize}",
        ];
        $data = ['file' => $file];
        if (!empty($opts['check_type'])) {
            $rule['type|指定上传类型有误'] = "in:{$uploadConfig['upload_allow_mime']}";
            $data['type'] = $opts['type'] ?? null;
        }
        validate($rule)->check($data);

        $fileExt  = strtolower($file->getOriginalExtension());
        $savename = self::store($file, $fileExt, $source);

        Db::name('system_zone_uploadfile')->insert([
            'upload_type'   => 'local',
            'original_name' => $file->getOriginalName(),
            'mime_type'     => $file->getOriginalMime(),
            'file_ext'      => $fileExt,
            'url'           => $savename,
            'file_path'     => $savename,
            'create_time'   => time(),
            'md5'           => $zoneMd5,
            'chunk_index'   => $post['zoneNowIndex'],
            'chunk_count'   => $post['zoneTotalCount'],
            'total_md5'     => $zoneTotalMd5,
        ]);

        return ['code' => 1, 'msg' => '上传成功', 'url' => $savename, 'data' => ['url' => $savename]];
    }

    /**
     * 秒传/断点检查（checkType=1 整文件主表；checkType=2 分片表）
     *
     * @param array $post checkType/zoneTotalMd5/zoneMd5/ext
     * @return array ['code'=>1,'exist'=>1|0,'data'=>...]
     */
    public static function md5Check(array $post)
    {
        $checkType = intval($post['checkType'] ?? 0);
        if ($checkType === 1) {
            $info = Db::name('system_uploadfile')->field('url,file_path,upload_type')
                ->where('md5', '=', (string)($post['zoneTotalMd5'] ?? ''))
                ->where('file_ext', '=', (string)($post['ext'] ?? ''))
                ->find();
            if ($info && file_exists(public_path() . $info['file_path'])) {
                return ['code' => 1, 'msg' => fy('Get successful'), 'exist' => 1, 'data' => $info];
            }
            return ['code' => 1, 'msg' => '文件不存在', 'exist' => 0];
        }
        if ($checkType === 2) {
            $info = Db::name('system_zone_uploadfile')->field('url,file_path,upload_type')
                ->where('total_md5', '=', (string)($post['zoneTotalMd5'] ?? ''))
                ->where('md5', '=', (string)($post['zoneMd5'] ?? ''))
                ->find();
            if ($info && file_exists(public_path() . $info['file_path'])) {
                return ['code' => 1, 'msg' => fy('Get successful'), 'exist' => 1, 'data' => $info];
            }
            return ['code' => 1, 'msg' => '文件不存在', 'exist' => 0];
        }
        return ['code' => 0, 'msg' => '请求参数不合法'];
    }

    /**
     * 合并分片并登记文件表
     *
     * @param string $filemd5 整文件 md5（32 位十六进制，来自客户端，参与保存路径拼接）
     * @param array $context 登记 system_uploadfile 的附加字段（如 admin_id）
     * @return array ['code'=>1|0,'msg'=>...,'url'=>...]
     */
    public static function merge($filemd5, array $context = [])
    {
        $filemd5 = (string)$filemd5;
        // 限定 32 位十六进制，防止 ../ 路径穿越
        if (!preg_match('/^[a-f0-9]{32}$/i', $filemd5)) {
            Log::warning('合并请求文件标识非法, 上传者IP: ' . getRealIp(), ['filemd5' => $filemd5]);
            return ['code' => 0, 'msg' => '文件标识格式非法'];
        }

        $info = Db::name('system_zone_uploadfile')
            ->field('url,file_ext,file_path,upload_type,chunk_count,total_md5,mime_type,original_name')
            ->where('total_md5', '=', $filemd5)
            ->order('chunk_index ASC')
            ->select();
        if (!$info) {
            return ['code' => 0, 'msg' => '需要合成的文件信息不存在'];
        }

        $count = count($info);
        // 扩展名取自分片表，重新按上传白名单校验，防止异常值进入保存路径
        $uploadConfig = config('upload');
        if (!in_array(strtolower((string)$info[0]['file_ext']), explode(',', (string)$uploadConfig['upload_allow_ext']), true)) {
            Log::warning('合并文件扩展名非法, 上传者IP: ' . getRealIp(), ['file_ext' => $info[0]['file_ext'], 'filemd5' => $filemd5]);
            return ['code' => 0, 'msg' => '文件类型不允许'];
        }

        $rootDir = (string)Filesystem::getDiskConfig('public', 'root');
        // 合并目标与分片同源：从分片记录的存储路径解析来源目录（旧记录解析不到回落 common）
        $source = self::resolveSourceFromPath((string)$info[0]['file_path']);
        $path = in_array(strtolower((string)$info[0]['file_ext']), self::PIC_EXTS, true)
            ? 'upload' . DIRECTORY_SEPARATOR . $source . DIRECTORY_SEPARATOR . 'images'
            : 'upload' . DIRECTORY_SEPARATOR . $source . DIRECTORY_SEPARATOR . 'attach';
        $put_path = $path . DIRECTORY_SEPARATOR . date('Ymd') . DIRECTORY_SEPARATOR;
        if (!is_dir($rootDir . DIRECTORY_SEPARATOR . $put_path)) {
            mkdir($rootDir . DIRECTORY_SEPARATOR . $put_path, 0755, true);
        }
        $save_path = $put_path . $filemd5 . '.' . $info[0]['file_ext'];

        if ($count == $info[0]['chunk_count']) {
            $url = str_replace(DIRECTORY_SEPARATOR, '/', DIRECTORY_SEPARATOR . $save_path);
            if (!file_exists(public_path() . $save_path)) {
                $fp = fopen(public_path() . $save_path, "ab");
                foreach ($info as $v) {
                    $tmp_file = public_path() . $v['file_path'];
                    $handle = fopen($tmp_file, "rb");
                    fwrite($fp, fread($handle, filesize($tmp_file)));
                    fclose($handle);
                    unset($handle);
                    unlink($tmp_file); // 合并完毕的分片即删
                }
                fclose($fp);

                Db::name('system_zone_uploadfile')->where('total_md5', '=', $filemd5)->delete();
                Db::name('system_uploadfile')->insert(array_merge([
                    'upload_type'   => 'local',
                    'original_name' => $info[0]['original_name'],
                    'mime_type'     => $info[0]['mime_type'],
                    'file_ext'      => $info[0]['file_ext'],
                    'url'           => $url,
                    'file_path'     => $url,
                    'file_size'     => filesize(public_path() . $save_path) ?: 0,
                    'create_time'   => time(),
                    'md5'           => $filemd5,
                ], $context));
            }
            return ['code' => 1, 'msg' => '上传成功', 'url' => $url, 'data' => ['url' => $url]];
        }
        return ['code' => 0, 'msg' => '块缺失'];
    }

    /**
     * 存储：图片/附件目录分流 + 路径规范化（/upload/... 前导斜杠）
     *
     * @param \think\File|\think\file\UploadedFile $file
     * @param string $fileExt 已转小写的扩展名
     * @return string 相对路径（形如 /upload/images/20261004/xxx.png）
     */
    private static function store($file, $fileExt, $source)
    {
        $path = in_array($fileExt, self::PIC_EXTS, true)
            ? 'upload/' . $source . '/images'
            : 'upload/' . $source . '/attach';
        $savename = Filesystem::disk('public')->putFile($path, $file);
        $savename = str_replace(DIRECTORY_SEPARATOR, '/', $savename);
        if (strpos($savename, '/') !== 0) {
            $savename = '/' . $savename;
        }
        return $savename;
    }

    /**
     * 来源标识规范化：仅允许小写字母/数字/下划线（目录名拼接安全），不合法返回空串
     */
    private static function normalizeSource($source)
    {
        $source = strtolower(trim((string)$source));
        return preg_match('/^[a-z0-9_]{1,30}$/', $source) ? $source : '';
    }

    /**
     * 从存储路径解析来源目录：/upload/{来源}/{images|attach}/... → 来源；旧格式解析不到回落 common
     */
    private static function resolveSourceFromPath($path)
    {
        if (preg_match('#^/upload/([a-z0-9_]{1,30})/(?:images|attach)/#i', $path, $m)) {
            return strtolower($m[1]);
        }
        return 'common';
    }
}
