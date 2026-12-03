SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `ymwl_addon`;
CREATE TABLE `ymwl_addon` (
                              `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
                              `title` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '中文名',
                              `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '插件名或标识',
                              `no` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '插件唯一码',
                              `thumb` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '封面',
                              `description` text COLLATE utf8mb4_unicode_ci COMMENT '插件描述',
                              `author` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '作者',
                              `url` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                              `version` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '本地版本号',
                              `build` datetime DEFAULT NULL COMMENT '本地构建号',
                              `net_version` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '互联网版本号',
                              `net_build` datetime DEFAULT NULL COMMENT '互联网构建号',
                              `requires` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ' ' COMMENT '需求版本',
                              `website` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '网址',
                              `is_hook` tinyint(1) NOT NULL DEFAULT '0' COMMENT '钩子[0:不支持;1:支持]',
                              `is_admin` tinyint(1) NOT NULL DEFAULT '0',
                              `is_index` tinyint(1) NOT NULL DEFAULT '0',
                              `install` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否安装0未安装1已安装',
                              `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态[-1:删除;0:禁用;1启用]',
                              `is_set` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否支持设置',
                              `require_framework` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                              `create_time` bigint(20) DEFAULT NULL COMMENT '创建时间',
                              `update_time` bigint(20) DEFAULT NULL COMMENT '修改时间',
                              PRIMARY KEY (`id`) USING BTREE,
                              UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='公用_插件表';



DROP TABLE IF EXISTS `ymwl_admin`;
CREATE TABLE `ymwl_admin` (
                              `admin_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT '管理员ID',
                              `username` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '管理员用户名',
                              `pwd` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '管理员密码',
                              `group_id` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '分组ID',
                              `role_id` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '角色ID',
                              `parent_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '直属上级ID',
                              `email` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '邮箱',
                              `wechat` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '微信',
                              `realname` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '真实姓名',
                              `phone` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '电话号码',
                              `ip` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'IP地址',
                              `create_time` bigint(20) unsigned DEFAULT NULL COMMENT '添加时间',
                              `is_open` tinyint(2) DEFAULT '1' COMMENT '审核状态1启用',
                              `avatar` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '头像',
                              `isphone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT '1' COMMENT '手机号查看权限',
                              `remember_token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '记住我登录令牌hash',
                              PRIMARY KEY (`admin_id`) USING BTREE,
                              KEY `username` (`username`) USING BTREE,
                              KEY `is_open` (`is_open`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='后台管理员';

INSERT INTO `ymwl_admin` (`admin_id`, `username`, `pwd`, `group_id`, `role_id`, `parent_id`, `email`, `wechat`, `realname`, `phone`, `ip`, `create_time`, `is_open`, `avatar`, `isphone`, `remember_token`) VALUES
    (1,	'admin',	'!not-initialized',	1,	1,	0,	'',	'',	'',	'',	'',	1762334717,	1,	'/upload/images/20221228/bfaadea6d553f33fa215a22c6d20c7e3.jpg',	'1',	'');

DROP TABLE IF EXISTS `ymwl_admin_log`;
CREATE TABLE `ymwl_admin_log` (
                                  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
                                  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '管理员ID',
                                  `realname` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '操作人',
                                  `url` varchar(1500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '操作页面',
                                  `title` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '日志标题',
                                  `content` longtext COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '内容',
                                  `ip` varchar(128) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT 'IP',
                                  `useragent` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'User-Agent',
                                  `create_time` bigint(16) unsigned NOT NULL DEFAULT '0' COMMENT '操作时间',
                                  PRIMARY KEY (`id`) USING BTREE,
                                  KEY `name` (`realname`) USING BTREE,
                                  KEY `create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='操作日志表';


DROP TABLE IF EXISTS `ymwl_auth_group`;
CREATE TABLE `ymwl_auth_group` (
                                   `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT COMMENT '组ID',
                                   `pid` mediumint(8) unsigned NOT NULL DEFAULT '0' COMMENT '父级',
                                   `title` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '用户组名',
                                   `rules` longtext COLLATE utf8mb4_unicode_ci COMMENT '规则',
                                   `status` tinyint(1) DEFAULT '1' COMMENT '状态',
                                   `create_time` bigint(16) unsigned DEFAULT NULL COMMENT '添加时间',
                                   `update_time` bigint(16) unsigned DEFAULT NULL COMMENT '更新时间',
                                   PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='组织架构';

INSERT INTO `ymwl_auth_group` (`id`, `pid`, `title`, `rules`, `status`, `create_time`, `update_time`) VALUES
                                                                                                          (1,	0,	'超级管理组',	'*',	1,	1650209082,	1654501227),
                                                                                                          (2,	1,	'总经办',	'1,356,16,120,121,145,357,370,374,339,',	1,	1652063340,	1794747609),
                                                                                                          (3,	2,	'销售一部',	'1,356,16,120,121,145,357,370,374,339,',	1,	1654441412,	1794747619),
                                                                                                          (4,	3,	'销售一部一组',	'1,356,16,120,121,145,357,370,374,',	1,	1654441535,	1794930056),
                                                                                                          (5,	3,	'销售一部二组',	'1,356,16,120,121,145,357,370,374,',	1,	1654490291,	1794930085),
                                                                                                          (6,	1,	'财务部',	'1,356,16,120,121,145,357,370,374,',	1,	1677040531,	1794930104);

DROP TABLE IF EXISTS `ymwl_auth_role`;
CREATE TABLE `ymwl_auth_role` (
                                  `id` tinyint(4) NOT NULL AUTO_INCREMENT COMMENT 'ID',
                                  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '角色名称',
                                  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0' COMMENT '角色权限 {radio} (0:本人,1:下属, 2:本部门, 3:仅下属部门,4:本部门及下属部门,5:全部)',
                                  `level` smallint(6) NOT NULL DEFAULT '0' COMMENT '权限值(组越大权限越大)',
                                  `rules` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '规则',
                                  `status` tinyint(3) unsigned NOT NULL DEFAULT '1' COMMENT '状态 {radio} (0:禁用,1:启用)',
                                  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
                                  `create_time` bigint(16) unsigned DEFAULT NULL COMMENT '创建时间',
                                  `update_time` bigint(16) unsigned DEFAULT NULL COMMENT '更新时间',
                                  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='员工角色';

INSERT INTO `ymwl_auth_role` (`id`, `name`, `type`, `level`, `rules`, `status`, `sort`, `create_time`, `update_time`) VALUES
                                                                                                                          (1,	'管理员',	'5',	70,	NULL,	1,	0,	1677229788,	1795339818),
                                                                                                                          (2,	'经理',	'sub_departments',	50,	NULL,	1,	0,	1677229813,	1775804947),
                                                                                                                          (3,	'员工',	'0',	0,	NULL,	1,	0,	1677230014,	1794900178);

DROP TABLE IF EXISTS `ymwl_auth_rule`;
CREATE TABLE `ymwl_auth_rule` (
                                  `id` mediumint(8) unsigned NOT NULL AUTO_INCREMENT,
                                  `href` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                  `title` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                  `type` tinyint(1) NOT NULL DEFAULT '1',
                                  `status` tinyint(1) NOT NULL DEFAULT '1',
                                  `authopen` tinyint(2) NOT NULL DEFAULT '1' COMMENT '是否验证权限1是0否',
                                  `icon` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '图标',
                                  `condition` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                  `plugin` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '插件标识',
                                  `pid` int(5) NOT NULL DEFAULT '0' COMMENT '父栏目ID',
                                  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
                                  `create_time` bigint(20) unsigned DEFAULT NULL COMMENT '添加时间',
                                  `update_time` bigint(20) unsigned DEFAULT NULL COMMENT '更新时间',
                                  `menustatus` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否作为菜单显示1显示0不显示',
                                  `target` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '_self' COMMENT '链接打开方式',
                                  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='权限节点';

INSERT INTO `ymwl_auth_rule` (`id`, `href`, `title`, `type`, `status`, `authopen`, `icon`, `condition`, `plugin`, `pid`, `sort`, `create_time`, `update_time`, `menustatus`, `target`) VALUES
                                                                                                                                                                                           (1,	'System',	'系统管理',	1,	1,	1,	'fa fa-cogs',	'',	'',	0,	10,	1446535750,	NULL,	1,	'_self'),
                                                                                                                                                                                           (3,	'',	'网站配置',	1,	1,	1,	'fa fa-stack-overflow',	'',	'',	1,	50,	1675052285,	NULL,	1,	'_self'),
                                                                                                                                                                                           (4,	'system.config_group/index',	'配置分组',	1,	1,	1,	'fa fa-object-ungroup',	'',	'',	3,	100,	0,	NULL,	1,	'_self'),
                                                                                                                                                                                           (5,	'system.config_group/add',	'添加',	1,	1,	1,	'',	'',	'',	4,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (6,	'system.config_group/edit',	'编辑',	1,	1,	1,	'',	'',	'',	4,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (7,	'system.config_group/delete',	'删除',	1,	1,	1,	'',	'',	'',	4,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (8,	'system.config/index',	'配置管理',	1,	1,	1,	'fa fa-object-group',	'',	'',	3,	50,	0,	NULL,	1,	'_self'),
                                                                                                                                                                                           (9,	'system.config/add',	'添加',	1,	1,	1,	'',	'',	'',	8,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (10,	'system.config/edit',	'编辑',	1,	1,	1,	'',	'',	'',	8,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (11,	'system.config/delete',	'删除',	1,	1,	1,	'',	'',	'',	8,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (12,	'system.config/config',	'系统设置',	1,	1,	1,	'fa fa-asterisk',	'',	'',	3,	0,	1675046065,	NULL,	1,	'_self'),
                                                                                                                                                                                           (16,	'admin/index',	'员工管理',	1,	1,	1,	'fa fa-user',	'',	'',	356,	0,	1446535750,	NULL,	1,	'_self'),
                                                                                                                                                                                           (17,	'auth.group/index',	'部门权限',	1,	1,	1,	'fa fa-users',	'',	'',	339,	1,	1446535750,	NULL,	1,	'_self'),
                                                                                                                                                                                           (18,	'auth.rule/index',	'菜单规则',	1,	1,	1,	'fa fa-align-justify',	'',	'',	339,	2,	1446535750,	NULL,	1,	'_self'),
                                                                                                                                                                                           (108,	'auth.rule/add',	'添加',	1,	1,	1,	'',	'',	'',	18,	0,	1461550835,	NULL,	0,	'_self'),
                                                                                                                                                                                           (109,	'auth.rule/state',	'状态',	1,	1,	1,	'',	'',	'',	18,	5,	1461550949,	NULL,	0,	'_self'),
                                                                                                                                                                                           (110,	'auth.rule/tz',	'验证',	1,	1,	1,	'',	'',	'',	18,	6,	1461551129,	NULL,	0,	'_self'),
                                                                                                                                                                                           (111,	'auth.rule/order',	'排序',	1,	1,	1,	'',	'',	'',	18,	7,	1461551263,	NULL,	0,	'_self'),
                                                                                                                                                                                           (112,	'auth.rule/delete',	'删除',	1,	1,	1,	'',	'',	'',	18,	4,	1461551536,	NULL,	0,	'_self'),
                                                                                                                                                                                           (114,	'auth.rule/edit',	'修改',	1,	1,	1,	'',	'',	'',	18,	2,	1461551913,	NULL,	0,	'_self'),
                                                                                                                                                                                           (116,	'auth.group/edit',	'角色编辑',	1,	1,	1,	'',	'',	'',	17,	3,	1461552326,	NULL,	0,	'_self'),
                                                                                                                                                                                           (117,	'auth.group/delete',	'角色删除',	1,	1,	1,	'',	'',	'',	17,	30,	1461552349,	NULL,	0,	'_self'),
                                                                                                                                                                                           (118,	'auth.group/access',	'角色授权',	1,	1,	1,	'',	'',	'',	17,	40,	1461552404,	NULL,	0,	'_self'),
                                                                                                                                                                                           (119,	'admin/add',	'添加',	1,	1,	1,	'',	'',	'',	16,	0,	1461553162,	NULL,	0,	'_self'),
                                                                                                                                                                                           (120,	'admin/edit',	'修改',	1,	1,	1,	'',	'',	'',	16,	2,	1461554130,	NULL,	0,	'_self'),
                                                                                                                                                                                           (121,	'admin/delete',	'删除',	1,	1,	1,	'',	'',	'',	16,	4,	1461554152,	NULL,	0,	'_self'),
                                                                                                                                                                                           (145,	'admin/state',	'状态',	1,	1,	1,	'',	'',	'',	16,	5,	1461550835,	NULL,	0,	'_self'),
                                                                                                                                                                                           (149,	'auth.group/add',	'添加角色',	1,	1,	1,	'',	'',	'',	17,	1,	1461550835,	NULL,	0,	'_self'),
                                                                                                                                                                                           (270,	'System/email',	'邮箱配置',	1,	1,	1,	'fa fa-envelope-square',	'',	'',	1,	20,	1502331829,	NULL,	1,	'_self'),
                                                                                                                                                                                           (337,	'system.uploadfile/index',	'上传管理',	1,	1,	1,	'fa fa-arrow-up',	'',	'',	1,	50,	1658029929,	NULL,	1,	'_self'),
                                                                                                                                                                                           (338,	'system.uploadfile/delete',	'附件删除',	1,	1,	1,	'',	'',	'',	337,	50,	1658030016,	NULL,	0,	'_self'),
                                                                                                                                                                                           (339,	'',	'权限管理',	1,	1,	1,	'fa fa-anchor',	'',	'',	1,	10,	1659541621,	NULL,	1,	'_self'),
                                                                                                                                                                                           (356,	'',	'管理员管理',	1,	1,	1,	'fa fa-address-book',	'',	'',	1,	5,	1666001409,	NULL,	1,	'_self'),
                                                                                                                                                                                           (357,	'login.log/index',	'登录日志',	1,	1,	1,	'fa fa-paper-plane',	'',	'',	356,	50,	1666001966,	NULL,	1,	'_self'),
                                                                                                                                                                                           (358,	'login.log/delete',	'删除',	1,	1,	1,	'',	'',	'',	357,	50,	1666005763,	NULL,	0,	'_self'),
                                                                                                                                                                                           (370,	'admin.log/index',	'操作日志',	1,	1,	1,	'fa fa-list-alt',	'',	'',	356,	50,	0,	NULL,	1,	'_self'),
                                                                                                                                                                                           (373,	'admin.log/delete',	'删除',	1,	1,	1,	'',	'',	'',	370,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (374,	'admin.log/detail',	'详情',	1,	1,	1,	'',	'',	'',	370,	50,	1674461409,	NULL,	0,	'_self'),
                                                                                                                                                                                           (379,	'auth.role/index',	'角色管理',	1,	1,	1,	'fa fa-address-card-o',	'',	'',	339,	0,	0,	NULL,	1,	'_self'),
                                                                                                                                                                                           (380,	'auth.role/add',	'添加',	1,	1,	1,	'',	'',	'',	379,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (381,	'auth.role/edit',	'编辑',	1,	1,	1,	'',	'',	'',	379,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (382,	'auth.role/delete',	'删除',	1,	1,	1,	'',	'',	'',	379,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (408,	'addon/index',	'插件',	1,	1,	1,	'fa fa-puzzle-piece',	'',	'',	1,	0,	0,	NULL,	1,	'_self'),
                                                                                                                                                                                           (409,	'addon/add',	'添加',	1,	1,	1,	'',	'',	'',	408,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (410,	'addon/edit',	'编辑',	1,	1,	1,	'',	'',	'',	408,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (411,	'addon/delete',	'删除',	1,	1,	1,	'',	'',	'',	408,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (627,	'system.fields/index',	'字段管理',	1,	1,	1,	'fa fa-th-list',	'',	'',	3,	60,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (628,	'system.fields/add',	'添加',	1,	1,	1,	'',	'',	'',	627,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (629,	'system.fields/edit',	'编辑',	1,	1,	1,	'',	'',	'',	627,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (630,	'system.fields/delete',	'删除',	1,	1,	1,	'',	'',	'',	627,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (631,	'system.fields/modify',	'属性修改',	1,	1,	1,	'',	'',	'',	627,	0,	0,	NULL,	0,	'_self'),
                                                                                                                                                                                           (691,	'system.models/index',	'模型管理',	1,	1,	1,	'fa fa-table',	'',	'',	3,	70,	1794986670,	1794986670,	1,	'_self');

DROP TABLE IF EXISTS `ymwl_category`;
CREATE TABLE `ymwl_category` (
                                 `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
                                 `catname` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `catdir` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `parentdir` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `pid` smallint(5) unsigned NOT NULL DEFAULT '0',
                                 `moduleid` tinyint(2) unsigned NOT NULL DEFAULT '0',
                                 `module` char(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `arrparentid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `arrchildid` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `type` tinyint(1) unsigned NOT NULL DEFAULT '0',
                                 `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `keywords` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `sort` smallint(5) unsigned NOT NULL DEFAULT '0',
                                 `ishtml` tinyint(1) unsigned NOT NULL DEFAULT '0',
                                 `ismenu` tinyint(1) unsigned NOT NULL DEFAULT '0',
                                 `hits` int(10) unsigned NOT NULL DEFAULT '0',
                                 `image` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `child` tinyint(1) unsigned NOT NULL DEFAULT '0',
                                 `url` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `template_list` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `template_show` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `pagesize` tinyint(2) unsigned NOT NULL DEFAULT '0',
                                 `readgroup` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
                                 `listtype` tinyint(1) unsigned NOT NULL DEFAULT '0',
                                 `lang` tinyint(1) unsigned NOT NULL DEFAULT '0',
                                 `is_show` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否预览',
                                 PRIMARY KEY (`id`) USING BTREE,
                                 KEY `listorder` (`sort`) USING BTREE,
                                 KEY `pid` (`pid`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;


DROP TABLE IF EXISTS `ymwl_config`;
CREATE TABLE `ymwl_config` (
                               `id` smallint(6) unsigned NOT NULL AUTO_INCREMENT COMMENT '表id',
                               `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '配置的key键名',
                               `value` varchar(512) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '配置的val值',
                               `inc_type` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '配置分组',
                               `desc` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '描述',
                               PRIMARY KEY (`id`) USING BTREE,
                               KEY `name` (`name`) USING BTREE,
                               KEY `inc_type` (`inc_type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

INSERT INTO `ymwl_config` (`id`, `name`, `value`, `inc_type`, `desc`) VALUES
                                                                          (16,	'is_mark',	'0',	'water',	'0'),
                                                                          (17,	'mark_txt',	'',	'water',	'0'),
                                                                          (18,	'mark_img',	'/public/upload/public/2017/01-20/10cd966bd5f3549833c09a5c9700a9b8.jpg',	'water',	'0'),
                                                                          (19,	'mark_width',	'',	'water',	'0'),
                                                                          (20,	'mark_height',	'',	'water',	'0'),
                                                                          (21,	'mark_degree',	'54',	'water',	'0'),
                                                                          (22,	'mark_quality',	'56',	'water',	'0'),
                                                                          (23,	'sel',	'9',	'water',	'0'),
                                                                          (24,	'sms_url',	'',	'sms',	'0'),
                                                                          (25,	'sms_user',	'',	'sms',	'0'),
                                                                          (26,	'sms_pwd',	'访问密码 080e',	'sms',	'0'),
                                                                          (27,	'regis_sms_enable',	'1',	'sms',	'0'),
                                                                          (28,	'sms_time_out',	'1200',	'sms',	'0'),
                                                                          (38,	'__hash__',	'8d9fea07e44955760d3407524e469255_6ac8706878aa807db7ffb09dd0b02453',	'sms',	'0'),
                                                                          (56,	'sms_appkey',	'123456789',	'sms',	'0'),
                                                                          (57,	'sms_secretKey',	'123456789',	'sms',	'0'),
                                                                          (58,	'sms_product',	'BLZX',	'sms',	'0'),
                                                                          (59,	'sms_templateCode',	'SMS_101234567890',	'sms',	'0'),
                                                                          (60,	'smtp_server',	'smtp.qq.com',	'smtp',	'0'),
                                                                          (61,	'smtp_port',	'4651',	'smtp',	'0'),
                                                                          (62,	'smtp_user',	'11',	'smtp',	'0'),
                                                                          (63,	'smtp_pwd',	'22',	'smtp',	'0'),
                                                                          (64,	'regis_smtp_enable',	'1',	'smtp',	'0'),
                                                                          (65,	'test_eamil',	'33',	'smtp',	'0'),
                                                                          (70,	'forget_pwd_sms_enable',	'1',	'sms',	'0'),
                                                                          (71,	'bind_mobile_sms_enable',	'1',	'sms',	'0'),
                                                                          (72,	'order_add_sms_enable',	'1',	'sms',	'0'),
                                                                          (73,	'order_pay_sms_enable',	'1',	'sms',	'0'),
                                                                          (74,	'order_shipping_sms_enable',	'1',	'sms',	'0'),
                                                                          (88,	'email_id',	'八零在线',	'smtp',	'0'),
                                                                          (89,	'test_eamil_info',	' 您好！这是一封来自八零在线CRM系统测试邮件！',	'smtp',	'0'),
                                                                          (90,	'unit',	' ',	'product',	' ');

DROP TABLE IF EXISTS `ymwl_login_log`;
CREATE TABLE `ymwl_login_log` (
                                  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                                  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '登陆者ID',
                                  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '登陆者账号',
                                  `ip` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '登陆者IP',
                                  `area` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '地址',
                                  `login_side` tinyint(3) unsigned DEFAULT '0' COMMENT '0未知登陆方式1电脑登录2手机登录方式',
                                  `info` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '登录信息',
                                  `create_time` bigint(20) DEFAULT '0' COMMENT '登录时间',
                                  PRIMARY KEY (`id`) USING BTREE,
                                  KEY `admin_id` (`admin_id`) USING BTREE,
                                  KEY `create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='登录日志表';


DROP TABLE IF EXISTS `ymwl_region`;
CREATE TABLE `ymwl_region` (
                               `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
                               `pid` smallint(5) unsigned NOT NULL DEFAULT '0',
                               `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0',
                               `type` tinyint(1) NOT NULL DEFAULT '2',
                               PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;


DROP TABLE IF EXISTS `ymwl_system_config`;
CREATE TABLE `ymwl_system_config` (
                                      `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
                                      `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '变量名称',
                                      `field` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '变量名',
                                      `identification` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '分组',
                                      `value` text COLLATE utf8mb4_unicode_ci COMMENT '变量值',
                                      `describe` varchar(300) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '字段描述说明',
                                      `remark` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '备注信息',
                                      `sort` int(10) NOT NULL DEFAULT '100',
                                      `create_time` bigint(16) NOT NULL DEFAULT '0' COMMENT '创建时间',
                                      `update_time` bigint(16) NOT NULL DEFAULT '0' COMMENT '更新时间',
                                      `formtype` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'input' COMMENT 'form表单类型',
                                      `status` tinyint(4) unsigned NOT NULL DEFAULT '1' COMMENT '状态',
                                      `option` varchar(3000) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '表单选项',
                                      `grid` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '布局类名',
                                      `issystem` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '系统字段无法修改删除编辑类型',
                                      PRIMARY KEY (`id`) USING BTREE,
                                      UNIQUE KEY `name` (`field`) USING BTREE,
                                      KEY `group` (`identification`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=COMPACT COMMENT='系统配置表';

INSERT INTO `ymwl_system_config` (`id`, `name`, `field`, `identification`, `value`, `describe`, `remark`, `sort`, `create_time`, `update_time`, `formtype`, `status`, `option`, `grid`, `issystem`) VALUES
                                                                                                                                                                                                        (1,	'网站名称',	'name',	'basic',	'符号象快搭系统',	'',	'',	100,	1675060449,	1744644958,	'input',	1,	'',	'layui-col-md6',	1),
                                                                                                                                                                                                        (2,	'网站简称',	'site_abbr',	'basic',	'符号象快搭系统',	'',	'',	100,	1675060540,	1744644992,	'input',	1,	'',	'layui-col-md6',	1),
                                                                                                                                                                                                        (3,	'资源地址',	'domain',	'basic',	'http://fhy.laikephp.com/',	'必须填写正确，否则无法加载图片资源',	'',	100,	1675060602,	1675060623,	'input',	1,	'',	'',	1),
                                                                                                                                                                                                        (4,	'Copyright',	'copyright',	'basic',	'部署和使用请遵守当地法律法规',	'',	'',	100,	1675061152,	1675061152,	'input',	1,	'',	'',	1),
                                                                                                                                                                                                        (5,	'分页条数',	'admin_pagesize',	'basic',	'10',	'后台数据分页条数',	'',	100,	1675061233,	1675061233,	'input',	1,	'',	'',	1),
                                                                                                                                                                                                        (6,	'验证码',	'code',	'basic',	'1',	'',	'',	100,	1675061337,	1675061337,	'radio',	1,	'0:关闭,1:开启',	'',	1),
                                                                                                                                                                                                        (7,	'公告',	'notice',	'basic',	'<p><span style=\"background-color: rgb(255, 255, 255); color: rgb(255, 0, 0);\"><strong>源码获取网站程序开发搭建联系微信：zrwx978</strong></span></p>',	'',	'',	100,	1675061574,	1677770534,	'editor',	1,	'',	'',	1),
                                                                                                                                                                                                        (11,	'后台固定页',	'fixedpage',	'basic',	'index/main',	'后台首页打开的第一个页面',	'',	20,	1676623590,	1676623738,	'input',	1,	'',	'',	1),
                                                                                                                                                                                                        (15,	'秘钥',	'license_key',	'basic',	'',	'填写程序秘钥',	'',	1,	1683815572,	1755448726,	'input',	1,	'',	'layui-col-md6',	1),
                                                                                                                                                                                                        (19,	'网站图标',	'favicon',	'basic',	'/upload/attach/20260920/20822f52ffcd0a9293f983b23dbc5cf1.ico',	'推荐使用ico图标，一般使用32*32即可',	'',	1,	1734254875,	1734254875,	'image',	1,	'',	'',	1),
                                                                                                                                                                                                        (20,	'安装标识',	'install_id',	'',	'',	'系统安装唯一标识,离线授权使用,请勿修改',	'',	100,	1789915614,	1789915614,	'input',	1,	NULL,	'',	1),
                                                                                                                                                                                                        (21,	'站点地址',	'app_host',	'basic',	'http://fhy.laikephp.com',	'命令行、定时任务生成完整链接时使用的站点地址，例如 https://www.example.com，不要带路径。留空则按 .env 的 APP_HOST 或当前访问域名处理',	'',	100,	1794577258,	1794577280,	'input',	1,	'',	'layui-col-md6',	1);

DROP TABLE IF EXISTS `ymwl_system_config_group`;
CREATE TABLE `ymwl_system_config_group` (
                                            `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
                                            `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '分组名称',
                                            `sort` int(10) NOT NULL DEFAULT '100' COMMENT '排序',
                                            `create_time` bigint(16) NOT NULL DEFAULT '0' COMMENT '创建时间',
                                            `update_time` bigint(16) NOT NULL DEFAULT '0' COMMENT '更新时间',
                                            `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态',
                                            `identification` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '标识',
                                            PRIMARY KEY (`id`) USING BTREE,
                                            UNIQUE KEY `identification` (`identification`) USING BTREE,
                                            UNIQUE KEY `name` (`name`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='配置分组';

INSERT INTO `ymwl_system_config_group` (`id`, `name`, `sort`, `create_time`, `update_time`, `status`, `identification`) VALUES
    (1,	'基础配置',	100,	1674572401,	1674820400,	1,	'basic');

DROP TABLE IF EXISTS `ymwl_system_field`;
CREATE TABLE `ymwl_system_field` (
                                     `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
                                     `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '字段名称[list:1,edit:1,search:1,total:0]',
                                     `icon` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '字体图标',
                                     `xsname` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '显示名称',
                                     `field` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '字段名{input}[list:1,edit:1,search:1,total:0]',
                                     `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '字段类型{select}(tinyint,smallint,mediumint,int,integer,bigint,double,float,decimal,numeric,char,varchar,datetime,tinytext,text,mediumtext,longtext)[list:1,edit:1,search:1,total:0]',
                                     `rule` varchar(300) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '验证规则',
                                     `msg` varchar(300) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '错误提示',
                                     `field_length` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '长度[list:1,edit:1,search:0,total:0]',
                                     `is_null` int(1) NOT NULL DEFAULT '0' COMMENT '是空{switch}(1:开启,0:关闭)[list:1,edit:1,search:0,total:0,sort:100,export:0,default:0]',
                                     `create_time` bigint(20) DEFAULT NULL COMMENT '创建时间{datetime}[list:1,edit:0,search:0,total:0,sort:100,export:0]',
                                     `update_time` bigint(20) DEFAULT NULL COMMENT '更新时间{datetime}[list:0,edit:0,search:0,total:0,sort:100,export:0]',
                                     `formtype` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '表单类型{select}(input:单行文本,textarea:多行文本,file:单文件,files:多文件,img:单图片,imgs:多图片,video:视频,radio:单选框,checkbox:多选框,select:下拉框,color:颜色,editor:编辑框,none:隐藏框,password:密码框,optgroup:下拉组,switch:开关,json:json数组,lradio:联动单选框,lcheckbox:联动多选框,lselect:联动下拉框,datetime:时间,aselect:ajax联动下拉框,aselectgroup:ajax联动下拉组)[list:1,edit:0,sort:100]',
                                     `table` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '表名称[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `list` int(1) NOT NULL DEFAULT '0' COMMENT '到表格{switch}(0:不显示,1:显示)[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `list_sort` tinyint(4) NOT NULL DEFAULT '0' COMMENT '列表排序',
                                     `form` int(1) NOT NULL DEFAULT '0' COMMENT '表单{switch}(0:关闭,1:开启)[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `search` int(1) NOT NULL DEFAULT '0' COMMENT '搜索{switch}(0:关闭,1:开启)[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `total` int(1) NOT NULL DEFAULT '0' COMMENT '合计{switch}(0:关闭,1:开启)[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `export` int(1) NOT NULL DEFAULT '0' COMMENT '导出{switch}(0:关闭,1:开启)[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `sort` float NOT NULL DEFAULT '100' COMMENT '排序',
                                     `option` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '选项',
                                     `join_table` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '链接表{lselect}[list:1,edit:1,search:0,total:0,sort:100,export:0]',
                                     `default` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '默认值',
                                     `foreign_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'name' COMMENT '外键[list:1,edit:1]',
                                     `describe` varchar(3000) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '描述{textarea}',
                                     `href` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '/admin/ajax/ajaxselect' COMMENT 'ajax下拉请求地址',
                                     `relationship_primary_key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'id' COMMENT '关系主键',
                                     `grid` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '栅格布局的类列表',
                                     `is_key` int(1) NOT NULL DEFAULT '0' COMMENT '是否主键',
                                     `width` int(11) NOT NULL DEFAULT '150' COMMENT '表格宽度{input}[sort:100,default:150]',
                                     `issystem` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '系统字段无法修改删除',
                                     `edit` tinyint(3) unsigned NOT NULL DEFAULT '0' COMMENT '数据编辑状态是否只读0不是只读1只读',
                                     `status` varchar(300) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '状态记录',
                                     PRIMARY KEY (`id`) USING BTREE,
                                     KEY `table` (`table`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='字段表';


DROP TABLE IF EXISTS `ymwl_system_model`;
CREATE TABLE `ymwl_system_model` (
                                     `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                                     `name` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '表名称[list:1,edit:1,search:1,total:0]',
                                     `table` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '表名{input}[list:1,edit:1,search:1,total:0]',
                                     `engine` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT 'InnoDB' COMMENT '引擎{select}(InnoDB,MyISAM)[list:1,edit:1,search:0,total:0]',
                                     `tabletype` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'ordinary' COMMENT '表格类型{select}(ordinary:普通表格,tree:树状表格)[list:1,edit:1,search:0,total:0]',
                                     `delete_time` bigint(20) DEFAULT '0',
                                     `create_time` bigint(16) DEFAULT '0' COMMENT '创建时间{datetime}[list:1,edit:0,search:0,total:0]',
                                     `update_time` bigint(16) DEFAULT '0' COMMENT '更新时间{datetime}[list:0,edit:0,search:0,total:0]',
                                     `prefix` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '表前缀[list:1,edit:1,search:0,total:0]',
                                     `is_page` int(1) DEFAULT '1' COMMENT '开启分页{switch}(0:关闭,1:开启)[list:1,edit:1,search:0,total:0,sort:100,export:0,default:1]',
                                     `sort` int(100) DEFAULT '100' COMMENT '排序',
                                     `status` int(1) DEFAULT '1' COMMENT '状态',
                                     PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC COMMENT='模型表';


DROP TABLE IF EXISTS `ymwl_system_uploadfile`;
CREATE TABLE `ymwl_system_uploadfile` (
                                          `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
                                          `upload_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local' COMMENT '存储位置',
                                          `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件原名',
                                          `url` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '网络资源路径',
                                          `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '物理路径',
                                          `image_width` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '宽度',
                                          `image_height` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '高度',
                                          `image_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '图片类型',
                                          `image_frames` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '图片帧数',
                                          `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'mime类型',
                                          `file_size` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '文件大小',
                                          `file_ext` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                                          `md5` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件 sha1编',
                                          `create_time` bigint(20) unsigned DEFAULT NULL COMMENT '创建日期',
                                          `update_time` bigint(20) unsigned DEFAULT NULL COMMENT '更新时间',
                                          `upload_time` bigint(20) unsigned DEFAULT NULL COMMENT '上传时间',
                                          `admin_id` int(10) unsigned DEFAULT '0' COMMENT '上传者管理员id',
                                          `user_id` int(10) unsigned DEFAULT '0' COMMENT '用户ID',
                                          PRIMARY KEY (`id`) USING BTREE,
                                          KEY `upload_type` (`upload_type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=COMPACT COMMENT='上传文件表';

INSERT INTO `ymwl_system_uploadfile` (`id`, `upload_type`, `original_name`, `url`, `file_path`, `image_width`, `image_height`, `image_type`, `image_frames`, `mime_type`, `file_size`, `file_ext`, `md5`, `create_time`, `update_time`, `upload_time`, `admin_id`, `user_id`) VALUES
                                                                                                                                                                                                                                                                                  (1,	'local',	'head.jpg',	'/upload/images/20221228/bfaadea6d553f33fa215a22c6d20c7e3.jpg',	'/upload/images/20221228/bfaadea6d553f33fa215a22c6d20c7e3.jpg',	'',	'',	'',	0,	'image/jpeg',	0,	'jpg',	'c39af2f1bf72892b1db62f229d07710f',	1672234333,	NULL,	NULL,	0,	0),
                                                                                                                                                                                                                                                                                  (2,	'local',	'logo_48x48.ico',	'/upload/attach/20260920/20822f52ffcd0a9293f983b23dbc5cf1.ico',	'/upload/attach/20260920/20822f52ffcd0a9293f983b23dbc5cf1.ico',	'',	'',	'',	0,	'image/x-icon',	0,	'ico',	'20822f52ffcd0a9293f983b23dbc5cf1',	1789919565,	NULL,	NULL,	1,	0);
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  
                                                                                                                                                                                                                                                                                  

DROP TABLE IF EXISTS `ymwl_system_zone_uploadfile`;
CREATE TABLE `ymwl_system_zone_uploadfile` (
                                               `id` int(20) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
                                               `upload_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local' COMMENT '存储位置',
                                               `original_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '文件原名',
                                               `url` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '网络资源路径',
                                               `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '物理路径',
                                               `image_width` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '宽度',
                                               `image_height` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '高度',
                                               `image_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '图片类型',
                                               `image_frames` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '图片帧数',
                                               `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'mime类型',
                                               `file_size` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '文件大小',
                                               `file_ext` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
                                               `md5` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件md5',
                                               `total_md5` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '总文件md5',
                                               `chunk_index` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '块索引',
                                               `chunk_count` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '总块数',
                                               `create_time` bigint(16) DEFAULT NULL COMMENT '创建日期',
                                               `update_time` bigint(16) DEFAULT NULL COMMENT '更新时间',
                                               `upload_time` bigint(20) DEFAULT NULL COMMENT '上传时间',
                                               PRIMARY KEY (`id`) USING BTREE,
                                               KEY `upload_type` (`upload_type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=COMPACT COMMENT='分片上传文件表';


-- 2026-11-23 10:53:21 UTC




SET FOREIGN_KEY_CHECKS = 1;
