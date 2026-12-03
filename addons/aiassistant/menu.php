<?php
/**
 * AI快搭助手 后台菜单配置
 *
 * 说明：
 * - 顶级 href = 插件名；子菜单/按钮 href = 插件名.控制器/方法；
 * - menustatus = 1 显示在左侧菜单，0 仅作为权限节点；
 * - 安装时系统按 plugin 标记写入 auth_rule，卸载按标记自动回收，无需手动删。
 */
return array(
    array(
        'pid'        => 0,
        'href'       => 'aiassistant',
        'title'      => 'AI快搭助手',
        'icon'       => 'fa fa-magic',
        'type'       => 1,
        'status'     => 1,
        'authopen'   => 1,
        'menustatus' => 1,
        'sort'       => 98,
        'sublist'    => array(
            array(
                'href'       => 'aiassistant.index/index',
                'title'      => 'AI对话',
                'icon'       => 'fa fa-comments',
                'type'       => 1,
                'status'     => 1,
                'authopen'   => 1,
                'menustatus' => 1,
                'sort'       => 0,
                'sublist'    => array(
                    array('href' => 'aiassistant.index/chat',     'title' => '发送消息', 'icon' => 'fa fa-paper-plane', 'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/stream',   'title' => '流式发送消息', 'icon' => 'fa fa-paper-plane', 'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/confirm',  'title' => '确认执行', 'icon' => 'fa fa-check',       'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/reset',    'title' => '新建会话', 'icon' => 'fa fa-plus',        'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/messages', 'title' => '会话消息', 'icon' => 'fa fa-list',        'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/test_llm', 'title' => '测试连接',   'icon' => 'fa fa-plug',        'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/memory_list',   'title' => '长期记忆列表', 'icon' => 'fa fa-bookmark', 'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/memory_save',   'title' => '保存长期记忆', 'icon' => 'fa fa-bookmark', 'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.index/memory_delete', 'title' => '删除长期记忆', 'icon' => 'fa fa-trash',    'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.agent/index',    'title' => '智能体列表', 'icon' => 'fa fa-users',      'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.agent/save',     'title' => '保存智能体', 'icon' => 'fa fa-save',       'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.agent/delete',   'title' => '删除智能体', 'icon' => 'fa fa-trash',      'menustatus' => 0, 'sort' => 0),
                ),
            ),
            array(
                'href'       => 'aiassistant.chat/index',
                'title'      => '对话记录',
                'icon'       => 'fa fa-history',
                'type'       => 1,
                'status'     => 1,
                'authopen'   => 1,
                'menustatus' => 1,
                'sort'       => 100,
                'sublist'    => array(
                    array('href' => 'aiassistant.chat/detail', 'title' => '详情', 'icon' => 'fa fa-search', 'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.chat/delete', 'title' => '删除', 'icon' => 'fa fa-trash',  'menustatus' => 0, 'sort' => 0),
                ),
            ),
            array(
                'href'       => 'aiassistant.changes/index',
                'title'      => '变更记录',
                'icon'       => 'fa fa-undo',
                'type'       => 1,
                'status'     => 1,
                'authopen'   => 1,
                'menustatus' => 1,
                'sort'       => 200,
                'sublist'    => array(
                    array('href' => 'aiassistant.changes/detail',  'title' => '变更详情', 'icon' => 'fa fa-search',  'menustatus' => 0, 'sort' => 0),
                    array('href' => 'aiassistant.changes/restore', 'title' => '还原变更', 'icon' => 'fa fa-history', 'menustatus' => 0, 'sort' => 0),
                ),
            ),
        ),
    ),
);
