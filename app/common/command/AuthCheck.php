<?php

namespace app\common\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;
use app\admin\service\AuthService;

/**
 * 后台权限节点体检
 *
 * 用法：
 *   php think auth:check        列出「能被网址命中但没登记节点」的动作、以及「库里有但代码里已经没有」的残留节点
 *   php think auth:check --sync 按插件 menu.php 补齐缺失的权限节点（按 href 判重，只插不覆盖，不碰业务表）
 *
 * 后台默认「没登记就拒绝」：新增控制器方法后没登记节点，非超管访问会被拦。
 * 本命令只读写 auth_rule（--sync 时才写），不动任何业务表。
 */
class AuthCheck extends Command
{
    /**
     * 公共动作白名单：权威清单在 AuthService::PUBLIC_ACTIONS，这里只做引用。
     *
     * 不再重复维护：两处靠注释约定同步时，加一条忘另一条就会让体检报告
     * 与后台实际拦截对不上。
     *
     * @var array
     */
    protected $publicActions = AuthService::PUBLIC_ACTIONS;

    /**
     * 继承 Controller 通用增删改的控制器，即使文件里没写这些方法，网址也能命中
     * @var array
     */
    protected $curdActions = ['index', 'add', 'edit', 'delete', 'export', 'modify', 'selectpage'];

    protected function configure()
    {
        $this->setName('auth:check')
            ->addOption('sync', 's', Option::VALUE_NONE, '按插件 menu.php 补齐缺失的权限节点')
            ->setDescription('后台权限节点体检：未登记动作、残留节点、插件节点补齐');
    }

    protected function execute(Input $input, Output $output)
    {
        if ($input->getOption('sync')) {
            $this->sync($output);
            return 0;
        }
        $this->report($output);
        return 0;
    }

    /**
     * 体检报告（只读）
     */
    protected function report(Output $output)
    {
        $actions = $this->scanActions();
        // 比对时两边都去掉下划线：URL 里的 config_group 与 ConfigGroup 是同一个控制器，
        // 库里两种写法都可能出现，不归一化会互相报成「未登记 / 残留」
        $registered = [];
        $registeredRaw = [];
        foreach (Db::name('auth_rule')->field('href,plugin')->select()->toArray() as $row) {
            $href = trim((string) $row['href']);
            $key = str_replace('_', '', strtolower($href));
            $registered[$key] = (string) $row['plugin'];
            $registeredRaw[$key] = $href;
        }

        $missing = [];
        $publicHits = 0;
        foreach ($actions as $path => $file) {
            if (isset($registered[str_replace('_', '', $path)])) {
                continue;
            }
            if (in_array($path, $this->publicActions, true)) {
                $publicHits++;
                continue;
            }
            $missing[] = $path;
        }

        // 库里有、代码里已经没有的宿主节点（插件节点由插件自己维护，不在此列）
        $known = [];
        foreach ($actions as $path => $v) {
            $known[str_replace('_', '', $path)] = 1;
        }
        $orphan = [];
        foreach ($registered as $key => $plugin) {
            if ($plugin !== '') {
                continue;
            }
            // 只比对「控制器/动作」形态，跳过 source、system 这类纯菜单父级
            if (!preg_match('#^[a-z0-9._]+/[a-z0-9_]+$#', $key)) {
                continue;
            }
            if (!isset($known[$key])) {
                $orphan[] = $registeredRaw[$key];
            }
        }

        $output->writeln('<info>后台权限节点体检</info>  控制器动作：' . count($actions)
            . '  已登记：' . count($registered));
        $output->writeln('');

        if ($missing) {
            $output->writeln('<comment>未登记节点（' . count($missing) . ' 个，非超管访问会被拒绝）</comment>');
            foreach ($missing as $path) {
                $output->writeln('  ' . $path . '   <comment>← ' . $actions[$path] . '</comment>');
            }
            $output->writeln('  → 需要给某个岗位用，就在 后台→权限管理 新增节点（href 填上面的路径）后到组授权里勾上。');
            $output->writeln('');
        } else {
            $output->writeln('<info>未登记节点：无</info>');
            $output->writeln('');
        }

        if ($orphan) {
            $output->writeln('<comment>残留节点（' . count($orphan) . ' 个，代码里已没有对应动作）</comment>');
            foreach ($orphan as $href) {
                $output->writeln('  ' . $href);
            }
            $output->writeln('  → 确认是废弃功能后可到 后台→权限管理 删除，或保持不勾选（不影响安全）。');
            $output->writeln('');
        }

        $output->writeln('公共动作白名单命中 ' . $publicHits . ' 个（不需要登记，所有登录用户可用）。');
        $output->writeln('插件节点补齐：php think auth:check --sync');
    }

    /**
     * 按插件 menu.php 补节点
     *
     * 不走 AddonService::addAddonMenu()：它对「已存在的父节点」直接 continue，
     * 子节点永远补不上，这正是插件升级后动作级节点长期缺失的根因。
     */
    protected function sync(Output $output)
    {
        $addonsPath = app()->getRootPath() . 'addons' . DIRECTORY_SEPARATOR;
        $names = Db::name('addon')->where('install', 1)->column('name');
        $total = 0;

        foreach ($names as $name) {
            $menuFile = $addonsPath . $name . DIRECTORY_SEPARATOR . 'menu.php';
            if (!is_file($menuFile)) {
                continue;
            }
            $menu = require $menuFile;
            if (empty($menu) || !is_array($menu)) {
                continue;
            }
            $before = (int) Db::name('auth_rule')->where('plugin', $name)->count();
            $added = 0;
            $this->syncMenu($menu, (int) ($menu[0]['pid'] ?? 0), (string) $name, $added);
            $after = (int) Db::name('auth_rule')->where('plugin', $name)->count();
            $total += $added;
            $output->writeln(sprintf('<info>%s</info>  新增 %d 条（现有 %d 条）', $name, $added, $after - $before + $added));
        }

        // 权限缓存必须刷新，否则新节点要等 1 小时才生效
        \app\common\service\CacheService::instance()->clearAuthCache();

        $output->writeln('');
        $output->writeln('合计新增 ' . $total . ' 条权限节点，权限缓存已刷新。');
    }

    /**
     * 递归补齐菜单树里的节点：父节点已存在就复用它的编号继续往下走
     *
     * @param array  $menu   菜单数组
     * @param int    $pid    父节点编号
     * @param string $plugin 插件标识
     * @param int    $added  新增条数（引用传递）
     */
    protected function syncMenu(array $menu, int $pid, string $plugin, int &$added)
    {
        foreach ($menu as $item) {
            $href = strtolower(trim((string) ($item['href'] ?? ''), '/'));
            if ($href === '') {
                continue;
            }

            $row = Db::name('auth_rule')
                ->whereRaw("REPLACE(LOWER(`href`), '_', '')=:href", ['href' => str_replace('_', '', $href)])
                ->find();
            if ($row) {
                $id = (int) $row['id'];
            } else {
                $id = (int) Db::name('auth_rule')->insertGetId([
                    'pid'        => $pid,
                    'href'       => trim((string) $item['href'], '/'),
                    'title'      => (string) ($item['title'] ?? $href),
                    'type'       => 1,
                    'status'     => 1,
                    'authopen'   => 1,
                    'icon'       => (string) ($item['icon'] ?? ''),
                    'plugin'     => $plugin,
                    'sort'       => (int) ($item['sort'] ?? 0),
                    'menustatus' => (int) ($item['menustatus'] ?? 0),
                    'target'     => '_self',
                    'create_time'=> time(),
                ]);
                $added++;
            }

            if (!empty($item['sublist'])) {
                $this->syncMenu($item['sublist'], $id, $plugin, $added);
            }
        }
    }

    /**
     * 扫描 app/admin/controller 下所有可被网址命中的动作
     *
     * @return array [路径 => 控制器文件相对路径]
     */
    protected function scanActions(): array
    {
        $dir = app()->getRootPath() . 'app' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'controller' . DIRECTORY_SEPARATOR;
        $dirSlash = str_replace('\\', '/', $dir);
        $actions = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $real = str_replace('\\', '/', $file->getPathname());
            $rel = substr($real, strlen($dirSlash));
            $base = substr($rel, 0, -4);
            $controller = strtolower(str_replace('/', '.', $base));
            $code = file_get_contents($file->getPathname());

            preg_match_all('/public\s+function\s+(\w+)\s*\(/i', $code, $m);
            foreach ($m[1] as $fn) {
                $fn = strtolower($fn);
                if (in_array($fn, ['__construct', 'initialize', '_empty'], true)) {
                    continue;
                }
                $actions[$controller . '/' . $fn] = $rel;
            }

            // 继承 AdminController 的控制器自带通用增删改，文件里不写也存在
            if (preg_match('/extends\s+AdminController/', $code)) {
                foreach ($this->curdActions as $fn) {
                    $path = $controller . '/' . $fn;
                    if (!isset($actions[$path])) {
                        $actions[$path] = $rel;
                    }
                }
            }
        }

        ksort($actions);
        return $actions;
    }
}
