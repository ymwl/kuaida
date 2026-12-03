<?php

namespace app\admin\controller\aiassistant;

use app\common\controller\AdminController;
use app\service\ai\AgentStore;
use app\service\ai\AiAgent;
use app\service\ai\LlmClient;
use think\App;

/**
 * AI快搭助手-智能体管理
 *
 * 权限模型：
 *  - 系统智能体（is_system=1）：所有人可见可用，仅超级管理员（group_id=1）可增删改；
 *  - 用户智能体（is_system=0）：仅创建者可见可用、可增删改。
 * 具体的归属/配额校验在 AgentStore 内完成，控制器只负责取参与响应。
 */
class Agent extends AdminController
{
    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    /**
     * 当前管理员可见的智能体列表。
     */
    public function index()
    {
        $this->assertAllowed();

        $store   = new AgentStore();
        $adminId = $this->adminId();
        $isSuper = $this->isSuper();

        $this->success('ok', null, [
            'agents'            => $store->listFor($adminId, $isSuper),
            'tool_catalog'      => $this->toolCatalog(),
            'tools_supported'   => $store->toolsSupported(),
            'is_super'          => $isSuper,
            'can_manage_system' => $isSuper,
            'allow_user_agents' => $store->allowUserAgents(),
            'max_user_agents'   => $store->maxUserAgents(),
        ]);
    }

    /**
     * 新建 / 更新智能体。
     */
    public function save()
    {
        $this->assertAllowed();
        $this->checkPostRequest();

        $store   = new AgentStore();
        $adminId = $this->adminId();
        $isSuper = $this->isSuper();
        $id      = (int) $this->request->post('id', 0);

        $input = [
            'name'          => (string) $this->request->post('name', ''),
            'description'   => (string) $this->request->post('description', ''),
            'system_prompt' => (string) $this->request->post('system_prompt', ''),
            'model'         => (string) $this->request->post('model', ''),
            'temperature'   => $this->request->post('temperature', ''),
            'welcome'       => (string) $this->request->post('welcome', ''),
            'icon'          => (string) $this->request->post('icon', ''),
            'sort'          => (int) $this->request->post('sort', 100),
            'is_system'     => (int) $this->request->post('is_system', 0),
        ];

        // 工具白名单只能从“当前全局可用”的工具里选，避免通过智能体绕过全局开关
        $toolsAll  = (int) $this->request->post('tools_all', 1) === 1;
        $requested = $this->request->post('tools/a', []);
        $available = array_column($this->toolCatalog(), 'name');
        $input['tools_all'] = $toolsAll ? 1 : 0;
        $input['tools'] = ($toolsAll || !is_array($requested))
            ? []
            : array_values(array_intersect($requested, $available));

        try {
            $agent = $id > 0
                ? $store->update($id, $input, $adminId, $isSuper)
                : $store->create($input, $adminId, $isSuper);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        $this->success($id > 0 ? '已保存' : '已创建', null, [
            'agent'           => $agent,
            'agents'          => $store->listFor($adminId, $isSuper),
            'tool_catalog'    => $this->toolCatalog(),
            'tools_supported' => $store->toolsSupported(),
        ]);
    }

    /**
     * 删除智能体（历史会话保留智能体名称快照，不受影响）。
     */
    public function delete()
    {
        $this->assertAllowed();
        $this->checkPostRequest();

        $id = (int) $this->request->post('id', 0);
        if ($id <= 0) {
            $this->error('id 必填');
        }

        $store = new AgentStore();
        try {
            $store->delete($id, $this->adminId(), $this->isSuper());
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        $this->success('已删除', null, [
            'agents' => $store->listFor($this->adminId(), $this->isSuper()),
        ]);
    }

    /**
     * 当前全局可用工具清单（含中文名与风险级别），供智能体编辑页勾选。
     */
    private function toolCatalog(): array
    {
        return (new AiAgent(new LlmClient(), $this->app))->toolCatalog();
    }

    private function adminId(): int
    {
        return (int) ($this->admin['admin_id'] ?? 0);
    }

    /**
     * 超级管理员：group_id = 1（与后台其余模块的判定保持一致）。
     */
    private function isSuper(): bool
    {
        return (int) ($this->admin['group_id'] ?? 0) === 1;
    }

    private function assertAllowed(): void
    {
        $allow = 0;
        if (function_exists('get_addons_config_value')) {
            $value = get_addons_config_value('aiassistant', 'allow_group_id', 1);
            $allow = ($value === null || $value === '') ? 1 : (int) $value;
        }

        if ($allow > 0 && (int) ($this->admin['group_id'] ?? 0) !== $allow) {
            $this->error('无权限使用 AI 快搭助手');
        }
    }
}
