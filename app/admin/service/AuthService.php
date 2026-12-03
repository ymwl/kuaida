<?php
declare(strict_types=1);

namespace app\admin\service;

use app\common\service\AbstractService;
use app\common\service\CacheService;
use app\exception\AuthenticationException;
use think\facade\Db;

/**
 * 权限认证服务
 * 统一管理用户权限检查、角色判断等认证授权逻辑
 */
class AuthService extends AbstractService
{
    /**
     * 公共动作白名单：不需要权限节点、所有登录用户都能用的框架自带接口（小写）
     *
     * 这是全项目唯一一份清单，后台拦截（Common）与体检命令（auth:check）都引用它。
     * 过去两处各写一份、靠注释约定「必须保持一致」，加一条忘另一条就会出现
     * 「后台能进、体检报未登记」这种自相矛盾的报告，排查很费劲。
     *
     * 列在这里的接口是页面本身就依赖的（上传、地区、拼音、首屏、退出等），
     * 既不适合做成可配置的权限项，也不能拦。只写精确的控制器/动作，不用通配符——
     * 否则同一控制器以后新增的危险方法会被顺带放行。
     *
     * @var array
     */
    const PUBLIC_ACTIONS = [
        'ajax/getregion',
        'ajax/lang',
        'ajax/initadmin',
        'ajax/upload',
        'ajax/uploadueditor',
        'ajax/pinyin',
        'upfiles/md5check',
        'upfiles/merge',
        'index/index',
        'index/main',
        'index/logout',
        'index/language',
        'general/profile',
    ];

    /**
     * 缓存服务实例
     * @var CacheService
     */
    protected CacheService $cacheService;

    /**
     * 初始化
     */
    protected function initialize(): void
    {
        $this->cacheService = CacheService::instance();
    }

    /**
     * 检查用户权限（旧接口，保留原有「管理员不存在就抛异常」的约定）
     *
     * 判定本身统一走 can()，这里不再自己写一套，避免两边口径慢慢分叉。
     *
     * @param int $adminId 管理员ID
     * @param string $path 当前访问路径
     * @return bool 是否有权限
     * @throws AuthenticationException
     */
    public function checkPermission(int $adminId, string $path): bool
    {
        if (empty($this->cacheService->getAdminPermission($adminId))) {
            throw new AuthenticationException('管理员信息不存在');
        }
        return $this->can($adminId, $path);
    }

    /**
     * 判断管理员能否访问某个权限路径
     *
     * 后台鉴权的判定最终都落到这里：后端拦截走 resolve()，checkPermission() 走 can()。
     * 不处理公共动作白名单——白名单属于后台入口规则，由调用方决定。
     *
     * @param int    $adminId 管理员ID
     * @param string $path    控制器/动作（小写）
     * @param bool   $strict  没登记节点的动作是否拒绝；默认拒绝（只有超管能用）
     * @return bool
     */
    public function can(int $adminId, string $path, bool $strict = true): bool
    {
        $adminData = $this->cacheService->getAdminPermission($adminId);
        if (empty($adminData)) {
            return false;
        }
        $groupId = (int)($adminData['group_id'] ?? 0);
        // 超管不读节点缓存，与历史行为一致
        if ($this->isSuperAdmin($groupId)) {
            return true;
        }
        list($allowed) = $this->evaluate(
            $groupId,
            $this->splitRules($adminData),
            $this->cacheService->getAuthRuleInfo($path),
            $strict
        );
        return $allowed;
    }

    /**
     * 解析一次后台请求的权限上下文：结论 + 操作日志要用的记账数据
     *
     * Common::initialize() 用它一次算完，判定和记账不用各查一遍缓存。
     * 公共动作白名单、行内「快速修改」跟随编辑节点，属于后台入口规则，由调用方决定后传入。
     *
     * @param int         $adminId      管理员ID
     * @param string      $path         控制器/动作（小写）
     * @param string|null $fallbackPath 主路径没登记节点时改用的节点（行内 modify 用编辑节点）
     * @return array{group_id:int, rules:array, rule:array|null, href_id:int|null, allowed:bool, reason:string}
     */
    public function resolve(int $adminId, string $path, ?string $fallbackPath = null): array
    {
        $adminData = $this->cacheService->getAdminPermission($adminId);
        $groupId = (int)($adminData['group_id'] ?? 0);
        $rules = $this->splitRules($adminData);

        $rule = $this->cacheService->getAuthRuleInfo($path);
        if (empty($rule) && null !== $fallbackPath && '' !== $fallbackPath) {
            $rule = $this->cacheService->getAuthRuleInfo($fallbackPath);
        }

        list($allowed, $reason) = $this->evaluate($groupId, $rules, $rule);

        return [
            'group_id' => $groupId,
            'rules'    => $rules,
            'rule'     => $rule,
            'href_id'  => !empty($rule['authopen']) ? (int)$rule['id'] : null,
            'allowed'  => $allowed,
            'reason'   => $reason,
        ];
    }

    /**
     * 权限判定（唯一实现）
     *
     * 顺序不能调换：超管全放行 → 没登记节点一律拒绝 → authopen=0 是管理员明确放开 → 看组内是否勾选
     *
     * @param int        $groupId 用户组ID（1 为超管）
     * @param array      $rules   管理员已勾选的节点ID
     * @param array|null $rule    节点信息（id / authopen），null 表示没登记
     * @param bool       $strict  没登记节点时是否拒绝
     * @return array{0:bool, 1:string} 结论 + 原因（原因供调用方决定提示语）
     */
    protected function evaluate(int $groupId, array $rules, ?array $rule, bool $strict = true): array
    {
        if ($this->isSuperAdmin($groupId)) {
            return [true, 'super'];
        }
        if (empty($rule)) {
            return $strict ? [false, 'no_node'] : [true, 'no_node_open'];
        }
        if (empty($rule['authopen'])) {
            return [true, 'authopen_off'];
        }
        // 两边统一成字符串再比：节点ID可能来自数据库字符串，也可能已被 intval 处理过
        if (in_array((string)$rule['id'], array_map('strval', $rules), true)) {
            return [true, 'granted'];
        }
        return [false, 'no_permission'];
    }

    /**
     * 从管理员权限快照里取出已勾选的节点ID
     * @param array|null $adminData 权限快照
     * @return array
     */
    protected function splitRules(?array $adminData): array
    {
        return array_filter(explode(',', (string)($adminData['rules'] ?? '')));
    }

    /**
     * 获取管理员权限规则列表
     * @param int $adminId 管理员ID
     * @return array 权限规则ID数组
     */
    public function getAdminRules(int $adminId): array
    {
        $adminData = $this->cacheService->getAdminPermission($adminId);
        if (empty($adminData) || empty($adminData['rules'])) {
            return [];
        }
        return array_map('intval', explode(',', $adminData['rules']));
    }

    /**
     * 判断是否超级管理员
     * @param int $groupId 用户组ID
     * @return bool
     */
    public function isSuperAdmin(int $groupId): bool
    {
        return $groupId === 1;
    }

    /**
     * 获取管理员所属用户组信息
     * @param int $adminId 管理员ID
     * @return array|null
     */
    public function getAdminGroup(int $adminId): ?array
    {
        return $this->cacheService->getAdminPermission($adminId);
    }

    /**
     * 清除管理员权限缓存
     * @param int $adminId 管理员ID
     * @return bool
     */
    public function clearPermissionCache(int $adminId): bool
    {
        return $this->cacheService->clearAdminPermission($adminId);
    }
}
