define(["jquery", "easy-admin"], function ($, ea) {

    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'aiassistant.chat/index',
        detail_url: 'aiassistant.chat/detail',
        delete_url: 'aiassistant.chat/delete',
        continue_url: 'aiassistant.index/index'
    };

    var Controller = {

        index: function () {
            ea.table.render({
                init: init,
                limit: CONFIG.ADMINPAGESIZE,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', title: 'ID', width: 80},
                    {field: 'title', title: '会话标题', minWidth: 240, search: true},
                    {field: 'agent_text', title: '智能体', width: 140},
                    {field: 'admin_name', title: '管理员', width: 120},
                    {field: 'model', title: '模型', width: 150},
                    {field: 'message_count', title: '消息数', width: 90},
                    {field: 'create_time', title: '创建时间', width: 170, templet: ea.table.datetime},
                    {field: 'update_time', title: '最后活动', width: 170, templet: ea.table.datetime},
                    {
                        width: 220, title: '操作', fixed: 'right', templet: ea.table.tool,
                        operat: [[{
                            text: '继续对话',
                            url: init.continue_url + '?session_id={id}',
                            method: 'none',
                            auth: 'continue',
                            class: 'layui-btn layui-btn-xs layui-btn-warm ai-chat-continue',
                            hidden: function (data) {
                                return !parseInt(data.can_continue, 10);
                            }
                        }, {
                            text: '详情',
                            url: init.detail_url,
                            method: 'open',
                            auth: 'detail',
                            class: 'layui-btn layui-btn-xs layui-btn-normal'
                        }], 'delete']
                    }
                ]],
                done: function (res, curr, count) {
                    if (count === undefined && res.msg && res.url) {
                        ea.msg.tips(res.msg, 1, function () {
                            window.top.location.href = res.url;
                        });
                    }
                    if (ea.checkMobile()) {
                        ea.booksTemplet();
                    }
                }
            });

            $('body').off('click', '.ai-chat-continue').on('click', '.ai-chat-continue', function () {
                var url = $(this).attr('data-url');
                if (url) {
                    window.open(ea.url(url));
                }
            });

            ea.listen();
        },

        /**
         * 对话详情定位：内容很长时把每次提问列成目录，点一下跳到对应位置。
         * 提问不足 2 次不生成（只问一句没定位的必要）；窄屏改为顶部可折叠列表。
         */
        detail: function () {
            var $items = $('.ai-cr-list .ai-cr-item.ai-cr-user');
            if ($items.length < 2) {
                ea.listen();
                return;
            }
            var $nav = $('#ai-cr-nav');
            var $list = $('#ai-cr-nav-list');
            var $fold = $('#ai-cr-nav-fold');

            /** 摘要：剥掉【页面上下文】块、压平空白、超长截断，和列表页标题同一口径 */
            function summary(text) {
                var s = text === null || text === undefined ? '' : String(text);
                if (s.indexOf('【页面上下文】') === 0) {
                    var pos = s.indexOf('\n\n');
                    if (pos !== -1) {
                        s = s.slice(pos + 2);
                    }
                }
                s = $.trim(s.replace(/\s+/g, ' '));
                if (s.length > 60) {
                    s = s.substring(0, 60) + '…';
                }
                return s || '（空提问）';
            }

            $items.each(function (i) {
                var $li = $('<li class="ai-cr-nav-item"></li>').attr('data-i', i);
                $li.append($('<span class="ai-cr-nav-idx"></span>').text((i + 1) + '.'));
                $li.append($('<span class="ai-cr-nav-text"></span>')
                    .text(summary($(this).find('.ai-cr-pre').first().text())));
                $list.append($li);
            });

            $('#ai-cr-nav-count').text('共 ' + $items.length + ' 次提问');
            $('#ai-cr-wrap').addClass('has-nav');
            $nav.show();

            function isNarrow() {
                return $(window).width() <= 768;
            }

            /** 桌面始终展开；窄屏默认折叠，只留标题行 */
            function syncFold() {
                if (isNarrow()) {
                    $fold.show().text($nav.hasClass('collapsed') ? '展开' : '收起');
                } else {
                    $nav.removeClass('collapsed');
                    $fold.hide();
                }
            }

            if (isNarrow()) {
                $nav.addClass('collapsed');
            }
            syncFold();

            $fold.on('click', function () {
                $nav.toggleClass('collapsed');
                syncFold();
            });
            $(window).on('resize', syncFold);

            $list.on('click', '.ai-cr-nav-item', function () {
                var $target = $items.eq(parseInt($(this).attr('data-i'), 10) || 0);
                if (!$target.length) {
                    return;
                }
                $('html, body').stop(true).animate({scrollTop: $target.offset().top - 12}, 200);
                $('.ai-cr-flash').removeClass('ai-cr-flash');
                $target.addClass('ai-cr-flash');
                setTimeout(function () {
                    $target.removeClass('ai-cr-flash');
                }, 1800);
                if (isNarrow()) {
                    $nav.addClass('collapsed');
                    syncFold();
                }
            });

            ea.listen();
        },

        edit: function () {
            ea.listen();
        }
    };

    return Controller;
});
