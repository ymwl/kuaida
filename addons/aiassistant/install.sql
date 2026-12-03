CREATE TABLE IF NOT EXISTS `ymwl_addon_aiassistant_session` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `title` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '会话标题',
  `model` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '对话模型',
  `agent_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '智能体ID(0=默认助手)',
  `agent_name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '智能体名称快照',
  `message_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '消息条数',
  `status` tinyint(3) unsigned NOT NULL DEFAULT '1' COMMENT '状态 (0:已删除,1:正常)',
  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_admin` (`admin_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI快搭助手-对话会话';

CREATE TABLE IF NOT EXISTS `ymwl_addon_aiassistant_message` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `session_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会话ID',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `msg_index` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会话内序号',
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色(user:提问,assistant:回复,tool:工具结果)',
  `content` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '消息内容',
  `context` text COLLATE utf8mb4_unicode_ci COMMENT '页面上下文(JSON，仅 user 消息)',
  `tool_calls` text COLLATE utf8mb4_unicode_ci COMMENT '工具调用(JSON)',
  `tool_call_id` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '工具调用ID',
  `tool_name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '工具名称',
  `plan_id` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '待确认计划ID',
  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_session` (`session_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI快搭助手-对话消息';

CREATE TABLE IF NOT EXISTS `ymwl_addon_aiassistant_agent` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '归属管理员(0=系统智能体)',
  `is_system` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '1系统智能体,0用户智能体',
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '名称',
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '简介',
  `system_prompt` text COLLATE utf8mb4_unicode_ci COMMENT '系统提示词',
  `tools` text COLLATE utf8mb4_unicode_ci COMMENT '可用工具(JSON,空=全部)',
  `model` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模型覆盖(空=跟随插件配置)',
  `temperature` decimal(3,2) DEFAULT NULL COMMENT '温度覆盖(NULL=跟随插件配置)',
  `welcome` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '开场白',
  `icon` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '图标类名',
  `sort` int(11) NOT NULL DEFAULT '100' COMMENT '排序',
  `status` tinyint(3) unsigned NOT NULL DEFAULT '1' COMMENT '状态(0:禁用,1:启用)',
  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_owner` (`admin_id`,`status`) USING BTREE,
  KEY `idx_system` (`is_system`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI快搭助手-智能体';

CREATE TABLE IF NOT EXISTS `ymwl_addon_aiassistant_usage` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `agent_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '智能体ID(0=默认助手)',
  `day` date NOT NULL COMMENT '统计日期',
  `requests` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '请求次数',
  `prompt_tokens` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '输入tokens',
  `completion_tokens` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '输出tokens',
  `total_tokens` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '总tokens',
  `tool_calls` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '工具调用次数',
  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uniq_admin_agent_day` (`admin_id`,`agent_id`,`day`) USING BTREE,
  KEY `idx_day` (`day`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI快搭助手-每日用量';

CREATE TABLE IF NOT EXISTS `ymwl_addon_aiassistant_memory` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '归属管理员ID',
  `content` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '记忆内容(一句可独立读懂的话)',
  `keywords` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '关键词(逗号分隔，用于匹配)',
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'tool' COMMENT '来源(tool:对话中保存,manual:手工添加)',
  `status` tinyint(3) unsigned NOT NULL DEFAULT '1' COMMENT '状态(0:已删除,1:正常)',
  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_admin` (`admin_id`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI快搭助手-管理员长期记忆';

CREATE TABLE IF NOT EXISTS `ymwl_addon_aiassistant_run` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `session_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '会话ID',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
  `agent_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '智能体ID(0=默认助手)',
  `status` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '状态(0:运行中,1:已完成,2:已中断,3:失败,4:已接续)',
  `rounds` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '已完成工具轮数',
  `saved` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '本轮已落库消息条数',
  `heartbeat_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '最后一次心跳时间',
  `error` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '中断/失败原因',
  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '开始时间',
  `update_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_session` (`session_id`,`status`) USING BTREE,
  KEY `idx_admin` (`admin_id`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI快搭助手-单轮执行记录(断点续跑)';

-- 知识库两张表已迁至 AI客服插件（addon_aicustomer_doc / addon_aicustomer_chunk）
