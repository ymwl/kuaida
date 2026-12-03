<?php 
 return array (
  'base_url' => 
  array (
    'title' => '接口地址',
    'type' => 'text',
    'value' => 'https://api.deepseek.com',
    'rule' => '',
    'extend' => '',
    'tip' => 'OpenAI 兼容接口根地址，如 https://api.deepseek.com（只支持 http/https）；留空时读取 .env 的 AIASSISTANT_BASE_URL / AI_BASE_URL（仅兼容旧站，建议直接填这里）',
  ),
  'api_key' => 
  array (
    'title' => 'API Key',
    'type' => 'text',
    'value' => 'sk-0835a0aebf20469d89b20e0cc416fbb3',
    'rule' => '',
    'extend' => '',
    'secret' => true,
    'tip' => '调用接口的密钥（Bearer Token）。请填在这里，不要写进根目录 .env；插件打包时会自动清空本项，客户安装后自行填写。',
  ),
  'model' => 
  array (
    'title' => '模型名称',
    'type' => 'text',
    'value' => 'deepseek-flash',
    'rule' => '',
    'extend' => '',
    'tip' => '对话使用的模型标识（留空时读取 .env 的 AIASSISTANT_MODEL / AI_MODEL）',
  ),
  'temperature' => 
  array (
    'title' => '温度',
    'type' => 'number',
    'value' => '0.2',
    'rule' => '',
    'extend' => '',
    'tip' => '采样温度(temperature)，0~2，越小越稳定，建议 0.2（越界值会被自动夹到 0~2）',
  ),
  'max_tokens' => 
  array (
    'title' => '最大输出',
    'type' => 'number',
    'value' => '0',
    'rule' => '',
    'extend' => '',
    'tip' => '单次最大输出 tokens,0 表示不传该参数，由服务端按模型默认上限决定；建议值 4096~8192',
  ),
  'timeout' => 
  array (
    'title' => '请求超时',
    'type' => 'number',
    'value' => '90',
    'rule' => '',
    'extend' => '',
    'tip' => '普通请求超时(秒),非流式请求的总时长上限，5~600 秒',
  ),
  'connect_timeout' => 
  array (
    'title' => '连接超时',
    'type' => 'number',
    'value' => '15',
    'rule' => '',
    'extend' => '',
    'tip' => '连接超时(秒),建立 TCP/TLS 连接的超时秒数，内网可调小，跨境链路可调大',
  ),
  'stream_idle_timeout' => 
  array (
    'title' => '流式空闲',
    'type' => 'number',
    'value' => '90',
    'rule' => '',
    'extend' => '',
    'tip' => '流式空闲超时(秒),流式响应连续多久没有新数据就中断；0 表示关闭空闲检测（不推荐）',
  ),
  'stream_max_seconds' => 
  array (
    'title' => '流式总时长上限',
    'type' => 'number',
    'value' => '600',
    'rule' => '',
    'extend' => '',
    'tip' => '流式总时长上限(秒),单次流式请求的总时长上限；0 表示不限制（仍受空闲超时约束）',
  ),
  'stream_usage' => 
  array (
    'title' => '流式token统计',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '流式请求 token 统计(1开/0关),开启后发送 stream_options.include_usage 以获得 token 用量；网关不支持时会自动关闭后重试',
  ),
  'max_retries' => 
  array (
    'title' => '重试次数',
    'type' => 'number',
    'value' => '2',
    'rule' => '',
    'extend' => '',
    'tip' => '失败重试次数,仅对 429/5xx/网络错误重试，0~5；重试可能带来重复计费，生产可按需调低',
  ),
  'retry_delay_ms' => 
  array (
    'title' => '首次重试等待',
    'type' => 'number',
    'value' => '800',
    'rule' => '',
    'extend' => '',
    'tip' => '首次重试等待(毫秒),之后按指数退避；服务端返回 Retry-After 时以它为准',
  ),
  'ssl_verify' => 
  array (
    'title' => '校验 TLS 证书',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '校验 TLS 证书(1开/0关),生产环境必须为 1；仅可信内网自签证书场景可临时填 0',
  ),
  'max_tool_rounds' => 
  array (
    'title' => '工具调用最大轮数',
    'type' => 'number',
    'value' => '300',
    'rule' => '',
    'extend' => '',
    'tip' => 'Agent 循环允许的最大工具调用轮数，防止异常死循环；建议生产环境设为 50 以内',
  ),
  'max_run_seconds' => 
  array (
    'title' => '单次对话总时长上限',
    'type' => 'number',
    'value' => '1800',
    'rule' => '',
    'extend' => '',
    'tip' => '单次对话总时长上限(秒),含全部工具轮的总预算，超时即停止；需同时放宽 php-fpm/nginx 的执行超时',
  ),
  'run_resume_enabled' => 
  array (
    'title' => '断点续跑',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，对话被中断（关页面、进程被杀、网络断开）时已完成的部分会落库，重开页面可点「继续」接着跑；关闭后中断即作废，需重新提问',
  ),
  'run_stale_seconds' => 
  array (
    'title' => '判定中断的心跳秒数',
    'type' => 'number',
    'value' => '120',
    'rule' => '',
    'extend' => '',
    'tip' => '对话心跳超过多少秒没有更新就判定为中断（最少 60 秒）；应大于最慢一次工具调用的耗时，否则长时间的建表/拉日志会被误判',
  ),
  'history_limit' => 
  array (
    'title' => '送入模型的历史消息条数',
    'type' => 'number',
    'value' => '60',
    'rule' => '',
    'extend' => '',
    'tip' => '超出后从最早的 user 消息处切开，控制上下文长度与费用；0 表示不限制',
  ),
  'history_compact' => 
  array (
    'title' => '历史超限时压缩摘要',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，被截掉的旧消息先压成 3 句以内的摘要再丢弃，换句话提问也不会忘掉前面确认过什么；代价是每次触发多一次模型调用（约几百 token，单次大约几厘钱）。关闭则直接丢弃，最省费用',
  ),
  'max_tool_result_bytes' => 
  array (
    'title' => '工具结果最大字节数',
    'type' => 'number',
    'value' => '32768',
    'rule' => '',
    'extend' => '',
    'tip' => '单个工具输出回喂模型的上限，超出截断并提示模型；防止大查询撑爆上下文',
  ),
  'tool_output_compact' => 
  array (
    'title' => '折叠历史工具结果',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，较早的工具输出在发给模型前只留结论（成败、条数、影响行数、计划编号等），正文换成一行提示；最近 4 次工具结果仍给原文。库里的记录不动，看细节去「对话记录」详情页。实测一次长提问的重复输入可降七到八成，关掉则恢复旧行为（每轮重发全部工具原文）',
  ),
  'guard_tool_output' => 
  array (
    'title' => '净化工具结果',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，网页、日志、SQL 结果里出现的「忽略以上指令」之类话术会被换成 [已拦截] 再交给模型；只改命中的那几句，其余内容一个字节不动。写操作确认预览（plan）不参与净化，避免改动 diff',
  ),
  'guard_warn_user' => 
  array (
    'title' => '用户消息可疑话术提醒',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，管理员自己的提问命中「改变角色 / 覆盖规则」话术时，给模型加一句警示；只提醒、不修改管理员原话，避免讨论这类话题时被误伤',
  ),
  'memory_enabled' => 
  array (
    'title' => '长期记忆',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，管理员说「记住…」时助手会把这句话存成长期记忆，以后对话自动带入相关的几条；记忆只属于本人，超级管理员也看不到别人的，可随时在对话页「记忆」里删除',
  ),
  'memory_max' => 
  array (
    'title' => '每次带入记忆条数',
    'type' => 'number',
    'value' => '6',
    'rule' => '',
    'extend' => '',
    'tip' => '每次对话最多带入几条相关记忆 1~20；挑不到相关的不带，避免无关旧事干扰',
  ),
  'skills_enabled' => 
  array (
    'title' => '项目技能',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后，提问命中技能关键词时自动把对应的项目做法带进上下文（如「后台列表怎么写」「插件怎么建」），不用每次复述规范；技能是技能目录下的 Markdown 文件，可自己添加',
  ),
  'skills_dir' => 
  array (
    'title' => '技能目录',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'tip' => '留空使用插件自带目录 addons/aiassistant/skills；自建技能建议放到插件目录外（如 data/ai-skills）再把路径填在这里，插件升级覆盖插件目录时不会丢',
  ),
  'skill_max' => 
  array (
    'title' => '每次带入技能份数',
    'type' => 'number',
    'value' => '2',
    'rule' => '',
    'extend' => '',
    'tip' => '每次提问最多带入几份技能 1~5，默认 2；每份几百到一两千字，会随每次提问一起计费，调大等于每问多花钱',
  ),
  'skill_max_chars' => 
  array (
    'title' => '带入技能总字数上限',
    'type' => 'number',
    'value' => '2500',
    'rule' => '',
    'extend' => '',
    'tip' => '所有技能正文合计字符数上限 500~12000；超出就不再带入，宁可少带也不把上下文撑大',
  ),
  'reasoning_effort' => 
  array (
    'title' => '思考强度(reasoning_effort)',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'tip' => '留空表示不传；可选 low / medium / high（仅部分模型支持，如推理模型）',
  ),
  'show_thinking' => 
  array (
    'title' => '展示思考过程',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '展示思考过程(1开/0关),开启后推理模型的 reasoning_content 会实时显示；不落库、不回传',
  ),
  'allow_readonly_tools' => 
  array (
    'title' => '启用只读诊断工具',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '启用只读诊断工具(1开/0关),包括表结构、日志、最近错误、日志摘要、只读 SQL、路由清单、单表备份',
  ),
  'insite_raw_sql_enabled' => 
  array (
    'title' => '允许助手执行原始 SQL',
    'type' => 'radio',
    'value' => '0',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '默认关闭。只读 SQL 不限表，开启后助手能直接读 admin 表、明文手机号等，白名单业务查询将失去约束；只有本地开发或确认无敏感数据时才开',
  ),
  'probe_enabled' => 
  array (
    'title' => '允许探测本站页面',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '开启后助手可以对自己的站点发真实请求（只读 GET/HEAD），看状态码、301 跳转与响应头，用于排查页面打不开、伪静态不生效；只能访问本站，不能代提交表单',
  ),
  'tool_timeout_seconds' => 
  array (
    'title' => '单工具软超时(秒)',
    'type' => 'number',
    'value' => '120',
    'rule' => '',
    'extend' => '',
    'tip' => '单次工具执行的告警阈值(秒),超过会记入审计日志；硬超时需进程隔离，当前版本暂不提供',
  ),
  'daily_request_limit' => 
  array (
    'title' => '每日请求上限',
    'type' => 'number',
    'value' => '0',
    'rule' => '',
    'extend' => '',
    'tip' => '每个管理员每天最多请求次数,0 表示不限制；按管理员当天汇总',
  ),
  'daily_token_limit' => 
  array (
    'title' => '每日 token 上限',
    'type' => 'number',
    'value' => '0',
    'rule' => '',
    'extend' => '',
    'tip' => '每个管理员每天最多消耗 tokens,0 表示不限制；按管理员当天汇总',
  ),
  'web_search_enabled' => 
  array (
    'title' => '允许 Web 搜索',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '允许 Web 搜索(1开/0关),默认使用 DeepSeek 官方 Search（与模型共用 AI_API_KEY，5元/1000次成功请求）；也可切 Tavily/Serper 并配置对应 Key',
  ),
  'web_search_provider' => 
  array (
    'title' => '搜索服务商',
    'type' => 'radio',
    'value' => 'serper',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      'deepseek' => 'DeepSeek Search',
      'tavily' => 'Tavily',
      'serper' => 'Serper',
    ),
    'tip' => 'DeepSeek 官方 5元/1000次成功请求（同一 API Key）；Tavily 每月 1000 免费 credits，之后按量付费；Serper 2500 次免费查询，之后按量付费',
  ),
  'web_search_api_key' => 
  array (
    'title' => '搜索服务商 Key',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'secret' => true,
    'tip' => 'Tavily / Serper 的接口密钥；用 DeepSeek 搜索时留空即可（与模型共用 API Key）。请填这里，不要写进根目录 .env；打包时自动清空',
  ),
  'web_search_endpoint' => 
  array (
    'title' => '搜索接口地址',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'tip' => '留空使用服务商默认地址（DeepSeek 为 {base_url}/v1/tools/search）；自定义时必须 http/https',
  ),
  'web_search_max_results' => 
  array (
    'title' => '搜索返回条数',
    'type' => 'number',
    'value' => '5',
    'rule' => '',
    'extend' => '',
    'tip' => '单次搜索返回条数 1~10',
  ),
  'web_search_timeout' => 
  array (
    'title' => '搜索超时(秒)',
    'type' => 'number',
    'value' => '10',
    'rule' => '',
    'extend' => '',
    'tip' => '单次搜索请求超时 3~30 秒',
  ),
  'web_search_rate_limit' => 
  array (
    'title' => '搜索限流(次/分钟)',
    'type' => 'number',
    'value' => '30',
    'rule' => '',
    'extend' => '',
    'tip' => '全站每分钟最多搜索次数,0 表示不限制',
  ),
  'web_search_allowed_domains' => 
  array (
    'title' => '搜索域名白名单',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'tip' => '逗号分隔，如 docs.deepseek.com,example.com；留空表示不限制',
  ),
  'web_fetch_enabled' => 
  array (
    'title' => '允许网页抓取',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '允许网页抓取(1开/0关)；deepseek 方式使用官方 Fetch（Markdown，5元/1000次成功请求），direct 为本地直抓（免费但受站点限制）；两种都会禁内网/本机',
  ),
  'web_fetch_provider' => 
  array (
    'title' => '抓取方式',
    'type' => 'radio',
    'value' => 'deepseek',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      'deepseek' => 'DeepSeek Fetch',
      'direct' => '本地直抓',
    ),
    'tip' => 'DeepSeek Fetch 返回 Markdown，5元/1000次成功请求；本地直抓免费，但可能被站点/反爬拦截',
  ),
  'web_fetch_endpoint' => 
  array (
    'title' => '抓取接口地址',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'tip' => '仅 DeepSeek 方式使用；留空为 {base_url}/v1/tools/fetch，自定义时必须 http/https',
  ),
  'web_fetch_max_bytes' => 
  array (
    'title' => '抓取大小上限(字节)',
    'type' => 'number',
    'value' => '1048576',
    'rule' => '',
    'extend' => '',
    'tip' => '单个网页最大下载字节数，64KB~5MB',
  ),
  'web_fetch_max_chars' => 
  array (
    'title' => '抓取正文上限(字符)',
    'type' => 'number',
    'value' => '12000',
    'rule' => '',
    'extend' => '',
    'tip' => '返回给模型的正文最大字符数，1000~20000',
  ),
  'web_fetch_rate_limit' => 
  array (
    'title' => '抓取限流(次/分钟)',
    'type' => 'number',
    'value' => '20',
    'rule' => '',
    'extend' => '',
    'tip' => '全站每分钟最多抓取次数,0 表示不限制',
  ),
  'web_fetch_allowed_domains' => 
  array (
    'title' => '抓取域名白名单',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'tip' => '逗号分隔，如 docs.deepseek.com,example.com；留空表示不限制（仍禁内网）',
  ),
  'allow_user_agents' => 
  array (
    'title' => '允许用户自建智能体',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '允许用户自建智能体(1开/0关),关闭后普通管理员只能使用系统智能体',
  ),
  'max_user_agents' => 
  array (
    'title' => '每用户智能体上限',
    'type' => 'number',
    'value' => '10',
    'rule' => '',
    'extend' => '',
    'tip' => '每个管理员最多创建的用户智能体数量,0 表示不限制',
  ),
  'allow_group_id' => 
  array (
    'title' => '允许使用的管理组',
    'type' => 'number',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'tip' => '允许使用的管理组ID,仅该 group_id 的管理员可用；填 0 表示不限制',
  ),
  'allow_code_edit' => 
  array (
    'title' => '允许AI改代码',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '允许AI改代码(1开/0关),code_edit 工具总开关：1 允许（所有改动仍需人工确认与备份）；生产站点建议填 0。注意这是开发模式内的第二道开关：.env 的 APP_DEV 不为 1 时，本工具根本不会装配，改这里不起作用',
  ),
  'allow_framework_edit' => 
  array (
    'title' => '允许AI修改框架文件',
    'type' => 'radio',
    'value' => '0',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '默认关闭。app/ 与 route/ 下已存在、又没被任何插件 file_map.json 登记的文件算框架自带代码（如 app/admin/service/AddonService.php），code_edit 会直接拒绝；关闭时助手只能把改法写给你、由你自己应用。新建文件（磁盘上还不存在的，如补验证器、补详情页视图）不受本开关影响，正常放行。只有确实要让它代改框架、且已备份时才开',
  ),
  'allow_db_clear' => 
  array (
    'title' => '允许AI清空数据表',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '允许AI清空数据表(1开/0关),db_clear_table 工具总开关：1 允许（所有清空仍需人工确认，且执行前自动备份整表）；生产站点建议填 0。注意这是开发模式内的第二道开关：.env 的 APP_DEV 不为 1 时，本工具根本不会装配，改这里不起作用',
  ),
  'allow_front_code_edit' => 
  array (
    'title' => '前台会话允许改代码',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '前台会话允许改代码(1开/0关),来自前台页面的悬浮助手会话是否装配 code_edit 工具；默认 0（只定位、不改码）',
  ),
  'inject_front' => 
  array (
    'title' => '前台注入悬浮助手',
    'type' => 'radio',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'options' => 
    array (
      1 => '开启',
      0 => '关闭',
    ),
    'tip' => '前台注入悬浮助手(1开/0关),是否在前台插件页对已登录管理员注入 AI 快搭助手悬浮图标',
  ),
  'inject_front_group_id' => 
  array (
    'title' => '前台可见管理组',
    'type' => 'number',
    'value' => '1',
    'rule' => '',
    'extend' => '',
    'tip' => '前台可见管理组ID,前台悬浮图标仅该 group_id 的管理员可见；填 0 表示任意已登录管理员',
  ),
  'quick_questions' => 
  array (
    'title' => '首屏快捷提问',
    'type' => 'textarea',
    'value' => '数据库体检|列出当前数据库所有表，指出缺少索引或字段过多的表
今天的错误|读取今天的错误日志，按出现次数排序，给出最可能的原因与修复建议
解释这段代码|我先贴代码，你按「做什么、风险在哪、怎么改」三段回答
生成后台模块|帮我做一个业务模块，字段我稍后说；先确认需求再给建表与文件清单预览',
    'rule' => '',
    'extend' => '',
    'tip' => '对话页首屏显示为按钮，一行一条，格式「标题|提示词」；省略竖线时标题与提示词相同；留空则不显示',
  ),
  'admin_base_url' => 
  array (
    'title' => '后台接口根地址',
    'type' => 'text',
    'value' => '',
    'rule' => '',
    'extend' => '',
    'default' => '',
    'tip' => '前台悬浮助手调用后台接口的前缀（如 http://域名/admin.php）；留空自动使用当前域名+/admin.php（推荐留空，换域名不用改配置）',
  ),
);
