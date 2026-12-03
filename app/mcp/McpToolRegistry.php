<?php

declare(strict_types=1);

namespace app\mcp;

/**
 * MCP 工具注册表
 *
 * config/mcp.php 不再直接写工具类名，改为调用本类动态生成清单：
 *   'custom_tools'  => \app\mcp\McpToolRegistry::custom(),
 *   'in_site_tools' => \app\mcp\McpToolRegistry::inSite(),
 *
 * 清单 = 宿主常驻工具 + 已安装插件在 addons/{name}/mcp_tools.php 的申报。
 * 插件工具须同时满足「info.json 的 install=1」与「类文件真实存在」才登记，
 * 卸载后自动消失，config 无需再改动。
 *
 * 本类在配置加载阶段被调用：此时容器与缓存不可依赖，因此只做目录扫描与
 * 文件判断，不查数据库、不读插件缓存。
 */
class McpToolRegistry
{
    /** 宿主常驻工具（不随任何插件装卸） */
    private const CUSTOM_HOST = [];

    /**
     * 只在开发模式（.env 的 APP_DEV=1）开放的写工具
     *
     * 这些工具会改服务器上的源码或数据表：改代码、生成后台模块、建表、改表、
     * 注册菜单、清空数据表。非开发模式下一律不进清单，MCP 客户端与站内 AI 助手
     * 都看不到它们，不必等调用时才报错。
     *
     * 注意：这里只是第一道闸门。若部署时生成过配置缓存（runtime/config.php），
     * 本清单会被固化，因此各写服务内部还有一层运行时校验（is_dev_mode）。
     */
    private const WRITE_TOOLS = [
        \app\mcp\CodeEditTool::class     => true,
        \app\mcp\CreateTableTool::class  => true,
        \app\mcp\AlterTableTool::class   => true,
        \app\mcp\GenerateCrudTool::class => true,
        \app\mcp\RegisterMenuTool::class => true,
        \app\mcp\DbClearTool::class      => true,
    ];

    /** 站内助手只读工具（think8-mcp 自带，与插件无关） */
    private const IN_SITE_HOST = [
        \ymwl\think8mcp\MCP\Tools\SchemaTool::class,
        \ymwl\think8mcp\MCP\Tools\LogsTool::class,
        \ymwl\think8mcp\MCP\Tools\LastErrorTool::class,
        \ymwl\think8mcp\MCP\Tools\LogSummaryTool::class,
        \ymwl\think8mcp\MCP\Tools\ExecuteSqlTool::class,
        \ymwl\think8mcp\MCP\Tools\RoutesTool::class,
        \ymwl\think8mcp\MCP\Tools\DbBackupTool::class,
    ];

    /** @var array<string, array<int, string>>|null 插件申报汇总（进程内只扫一次） */
    private static $declared = null;

    /**
     * 外部 MCP 客户端可调用的工具清单
     *
     * @return array<int, string>
     */
    public static function custom(): array
    {
        return self::merge(self::CUSTOM_HOST, 'custom');
    }

    /**
     * 站内 AI 助手可调用的只读工具清单
     *
     * @return array<int, string>
     */
    public static function inSite(): array
    {
        return self::merge(self::IN_SITE_HOST, 'in_site');
    }

    /**
     * 合并宿主内置与插件申报，过滤不可用的类并去重
     *
     * @param array<int, string> $host  宿主内置工具类
     * @param string             $group 分组名：custom 或 in_site
     * @return array<int, string>
     */
    private static function merge(array $host, string $group): array
    {
        $result = [];
        foreach (array_merge($host, self::declared()[$group] ?? []) as $class) {
            if (!is_string($class) || $class === '' || !self::exists($class)) {
                continue;
            }
            // 非开发模式：写工具一律不登记（改代码、建表、清表等只在本地放开）
            if (isset(self::WRITE_TOOLS[ltrim($class, '\\')]) && !is_dev_mode()) {
                continue;
            }
            // 以类名为键去重，同一类被多个插件申报时只保留一份
            $result[ltrim($class, '\\')] = $class;
        }

        return array_values($result);
    }

    /**
     * 判断工具类是否可用（只查文件存在，不把类读进内存）
     *
     * 本方法在配置加载阶段被调用，每个请求都会走。早先直接 `class_exists($class)`
     * 会触发自动加载，把清单里全部工具类（宿主 + 插件申报 + 框架内置共 25 个文件）
     * 读进内存，实测每请求多占约 0.9 MB，而普通访客根本用不到这些工具。
     *
     * 这里只判「能不能用」，不判「是否已加载」：真正取用工具时
     * `ServeCommand` 与 `AiAgent` 各自还会 `class_exists()` 一次（不带 false），
     * 那时才把类读进来，所以功能不受影响。
     *
     * app\ 下的类（含插件安装后落到宿主 app/mcp/ 的工具）按 PSR-4 反推文件路径判断，
     * 不依赖 composer 映射——新装插件没跑 dump-autoload 也能登记。
     *
     * @param string $class 工具类名
     * @return bool
     */
    private static function exists(string $class): bool
    {
        $class = ltrim($class, '\\');
        if (strncmp($class, 'app\\', 4) === 0) {
            $file = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR
                . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, 4)) . '.php';
            return is_file($file);
        }

        // 非 app\ 下的类（框架自带的只读工具在 vendor 包里）：问自动加载器要路径，只查映射不 include
        $mapped = self::mappedFile($class);
        if ($mapped !== null) {
            return $mapped !== '' && is_file($mapped);
        }

        // 拿不到自动加载器实例时退回原判定：宁可多加载一点，也不能把可用工具判没了
        return class_exists($class);
    }

    /**
     * 从已注册的自动加载器里查类名对应的文件路径
     *
     * @param string $class 完整类名（不含前导反斜杠）
     * @return string|null 文件路径；空串表示映射里没有这个类；null 表示取不到自动加载器
     */
    private static function mappedFile(string $class)
    {
        foreach (spl_autoload_functions() as $autoloader) {
            if (is_array($autoloader) && isset($autoloader[0]) && $autoloader[0] instanceof \Composer\Autoload\ClassLoader) {
                $file = $autoloader[0]->findFile($class);
                return $file === false ? '' : $file;
            }
        }

        return null;
    }

    /**
     * 汇总已安装插件的工具申报（addons/{name}/mcp_tools.php）
     *
     * @return array<string, array<int, string>>
     */
    private static function declared(): array
    {
        if (is_array(self::$declared)) {
            return self::$declared;
        }

        $result    = ['custom' => [], 'in_site' => []];
        $addonsDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'addons' . DIRECTORY_SEPARATOR;
        // Windows 下 glob 将反斜杠当转义符，需统一为正斜杠
        $pattern   = rtrim(str_replace('\\', '/', $addonsDir), '/') . '/*';

        foreach (glob($pattern, GLOB_ONLYDIR) ?: [] as $dir) {
            $infoFile = $dir . DIRECTORY_SEPARATOR . 'info.json';
            if (!is_file($infoFile)) {
                continue;
            }
            $info = json_decode((string)file_get_contents($infoFile), true);
            // 未安装（install=0）的插件不登记其工具
            if (!is_array($info) || (int)($info['install'] ?? 0) !== 1) {
                continue;
            }
            $declFile = $dir . DIRECTORY_SEPARATOR . 'mcp_tools.php';
            if (!is_file($declFile)) {
                continue;
            }
            $decl = require $declFile;
            if (!is_array($decl)) {
                continue;
            }
            foreach (['custom', 'in_site'] as $group) {
                if (!empty($decl[$group]) && is_array($decl[$group])) {
                    $result[$group] = array_merge($result[$group], $decl[$group]);
                }
            }
        }

        self::$declared = $result;

        return $result;
    }
}
