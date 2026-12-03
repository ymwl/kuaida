<?php

namespace app\admin\model;

use think\Model;

/**
 * AI快搭助手-对话会话模型
 *
 * 对应 addon_aiassistant_session 表。该表只有 create_time/update_time 两个
 * bigint 字段且由 ChatStore 手动维护，故关闭自动时间戳。
 */
class AiassistantChat extends Model
{
    protected $name = 'addon_aiassistant_session';

    protected $autoWriteTimestamp = false;
}
