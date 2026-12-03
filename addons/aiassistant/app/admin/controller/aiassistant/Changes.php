<?php

namespace app\admin\controller\aiassistant;

use app\common\controller\AdminController;
use app\service\modeling\ChangeLogStore;
use think\App;
use think\facade\Db;

/**
 * AI快搭助手-变更记录控制器
 *
 * 展示两类备份并支持还原：
 *   - 批量写盘批次（runtime/backup/changes/*，id = 目录名，一次多个文件）；
 *   - 改单个文件的备份（runtime/backup/code/*，id = "code:{文件名}"）。
 * 数据来自文件系统的清单文件，不读数据库表；还原只允许超级管理员，
 * 默认跳过「这一批之后又被改过」的文件，force 才连它们一起退。
 *
 * 访问方式：aiassistant.changes/index
 */
class Changes extends AdminController
{
    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    public function index()
    {
        if ($this->request->isAjax()) {
            $page  = max(1, (int) ($this->request->param('page') ?: 1));
            $limit = min(200, max(1, (int) ($this->request->param('limit') ?: 15)));

            $all = (new ChangeLogStore())->batches();

            $adminMap = Db::name('admin')->column('username', 'admin_id');
            foreach ($all as &$v) {
                $v['admin_name']  = $v['admin_id'] > 0 ? ($adminMap[$v['admin_id']] ?? ('#' . $v['admin_id'])) : '命令行';
                $v['status_text'] = $this->statusText((string) $v['status']);
            }
            unset($v);

            return json([
                'code'  => 1,
                'msg'   => '',
                'count' => count($all),
                'data'  => array_slice($all, ($page - 1) * $limit, $limit),
            ]);
        }

        return $this->fetch();
    }

    public function detail($dir = '')
    {
        $batch = (new ChangeLogStore())->detail((string) $dir);
        empty($batch) && $this->error('找不到这批变更的清单，可能已被清理');

        $adminMap = Db::name('admin')->column('username', 'admin_id');
        $batch['admin_name'] = $batch['admin_id'] > 0 ? ($adminMap[$batch['admin_id']] ?? ('#' . $batch['admin_id'])) : '命令行';
        $batch['status_text'] = $this->statusText((string) $batch['status']);

        $lines = [];
        foreach ((array) $batch['restores'] as $one) {
            $lines[] = $one['time'] . ' 还原：覆盖写回 ' . (int) ($one['restored'] ?? 0)
                . ' 个、删除 ' . (int) ($one['removed'] ?? 0) . ' 个'
                . (!empty($one['forced']) ? '（强制）' : '')
                . (!empty($one['skipped']) ? '，跳过 ' . count((array) $one['skipped']) . ' 个被改过的' : '')
                . (!empty($one['snapshot']) ? '，留底：' . $one['snapshot'] : '');
        }
        $batch['restore_lines'] = $lines;
        // 改单个文件的记录没有批次号，标题直接显示改的是哪个文件
        $batch['label'] = $batch['type'] === 'code'
            ? (string) ($batch['rows'][0]['path'] ?? $batch['dir'])
            : $batch['dir'];

        $this->assign('batch', $batch);
        $this->assign('can_restore', $this->isSuperAdmin());

        return $this->fetch();
    }

    public function restore()
    {
        $this->checkPostRequest();
        if (!$this->isSuperAdmin()) {
            $this->error('只有超级管理员可以还原变更');
        }

        $dir   = (string) $this->request->param('dir', '');
        $force = (int) $this->request->param('force', 0) === 1;

        try {
            $result = (new ChangeLogStore())->restore($dir, $force, (int) ($this->admin['admin_id'] ?? 0));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        // 还原会改动控制器/模板；视图按源文件 mtime 自动重编译，这里不再额外清缓存

        $msg = '已还原 ' . $result['restored'] . ' 个、删除 ' . $result['removed'] . ' 个文件；'
            . '还原前的当前内容已另存到 ' . $result['snapshot'] . ' 目录。';
        if (!empty($result['skipped'])) {
            $msg = '已还原 ' . $result['restored'] . ' 个、删除 ' . $result['removed'] . ' 个文件；'
                . '另有 ' . count($result['skipped']) . ' 个文件在这一批之后被改过，按规则没有动它们。';
        }

        $this->success($msg);
    }

    private function isSuperAdmin(): bool
    {
        return (int) ($this->admin['group_id'] ?? 0) === 1;
    }

    private function statusText(string $status): string
    {
        if ($status === 'ok') {
            return '已写入';
        }
        if ($status === 'broken') {
            return '清单缺失';
        }

        return '失败已回退';
    }
}
