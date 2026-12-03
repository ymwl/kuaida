<?php

namespace app\admin\controller\aiassistant;

use app\admin\model\AiassistantChat;
use app\common\controller\AdminController;
use app\service\ai\ChatStore;
use think\App;
use think\facade\Db;

/**
 * AI快搭助手-对话记录控制器
 *
 * 只读展示 addon_aiassistant_session（会话）与 addon_aiassistant_message（消息）：
 * 列表页按会话聚合，详情页按顺序还原一次完整对话（含工具调用与待确认计划）。
 * 数据由主对话页 Index::chat() 经 ChatStore 写入，本控制器不产生新记录。
 *
 * 访问方式：aiassistant.chat/index
 */
class Chat extends AdminController
{
    /** @var AiassistantChat */
    public $model;

    /**
     * 默认按最后活动时间倒序
     * @var array
     */
    protected $sort = [
        'update_time' => 'DESC',
    ];

    public function __construct(App $app)
    {
        parent::__construct($app);
        $this->model = new AiassistantChat();
    }

    public function index()
    {
        if ($this->request->isAjax()) {
            list($page, $limit, $where, $sort) = $this->buildTableParames();

            // 数据权限：非超管仅可见自己及下级管理员的会话
            if ((int) ($this->admin['group_id'] ?? 0) > 1) {
                $adminModel = new \app\admin\model\Admin();
                $where[]    = ['admin_id', 'in', $adminModel->getChildrenAdminIds($this->admin, true)];
            }

            $count = $this->model->where($where)->count();
            $list  = [];
            if ($count) {
                $list     = $this->model
                    ->where($where)
                    ->page($page, $limit)
                    ->order($sort)
                    ->select()
                    ->toArray();
                $adminId    = (int) ($this->admin['admin_id'] ?? 0);
                $allowGroup = 1;
                if (function_exists('get_addons_config_value')) {
                    $cfg        = get_addons_config_value('aiassistant', 'allow_group_id', 1);
                    $allowGroup = ($cfg === null || $cfg === '') ? 1 : (int) $cfg;
                }
                $canUseAi = $allowGroup <= 0 || (int) ($this->admin['group_id'] ?? 0) === $allowGroup;

                $adminMap = Db::name('admin')->column('username', 'admin_id');
                foreach ($list as &$v) {
                    $v['admin_name'] = $adminMap[$v['admin_id']] ?? ('#' . $v['admin_id']);
                    $v['agent_text'] = (string) ($v['agent_name'] ?? '') !== '' ? $v['agent_name'] : '默认助手';
                    $v['is_owner']   = ((int) $v['admin_id'] === $adminId) ? 1 : 0;
                    // 仅本人会话且当前管理员可用 AI 快搭助手时，才允许回到对话页继续
                    $v['can_continue'] = ($v['is_owner'] && $canUseAi) ? 1 : 0;
                }
                unset($v);
            }

            return json(['code' => 1, 'msg' => '', 'count' => $count, 'data' => $list]);
        }

        return $this->fetch();
    }

    public function detail($id)
    {
        $row = $this->model->find($id);
        empty($row) && $this->error(fy('The data does not exist'));

        $row['agent_text'] = (string) ($row['agent_name'] ?? '') !== '' ? $row['agent_name'] : '默认助手';

        $this->assign('row', $row);
        $this->assign('messages', (new ChatStore())->detailMessages((int) $id, true));

        return $this->fetch();
    }

    public function delete()
    {
        $id = $this->request->param('id');
        $this->checkPostRequest();
        $ids = array_filter(array_map('intval', is_array($id) ? $id : explode(',', (string) $id)));
        if (empty($ids)) {
            $this->error(fy('The data does not exist'));
        }

        $store = new ChatStore();
        foreach ($ids as $sessionId) {
            $store->delete($sessionId);
        }
        $this->success(fy('Delete succeeded'));
    }
}
