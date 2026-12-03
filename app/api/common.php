<?php

use Firebase\JWT\JWT;
use think\facade\Cache;
use think\facade\Db;

/**
 * 注：验证码校验函数 checkCaptcha($sid, $code) 已下沉到全局公共函数库
 * app/common/functions/security.php，与生成端 \app\api\controller\Yzm 的 key.cap.{sid}
 * 缓存约定配套，供 api 应用与各插件（如 formcollect 提交）统一调用，此处不再重复定义。
 */

/**
 * @param string $type
 * @param array $params
 * @return string
 */
function getToken($params ,$exp)
{
    $host = app()->request->host();
    $time = time();

    $params += [
        'iss' => $host,
        'aud' => $host,
        'iat' => $time,
        'nbf' => $time,
//        'exp' => strtotime('+5 days'),
        'exp' =>$exp,
    ];

    $token = JWT::encode($params, config('app.app_key'),'HS256');
    return $token;
}

/**
 * 生成 token 唯一 ID（32 位 hex，写入 JWT payload 与 admin_token 表）
 *
 * @return string
 */
function genTokenId(): string
{
    return bin2hex(random_bytes(16));
}

/**
 * 签发登录 token（单点登录）：同一 admin_id 仅保留最新一条有效记录
 *
 * 流程：生成 token_id → 删除该 admin_id 全部旧记录 → 签发 JWT（payload 含 token_id）→ 入库。
 * 续签场景请勿调用本函数（会踢掉自己），应直接更新 admin_token 记录（见 refreshtoken）。
 *
 * @param int    $adminId  员工ID
 * @param string $username 用户名
 * @param int    $exp      过期时间戳
 * @return array [token, token_id, expire]
 */
function issueLoginToken(int $adminId, string $username, int $exp): array
{
    $tokenId = genTokenId();
    $token = getToken([
        'admin_id' => $adminId,
        'username' => $username,
        'token_id' => $tokenId,
    ], $exp);

    // 单点登录：新 token 入库前删除该 admin_id 下所有旧 token，
    // 并同步清除旧 token_id 的 60s 校验缓存（否则被顶替设备最长 60s 内仍可通过校验）
    $oldTokenIds = Db::name('admin_token')->where('admin_id', $adminId)->column('token_id');
    Db::name('admin_token')->where('admin_id', $adminId)->delete();
    foreach ($oldTokenIds as $oldTokenId) {
        clearSsoTokenCache((string)$oldTokenId);
    }
    // 顺带清理全表过期记录（走 idx_expire 索引）：防止离职/停用账号的过期 token 永久遗留，
    // 登录频率低，清理开销可忽略；表规模稳定在「活跃账号数 + 近 14 天登录过的账号数」
    try {
        Db::name('admin_token')->where('expire', '<', time())->delete();
    } catch (\Throwable $e) {
        // 清理失败不影响登录主流程
    }

    $time = time();
    Db::name('admin_token')->insert([
        'token_id'    => $tokenId,
        'admin_id'    => $adminId,
        'token'       => $token,
        'expire'      => $exp,
        'create_time' => $time,
        'update_time' => $time,
    ]);

    return ['token' => $token, 'token_id' => $tokenId, 'expire' => $exp];
}

/**
 * 注销 token：按 token_id 删除 admin_token 记录（退出登录时调用）
 *
 * @param string $tokenId
 * @return void
 */
function revokeTokenByTokenId(string $tokenId): void
{
    if ($tokenId === '') {
        return;
    }
    Db::name('admin_token')->where('token_id', $tokenId)->delete();
    // 同步清除 60s 校验缓存：退出后立即失效（否则最长 60s 内该 token 仍可通过）
    clearSsoTokenCache($tokenId);
}

/**
 * 清除单点登录校验缓存（verifyTokenDb 的 60s share 通道缓存，key 前缀 sso_token_）
 *
 * 签发（顶替旧设备）、续签（token 内容更新）、注销、服务端过期删除记录后必须调用，
 * 否则旧校验结果最长存活 60 秒：顶替/退出后旧 token 仍可通过，或续签后新 token 被误判「被顶替」。
 *
 * @param string $tokenId
 * @return void
 */
function clearSsoTokenCache(string $tokenId): void
{
    if ($tokenId === '') {
        return;
    }
    try {
        Cache::store('share')->delete('sso_token_' . $tokenId);
    } catch (\Throwable $e) {
        // 缓存清理失败不影响主流程：最坏情况旧校验结果再存活 60s
    }
}
