<?php

declare(strict_types=1);

namespace app\admin\service;

use Exception;
use Throwable;
use think\facade\Cache;
use think\facade\Config;
use think\facade\Db;
use think\facade\Lang;
use think\facade\Log;
use app\common\service\CacheService;

/**
 * 插件生命周期服务
 *
 * 负责编排插件的安装与卸载完整流程，包括：前置检查、数据库事务、
 * 菜单处理、SQL 执行、文件移动/清理以及缓存更新。
 */
class AddonLifecycle
{
    /**
     * 插件下载服务
     * @var AddonDownloader
     */
    protected AddonDownloader $downloader;

    /**
     * 插件文件管理服务
     * @var AddonFileManager
     */
    protected AddonFileManager $fileManager;

    /**
     * 插件演示数据管理服务
     * @var AddonDemoManager
     */
    protected AddonDemoManager $demoManager;

    /**
     * 构造函数
     */
    public function __construct()
    {
        $this->downloader  = new AddonDownloader();
        $this->fileManager = new AddonFileManager();
        $this->demoManager = new AddonDemoManager();
    }

    /**
     * 安装插件
     *
     * @param string $name 插件标识名
     * @param string|null $no 插件授权编号（云端下载时使用）
     * @param bool $importDemo 是否导入插件演示数据
     * @return array 安装结果（demo 为演示数据导入结果）
     * @throws Exception
     */
    public function install(string $name, ?string $no = null, bool $importDemo = false): array
    {
        $addonsPath = $this->getAddonsPath($name);
        $addonFile  = $addonsPath . 'Plugin.php';

        // 插件目录不存在时从云端下载
        if (!file_exists($addonFile)) {
            if (empty($no)) {
                throw new Exception('插件安装失败，请联系作者');
            }
            $license = $this->getLicenseKey();
            $this->downloader->download($name, $no, $license);
        }

        $class     = get_addons_instance($name);
        $addonInfo = $class->getInfo();

        // 与 upgrade() 同口径：install 才代表装过，status 只代表前台是否启用。
        // 用 status 判会放过「已安装但被停用」的插件，重跑一遍安装（含 install.sql 建表）。
        if (!empty($addonInfo['install'])) {
            throw new Exception('插件已安装，无需重新安装');
        }

        // 安装前清理插件包内可能残留的演示台账：demo_map.json 只应存在于运行时，
        // 打包时若误带开发机的台账，会导致新环境误判“演示数据已导入”。
        $demoMapFile = $addonsPath . AddonDemoManager::MAP_FILE;
        if (is_file($demoMapFile)) {
            @unlink($demoMapFile);
        }

        // 版本兼容性检查（info.json 未声明兼容性字段时自动跳过）
        $this->checkCompatibility($name, $addonInfo);

        $result = $class->install();
        if ($result === false) {
            throw new Exception('插件安装失败');
        }

        set_time_limit(0);
        ini_set('memory_limit', '-1');

        // 第一阶段：数据库事务（菜单 + install.sql）
        try {
            Db::startTrans();

            // 幂等保护：先清理该插件历史残留的权限节点（防止卸载不彻底或中途失败后重装重复插入）
            Db::name('auth_rule')->where('plugin', $name)->delete();

            // 添加菜单（直接 require 而非 get_addons_menu()：其内部 include_once
            // 在同一个 PHP 进程内重复调用会返回 true 而非菜单数组，导致重装时取 pid 报错）
            $menuFile = $addonsPath . 'menu.php';
            $menuConfig = is_file($menuFile) ? require $menuFile : [];
            if (!empty($menuConfig)) {
                $addonService = new AddonService();
                $addonService->addAddonMenu($menuConfig, $menuConfig[0]['pid'], $name);
            }

            // 执行安装 SQL
            $createdTables = [];
            $sqlFile = $addonsPath . 'install.sql';
            if (is_file($sqlFile)) {
                $prefix     = getDataBaseConfig('prefix');
                $sqlContent = file_get_contents($sqlFile) ?: '';
                // 校验插件表命名规范（新插件强制 addon_{name}_ 前缀，老插件白名单豁免）
                $this->checkTableNaming($sqlContent, $name);
                $createdTables = $this->parseCreatedTables($sqlContent);
                $this->executeSqlFile($sqlFile, $prefix);
            }

            Db::commit();
        } catch (Exception $e) {
            Db::rollback();
            throw $e;
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }

        // 菜单已重建，权限缓存立即失效
        CacheService::instance()->clearAuthCache();

        // 记录插件创建的数据表清单，供卸载时兜底清理
        if (!empty($createdTables)) {
            file_put_contents(
                $addonsPath . 'db_map.json',
                json_encode(['version' => 1, 'tables' => $createdTables], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            );
        }

        // 第二阶段：移动插件文件到项目目录（整体原子，全部移动成功才表示安装成功）
        $fileMap = [];
        $moved   = ['files' => [], 'map' => [], 'backups' => [], 'backup_dir' => ''];
        try {
            $plans = [
                [
                    'source'    => $addonsPath . 'app',
                    'target'    => root_path() . 'app',
                    'overwrite' => true,
                    'srcPrefix' => 'app' . DIRECTORY_SEPARATOR,
                    'dstPrefix' => 'app' . DIRECTORY_SEPARATOR,
                ],
                [
                    'source'    => $addonsPath . 'public',
                    'target'    => root_path() . 'public',
                    'overwrite' => true,
                    'srcPrefix' => 'public' . DIRECTORY_SEPARATOR,
                    'dstPrefix' => 'public' . DIRECTORY_SEPARATOR,
                ],
            ];

            // 整体原子移动，全部成功才返回映射；任一步失败 moveBatch 内部已回滚全部已移动文件
            // 覆盖宿主同名文件前已自动留底到 runtime/backup/addon_{name}_{时间戳}/
            $moved   = $this->fileManager->moveBatch($plans);
            $fileMap = $moved['map'];

            // 全部移动成功后才写入映射文件，作为「安装成功」的提交点（原子写入）
            if (!empty($fileMap)) {
                $this->writeMapFileAtomically($addonsPath . 'file_map.json', [
                    'version' => 1,
                    'files'   => $fileMap,
                ]);
            }
        } catch (Exception $e) {
            // 清理可能残留的映射文件，保证映射文件存在性 = 文件已全部移动到项目目录
            $mapFile = $addonsPath . 'file_map.json';
            if (is_file($mapFile)) {
                unlink($mapFile);
            }
            // 账本没写成也算安装失败：已移动到项目的文件退回插件目录，
            // 被覆盖掉的宿主旧文件从留底写回（moveBatch 自己抛出的场合两个清单都是空的，不会重复回滚）
            if (!empty($moved['map'])) {
                try {
                    $this->fileManager->moveBack($moved['map'], root_path(), $addonsPath);
                } catch (Throwable $ignore) {
                    Log::warning('插件安装回滚：文件退回插件目录失败 ' . $ignore->getMessage());
                }
            }
            if (!empty($moved['backups'])) {
                $this->fileManager->restoreBackups($moved['backups']);
            }
            throw new Exception('插件文件移动失败: ' . $e->getMessage());
        }

        // 第三阶段：应用插件补丁、更新配置与缓存
        try {
            // 应用插件补丁（对现有文件的增量修改，如后台框架 JS、配置文件）
            $this->applyPatches($addonsPath . 'patches');

            Config::set([], $name);

            $addonsList               = get_addons_list();
            $addonInfo['status']      = 1;
            $addonInfo['install']     = 1;
            $addonsList[$name]        = $addonInfo;
            Cache::set('addons_list', json_encode($addonsList));
            $class->setInfo($name, $addonsList[$name]);

            $this->clearCache();
        } catch (Exception $e) {
            // 回滚：还原已应用的补丁、将已移动的文件移回插件目录，
            // 再把被覆盖掉的宿主旧文件从留底写回（否则那些位置会变空）
            $this->revertPatches($addonsPath . 'patches');
            if (!empty($fileMap)) {
                try {
                    $this->fileManager->moveBack($fileMap, root_path(), $addonsPath);
                } catch (Throwable $ignore) {
                    // 退回失败不代表没得救：旧文件仍在留底里，下面的写回能补多少补多少
                    Log::warning('插件安装回滚：文件退回插件目录失败 ' . $ignore->getMessage());
                }
            }
            if (!empty($moved['backups'])) {
                $this->fileManager->restoreBackups($moved['backups']);
            }
            $mapFile = $addonsPath . 'file_map.json';
            if (is_file($mapFile)) {
                unlink($mapFile);
            }
            throw $e;
        }

        // 第四阶段：可选导入插件演示数据
        // 演示导入失败不回滚插件安装（插件本身已可用），失败信息随返回值交给后台提示。
        $demoResult = ['ok' => true, 'skipped' => true, 'msg' => '该插件未提供演示数据'];
        if ($importDemo) {
            try {
                if ($this->demoManager->hasDemo($addonsPath)) {
                    $demoResult         = $this->demoManager->import(
                        $name,
                        $addonsPath,
                        (int)session('admin.admin_id')
                    );
                    $demoResult['ok']   = true;
                }
            } catch (Throwable $e) {
                Log::warning('插件演示数据导入失败: ' . $name . ' ' . $e->getMessage());
                $demoResult = ['ok' => false, 'msg' => $e->getMessage()];
            }
        }

        return [
            'demo'   => $demoResult,
            'backup' => (string) ($moved['backup_dir'] ?? ''),
        ];
    }

    /**
     * 卸载插件
     *
     * @param string $name 插件标识名
     * @return void
     * @throws Exception
     */
    public function uninstall(string $name): void
    {
        $addonsPath = $this->getAddonsPath($name);
        $class      = get_addons_instance($name);

        $result = $class->uninstall();
        if ($result === false) {
            throw new Exception('插件卸载失败');
        }

        // 第零阶段：还原插件补丁（移除对现有文件的增量修改，保证卸载后无残留）
        $this->revertPatches($addonsPath . 'patches');

        // 第一阶段：数据库事务（删除菜单 + uninstall.sql）
        try {
            Db::startTrans();

            $menuConfig = get_addons_menu($name);
            if (!empty($menuConfig)) {
                Db::name('auth_rule')->where('plugin', $name)->delete();
            }

            $sqlFile = $addonsPath . 'uninstall.sql';
            if (is_file($sqlFile)) {
                $prefix = getDataBaseConfig('prefix');
                $this->executeSqlFile($sqlFile, $prefix);
            }

            Db::commit();
        } catch (Exception $e) {
            Db::rollback();
            throw $e;
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }

        // 菜单已删除，权限缓存立即失效
        CacheService::instance()->clearAuthCache();

        // 兜底清理插件残留数据（数据表、自定义字段配置、插件配置及缓存）
        $this->cleanupAddonData($name, $addonsPath);

        // 清理演示数据：演示表、system_field/system_model、已复制的演示文件与台账
        // 卸载场景不执行 demo_down.sql，插件自身的 uninstall.sql 已负责删除插件表。
        try {
            $this->demoManager->cleanup($name, $addonsPath, false);
        } catch (Throwable $e) {
            Log::warning('插件演示数据清理失败: ' . $name . ' ' . $e->getMessage());
        }

        // 第二阶段：根据 file_map.json 移回插件文件（整体原子，全部移回才表示卸载成功）
        // 账本文件缺失或内容损坏时不做文件移回，直接进入后续卸载流程：
        // 即「整体移回成功才删账本」，账本不存在则不删也不移、安全跳过。
        $mapFile = $addonsPath . 'file_map.json';
        if (is_file($mapFile)) {
            $mapData = json_decode((string)file_get_contents($mapFile), true);
            if (is_array($mapData) && !empty($mapData['files']) && is_array($mapData['files'])) {
                $this->fileManager->moveBack($mapData['files'], root_path(), $addonsPath);
            }
            // 文件全部移回成功后才删除映射文件，作为「卸载成功」的提交点；
            // moveBack 失败会向上抛异常并回滚，此处的 unlink 不会执行，映射文件保持存在。
            unlink($mapFile);
        }

        // 第三阶段：更新插件列表缓存与路由映射
        $addonsList                  = get_addons_list();
        $addonsList[$name]['status'] = 0;
        $addonsList[$name]['install'] = 0;
        Cache::set('addons_list', json_encode($addonsList));

        $class->setInfo($name, $addonsList[$name]);

        // 清掉本插件的伪静态地址。写盘必须交回 AddonService：同一份 config/addons.php 还被
        // 「保存插件配置」「启用/禁用插件」写入，那几路都经 writeAddonsConfig() 加文件锁
        // 并丢弃 hooks。自行 file_put_contents 会在并发时覆盖对方结果，还会把每请求
        // 重建的 hooks 投影当成配置固化进文件（插件卸掉后留下幽灵钩子名）。
        (new AddonService())->clearPluginRoutes($name);
        $this->clearCache();
    }

    /**
     * 升级插件
     *
     * @param string $name 插件标识名
     * @param string $no 插件授权编号
     * @param string $license 授权码
     * @param string $build 当前插件构建版本
     * @return array 包含 version（升级目标版本）和 count（升级包数量）
     * @throws Exception
     */
    public function upgrade(string $name, string $no, string $license, string $build): array
    {
        // 二开锁：存在 custom.lock 时禁止在线升级，必须在下载解压之前拦截
        $this->assertUpgradable($name);

        $class     = get_addons_instance($name);
        $addonInfo = $class->getInfo();

        // 「已安装」与「已启用」是两件事：install 才代表装过，status 只代表前台是否启用。
        // 停用中的插件同样允许升级（故障插件通常先停用、再等修版），这里只拦未安装；
        // 升级结束后按升级前的状态回写 info.json，避免升级把停用中的插件悄悄打开（见 syncUpgradeInfo）。
        if (empty($addonInfo['install'])) {
            throw new Exception('插件未安装，升级失败');
        }
        $enabledBefore = isset($addonInfo['status']) && $addonInfo['status'] == 1 ? 1 : 0;

        $result = $this->downloader->downloadUpgrade($name, $no, $license, $build);

        $addonsPath = $result['path'] . DIRECTORY_SEPARATOR;
        $version    = $result['version'];
        $count      = $result['count'];

        // 版本兼容性检查：升级包解压后 info.json 已更新，直接读取文件获取最新声明
        // （不用 getInfo() 避免取到同请求内的旧缓存）
        $this->checkCompatibility($name);

        // 菜单更新与升级 SQL 纳入事务，保证升级失败时可回滚（DDL 除外）
        try {
            Db::startTrans();

            // 更新菜单
            $menu = $addonsPath . 'update' . DIRECTORY_SEPARATOR . 'menu_' . $version . '.php';
            if (is_file($menu)) {
                $menuConfig = require_once($menu);
                if (!empty($menuConfig)) {
                    $addonService = new AddonService();
                    $addonService->updateMenu($menuConfig, $menuConfig[0]['pid'], $name);
                }
            }

            // 执行升级 SQL
            $updateSql = $addonsPath . 'update' . DIRECTORY_SEPARATOR . $version . '.sql';
            if (is_file($updateSql)) {
                \tools\Hs::sql($updateSql);
            }

            Db::commit();
        } catch (Exception $e) {
            Db::rollback();
            throw $e;
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }

        // 菜单已更新，权限缓存立即失效
        CacheService::instance()->clearAuthCache();

        // 文件分发 + 补丁应用 + file_map.json 合并（整体原子，任一步失败回滚文件与补丁）
        $upgradeMap     = [];
        $upgradeBackups = [];
        try {
            // 文件分发：将升级包中的 app/public 覆盖移动到项目目录（覆盖前自动留底）
            $distribute     = $this->distributeUpgradeFiles($name, $addonsPath);
            $upgradeMap     = $distribute['map'];
            $upgradeBackups = $distribute['backups'];
            // 补丁应用：对现有文件的增量修改（marker / json_structure / json_object）
            $this->applyPatches($addonsPath . 'patches');
            // 合并升级包新增映射到 file_map.json（提交点）
            $this->mergeUpgradeFileMap($addonsPath, $upgradeMap);
        } catch (Throwable $e) {
            $this->revertPatches($addonsPath . 'patches');
            if (!empty($upgradeMap)) {
                try {
                    $this->fileManager->moveBack($upgradeMap, root_path(), $addonsPath);
                } catch (Throwable $ignore) {
                    // 退回失败时旧文件仍留在留底里，接着的写回能补多少补多少
                    Log::warning('插件升级回滚：文件退回插件目录失败 ' . $ignore->getMessage());
                }
            }
            if (!empty($upgradeBackups)) {
                $this->fileManager->restoreBackups($upgradeBackups);
            }
            throw $e;
        }

        // 同步 info.json：install 强制写回 1（升级包里的源码版本一律是 0），
        // status 保留升级前的启用状态，元数据保留升级包新值
        $this->syncUpgradeInfo($addonsPath, $enabledBefore);

        $this->clearCache();

        return [
            'version' => $version,
            'count'   => $count,
            'backup'  => (string) ($distribute['backup_dir'] ?? ''),
        ];
    }

    /**
     * 在线升级前置校验：插件目录存在 custom.lock 时禁止升级
     *
     * 升级流程会先把升级包解压覆盖 addons/{name}/，再把其中的 app/public
     * 覆盖移动到项目目录，二开代码会因此丢失。锁文件由二开交付时放在插件
     * 目录下，本方法在任何下载动作之前拦截，保证定制代码不被覆盖。
     *
     * @param string $name 插件标识名
     * @return void
     * @throws Exception
     */
    private function assertUpgradable(string $name): void
    {
        $lockFile = $this->getAddonsPath($name) . 'custom.lock';
        if (!is_file($lockFile)) {
            return;
        }

        $lock   = json_decode((string)file_get_contents($lockFile), true);
        $reason = is_array($lock) && !empty($lock['reason'])
            ? (string)$lock['reason']
            : '该插件已完成二次开发，禁止在线升级';

        throw new Exception($reason . '；如需合并官方更新，请先备份并人工处理');
    }

    /**
     * 分发升级包中的代码文件到项目目录（升级场景）
     *
     * 升级包解压后位于 addons/{name}/，其中 app/public 子目录被整体原子地
     * 覆盖移动到项目目录，返回本次新增的文件映射；file_map.json 的合并写由
     * upgrade() 在补丁应用成功后统一提交。library 等留在插件目录的文件解压即覆盖、无需处理。
     *
     * moveBatch 失败时其内部已逆序回滚，异常向上抛出。
     *
     * @param string $name 插件标识名
     * @param string $addonsPath 插件目录绝对路径（含尾部 DIRECTORY_SEPARATOR）
     * @return array 包含 map（file_map.json 映射）、backups（被覆盖旧文件的留底映射）、
     *               backup_dir（留底目录名，无覆盖时为空串）
     * @throws Exception
     */
    private function distributeUpgradeFiles(string $name, string $addonsPath): array
    {
        $plans = [];
        foreach (['app' => 'app', 'public' => 'public'] as $sub => $dst) {
            if (is_dir($addonsPath . $sub)) {
                $plans[] = [
                    'source'    => $addonsPath . $sub,
                    'target'    => root_path() . $dst,
                    'overwrite' => true,
                    'srcPrefix' => $sub . DIRECTORY_SEPARATOR,
                    'dstPrefix' => $dst . DIRECTORY_SEPARATOR,
                ];
            }
        }

        if (empty($plans)) {
            return ['files' => [], 'map' => [], 'backups' => [], 'backup_dir' => ''];
        }

        return $this->fileManager->moveBatch($plans);
    }

    /**
     * 合并升级包新增映射到 file_map.json（升级文件分发的提交点）
     *
     * 同名文件覆盖、新增文件追加（array_merge 对字符串键覆盖），重复升级幂等不产生重复项。
     *
     * @param string $addonsPath 插件目录绝对路径（含尾部 DIRECTORY_SEPARATOR）
     * @param array $newMap 本次升级新增的文件映射
     * @return void
     * @throws Exception
     */
    private function mergeUpgradeFileMap(string $addonsPath, array $newMap): void
    {
        if (empty($newMap)) {
            return;
        }

        $mapFile  = $addonsPath . 'file_map.json';
        $existing = [];
        if (is_file($mapFile)) {
            $data = json_decode((string)file_get_contents($mapFile), true);
            if (is_array($data) && !empty($data['files']) && is_array($data['files'])) {
                $existing = $data['files'];
            }
        }

        $merged = array_merge($existing, $newMap);
        $this->writeMapFileAtomically($mapFile, [
            'version' => 1,
            'files'   => $merged,
        ]);
    }

    /**
     * 升级后同步 info.json 的运行时状态（status/install）
     *
     * 升级包解压会覆盖 addons/{name}/info.json，而源码版 info.json 里的
     * status/install 默认是 0（未安装）。若不处理，覆盖后已安装实例会被
     * 误判为「未安装」。这里强制写回 install=1，status 取升级前的启用状态
     * （由 upgrade() 传入），让作者打包升级包时无需关心这两个字段，只需
     * 正常提升 version/build 等元数据即可；
     * 写失败仅记录日志、不阻断升级（核心的文件/补丁都已完成）。
     *
     * @param string $addonsPath 插件目录绝对路径（含尾部 DIRECTORY_SEPARATOR）
     * @param int    $status     升级前的启用状态：1 启用 / 0 停用
     * @return void
     */
    private function syncUpgradeInfo(string $addonsPath, int $status = 1): void
    {
        $infoFile = $addonsPath . 'info.json';
        if (!is_file($infoFile)) {
            return;
        }

        $info = json_decode((string)file_get_contents($infoFile), true);
        if (!is_array($info)) {
            $info = [];
        }

        $info['status']  = $status;
        $info['install'] = 1;

        $bytes = file_put_contents(
            $infoFile,
            json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
        );
        if ($bytes === false) {
            Log::warning('插件升级后 info.json 状态回写失败: ' . $infoFile);
        }
    }

    /**
     * 插件版本兼容性检查
     *
     * 读取插件 info.json 中可选的兼容性声明字段：
     * - require_php：要求的最低 PHP 版本，如 "8.0.0"
     * 未声明对应字段时跳过该项检查，存量老插件不受影响。
     *
     * @param string $name 插件标识名
     * @param array|null $info 插件信息数组，为 null 时自动读取插件目录的 info.json
     * @return void
     * @throws Exception 版本不满足要求时抛出
     */
    public function checkCompatibility(string $name, ?array $info = null): void
    {
        if ($info === null) {
            $infoFile = $this->getAddonsPath($name) . 'info.json';
            $info     = is_file($infoFile) ? json_decode((string)file_get_contents($infoFile), true) : [];
            if (!is_array($info)) {
                $info = [];
            }
        }

        // PHP 版本检查
        if (!empty($info['require_php']) && version_compare(PHP_VERSION, (string)$info['require_php'], '<')) {
            throw new Exception("插件 {$name} 要求 PHP >= {$info['require_php']}，当前 PHP 版本为 " . PHP_VERSION);
        }
    }

    /**
     * 校验 install.sql 中的表命名规范
     *
     * 新插件的数据表必须以 addon_{插件名}_ 为前缀（或恰好等于 addon_{插件名}）。
     *
     * @param string $sql install.sql 文件内容
     * @param string $name 插件标识名
     * @return void
     * @throws Exception
     */
    private function checkTableNaming(string $sql, string $name): void
    {
        $tables = $this->parseCreatedTables($sql);
        foreach ($tables as $table) {
            if ($table !== 'addon_' . $name && strpos($table, 'addon_' . $name . '_') !== 0) {
                throw new Exception("插件数据表 {$table} 不符合命名规范，表名必须以 addon_{$name}_ 开头");
            }
        }
    }

    /**
     * 解析 SQL 中所有 CREATE TABLE 的表名（不含前缀）
     *
     * @param string $sql SQL 内容
     * @return array 表名列表（已去除 ymwl_ 占位前缀）
     */
    private function parseCreatedTables(string $sql): array
    {
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`ymwl_([a-zA-Z0-9_]+)`/i', $sql, $matches);
        return array_values(array_unique($matches[1]));
    }

    /**
     * 卸载时兜底清理插件残留数据
     *
     * 清理内容：
     * 1. db_map.json 记录的表清单 + addon_{name} 前缀扫描到的残留表
     * 2. system_field 中该插件表的自定义字段配置及对应字段缓存
     * 3. addon_config 表中该插件的独立配置及缓存
     *
     * @param string $name 插件标识名
     * @param string $addonsPath 插件目录绝对路径
     * @return void
     */
    private function cleanupAddonData(string $name, string $addonsPath): void
    {
        $prefix = getDataBaseConfig('prefix');
        $tables = [];

        // 1. 读取安装时记录的表清单
        $dbMapFile = $addonsPath . 'db_map.json';
        if (is_file($dbMapFile)) {
            $dbMap = json_decode(file_get_contents($dbMapFile), true);
            if (!empty($dbMap['tables']) && is_array($dbMap['tables'])) {
                $tables = $dbMap['tables'];
            }
        }

        // 2. 按 addon_{name} 前缀扫描兜底（防止 db_map.json 丢失或清单不全）
        // 插件名参与 LIKE 拼接，非法时直接中止清理，防止注入
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            \think\facade\Log::warning('插件名不合法，跳过插件数据清理：' . $name);
            return;
        }
        $like = str_replace('_', '\_', $prefix . 'addon_' . $name) . '%';
        $rows = Db::query("SHOW TABLES LIKE '{$like}'");
        foreach ($rows as $row) {
            $tables[] = substr((string)current($row), strlen($prefix));
        }
        $tables = array_values(array_unique($tables));

        // 3. 删除数据表（表名会拼接进 DROP TABLE，非法值跳过）
        foreach ($tables as $table) {
            if (!is_db_identifier($table)) {
                \think\facade\Log::warning('表名不合法，跳过删除：' . $table);
                continue;
            }
            Db::execute('DROP TABLE IF EXISTS `' . $prefix . $table . '`');
            // 表已删：回源查结构必然失败，clear_table_fields_cache 会退回删掉它的字段缓存键，
            // 免得日后重装同名表、结构不同时读到旧列名
            clear_table_fields_cache($table);
        }

        // 4. 清理 system_field 中该插件表的自定义字段配置
        if (!empty($tables)) {
            try {
                Db::name('system_field')->whereIn('table', $tables)->delete();
            } catch (Throwable $e) {
                // system_field 清理失败不阻断卸载流程
            }
        }

        // 5. 清理插件独立配置及缓存
        try {
            Db::name('addon_config')->where('addon', $name)->delete();
            Cache::delete('addon_config_' . $name);
        } catch (Throwable $e) {
            // addon_config 表尚未创建时忽略
        }

        // 6. 删除表清单文件
        if (is_file($dbMapFile)) {
            unlink($dbMapFile);
        }
    }

    /**
     * 应用插件补丁（对现有文件的增量修改）
     *
     * 补丁目录 addons/{name}/patches/ 下每个 *.json 定义一个补丁：
     * - type=marker：文本标记块，在目标文件锚点处插入带标记的代码块，卸载时按标记删除
     * - type=json_structure：JSON 数组结构操作（如往 JSON 数组追加一项）
     * 已应用过的补丁跳过（幂等），失败抛出异常中止安装。
     *
     * @param string $patchDir 补丁目录绝对路径
     * @return void
     * @throws Exception
     */
    private function applyPatches(string $patchDir): void
    {
        if (!is_dir($patchDir)) {
            return;
        }
        // Windows 下 glob 将反斜杠当作转义符，需统一为正斜杠并补齐目录分隔符
        $patchPattern = rtrim(str_replace('\\', '/', $patchDir), '/') . '/*.json';
        foreach (glob($patchPattern) ?: [] as $patchFile) {
            $patch = json_decode((string)file_get_contents($patchFile), true);
            if (!is_array($patch) || empty($patch['type']) || empty($patch['target'])) {
                throw new Exception('插件补丁格式错误: ' . basename($patchFile));
            }
            $target = root_path() . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $patch['target']);
            if ($patch['type'] === 'marker') {
                $this->applyMarkerPatch($target, $patch, $patchFile);
            } elseif ($patch['type'] === 'json_structure') {
                $this->applyJsonPatch($target, $patch, $patchFile);
            } elseif ($patch['type'] === 'json_object') {
                $this->applyJsonObjectPatch($target, $patch, $patchFile);
            } else {
                throw new Exception('插件补丁类型不支持: ' . $patch['type']);
            }
        }
    }

    /**
     * 应用文本标记块补丁
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义
     * @param string $patchFile 补丁文件名（错误提示用）
     * @return void
     * @throws Exception
     */
    private function applyMarkerPatch(string $target, array $patch, string $patchFile): void
    {
        if (!is_file($target)) {
            throw new Exception('补丁目标文件不存在: ' . $patch['target']);
        }
        $content = (string)file_get_contents($target);
        if (strpos($content, '==== ' . $patch['marker'] . ' BEGIN ====') !== false) {
            return; // 已应用过，跳过
        }
        $inserts = $patch['inserts'] ?? [];
        if (empty($inserts)) {
            throw new Exception('插件补丁缺少 inserts: ' . basename($patchFile));
        }
        foreach ($inserts as $insert) {
            $anchor   = (string)($insert['anchor'] ?? '');
            $position = (string)($insert['position'] ?? 'after');
            if ($anchor === '') {
                throw new Exception('插件补丁缺少锚点: ' . basename($patchFile));
            }
            $match = $this->findAnchorOffset($content, $anchor);
            if ($match === null) {
                throw new Exception('补丁锚点未找到 (' . $anchor . ') 于 ' . $patch['target']);
            }
            [$pos, $len] = $match;
            $block = (string)($insert['content'] ?? '');
            if ($position === 'before') {
                $content = substr($content, 0, $pos) . $block . substr($content, $pos);
            } else {
                $content = substr($content, 0, $pos + $len) . $block . substr($content, $pos + $len);
            }
        }
        file_put_contents($target, $content);
    }

    /**
     * 在目标内容中查找锚点，返回 [偏移, 匹配长度]；找不到返回 null。
     *
     * 锚点字符串中的换行按 LF（\n）书写，而目标文件可能是 LF 或 CRLF（Windows）。
     * 先做精确匹配（快路径），失败后再做换行符不敏感匹配（把锚点换行视为 \r?\n），
     * 避免因换行符差异导致锚点匹配失败中断安装。
     *
     * @param string $content 目标文件内容
     * @param string $anchor  锚点字符串（换行通常为 \n）
     * @return array|null [偏移, 匹配长度]
     */
    private function findAnchorOffset(string $content, string $anchor): ?array
    {
        $pos = strpos($content, $anchor);
        if ($pos !== false) {
            return [$pos, strlen($anchor)];
        }

        // 统一 CRLF -> LF，其余部分按正则字面量转义，换行视为 \r?\n 以兼容两种换行
        $seed    = str_replace("\r\n", "\n", $anchor);
        $pattern = '/' . str_replace("\n", "\r?\n", preg_quote($seed, '/')) . '/';

        if (preg_match($pattern, $content, $m, PREG_OFFSET_CAPTURE)) {
            return [$m[0][1], strlen($m[0][0])];
        }

        return null;
    }

    /**
     * 应用 JSON 结构补丁（向目标 JSON 文件的数组追加匹配项）
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义
     * @param string $patchFile 补丁文件名（错误提示用）
     * @return void
     * @throws Exception
     */
    private function applyJsonPatch(string $target, array $patch, string $patchFile): void
    {
        if (!is_file($target)) {
            throw new Exception('补丁目标文件不存在: ' . $patch['target']);
        }
        $data = json_decode((string)file_get_contents($target), true);
        if (!is_array($data)) {
            throw new Exception('补丁目标 JSON 解析失败: ' . $patch['target']);
        }
        $path = (string)($patch['array_path'] ?? '');
        if ($path === '' || !isset($data[$path]) || !is_array($data[$path])) {
            throw new Exception('插件补丁数组路径无效: ' . basename($patchFile));
        }
        $matchKey = (string)($patch['match_key'] ?? 'root');
        $item     = $patch['item'] ?? null;
        if (!is_array($item)) {
            throw new Exception('插件补丁缺少 item: ' . basename($patchFile));
        }
        foreach ($data[$path] as $exists) {
            if (is_array($exists) && ($exists[$matchKey] ?? null) === ($item[$matchKey] ?? null)) {
                return; // 已存在，跳过
            }
        }
        $data[$path][] = $item;
        file_put_contents($target, $this->prettyJson($data));
    }

    /**
     * 应用 JSON 对象补丁（向目标 JSON 的对象节点写入指定键）
     *
     * 用于 manifest.json 的 nativePlugins 这类“对象”结构的键增删，安装时写入声明键。
     * 与 json_structure 只支持数组不同，本类型直接对对象键赋值。
     * 空对象 {} 通过对象模式（stdClass）保留，不会被 json_decode(assoc) 转成数组。
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义（含 object_path / key / value）
     * @param string $patchFile 补丁文件名（错误提示用）
     * @return void
     * @throws Exception
     */
    private function applyJsonObjectPatch(string $target, array $patch, string $patchFile): void
    {
        if (!is_file($target)) {
            throw new Exception('补丁目标文件不存在: ' . $patch['target']);
        }
        $data = $this->readJsonObjectFile($target, $patch);
        $path = (string)($patch['object_path'] ?? '');
        $key  = (string)($patch['key'] ?? '');
        if ($path === '' || $key === '') {
            throw new Exception('插件补丁缺少 object_path 或 key: ' . basename($patchFile));
        }
        // 多级路径定位（如 app-plus.nativePlugins）
        $node = $this->resolveJsonPathNode($data, $path, $patchFile, true);
        // 已存在则跳过，保证幂等
        if (property_exists($node, $key)) {
            return;
        }
        // 从原始补丁文件以对象模式读取 value，保留空对象 {} 与嵌套结构
        $raw   = json_decode((string)file_get_contents($patchFile));
        $value = $raw->value ?? null;
        if ($value === null) {
            throw new Exception('插件补丁缺少 value: ' . basename($patchFile));
        }
        $node->{$key} = $value;
        file_put_contents($target, $this->prettyJson($data));
    }

    /**
     * 读取 JSON 文件为对象（剥离块注释后解析）
     *
     * manifest.json 含 HBuilderX 生成的块注释，标准 json_decode 会失败，
     * 此处先剥离注释再按对象模式解析，使空对象 {} 保持为 stdClass。
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义（错误提示用）
     * @return \stdClass
     * @throws Exception
     */
    private function readJsonObjectFile(string $target, array $patch): \stdClass
    {
        $content = (string)file_get_contents($target);
        // 剥离块注释（manifest.json 字符串值内不含 /* */ 序列）
        $content = preg_replace('/\/\*.*?\*\//s', '', $content);
        $data = json_decode($content);
        if (!is_object($data)) {
            throw new Exception('补丁目标 JSON 解析失败: ' . $patch['target']);
        }
        return $data;
    }

    /**
     * 按点号分隔的多级路径定位 JSON 对象节点
     *
     * 如 object_path 为 "app-plus.nativePlugins" 时返回 nativePlugins 节点对象。
     *
     * @param \stdClass $root 根对象
     * @param string $path 点号分隔的路径
     * @param string $patchFile 补丁文件名（错误提示用）
     * @param bool $throw 节点不存在或非对象时是否抛异常
     * @return \stdClass|null
     * @throws Exception
     */
    private function resolveJsonPathNode(\stdClass $root, string $path, string $patchFile, bool $throw = true): ?\stdClass
    {
        $node = $root;
        foreach (explode('.', $path) as $seg) {
            if ($seg === '' || !is_object($node) || !property_exists($node, $seg)) {
                if ($throw) {
                    throw new Exception('插件补丁对象路径无效: ' . basename($patchFile));
                }
                return null;
            }
            $node = $node->{$seg};
        }
        if (!is_object($node)) {
            if ($throw) {
                throw new Exception('插件补丁对象路径无效: ' . basename($patchFile));
            }
            return null;
        }
        return $node;
    }

    /**
     * 还原插件补丁（卸载/安装回滚时移除对现有文件的增量修改）
     *
     * 还原失败不阻断卸载流程，记录日志交由运维处理。
     *
     * @param string $patchDir 补丁目录绝对路径
     * @return void
     */
    private function revertPatches(string $patchDir): void
    {
        if (!is_dir($patchDir)) {
            return;
        }
        // Windows 下 glob 将反斜杠当作转义符，需统一为正斜杠并补齐目录分隔符
        $patchPattern = rtrim(str_replace('\\', '/', $patchDir), '/') . '/*.json';
        foreach (glob($patchPattern) ?: [] as $patchFile) {
            $patch = json_decode((string)file_get_contents($patchFile), true);
            if (!is_array($patch) || empty($patch['target'])) {
                continue;
            }
            $target = root_path() . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $patch['target']);
            if (!is_file($target)) {
                continue;
            }
            try {
                if ($patch['type'] === 'marker') {
                    $this->revertMarkerPatch($target, $patch);
                } elseif ($patch['type'] === 'json_structure') {
                    $this->revertJsonPatch($target, $patch);
                } elseif ($patch['type'] === 'json_object') {
                    $this->revertJsonObjectPatch($target, $patch, $patchFile);
                }
            } catch (Throwable $e) {
                Log::warning('插件补丁还原失败: ' . $e->getMessage());
            }
        }
    }

    /**
     * 删除目标文件中的所有标记块
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义（含 marker 名）
     * @return void
     */
    private function revertMarkerPatch(string $target, array $patch): void
    {
        $marker   = preg_quote((string)($patch['marker'] ?? 'addon:call'), '/');
        $content  = (string)file_get_contents($target);
        $pattern  = '/[ \t]*\/\/ ==== ' . $marker . ' BEGIN ====.*?\/\/ ==== ' . $marker . ' END ====[ \t]*\r?\n?/s';
        $newContent = preg_replace($pattern, '', $content);
        if ($newContent !== $content) {
            file_put_contents($target, $newContent);
        }
    }

    /**
     * 从目标 JSON 文件数组中移除匹配项
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义
     * @return void
     */
    private function revertJsonPatch(string $target, array $patch): void
    {
        $data = json_decode((string)file_get_contents($target), true);
        if (!is_array($data)) {
            return;
        }
        $path       = (string)($patch['array_path'] ?? '');
        $matchKey   = (string)($patch['match_key'] ?? 'root');
        $item       = $patch['item'] ?? null;
        $matchValue = is_array($item) ? ($item[$matchKey] ?? null) : null;
        if ($path === '' || !isset($data[$path]) || !is_array($data[$path])) {
            return;
        }
        $changed = false;
        foreach ($data[$path] as $key => $exists) {
            if (is_array($exists) && ($exists[$matchKey] ?? null) === $matchValue) {
                unset($data[$path][$key]);
                $changed = true;
            }
        }
        if ($changed) {
            $data[$path] = array_values($data[$path]);
            file_put_contents($target, $this->prettyJson($data));
        }
    }

    /**
     * 从目标 JSON 对象节点移除指定键（json_object 补丁的卸载还原）
     *
     * @param string $target 目标文件绝对路径
     * @param array $patch 补丁定义（含 object_path / key）
     * @return void
     */
    private function revertJsonObjectPatch(string $target, array $patch, string $patchFile): void
    {
        $data = $this->readJsonObjectFile($target, $patch);
        $path = (string)($patch['object_path'] ?? '');
        $key  = (string)($patch['key'] ?? '');
        if ($path === '' || $key === '') {
            return;
        }
        $node = $this->resolveJsonPathNode($data, $path, $patchFile, false);
        if ($node === null || !is_object($node) || !property_exists($node, $key)) {
            return;
        }
        unset($node->{$key});
        file_put_contents($target, $this->prettyJson($data));
    }

    /**
     * 格式化 JSON 为 tab 缩进（与项目内 JSON 文件的 tab 缩进风格保持一致）
     *
     * @param array $data
     * @return string
     */
    private function prettyJson($data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        return str_replace('    ', "\t", $json);
    }

    /**
     * 原子写入映射文件（先写临时文件再改名提交）
     *
     * 避免写入过程中进程中断/磁盘满导致 file_map.json 半写入损坏，
     * 从而保证映射文件存在即内容完整可读。
     *
     * @param string $filePath 映射文件绝对路径
     * @param array $data 待写入的数据
     * @return void
     * @throws Exception
     */
    private function writeMapFileAtomically(string $filePath, array $data): void
    {
        $tmpFile = $filePath . '.tmp';
        $bytes   = file_put_contents(
            $tmpFile,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        if ($bytes === false) {
            @unlink($tmpFile);
            throw new Exception('插件文件映射写入失败: ' . $filePath);
        }

        if (!rename($tmpFile, $filePath)) {
            @unlink($tmpFile);
            throw new Exception('插件文件映射提交失败: ' . $filePath);
        }
    }

    /**
     * 获取插件目录路径
     *
     * @param string $name 插件标识名
     * @return string 插件目录绝对路径（含尾部 DIRECTORY_SEPARATOR）
     */
    protected function getAddonsPath(string $name): string
    {
        return app()->getRootPath() . 'addons' . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR;
    }

    /**
     * 获取授权码
     *
     * @return string
     */
    protected function getLicenseKey(): string
    {
        return Db::name('system_config')
            ->where('field', 'license_key')
            ->where('status', '=', 1)
            ->value('value') ?: '';
    }

    /**
     * 执行 SQL 文件
     *
     * 清理注释与空行后，替换表前缀并执行。
     *
     * @param string $file SQL 文件绝对路径
     * @param string $prefix 数据库表前缀
     * @return void
     * @throws Exception
     */
    private function executeSqlFile(string $file, string $prefix): void
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new Exception('读取 SQL 文件失败: ' . $file);
        }

        $sql = preg_replace([
            '/^--.*$/m',     // 删除注释行
            '/^\s*$/m',      // 删除空行
            '/\n+/',         // 合并连续换行
        ], '', $sql);
        $sql = trim($sql);

        if (empty($sql)) {
            return;
        }

        $sql = str_replace('`ymwl_', '`' . $prefix, $sql);

        Db::connect('mysql')->getPdo()->exec($sql);
    }

    /**
     * 清除菜单与插件列表缓存
     *
     * @return void
     */
    private function clearCache(): void
    {
        $lang    = Lang::getLangSet();
        $adminId = session('admin.admin_id') ?? 0;
        $cacheKey = 'initAdmin_' . $adminId . $lang;

        Cache::delete($cacheKey);
        Cache::delete('addons_list');
    }
}
