<?php
declare(strict_types=1);

namespace app\common\service;

use think\facade\Cache;
use think\facade\Db;

/**
 * 统一缓存管理服务
 * 封装分层缓存策略，按数据特性设定不同的TTL
 */
class CacheService extends AbstractService
{
    /** @var int 权限数据缓存时间（1小时） */
    const TTL_PERMISSION = 3600;

    /** @var int 字段数据缓存时间（30分钟） */
    const TTL_FIELD = 1800;

    /** @var int 地区数据缓存时间（7天） */
    const TTL_REGION = 604800;

    /** @var int 模块数据缓存时间（1天） */
    const TTL_MODULE = 86400;

    /** @var string 权限缓存版本号键名 */
    const AUTH_CACHE_VERSION_KEY = 'auth_cache_version';

    /** @var string 权限缓存标签（权限菜单、路径节点映射、auth() 旧缓存都挂在这个标签下） */
    const AUTH_TAG = 'auth';

    /**
     * 获取系统配置缓存
     * 与 savecache('System') 共用同一份缓存（后台保存时重建），不再单独设 TTL
     * @return array
     */
    public function getSystemConfig(): array
    {
        $config = getsavecache('System');
        return is_array($config) ? $config : [];
    }

    /**
     * 获取管理员权限数据
     * @param int $adminId 管理员ID
     * @return array|null
     */
    public function getAdminPermission(int $adminId): ?array
    {
        return Cache::remember('admin_perm_' . $adminId, function () use ($adminId) {
            return Db::name('admin')->alias('a')
                ->field('a.group_id, ag.rules, ag.title as group_title')
                ->join('auth_group ag', 'a.group_id=ag.id', 'left')
                ->where('a.admin_id', $adminId)
                ->find();
        }, self::TTL_PERMISSION);
    }

    /**
     * 获取字段数据缓存
     * @param int|string $moduleId 模块ID
     * @return array
     */
    public function getFieldData($moduleId): array
    {
        return Cache::remember('field_data_' . $moduleId, function () use ($moduleId) {
            return Db::name('Field')
                ->order('sort')
                ->where('moduleid', '=', $moduleId)
                ->column('*', 'field');
        }, self::TTL_FIELD);
    }

    /**
     * 获取地区数据缓存
     * @param int $parentId 父级ID
     * @return array
     */
    public function getRegionData(int $parentId = 0): array
    {
        return Cache::remember('region_data_' . $parentId, function () use ($parentId) {
            return Db::name('area')
                ->where('parentid', $parentId)
                ->order('sort')
                ->select()
                ->toArray();
        }, self::TTL_REGION);
    }

    /**
     * 获取模块数据缓存
     * @return array
     */
    public function getModuleData(): array
    {
        return Cache::remember('module_data', function () {
            return Db::name('Module')
                ->where('status', '=', 1)
                ->order('sort')
                ->select()
                ->toArray();
        }, self::TTL_MODULE);
    }

    /**
     * 获取权限规则ID（只返回 authopen=1 的节点）
     *
     * 不走标签缓存：文件驱动的标签索引是「读出整个数组 → 追加 → 整体重写」，
     * 而这两个方法每个后台请求都会调用，高并发下会读到写一半的索引文件，
     * 触发框架 push() 的 "only array cache can be push"。
     * 改用普通键 + 版本号，权限变更时换版本即可整体失效（见 clearAuthCache）。
     *     * @param string $path 控制器/操作路径
     * @return int|null
     */
    public function getAuthRuleId(string $path)
    {
        $normalizedPath = strtolower($path);
        $key = 'auth_rule_href_' . md5($normalizedPath) . '_' . $this->getAuthCacheVersion();

        $cached = Cache::get($key);
        if (null === $cached) {
            // 再包一层数组：节点不存在时原始值为 null，直接缓存 null 会被当成未命中反复查库
            $cached = [
                'v' => Db::name('auth_rule')
                ->whereRaw('LOWER(`href`)=:href AND authopen=1', ['href' => $normalizedPath])
                    ->value('id'),
            ];
            Cache::set($key, $cached, self::TTL_PERMISSION);
        }

        return $cached['v'];
    }

    /**
     * 获取权限节点完整信息（编号 + 是否校验），未登记返回 null
     *
     * 与 getAuthRuleId 的区别：这里把 authopen=0 的节点也一起返回。
     * 后台默认「没登记就拒绝」以后，「压根没登记」和「登记了但设成不校验」
     * 必须分开判断，只看 getAuthRuleId 会把后者误判成前者。
     *
     * 比对时两边都去掉下划线：URL 里的 config_group 和 ConfigGroup 是同一个
     * 控制器，库里两种写法都可能出现，不归一化会把已登记的节点误判成未登记。
     *
     * @param string $path 控制器/操作路径
     * @return array|null ['id' => int, 'authopen' => int]
     */
    public function getAuthRuleInfo(string $path): ?array
    {
        $normalizedPath = strtolower($path);
        $key = 'auth_rule_info_' . md5($normalizedPath) . '_' . $this->getAuthCacheVersion();

        $cached = Cache::get($key);
        if (null === $cached) {
            $row = Db::name('auth_rule')
                ->whereRaw("REPLACE(LOWER(`href`), '_', '')=:href", ['href' => str_replace('_', '', $normalizedPath)])
                ->field('id,authopen')
                ->find();
            // 同样包一层数组：未登记时值为 null，直接缓存 null 会被当成未命中反复查库
            $cached = [
                'v' => $row ? ['id' => (int) $row['id'], 'authopen' => (int) $row['authopen']] : null,
            ];
            Cache::set($key, $cached, self::TTL_PERMISSION);
        }

        return $cached['v'];
    }

    /**
     * 判断路径是否配置了权限节点（不看 authopen：开启校验 / 明确不校验都算已配置）
     *
     * 用于补「查不到节点就放行」的漏洞：导出这类数据外泄操作必须先有节点才允许访问。
     *
     * @param string $path 控制器/操作路径
     * @return bool
     */
    public function hasAuthRule(string $path): bool
    {
        $normalizedPath = strtolower($path);
        $key = 'auth_rule_exists_' . md5($normalizedPath) . '_' . $this->getAuthCacheVersion();

        $cached = Cache::get($key);
        if (null === $cached) {
            $cached = [
                'v' => (int) Db::name('auth_rule')
                ->whereRaw('LOWER(`href`)=:href', ['href' => $normalizedPath])
                    ->value('id'),
            ];
            Cache::set($key, $cached, self::TTL_PERMISSION);
        }

        return (bool) $cached['v'];
    }

    /**
     * 权限缓存版本号
     *
     * 版本号不设过期时间，缺失时按 1 处理；权限变更时写入新时间戳即可让旧键全部失效。
     *
     * @return string
     */
    protected function getAuthCacheVersion(): string
    {
        $version = Cache::get(self::AUTH_CACHE_VERSION_KEY);

        return $version ? (string) $version : '1';
    }

    /**
     * 按标签清除缓存
     * @param string $tag 缓存标签
     * @return bool
     */
    public function clearByTag(string $tag): bool
    {
        return Cache::tag($tag)->clear();
    }

    /**
     * 清除管理员权限缓存
     * @param int $adminId 管理员ID
     * @return bool
     */
    public function clearAdminPermission(int $adminId): bool
    {
        return Cache::delete('admin_perm_' . $adminId);
    }

    /**
     * 权限变更后让权限相关缓存整体失效
     *
     * 覆盖三处：
     * 1. auth 标签下的权限菜单与路径节点映射缓存；
     * 2. 带版本号的 auth_rule_href_* / auth_rule_exists_*，换版本号即全部失效；
     * 3. 管理员权限快照 admin_perm_{管理员ID}，按管理员编号或按用户组精准删除。
     *
     * @param int|null $adminId 受影响的管理员ID
     * @param int|null $groupId 受影响的管理员组ID（该组下管理员全部失效）
     * @return bool
     */
    public function clearAuthCache(?int $adminId = null, ?int $groupId = null): bool
    {
        Cache::tag(self::AUTH_TAG)->clear();
        Cache::set(self::AUTH_CACHE_VERSION_KEY, time());

        if (null !== $adminId) {
            Cache::delete('admin_perm_' . $adminId);
        }

        if (null !== $groupId) {
            $adminIds = Db::name('admin')->where('group_id', $groupId)->column('admin_id');
            foreach ($adminIds as $id) {
                Cache::delete('admin_perm_' . (int) $id);
            }
        }

        return true;
    }

    /**
     * 重建系统配置缓存
     * 与 savecache('System') 共用同一个键，直接重建，读取方无需等 TTL 过期
     * @return bool
     */
    public function clearSystemConfig(): bool
    {
        return is_array(savecache('System'));
    }

    /**
     * 清除字段数据缓存
     * @param int|string $moduleId 模块ID
     * @return bool
     */
    public function clearFieldData($moduleId): bool
    {
        return Cache::delete('field_data_' . $moduleId);
    }

    /**
     * 清除模块数据缓存
     * @return bool
     */
    public function clearModuleData(): bool
    {
        return Cache::delete('module_data');
    }

    /**
     * 清除所有业务缓存
     * @return bool
     */
    public function clearAll(): bool
    {
        return Cache::clear();
    }
}
