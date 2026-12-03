<?php

namespace app\admin\model;

use think\Model;

/**
 * AI快搭助手-对话消息模型
 *
 * 对应 addon_aiassistant_message 表，保存一次会话内的全部 user/assistant/tool
 * 消息（不含 system 提示词），用于还原完整对话过程。表只有 create_time 一个
 * bigint 字段且由 ChatStore 手动维护，故关闭自动时间戳。
 */
class AiassistantMessage extends Model
{
    protected $name = 'addon_aiassistant_message';

    protected $autoWriteTimestamp = false;
}
