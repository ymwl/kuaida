define(["jquery", "easy-admin"], function ($, ea) {

    var App = {
        sessionId: 0,
        agentId: 0,
        agents: [],
        quick: [],
        toolCatalog: [],
        toolsSupported: true,
        limits: {},
        canManageSystem: false,
        allowUserAgents: true,
        memoryEnabled: true
    };

    var Controller = {

        index: function () {
            var $log = $('#ai-chat-log');
            var $input = $('#ai-chat-message');
            var $send = $('#ai-chat-send');
            var $session = $('#ai-chat-session');

            // 生成中：发送按钮变成「停止」，点了就断开连接。后端探测到断连会中止整轮，
            // 并把已完成的工具轮标成「中断可续跑」（页面上的「继续」按钮）。
            var generating = false;
            var abortCtrl = null;
            var stoppedByUser = false;

            function setGenerating(on, stoppable) {
                generating = !!on;
                if (!on) {
                    stoppedByUser = false;
                    abortCtrl = null;
                    $send.text('发送').removeClass('layui-btn-danger layui-btn-disabled').addClass('layui-btn-normal');
                    return;
                }
                if (stoppable === false) {
                    // 旧浏览器没有 AbortController：这一轮断不了，按钮只做“正在跑”的提示
                    $send.text('发送中…').removeClass('layui-btn-normal layui-btn-danger').addClass('layui-btn-disabled');
                } else {
                    $send.text('停止').removeClass('layui-btn-normal layui-btn-disabled').addClass('layui-btn-danger');
                }
            }

            function stopGenerating() {
                if (!generating || !abortCtrl) { return; }
                stoppedByUser = true;
                try { abortCtrl.abort(); } catch (e) {}
            }

            function esc(s) {
                return $('<div>').text(s === null || s === undefined ? '' : String(s)).html();
            }

            /**
             * 极简 Markdown：先整体转义再去识别标题/列表/引用/加粗/行内代码/代码块/链接。
             * 只覆盖模型常用的几种写法，宁可少渲染，也不引入第三方库或放开 HTML 白名单。
             */
            function md(text) {
                var src = esc(text);
                var blocks = [];

                // 代码块先摘出来占位，内容不再参与后面的任何规则
                src = src.replace(/```[a-zA-Z0-9_+#.-]*\r?\n([\s\S]*?)```/g, function (m, code) {
                    blocks.push('<pre class="ai-md-code"><code>' + code.replace(/\n$/, '') + '</code></pre>');
                    return '\u0001B' + (blocks.length - 1) + '\u0001';
                });

                function inline(s) {
                    return s
                        .replace(/`([^`]+)`/g, '<code>$1</code>')
                        .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
                        .replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>');
                }

                var lines = src.split(/\r?\n/), out = [], listType = '', i, line, m;
                function closeList() {
                    if (listType) { out.push('</' + listType + '>'); listType = ''; }
                }

                // 表格：表头行 + |---|---| 分隔行 + 数据行，不处理就是一堆竖线
                function splitRow(s) {
                    var cells = s.replace(/^\s*\|/, '').replace(/\|\s*$/, '').split('|');
                    for (var k = 0; k < cells.length; k++) {
                        cells[k] = cells[k].replace(/^\s+|\s+$/g, '');
                    }
                    return cells;
                }

                function isSepRow(s) {
                    var cells = splitRow(s), k;
                    if (!cells.length) { return false; }
                    for (k = 0; k < cells.length; k++) {
                        if (!/^:?-+:?$/.test(cells[k])) { return false; }
                    }
                    return true;
                }

                for (i = 0; i < lines.length; i++) {
                    line = lines[i];
                    if (/^\u0001B\d+\u0001$/.test(line)) {
                        closeList();
                        out.push(line);
                        continue;
                    }
                    if (line === '') {
                        closeList();
                        out.push('<br>');
                        continue;
                    }
                    if (/^\s*\|/.test(line) && i + 1 < lines.length && isSepRow(lines[i + 1])) {
                        closeList();
                        var head = splitRow(line), rows = [], row, k, r;
                        i++; // 跳过分隔行
                        while (i + 1 < lines.length && /^\s*\|/.test(lines[i + 1])) {
                            i++;
                            rows.push(splitRow(lines[i]));
                        }
                        out.push('<table class="ai-md-table"><thead><tr>');
                        for (k = 0; k < head.length; k++) {
                            out.push('<th>' + inline(head[k]) + '</th>');
                        }
                        out.push('</tr></thead>');
                        if (rows.length) {
                            out.push('<tbody>');
                            for (r = 0; r < rows.length; r++) {
                                row = rows[r];
                                out.push('<tr>');
                                for (k = 0; k < row.length; k++) {
                                    out.push('<td>' + inline(row[k]) + '</td>');
                                }
                                out.push('</tr>');
                            }
                            out.push('</tbody>');
                        }
                        out.push('</table>');
                        continue;
                    }
                    m = line.match(/^\s*#{1,6}\s+(.*)$/);
                    if (m) {
                        closeList();
                        out.push('<div class="ai-md-h">' + inline(m[1]) + '</div>');
                        continue;
                    }
                    m = line.match(/^\s*[-*+]\s+(.*)$/);
                    if (m) {
                        if (listType !== 'ul') { closeList(); out.push('<ul>'); listType = 'ul'; }
                        out.push('<li>' + inline(m[1]) + '</li>');
                        continue;
                    }
                    m = line.match(/^\s*\d+[.)]\s+(.*)$/);
                    if (m) {
                        if (listType !== 'ol') { closeList(); out.push('<ol>'); listType = 'ol'; }
                        out.push('<li>' + inline(m[1]) + '</li>');
                        continue;
                    }
                    m = line.match(/^\s*&gt;\s?(.*)$/);
                    if (m) {
                        closeList();
                        out.push('<blockquote>' + inline(m[1]) + '</blockquote>');
                        continue;
                    }
                    closeList();
                    out.push(inline(line) + '<br>');
                }
                closeList();

                return out.join('').replace(/\u0001B(\d+)\u0001/g, function (m, idx) {
                    return blocks[parseInt(idx, 10)] || '';
                });
            }

            /** 复制：优先用剪贴板 API（需 https/localhost），否则退回隐藏 textarea + execCommand */
            function copyText(text, $btn) {
                var raw = text === null || text === undefined ? '' : String(text);
                var done = function () {
                    var old = $btn.text();
                    $btn.text('已复制');
                    setTimeout(function () { $btn.text(old); }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(raw).then(done, function () { fallbackCopy(raw, done); });
                    return;
                }
                fallbackCopy(raw, done);
            }

            function fallbackCopy(raw, done) {
                var $t = $('<textarea style="position:fixed;top:-1000px;left:-1000px;"></textarea>').val(raw);
                $('body').append($t);
                var ok = false;
                try {
                    $t[0].select();
                    ok = document.execCommand('copy');
                } catch (e) {
                    ok = false;
                }
                $t.remove();
                if (ok) {
                    done();
                } else {
                    (window.layer && layer.msg) ? layer.msg('复制失败，请手动选中文本复制', {time: 2500, icon: 0}) : ea.msg.error('复制失败，请手动选中文本复制');
                }
            }

            /** 滚到底：流式每个增量都会调一次，合并到每帧最多执行一次，避免长回复反复强制重排 */
            var scrollQueued = false;
            function scrollBottom() {
                if (scrollQueued) {
                    return;
                }
                scrollQueued = true;
                var run = function () {
                    scrollQueued = false;
                    $log.scrollTop($log[0].scrollHeight);
                };
                if (window.requestAnimationFrame) {
                    window.requestAnimationFrame(run);
                } else {
                    setTimeout(run, 16);
                }
            }

            // 手机端面板是整屏抽屉：打开时锁住页面滚动、面板自身回顶；桌面端行为不变
            function setPanelOpen(sel, open) {
                var $panel = $(sel);
                if (open) {
                    $panel.show();
                    $panel.scrollTop(0);
                    $('body').addClass('ai-panel-open');
                } else {
                    $panel.hide();
                    $('body').removeClass('ai-panel-open');
                }
            }

            /**
             * 追加一条消息。
             * $target 不为空时渲染到指定容器（历史回放分段用），不自动滚到底；
             * idx 是消息在整段历史里的下标，供提问导航跳到未展开的那一条。
             */
            function append(role, text, $target, idx) {
                var label = role === 'user' ? '我' : 'AI';
                var $box = $('<div class="ai-msg ai-msg-' + role + '"></div>');
                if (role === 'user' && idx !== undefined && idx !== null) {
                    $box.attr('data-i', idx);
                }
                $box.append($('<span class="ai-msg-role"></span>').text(label));
                $box.append($('<span class="ai-msg-body"></span>').html(role === 'user' ? esc(text).replace(/\n/g, '<br>') : md(text)));
                $box.data('raw', text === null || text === undefined ? '' : String(text));
                ($target || $log).append($box);
                if (role === 'user') {
                    scheduleNav();
                }
                if (!$target) {
                    scrollBottom();
                }
                return $box;
            }

            function initData() {
                var el = document.getElementById('ai-chat-init');
                if (!el) {
                    return {};
                }
                try {
                    return JSON.parse(el.textContent || '{}');
                } catch (e) {
                    return {};
                }
            }

            function fillSessions(list, activeId) {
                $session.empty();
                $.each(list || [], function (i, s) {
                    var text = (s.title || ('会话 #' + s.id))
                        + (s.agent_text ? ' · ' + s.agent_text : '')
                        + (s.update_text ? '（' + s.update_text + '）' : '');
                    var $opt = $('<option>').val(s.id).text(text);
                    if (parseInt(s.id, 10) === parseInt(activeId, 10)) {
                        $opt.prop('selected', true);
                    }
                    $session.append($opt);
                });
                if (!$session.children().length && App.sessionId) {
                    $session.append($('<option>').val(App.sessionId).text('会话 #' + App.sessionId));
                }
            }

            function planBodyHtml(item) {
                var html = '';
                if (item.file) {
                    html += '<div class="ai-plan-file">' + esc(item.file) + (item.mode ? '（' + esc(item.mode) + '）' : '') + '</div>';
                }
                if (item.ddl) {
                    html += '<pre class="ai-plan-pre">' + esc(item.ddl) + '</pre>';
                }
                // code_edit 的预览是一行一段的 diff 数组，不处理就只能渲染成空卡片
                if (item.diff && item.diff.length) {
                    html += '<pre class="ai-plan-pre">' + esc(typeof item.diff === 'string' ? item.diff : item.diff.join('\n')) + '</pre>';
                }
                if (item.files && item.files.length) {
                    html += '<pre class="ai-plan-pre">' + esc(item.files.join('\n')) + '</pre>';
                }
                if (item.menus && item.menus.length) {
                    html += '<pre class="ai-plan-pre">' + esc(JSON.stringify(item.menus, null, 2)) + '</pre>';
                }
                return html;
            }

            // 历史计划只留一行标题，点开才看预览：一个会话里几十张卡全展开会把对话淹没
            function renderPlan(item, confirmText, $target) {
                var isHistory = !confirmText;
                var body = planBodyHtml(item);
                var html = '<div class="ai-plan' + (isHistory ? ' ai-plan-history' : '') + '">';
                html += '<div class="ai-plan-title' + (isHistory && body ? ' ai-plan-toggle' : '') + '">'
                    + (isHistory ? '历史计划' : '待确认') + '：' + esc(item.action || '')
                    + (item.table ? '（' + esc(item.table) + '）' : '')
                    + (isHistory && body ? '<span class="ai-plan-fold">展开</span>' : '')
                    + '</div>';
                if (body) {
                    html += '<div class="ai-plan-body"' + (isHistory ? ' style="display:none;"' : '') + '>';
                    if (!confirmText) {
                        html += '<div class="ai-note">该计划为历史记录，如需执行请在对话中重新发起。</div>';
                    }
                    html += body + '</div>';
                } else if (!confirmText) {
                    html += '<div class="ai-note">该计划为历史记录，如需执行请在对话中重新发起。</div>';
                }
                if (confirmText) {
                    html += '<button type="button" class="layui-btn layui-btn-sm layui-btn-danger ai-plan-confirm" data-plan="' + esc(item.plan_id) + '">' + confirmText + '</button>';
                }
                html += '</div>';
                var $card = $(html);
                ($target || $log).append($card);
                if (!$target) {
                    scrollBottom();
                }
                return $card;
            }

            $log.on('click', '.ai-plan-toggle', function () {
                var $body = $(this).closest('.ai-plan').find('.ai-plan-body');
                var open = $body.is(':hidden');
                $body.toggle(open);
                $(this).find('.ai-plan-fold').text(open ? '收起' : '展开');
            });

            // ===== 提问定位：只对提问过 2 次以上的会话出现，长对话里按问题跳转 =====
            var $nav = $('#ai-chat-nav');
            var $navList = $('#ai-chat-nav-list');
            var $navBtn = $('#ai-chat-nav-btn');
            var navTimer = null;
            var navCount = -1;

            // 一次只画一屏：完整消息留在内存里，向上翻时再往前补，避免长会话一次画几百条
            var PAGE_SIZE = 40;
            var historyAll = [];
            var renderStart = 0;

            /** 目录摘要：剥掉悬浮面板带的【页面上下文】块，压平空白，超长截断 */
            function navSummary(text) {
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

            function closeNav() {
                $nav.removeClass('open');
                $('#ai-chat-nav-mask').hide();
            }

            /** 目录按整段历史生成（不是只按已画出来的那几屏），编号与“第 N 问”一致 */
            function refreshNav() {
                var items = [], i;
                for (i = 0; i < historyAll.length; i++) {
                    if (historyAll[i] && historyAll[i].role === 'user') {
                        items.push({idx: i, text: historyAll[i].content});
                    }
                }
                var total = items.length;
                if (total < 2) {
                    navCount = total;
                    $navBtn.hide();
                    closeNav();
                    $navList.empty();
                    return;
                }
                $navBtn.show().find('.ai-chat-nav-num').text('（' + total + '）');
                // 只是多了 AI 回复时数量不变，不重建：否则用户正看着目录会反复闪
                if (total === navCount) {
                    return;
                }
                navCount = total;
                $navList.empty();
                for (i = 0; i < total; i++) {
                    var $a = $('<a href="javascript:;" class="ai-chat-nav-item"></a>').attr('data-i', items[i].idx);
                    $a.append($('<span class="ai-chat-nav-idx"></span>').text('第' + (i + 1) + '问'));
                    $a.append($('<span class="ai-chat-nav-text"></span>').text(navSummary(items[i].text)));
                    $navList.append($a);
                }
            }

            /** 一次发送可能连着追加好几条消息，合并成一次刷新 */
            function scheduleNav() {
                if (navTimer) {
                    return;
                }
                navTimer = setTimeout(function () {
                    navTimer = null;
                    refreshNav();
                }, 60);
            }

            /** 「加载更早」按钮：只在前面还有没画的消息时出现 */
            function syncMore() {
                var $more = $log.find('.ai-more').first();
                if (renderStart <= 0) {
                    if ($more.length) {
                        $more.remove();
                    }
                    return;
                }
                if (!$more.length) {
                    $more = $('<div class="ai-more"><a href="javascript:;" class="ai-more-btn"></a></div>');
                    $log.prepend($more);
                }
                $more.find('.ai-more-btn').text('加载更早的 ' + Math.min(PAGE_SIZE, renderStart) + ' 条（前面还有 ' + renderStart + ' 条）');
            }

            /** 把 [from, to) 画好后插到已有消息前面，并保持当前阅读位置不跳走 */
            function prependSlice(from, to) {
                var oldTop = $log.scrollTop();
                var oldHeight = $log[0].scrollHeight;
                var $tmp = $('<div></div>');
                renderSlice(from, to, $tmp);
                var $more = $log.find('.ai-more').first();
                if ($more.length) {
                    $more.after($tmp.children());
                } else {
                    $log.prepend($tmp.children());
                }
                $log.scrollTop(oldTop + ($log[0].scrollHeight - oldHeight));
            }

            /** 导航点到还没画出来的提问：先把它前面的那几屏补齐 */
            function expandTo(idx) {
                while (renderStart > idx) {
                    var from = Math.max(0, renderStart - PAGE_SIZE);
                    prependSlice(from, renderStart);
                    renderStart = from;
                }
                syncMore();
                refreshNav();
            }

            function jumpToUser(idx) {
                var $target = $log.find('.ai-msg-user[data-i="' + idx + '"]');
                if (!$target.length) {
                    expandTo(idx);
                    $target = $log.find('.ai-msg-user[data-i="' + idx + '"]');
                }
                if (!$target.length) {
                    return;
                }
                // 可能有一个排着队的“滚到底”，不取消会把刚跳到的位置又推回底部
                scrollQueued = false;
                var top = $log.scrollTop() + $target.offset().top - $log.offset().top - 8;
                $log.stop(true).animate({scrollTop: top}, 200);
                $log.find('.ai-msg-flash').removeClass('ai-msg-flash');
                $target.addClass('ai-msg-flash');
                setTimeout(function () {
                    $target.removeClass('ai-msg-flash');
                }, 1800);
                closeNav();
            }

            $log.on('click', '.ai-more-btn', function () {
                if (renderStart <= 0) {
                    return;
                }
                var from = Math.max(0, renderStart - PAGE_SIZE);
                prependSlice(from, renderStart);
                renderStart = from;
                syncMore();
                refreshNav();
            });

            $navBtn.on('click', function () {
                if ($nav.hasClass('open')) {
                    closeNav();
                    return;
                }
                refreshNav();
                $('#ai-chat-nav-mask').show();
                $nav.addClass('open');
            });
            $('#ai-chat-nav-mask, #ai-chat-nav-close').on('click', closeNav);
            $navList.on('click', '.ai-chat-nav-item', function () {
                jumpToUser(parseInt($(this).attr('data-i'), 10) || 0);
            });
            $(document).on('keydown', function (e) {
                if (e.keyCode === 27) {
                    closeNav();
                }
            });

            /**
             * 把 [from, to) 这段消息画进目标容器。
             * 历史回放只画最后一屏，向上翻或导航跳转时再往前补，避免长会话一次画几百条。
             */
            function renderSlice(from, to, $to) {
                // 连续几轮纯工具调用合并成一行，但每个工具要带上「读了哪个文件、第几行」，否则就只是一串同名提示
                var toolGroups = [], toolMap = {}, hasTools = false;

                function addTools(calls) {
                    for (var i = 0; i < calls.length; i++) {
                        var title = toolTitle(calls[i] && calls[i].name);
                        var target = toolTarg(calls[i] && calls[i].args);
                        if (!toolMap[title]) {
                            toolMap[title] = { name: title, items: [], seen: {} };
                            toolGroups.push(toolMap[title]);
                        }
                        var group = toolMap[title];
                        if (group.seen[target] === undefined) {
                            group.seen[target] = group.items.length;
                            group.items.push({ target: target, count: 0 });
                        }
                        group.items[group.seen[target]].count++;
                        hasTools = true;
                    }
                }

                function flushTools() {
                    if (!hasTools) { return; }
                    var parts = [], i, j, group, sub, one;
                    for (i = 0; i < toolGroups.length; i++) {
                        group = toolGroups[i];
                        sub = [];
                        for (j = 0; j < group.items.length; j++) {
                            one = group.items[j].target || '';
                            if (group.items[j].count > 1) {
                                one = (one ? one + ' ' : '') + '×' + group.items[j].count;
                            }
                            if (one) { sub.push(one); }
                        }
                        parts.push(group.name + (sub.length ? '（' + sub.join('、') + '）' : ''));
                    }
                    $to.append('<div class="ai-note">调用工具：' + esc(parts.join('、')) + '</div>');
                    toolGroups = [];
                    toolMap = {};
                    hasTools = false;
                }

                for (var i = from; i < to; i++) {
                    var m = historyAll[i] || {};
                    if (m.role === 'user') {
                        flushTools();
                        append('user', m.content, $to, i);
                        continue;
                    }
                    if (m.role === 'assistant') {
                        if (m.content) {
                            flushTools();
                            append('ai', m.content, $to);
                        }
                        if (m.tool_calls && m.tool_calls.length) {
                            addTools(m.tool_calls);
                        }
                        continue;
                    }
                    if (m.role === 'tool') {
                        // 后端只回传历史计划卡要的字段（工具原文太长，对话页不用）；兼容老数据里的 content
                        var toolData = (m.plan && m.plan.plan_id) ? m.plan : null;
                        if (!toolData && m.content) {
                            try {
                                toolData = JSON.parse(m.content || '{}');
                            } catch (e) {
                                toolData = null;
                            }
                        }
                        if (toolData && typeof toolData === 'object' && toolData.applied === false && toolData.plan_id) {
                            flushTools();
                            renderPlan(toolData, '', $to);
                        }
                    }
                }
                flushTools();
            }

            function renderHistory(messages) {
                $log.empty();
                // 整段重绘（切换会话/重新加载）：强制重建目录，即使提问数与上一个会话相同
                navCount = -1;
                historyAll = messages || [];
                var total = historyAll.length;
                renderStart = total > PAGE_SIZE ? total - PAGE_SIZE : 0;
                renderSlice(renderStart, total, $log);
                syncMore();
                toggleQuick(!total);
                attachActions($log.find('.ai-msg-ai').last());
                scrollBottom();
                refreshNav();
            }

            var renderedPlans = {};

            /** 渲染待确认计划，返回本次真正新建的卡片（已渲染过的 plan_id 跳过） */
            function renderPending(items) {
                var made = [];
                if (!items || !items.length) {
                    return made;
                }
                $.each(items, function (i, item) {
                    if (!item) { return; }
                    if (item.plan_id) {
                        if (renderedPlans[item.plan_id]) { return; }
                        renderedPlans[item.plan_id] = 1;
                    }
                    made.push(renderPlan(item, '确认执行'));
                });
                return made;
            }

            /**
             * 本轮的待确认计划统一落到最后一条回复下方。
             * 流式时「plan」事件先到、卡片先插在日志末尾，回复文本的气泡随后才建在它后面，
             * 不搬一下「确认执行」按钮会跑到文字上方，跟助手「请在下方点」的说法对不上。
             */
            function placePlansAfterReply(cards) {
                if (!cards || !cards.length) { return; }
                var $anchor = $log.find('.ai-msg-ai').last();
                var $tail = $anchor.length ? $anchor.next() : $();
                for (var i = 0; i < cards.length; i++) {
                    if (!cards[i] || !cards[i].length) { continue; }
                    if ($tail.length) {
                        cards[i].insertBefore($tail);
                    } else {
                        $log.append(cards[i]);
                    }
                }
                scrollBottom();
            }

            /** 计划已在别处执行（模型按口头确认直接 apply）：把对应按钮置为已执行，避免变成点了就报错的死按钮 */
            function markPlanApplied(planId) {
                if (!planId) { return; }
                renderedPlans[planId] = 1;
                $log.find('.ai-plan-confirm[data-plan="' + planId + '"]')
                    .replaceWith('<span class="ai-plan-done">已执行</span>');
            }

            function renderResumeBar(info) {
                var $tip = $('#ai-resume-tip');
                $tip.empty().hide();
                if (!info) {
                    return;
                }
                var rounds = parseInt(info.rounds, 10) || 0;
                var saved = parseInt(info.saved, 10) || 0;
                if (info.running) {
                    $tip.append($('<span></span>').text('上一轮对话仍在执行（已完成 ' + rounds + ' 轮工具），请勿重复发起。'));
                    $tip.show();
                    return;
                }
                if (saved <= 0) {
                    return;
                }
                $tip.append($('<span></span>').text('上次对话在第 ' + rounds + ' 轮工具后中断（' + (info.time_text || '') + '），已保存 ' + saved + ' 条进度。'));
                $tip.append('<button type="button" class="layui-btn layui-btn-warm layui-btn-xs ai-resume-run">继续</button>');
                $tip.append('<button type="button" class="layui-btn layui-btn-primary layui-btn-xs ai-resume-dismiss">先不继续</button>');
                $tip.show();
            }

            function refreshResume() {
                if (!App.sessionId) {
                    return;
                }
                ea.request.get({
                    url: ea.url('aiassistant.index/messages'),
                    data: {session_id: App.sessionId}
                }, function (res) {
                    renderResumeBar(res.data && res.data.resumable);
                }, function () {
                    return false;
                }, function () {});
            }

            /**
             * 停止后专用：服务端要到下一个事件输出时才发现断连，这之前 run 仍是「执行中」，
             * 直接查会看到「仍在执行，请勿重复发起」。轮询到它收尾再决定是否弹「继续」。
             */
            function pollResume(attempt) {
                attempt = attempt || 0;
                var sid = App.sessionId;
                if (!sid) {
                    return;
                }
                ea.request.get({
                    url: ea.url('aiassistant.index/messages'),
                    data: {session_id: sid}
                }, function (res) {
                    if (sid !== App.sessionId || generating) {
                        return;
                    }
                    var info = res.data && res.data.resumable;
                    if (info && info.running && attempt < 10) {
                        setTimeout(function () { pollResume(attempt + 1); }, 1500);
                        return;
                    }
                    renderResumeBar(info);
                }, function () {
                    return false;
                }, function () {});
            }

            function renderMemoryList(items) {
                var $list = $('#ai-memory-list');
                $list.empty();
                if (!items || !items.length) {
                    $list.append('<div class="ai-agent-desc">还没有记忆。对话里说「记住…」，或在上方手工添加一条。</div>');
                    return;
                }
                $.each(items, function (i, m) {
                    var $item = $('<div class="ai-memory-item"></div>');
                    $item.append($('<div class="ai-memory-text"></div>').text(m.content || ''));
                    var meta = (m.keywords ? '关键词：' + m.keywords + ' · ' : '')
                        + (m.time_text || '')
                        + (m.source === 'manual' ? ' · 手工添加' : ' · 对话保存');
                    $item.append($('<div class="ai-agent-desc"></div>').text(meta));
                    $item.append('<button type="button" class="layui-btn layui-btn-xs layui-btn-danger ai-memory-del" data-id="' + m.id + '">删除</button>');
                    $list.append($item);
                });
            }

            function loadMemories() {
                ea.request.get({
                    url: ea.url('aiassistant.index/memory_list')
                }, function (res) {
                    var d = res.data || {};
                    $('#ai-memory-meta').text('已保存 ' + (parseInt(d.count, 10) || 0) + ' 条 / 上限 '
                        + (parseInt(d.limit, 10) || 0) + ' 条；只属于你自己，其他管理员（含超级管理员）看不到');
                    renderMemoryList(d.items);
                }, function (res) {
                    ea.msg.error(res.msg || '读取记忆失败');
                    return false;
                }, function () {});
            }

            var TOOL_TITLES = {
                read_file: '读取文件',
                code_edit: '改代码',
                ui_locate: '定位页面元素',
                modeling_create_table: '创建数据表',
                modeling_alter_table: '修改表结构',
                modeling_generate_crud: '生成后台模块',
                modeling_register_menu: '注册菜单',
                modeling_business_check: '业务可用体检',
                db_clear_table: '清空数据表',
                business_query: '业务数据查询',
                probe_http: '探测接口',
                web_search: '联网搜索',
                web_fetch: '打开网页',
                memory_save: '记住这件事',
                execute_sql: '执行查询',
                get_database_schema: '看表结构',
                get_routes: '看路由',
                get_config: '看配置',
                get_logs: '看运行日志',
                get_log_summary: '看日志概况',
                get_last_error: '看最近报错',
                explain_url: '解释路由',
                get_absolute_url: '算绝对地址',
                run_php: '执行 PHP 片段',
                run_think_command: '跑命令行',
                inspect_addon: '看插件结构',
                db_backup: '备份数据表',
                format_code: '格式化代码'
            };

            function toolTitle(name) {
                return TOOL_TITLES[name] || name || '工具';
            }

            /** URL 去掉协议和域名，只留路径：一行提示放不下整条地址 */
            function shortUrl(url) {
                var text = String(url || '');
                var pos = text.indexOf('://');
                if (pos >= 0) {
                    var slash = text.indexOf('/', pos + 3);
                    text = slash >= 0 ? text.substring(slash) : '/';
                }
                return text.length > 60 ? text.substring(0, 58) + '…' : text;
            }

            /**
             * 从工具参数里拼出定位说明：读了哪个文件、第几行、点了哪个元素、查了哪张表。
             * 后端只回传路径/行号这类短字段（规则在 ToolArgs），整份文件内容不会到这里。
             * 改动时与 floating.js 的同名函数保持一致，两边口径不能分叉。
             */
            function toolTarg(args) {
                if (!args || typeof args !== 'object') { return ''; }
                var parts = [], i, list;
                if (args.path) {
                    parts.push(String(args.path));
                } else if (args.file) {
                    parts.push(String(args.file));
                } else if (args.files && args.files.length) {
                    list = [];
                    for (i = 0; i < args.files.length && i < 5; i++) { list.push(String(args.files[i])); }
                    parts.push(list.join('、') + (args.files.length > 5 ? ' 等 ' + args.files.length + ' 个' : ''));
                }
                // 行号：read_file 只给 start_line + max_lines，要自己算出读到哪一行
                var from = parseInt(args.start_line, 10) || 0;
                var to = parseInt(args.end_line, 10) || 0;
                var max = parseInt(args.max_lines, 10) || 0;
                if (from > 0) {
                    if (to <= 0 && max > 0) { to = from + max - 1; }
                    parts.push(to > 0 ? '第 ' + from + '-' + to + ' 行' : '从第 ' + from + ' 行起');
                } else if (to > 0) {
                    parts.push('到第 ' + to + ' 行');
                }
                // 页面元素定位：哪个页面、哪个元素、什么文字
                if (args.page_url) {
                    parts.push(shortUrl(args.page_url));
                } else if (args.controller) {
                    parts.push(String(args.controller) + (args.action ? '/' + args.action : ''));
                }
                if (args.selector) { parts.push(String(args.selector)); }
                if (args.text) { parts.push('「' + String(args.text).substring(0, 24) + '」'); }
                if (args.table) { parts.push('表 ' + args.table); }
                if (args.pattern) { parts.push('匹配 ' + args.pattern); }
                if (args.column) { parts.push('字段 ' + args.column); }
                if (args.keyword) { parts.push('「' + args.keyword + '」'); }
                if (args.query) { parts.push('「' + String(args.query).substring(0, 40) + '」'); }
                if (args.href) { parts.push(shortUrl(args.href)); }
                if (args.url) { parts.push(shortUrl(args.url)); }
                if (args.plugin) { parts.push('插件 ' + args.plugin); }
                if (args.title) { parts.push('「' + args.title + '」'); }
                if (args.lines) { parts.push('最近 ' + args.lines + ' 行'); }
                if (args.level) { parts.push('级别 ' + args.level); }
                if (args.plan_id) { parts.push('计划 ' + args.plan_id); }
                if (args.method) { parts.push(String(args.method).toUpperCase()); }
                var text = parts.join(' · ');
                // 提示行是单行，拼太长会掉到下一行，截断保留前段
                return text.length > 120 ? text.substring(0, 118) + '…' : text;
            }

            /** 参数说明放进括号：有就「（app/x.php · 第 1-100 行）」，没有就空串 */
            function toolSuffix(args) {
                var target = toolTarg(args);
                return target ? '（' + target + '）' : '';
            }

            function noteRow(text) {
                var $row = $('<div class="ai-note"></div>').text(text);
                $log.append($row);
                scrollBottom();
                return $row;
            }

            /**
             * 页面自检：同源 iframe 版。AI 助手与后台页面在同一域名下，
             * 直接在浏览器里开个隐藏 iframe 打开刚改的页面，点一遍页签、比样式、看报错，
             * 不需要服务器装 Node，也不需要给浏览器装插件。
             */
            var pageCheckLoading = null;

            function ensurePageCheck() {
                if (window.AIPageCheck) { return Promise.resolve(window.AIPageCheck); }
                if (pageCheckLoading) { return pageCheckLoading; }
                var src = '';
                $('script[src*="aiassistant/index.js"]').each(function () {
                    src = $(this).attr('src') || '';
                });
                src = src.replace(/index\.js(\?.*)?$/, 'pagecheck.js');
                if (!src) { return Promise.reject(new Error('找不到自检脚本地址')); }
                pageCheckLoading = new Promise(function (resolve, reject) {
                    var s = document.createElement('script');
                    s.src = src;
                    s.async = true;
                    s.onload = function () { resolve(window.AIPageCheck); };
                    s.onerror = function () { pageCheckLoading = null; reject(new Error('自检脚本加载失败')); };
                    document.head.appendChild(s);
                });
                return pageCheckLoading;
            }

            /**
             * 从工具参数推断「刚改了哪个后台页面」。
             * code_edit 的 path 形如 app/admin/view/repair/order/index.html；
             * generate_crud 的 controller 形如 repair.order。
             */
            function pageFromTool(name, args) {
                args = args || {};
                var hit = null;
                var i;
                if (name === 'code_edit') {
                    var paths = [];
                    if (args.path) { paths.push(args.path); }
                    if (args.files && args.files.length) { paths = paths.concat(args.files); }
                    for (i = 0; i < paths.length && !hit; i++) {
                        var m = /app[\\/]admin[\\/]view[\\/]([A-Za-z0-9_]+)[\\/]([A-Za-z0-9_]+)[\\/]([A-Za-z0-9_]+)\.html$/i.exec(String(paths[i]));
                        if (m) { hit = { controller: m[1] + '.' + m[2], action: m[3] }; }
                    }
                } else if (name === 'modeling_generate_crud' && args.controller) {
                    var c = String(args.controller).replace(/[\\/]/g, '.').replace(/^\.+|\.+$/g, '');
                    if (c) { hit = { controller: c, action: 'index' }; }
                }
                if (!hit) { return null; }
                hit.key = hit.controller + '/' + hit.action;
                return hit;
            }

            /** 本轮改过页面就在浏览器里真打开一次 */
            function runPageCheck(pages) {
                var keys = [];
                for (var k in pages) {
                    if (Object.prototype.hasOwnProperty.call(pages, k)) { keys.push(k); }
                }
                if (!keys.length) { return; }
                var list = [];
                for (var i = 0; i < keys.length && list.length < 2; i++) { list.push(pages[keys[i]]); }
                var $row = noteRow('页面已改完，正在浏览器里打开自检（点一遍页签、看样式与报错）…');
                ensurePageCheck().then(function (checker) {
                    var chain = Promise.resolve();
                    var results = [];
                    $.each(list, function (i, page) {
                        chain = chain.then(function () {
                            return checker.run(ea.url(page.controller + '/' + page.action + '.html')).then(function (r) {
                                results.push(r);
                            }, function (e) {
                                results.push({ ok: false, url: page.controller + '/' + page.action, problems: [
                                    { text: '', detail: '自检没跑起来：' + (e && e.message ? e.message : e), fix: '人工刷新页面确认。' }
                                ] });
                            });
                        });
                    });
                    return chain.then(function () { renderPageCheck($row, results); });
                }).catch(function (e) {
                    $row.text('页面自检没跑起来：' + (e && e.message ? e.message : e) + '（可以人工刷新页面确认）');
                });
            }

            function renderPageCheck($row, results) {
                var problems = [];
                var urls = [];
                $.each(results, function (i, r) {
                    urls.push((r && r.url) || '');
                    problems = problems.concat((r && r.problems) || []);
                });
                if (!problems.length) {
                    $row.text('页面自检通过：已真实打开并点过页签，没有发现样式或报错问题。');
                    return;
                }
                $row.text('页面自检发现 ' + problems.length + ' 处问题（' + urls.join('、') + '）：');
                var $box = $('<div class="ai-pagecheck"></div>');
                $.each(problems.slice(0, 6), function (i, p) {
                    $box.append($('<div class="ai-pagecheck-item"></div>').text((i + 1) + '. ' + (p.text ? '「' + p.text + '」' : '') + p.detail));
                });
                if (problems.length > 6) {
                    $box.append($('<div class="ai-pagecheck-item"></div>').text('…还有 ' + (problems.length - 6) + ' 处'));
                }
                var $fix = $('<button type="button" class="layui-btn layui-btn-warm layui-btn-xs ai-pagecheck-fix">让助手修</button>');
                var $later = $('<button type="button" class="layui-btn layui-btn-primary layui-btn-xs">先不管</button>');
                $box.append($fix).append($later);
                $log.append($box);
                scrollBottom();
                $later.on('click', function () { $box.remove(); });
                $fix.on('click', function () {
                    var lines = ['我刚在浏览器里真实打开了页面做自检，发现下面这些问题，请逐条修掉：'];
                    $.each(problems, function (i, p) {
                        lines.push((i + 1) + '. ' + (p.text ? '「' + p.text + '」' : '') + p.detail + (p.fix ? ' 改法：' + p.fix : ''));
                    });
                    $box.remove();
                    $input.val(lines.join('\n'));
                    send();
                });
            }

            function beginThinking() {
                var $box = $('<details class="ai-thinking" open><summary>思考过程</summary><div class="ai-thinking-body"></div></details>');
                $log.append($box);
                scrollBottom();
                return $box.find('.ai-thinking-body');
            }

            function beginAiMsg() {
                var $box = $('<div class="ai-msg ai-msg-ai"><span class="ai-msg-role">AI</span><span class="ai-msg-body ai-msg-stream"></span></div>');
                $log.append($box);
                return { box: $box, body: $box.find('.ai-msg-stream'), text: '' };
            }

            /**
             * 追加流式文本：target 要么是气泡对象（累计原文，收尾时整体渲染 Markdown），
             * 要么是普通 jQuery 节点（思考过程等，原样追加）。
             */
            function appendToMsg(target, text) {
                if (!target || !text) { return; }
                if (target.body) {
                    target.text += text;
                    target.body.append(document.createTextNode(text));
                } else {
                    target.append(document.createTextNode(text));
                }
                scrollBottom();
            }

            /** 流式结束：把纯文本气泡换成 Markdown（流式过程仍用纯文本，避免逐字重排卡顿） */
            function renderBubble(bubble) {
                if (!bubble || !bubble.box) { return; }
                bubble.body.removeClass('ai-msg-stream').html(md(bubble.text));
                bubble.box.data('raw', bubble.text);
            }

            /** 收尾：渲染 Markdown + 挂上「复制 / 重新生成」 */
            function finishBubble(bubble) {
                if (!bubble || !bubble.box) { return; }
                renderBubble(bubble);
                attachActions(bubble.box);
            }

            /** 只保留最后一轮的按钮：老回复留着「重新生成」会让人误以为能重跑那一轮 */
            function attachActions($box) {
                $log.find('.ai-msg-actions').remove();
                if (!$box || !$box.length) { return; }
                var raw = $box.data('raw');
                var $row = $('<div class="ai-msg-actions"></div>');
                var $copy = $('<button type="button" class="layui-btn layui-btn-primary layui-btn-xs">复制</button>');
                $copy.on('click', function () {
                    copyText(raw === undefined ? $box.find('.ai-msg-body').text() : raw, $copy);
                });
                $row.append($copy);
                if (App.sessionId) {
                    var $again = $('<button type="button" class="layui-btn layui-btn-primary layui-btn-xs">重新生成</button>');
                    $again.on('click', regenerate);
                    $row.append($again);
                }
                $box.after($row);
                scrollBottom();
            }

            /** 重新生成：先撤掉界面上这条回复，再让后端拿库里最后一条提问重跑 */
            function regenerate() {
                if (!App.sessionId) {
                    ea.msg.error('当前会话还没有提问');
                    return;
                }
                if (generating) { return; }
                $log.find('.ai-msg-actions').remove();
                $log.find('.ai-msg-ai').last().remove();
                send({ regenerate: true });
            }

            /** 首屏快捷提问：只在当前会话没有消息时显示，点一下直接发 */
            function renderQuick(list) {
                var $box = $('#ai-quick');
                $box.empty();
                if (!list || !list.length) {
                    $box.hide();
                    return;
                }
                $.each(list, function (i, q) {
                    var $btn = $('<button type="button" class="ai-quick-item"></button>').text(q.title || q.prompt || '');
                    $btn.attr('title', q.prompt || '');
                    $btn.on('click', function () {
                        $input.val(q.prompt || q.title || '');
                        send();
                    });
                    $box.append($btn);
                });
                $box.show();
            }

            function toggleQuick(show) {
                if (!App.quick || !App.quick.length) {
                    $('#ai-quick').hide();
                    return;
                }
                if (show) { $('#ai-quick').show(); } else { $('#ai-quick').hide(); }
            }

            function renderUsage(today, limits) {
                today = today || {};
                limits = limits || App.limits || {};
                var text = '今日用量：' + (parseInt(today.requests, 10) || 0) + ' 次 / '
                    + (parseInt(today.total_tokens, 10) || 0) + ' tokens';
                if (parseInt(limits.daily_request_limit, 10) > 0) {
                    text += '（请求上限 ' + limits.daily_request_limit + '）';
                }
                if (parseInt(limits.daily_token_limit, 10) > 0) {
                    text += '（token 上限 ' + limits.daily_token_limit + '）';
                }
                $('#ai-usage-text').text(text);
            }

            function agentById(id) {
                id = parseInt(id, 10) || 0;
                var i;
                for (i = 0; i < App.agents.length; i++) {
                    if (parseInt(App.agents[i].id, 10) === id) {
                        return App.agents[i];
                    }
                }
                return null;
            }

            function fillAgents(activeId) {
                var $agent = $('#ai-chat-agent');
                activeId = parseInt(activeId, 10) || 0;
                if (activeId > 0 && !agentById(activeId)) {
                    activeId = 0;
                    App.agentId = 0;
                }
                $agent.empty();
                $agent.append($('<option>').val(0).text('默认助手'));
                $.each(App.agents || [], function (i, a) {
                    var prefix = parseInt(a.is_system, 10) === 1 ? '【系统】' : '【我的】';
                    $agent.append($('<option>').val(a.id).text(prefix + (a.name || ('智能体 #' + a.id))));
                });
                $agent.val(activeId);
            }

            function showWelcome(id) {
                var a = agentById(id);
                if (a && a.welcome) {
                    append('ai', a.welcome);
                }
            }

            function renderAgentList() {
                var $list = $('#ai-agent-list');
                $list.empty();
                var groups = [
                    {title: '系统智能体', system: 1},
                    {title: '我的智能体', system: 0}
                ];
                var hasAny = false;
                $.each(groups, function (gi, g) {
                    var items = [];
                    $.each(App.agents || [], function (i, a) {
                        if ((parseInt(a.is_system, 10) === 1 ? 1 : 0) === g.system) {
                            items.push(a);
                        }
                    });
                    if (!items.length) {
                        return;
                    }
                    hasAny = true;
                    $list.append($('<div class="ai-agent-group"></div>').text(g.title));
                    $.each(items, function (i, a) {
                        var $item = $('<div class="ai-agent-item"></div>').attr('data-id', a.id);
                        var $name = $('<div class="ai-agent-name"></div>').text(a.name || ('智能体 #' + a.id));
                        $name.append('<span class="ai-agent-badge ' + (g.system === 1 ? '' : 'user') + '">'
                            + (g.system === 1 ? '系统' : '我的') + '</span>');
                        $item.append($name);
                        if (a.description) {
                            $item.append($('<div class="ai-agent-desc"></div>').text(a.description));
                        }
                        var $ops = $('<div class="ai-agent-ops"></div>');
                        if (parseInt(a.can_edit, 10) === 1) {
                            $ops.append('<button type="button" class="layui-btn layui-btn-xs ai-agent-edit" data-id="' + a.id + '">编辑</button>');
                            $ops.append('<button type="button" class="layui-btn layui-btn-xs layui-btn-danger ai-agent-del" data-id="' + a.id + '">删除</button>');
                        } else {
                            $ops.append('<span class="ai-agent-desc">只读</span>');
                        }
                        $item.append($ops);
                        $list.append($item);
                    });
                });
                if (!hasAny) {
                    $list.append('<div class="ai-agent-desc">暂无智能体，点击「新建」创建一个。</div>');
                }
            }

            function renderToolChecks(selected, toolsAll) {
                var $box = $('#ai-agent-tools');
                $box.empty();
                if (!App.toolsSupported) {
                    $('#ai-agent-tools-all').prop('checked', false).prop('disabled', true);
                    $box.append('<span class="ai-agent-desc">数据库尚未执行 1.3.3 升级（缺少 tools 列），工具白名单暂不可用；升级后刷新本页即可。</span>');
                    return;
                }
                var all = toolsAll === undefined ? true : !!toolsAll;
                $('#ai-agent-tools-all').prop('checked', all);
                var map = {};
                $.each(selected || [], function (i, name) {
                    map[name] = true;
                });
                var hasSelected = !!(selected && selected.length);
                $.each(App.toolCatalog || [], function (i, t) {
                    var checked = all ? true : (hasSelected ? !!map[t.name] : false);
                    var $label = $('<label class="ai-agent-tool"></label>');
                    var $input = $('<input type="checkbox">').val(t.name).prop('checked', checked).prop('disabled', all);
                    $label.append($input);
                    $label.append(document.createTextNode(' ' + (t.title || t.name)));
                    $label.append('<span class="ai-risk ' + (t.risk === 'read' ? 'read' : '') + '">'
                        + (t.risk === 'read' ? '只读' : '写入') + '</span>');
                    $box.append($label);
                });
                if (!(App.toolCatalog || []).length) {
                    $box.append('<span class="ai-agent-desc">当前没有可用工具（检查全局开关）。</span>');
                }
            }

            function collectTools() {
                var out = [];
                $('#ai-agent-tools input:checked').each(function () {
                    out.push($(this).val());
                });
                return out;
            }

            function resetAgentForm() {
                $('#ai-agent-id').val(0);
                $('#ai-agent-name').val('');
                $('#ai-agent-desc').val('');
                $('#ai-agent-prompt').val('');
                $('#ai-agent-model').val('');
                $('#ai-agent-temp').val('');
                $('#ai-agent-welcome').val('');
                $('#ai-agent-icon').val('');
                $('#ai-agent-sort').val(100);
                $('#ai-agent-system').prop('checked', false).prop('disabled', false);
                $('#ai-agent-form-title').text('新建智能体');
                $('#ai-agent-system-row').toggle(!!App.canManageSystem);
                $('.ai-agent-item').removeClass('active');
                renderToolChecks([], true);
            }

            function openAgentForm(id) {
                var a = agentById(id);
                if (!a) {
                    resetAgentForm();
                    return;
                }
                $('#ai-agent-id').val(a.id);
                $('#ai-agent-name').val(a.name || '');
                $('#ai-agent-desc').val(a.description || '');
                $('#ai-agent-prompt').val(a.system_prompt || '');
                $('#ai-agent-model').val(a.model || '');
                $('#ai-agent-temp').val(a.temperature === null || a.temperature === undefined ? '' : a.temperature);
                $('#ai-agent-welcome').val(a.welcome || '');
                $('#ai-agent-icon').val(a.icon || '');
                $('#ai-agent-sort').val(a.sort === null || a.sort === undefined ? 100 : a.sort);
                var isSystem = parseInt(a.is_system, 10) === 1;
                $('#ai-agent-system').prop('checked', isSystem).prop('disabled', isSystem);
                $('#ai-agent-system-row').toggle(!!App.canManageSystem);
                $('#ai-agent-form-title').text('编辑：' + (a.name || ('智能体 #' + a.id)));
                $('.ai-agent-item').removeClass('active').filter('[data-id="' + a.id + '"]').addClass('active');
                renderToolChecks(a.tools || [], a.tools_all !== false);
            }

            function saveAgent() {
                var id = parseInt($('#ai-agent-id').val(), 10) || 0;
                var name = $.trim($('#ai-agent-name').val());
                if (!name) {
                    ea.msg.error('请填写智能体名称');
                    return;
                }
                var sortVal = parseInt($('#ai-agent-sort').val(), 10);
                if (isNaN(sortVal)) {
                    sortVal = 100;
                }
                var toolsAll = $('#ai-agent-tools-all').prop('checked');
                var data = {
                    id: id,
                    name: name,
                    description: $.trim($('#ai-agent-desc').val()),
                    system_prompt: $('#ai-agent-prompt').val(),
                    model: $.trim($('#ai-agent-model').val()),
                    temperature: $.trim($('#ai-agent-temp').val()),
                    welcome: $.trim($('#ai-agent-welcome').val()),
                    icon: $.trim($('#ai-agent-icon').val()),
                    sort: sortVal,
                    tools_all: toolsAll ? 1 : 0,
                    tools: toolsAll ? [] : collectTools(),
                    is_system: $('#ai-agent-system').prop('checked') ? 1 : 0
                };
                var $btn = $('#ai-agent-save');
                $btn.prop('disabled', true).addClass('layui-btn-disabled');
                ea.request.post({
                    url: ea.url('aiassistant.agent/save'),
                    data: data
                }, function (res) {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                    App.agents = (res.data && res.data.agents) || [];
                    if (res.data && res.data.tool_catalog) {
                        App.toolCatalog = res.data.tool_catalog;
                    }
                    if (res.data && res.data.tools_supported !== undefined) {
                        App.toolsSupported = res.data.tools_supported !== false;
                    }
                    fillAgents(App.agentId);
                    renderAgentList();
                    if (res.data && res.data.agent) {
                        openAgentForm(res.data.agent.id);
                    }
                    ea.msg.success(res.msg || '已保存');
                }, function (res) {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                    ea.msg.error(res.msg || '保存失败');
                    return false;
                }, function () {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                });
            }

            function deleteAgent(id) {
                ea.msg.confirm('删除后不可恢复，历史会话中的智能体名称会保留。确定删除？', function () {
                    ea.request.post({
                        url: ea.url('aiassistant.agent/delete'),
                        data: {id: id}
                    }, function (res) {
                        App.agents = (res.data && res.data.agents) || [];
                        if (parseInt(App.agentId, 10) === parseInt(id, 10)) {
                            App.agentId = 0;
                        }
                        fillAgents(App.agentId);
                        renderAgentList();
                        resetAgentForm();
                        ea.msg.success(res.msg || '已删除');
                    }, function (res) {
                        ea.msg.error(res.msg || '删除失败');
                        return false;
                    }, function () {});
                });
            }

            /** 首次使用引导与开发模式提示：本浏览器会话内可收起，换浏览器/重新登录会再提醒 */
            function initOnboarding() {
                var guideHidden = false, devHidden = false;
                try {
                    guideHidden = sessionStorage.getItem('ai_guide_hidden') === '1';
                    devHidden = sessionStorage.getItem('ai_dev_tip_hidden') === '1';
                } catch (e) {}
                if (guideHidden) { $('#ai-guide').hide(); }
                if (devHidden) { $('#ai-dev-tip').hide(); }

                $('#ai-guide-close').on('click', function () {
                    $('#ai-guide').hide();
                    try { sessionStorage.setItem('ai_guide_hidden', '1'); } catch (e) {}
                });
                // 复用顶栏已有的「测试连接」，避免再写一套请求
                $('#ai-guide-test').on('click', function () {
                    $('#ai-chat-test').trigger('click');
                });
                $('#ai-dev-tip-close').on('click', function () {
                    $('#ai-dev-tip').hide();
                    try { sessionStorage.setItem('ai_dev_tip_hidden', '1'); } catch (e) {}
                });
            }

            /** 发过第一条消息后引导自动收起（服务端下次渲染也不再给） */
            function hideGuide() {
                if ($('#ai-guide').length) {
                    $('#ai-guide').hide();
                }
            }

            function send(opts) {
                opts = opts || {};
                var resume = !!opts.resume;
                var regen = !!opts.regenerate;
                if (generating) {
                    return;
                }
                var msg = $.trim($input.val());
                if (!resume && !regen && !msg) {
                    return;
                }
                hideGuide();
                if (resume) {
                    // 续跑不追加提问：库里已有断点，模型直接接着跑
                    noteRow('继续上次中断的执行…');
                } else if (regen) {
                    noteRow('正在重新生成…（用上一条提问重跑，历史不会重复）');
                } else {
                    // 同步记进历史（供“加载更早”与提问导航算下标），否则新发的提问不进制目录
                    historyAll.push({role: 'user', content: msg});
                    append('user', msg, null, historyAll.length - 1);
                    $input.val('');
                }
                // 只在浏览器能主动断开时才允许点「停止」；否则按钮只显示「发送中…」
                var canStop = !!(window.AbortController && window.fetch && window.TextDecoder);
                abortCtrl = canStop ? new AbortController() : null;
                setGenerating(true, canStop);
                renderResumeBar(null);

                var data = resume
                    ? { resume: 1, session_id: App.sessionId }
                    : (regen
                        ? { regenerate: 1, session_id: App.sessionId, agent_id: App.agentId }
                        : { message: msg, session_id: App.sessionId, agent_id: App.agentId });
                var bubble = null, toolNote = null, thinkingBody = null;
                // 本轮新建的计划卡：收尾时统一挪到回复文本下方，按钮才和「请在下方点」对得上
                var roundPlans = [];
                // 本轮改过的页面：结束后要在浏览器里真打开自检（key 为「控制器.动作」）
                var touchedPages = {};
                // 本轮是否已收尾：停止与服务端 done 可能同时到，后到的回调一律忽略，不重复提示
                var settled = false;

                function onEvent(ev) {
                    if (ev.type === 'thinking') {
                        if (!thinkingBody) { thinkingBody = beginThinking(); }
                        appendToMsg(thinkingBody, ev.text || '');
                    } else if (ev.type === 'text') {
                        thinkingBody = null;
                        if (!bubble) { bubble = beginAiMsg(); }
                        appendToMsg(bubble, ev.text || '');
                    } else if (ev.type === 'tool') {
                        // 工具调用前先截断：已有文字先渲染成 Markdown，下一轮文本另起气泡
                        renderBubble(bubble);
                        bubble = null;
                        thinkingBody = null;
                        toolNote = noteRow('正在调用 ' + toolTitle(ev.name) + toolSuffix(ev.args) + ' …');
                        var touched = pageFromTool(ev.name, ev.args);
                        if (touched) { touchedPages[touched.key] = touched; }
                    } else if (ev.type === 'tool_result') {
                        if (toolNote) {
                            toolNote.text('已调用 ' + toolTitle(ev.name) + toolSuffix(ev.args));
                            toolNote = null;
                        }
                    } else if (ev.type === 'plan') {
                        roundPlans = roundPlans.concat(renderPending([ev.item]));
                    } else if (ev.type === 'plan_applied') {
                        markPlanApplied(ev.plan_id);
                    } else if (ev.type === 'round_end') {
                        renderBubble(bubble);
                        bubble = null;
                        thinkingBody = null;
                    }
                }

                function onDone(d) {
                    if (settled) { return; }
                    settled = true;
                    setGenerating(false);
                    thinkingBody = null;
                    if (d && d.session_id) {
                        App.sessionId = parseInt(d.session_id, 10);
                        $session.val(App.sessionId);
                    }
                    if (d && d.agent_id !== undefined) {
                        App.agentId = parseInt(d.agent_id, 10) || 0;
                        fillAgents(App.agentId);
                    }
                    if (d && d.today) {
                        renderUsage(d.today, d.limits || App.limits);
                    }
                    if (d && d.reasoning) {
                        var $r = $('<details class="ai-thinking"><summary>思考过程</summary><div class="ai-thinking-body"></div></details>');
                        $r.find('.ai-thinking-body').text(d.reasoning);
                        $log.append($r);
                        scrollBottom();
                    }
                    // 非流式回退（chat）没有流式气泡：用 done 里的整段回复补一个
                    if (!bubble && d && d.reply) {
                        bubble = beginAiMsg();
                        appendToMsg(bubble, d.reply);
                    }
                    if (bubble) {
                        finishBubble(bubble);
                    } else if (!(d && d.reply)) {
                        append('ai', '(无文本回复)');
                    }
                    bubble = null;
                    roundPlans = roundPlans.concat(renderPending(d && d.pending));
                    placePlansAfterReply(roundPlans);
                    // 非流式回退（chat）拿不到 plan_applied 事件，靠这里的清单补上；同样幂等
                    if (d && d.applied_plans && d.applied_plans.length) {
                        $.each(d.applied_plans, function (i, planId) {
                            markPlanApplied(planId);
                        });
                    }
                    // 重新生成：以库里为准重放整段会话，避免旧回复、旧工具提示残留
                    if (regen) {
                        loadSession(App.sessionId);
                    }
                    // 改过页面就真打开验一遍：样式崩坏、资源 404、页面报错都能当场发现
                    runPageCheck(touchedPages);
                }

                function onError(res) {
                    if (settled) { return; }
                    settled = true;
                    setGenerating(false);
                    append('ai', (res && res.msg) ? res.msg : '请求失败');
                    // 中断可能留下可续跑的进度，重新查一次再决定是否弹「继续」
                    refreshResume();
                }

                /** 用户主动停止：不当失败处理，只说清「做到的已经存好了、怎么接着跑」 */
                function onStopped() {
                    if (settled) { return; }
                    settled = true;
                    setGenerating(false);
                    if (bubble) {
                        finishBubble(bubble);
                        bubble = null;
                    }
                    placePlansAfterReply(roundPlans);
                    thinkingBody = null;
                    if (toolNote) {
                        toolNote.remove();
                        toolNote = null;
                    }
                    noteRow('已停止生成。已完成的工具轮已保存，要接着跑点上方「继续」；一轮工具都没跑完的话，直接重新发送即可。');
                    pollResume();
                }

                // 浏览器不支持流式读取时回退到原 chat 接口
                if (!window.fetch || !window.TextDecoder) {
                    ea.request.post({
                        url: ea.url('aiassistant.index/chat'),
                        data: data
                    }, function (res) {
                        onDone(res.data || {});
                    }, function (res) {
                        onError(res);
                        return false;
                    }, function () {});
                    return;
                }

                var headers = {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/event-stream'
                };
                var token = (window.CONFIG && window.CONFIG.CSRF_TOKEN) || '';
                if (token) { headers['X-CSRF-TOKEN'] = token; }

                fetch(ea.url('aiassistant.index/stream'), {
                    method: 'POST',
                    headers: headers,
                    body: $.param(data),
                    credentials: 'same-origin',
                    signal: abortCtrl ? abortCtrl.signal : undefined
                }).then(function (resp) {
                    var ct = resp.headers ? (resp.headers.get('content-type') || '') : '';
                    if (ct.indexOf('text/event-stream') === -1) {
                        // 未按 SSE 响应：多为未登录/校验失败返回的 JSON
                        return resp.text().then(function (t) {
                            var m = '请求失败（HTTP ' + resp.status + '）';
                            try { var j = JSON.parse(t); if (j && j.msg) { m = j.msg; } } catch (e) {}
                            onError({ msg: m });
                        });
                    }

                    var reader  = resp.body.getReader();
                    var decoder = new TextDecoder('utf-8');
                    var buffer  = '';
                    var stopped = false;

                    function handleRaw(raw) {
                        var lines = raw.split('\n'), i, payload = '';
                        for (i = 0; i < lines.length; i++) {
                            if (lines[i].indexOf('data:') === 0) {
                                payload += lines[i].slice(5).replace(/^ /, '');
                            }
                        }
                        if (!payload || stopped) { return; }
                        var ev;
                        try { ev = JSON.parse(payload); } catch (e) { return; }
                        if (ev.type === 'done') { stopped = true; onDone(ev); return; }
                        if (ev.type === 'error') { stopped = true; onError({ msg: ev.message || '生成失败' }); return; }
                        onEvent(ev);
                    }

                    function pump() {
                        return reader.read().then(function (r) {
                            if (r.done || stopped) { return; }
                            buffer += decoder.decode(r.value, { stream: true });
                            var idx;
                            while ((idx = buffer.indexOf('\n\n')) !== -1) {
                                var raw = buffer.slice(0, idx);
                                buffer = buffer.slice(idx + 2);
                                handleRaw(raw);
                                if (stopped) { break; }
                            }
                            return pump();
                        });
                    }

                    return pump();
                }).catch(function (e) {
                    // 用户点的「停止」也会走到这里（AbortError），不能当成请求失败去吓人
                    if (stoppedByUser || (e && e.name === 'AbortError')) {
                        onStopped();
                        return;
                    }
                    onError({ msg: e && e.message ? e.message : '请求失败' });
                });
            }

            function loadSession(id) {
                if (!id) {
                    return;
                }
                ea.request.get({
                    url: ea.url('aiassistant.index/messages'),
                    data: {session_id: id}
                }, function (res) {
                    App.sessionId = parseInt(res.data.session_id, 10);
                    App.agentId = parseInt(res.data.agent_id, 10) || 0;
                    fillAgents(App.agentId);
                    renderHistory(res.data.messages);
                    renderResumeBar(res.data.resumable);
                });
            }

            function newSession(silent) {
                ea.request.post({
                    url: ea.url('aiassistant.index/reset'),
                    data: {agent_id: App.agentId}
                }, function (res) {
                    App.sessionId = parseInt(res.data.session_id, 10);
                    App.agentId = parseInt(res.data.agent_id, 10) || 0;
                    fillAgents(App.agentId);
                    fillSessions(res.data.sessions, App.sessionId);
                    renderHistory([]);
                    renderResumeBar(null);
                    if (!silent) {
                        ea.msg.tips('已开启新对话', 1);
                    }
                    showWelcome(App.agentId);
                });
            }

            $send.on('click', function () {
                if (generating) {
                    stopGenerating();
                    return;
                }
                send();
            });
            $input.on('keydown', function (e) {
                if (e.keyCode === 13 && e.ctrlKey) {
                    send();
                }
            });

            $('#ai-resume-tip').on('click', '.ai-resume-run', function () {
                send({ resume: true });
            });
            $('#ai-resume-tip').on('click', '.ai-resume-dismiss', function () {
                renderResumeBar(null);
            });

            $('#ai-chat-memory').on('click', function () {
                if (!App.memoryEnabled) {
                    ea.msg.error('长期记忆已在插件设置中关闭');
                    return;
                }
                var $panel = $('#ai-memory-panel');
                if ($panel.is(':visible')) {
                    setPanelOpen('#ai-memory-panel', false);
                } else {
                    setPanelOpen('#ai-memory-panel', true);
                    loadMemories();
                }
            });
            $('#ai-memory-close').on('click', function () {
                setPanelOpen('#ai-memory-panel', false);
            });
            $('#ai-memory-save').on('click', function () {
                var content = $.trim($('#ai-memory-content').val());
                if (!content) {
                    ea.msg.error('请填写要记住的内容');
                    return;
                }
                var $btn = $(this);
                $btn.prop('disabled', true).addClass('layui-btn-disabled');
                ea.request.post({
                    url: ea.url('aiassistant.index/memory_save'),
                    data: { content: content, keywords: $.trim($('#ai-memory-keywords').val()) }
                }, function (res) {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                    $('#ai-memory-content').val('');
                    $('#ai-memory-keywords').val('');
                    ea.msg.success(res.msg || '已记住');
                    loadMemories();
                }, function (res) {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                    ea.msg.error(res.msg || '保存失败');
                    return false;
                }, function () {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                });
            });
            $('#ai-memory-list').on('click', '.ai-memory-del', function () {
                var id = parseInt($(this).attr('data-id'), 10) || 0;
                if (!id) {
                    return;
                }
                ea.msg.confirm('删除这条记忆？删除后不会再被带进对话。', function () {
                    ea.request.post({
                        url: ea.url('aiassistant.index/memory_delete'),
                        data: { id: id }
                    }, function (res) {
                        ea.msg.success(res.msg || '已删除');
                        loadMemories();
                    }, function (res) {
                        ea.msg.error(res.msg || '删除失败');
                        return false;
                    }, function () {});
                });
            });

            $session.on('change', function () {
                loadSession($(this).val());
            });

            $('#ai-chat-new').on('click', function () { if ($log.children().length === 0) { if (window.layer && layer.msg) { layer.msg('当前已是新对话，直接输入内容即可', {time: 2000, icon: 0}); } return; }
                newSession();
            });

            $('#ai-chat-agent').on('change', function () {
                App.agentId = parseInt($(this).val(), 10) || 0;
                newSession(true);
            });

            $('#ai-chat-agent-manage').on('click', function () {
                var $panel = $('#ai-agent-manager');
                if ($panel.is(':visible')) {
                    setPanelOpen('#ai-agent-manager', false);
                } else {
                    setPanelOpen('#ai-agent-manager', true);
                    renderAgentList();
                    if (!$('#ai-agent-tools').children().length) {
                        resetAgentForm();
                    }
                }
            });

            $('#ai-agent-new').on('click', resetAgentForm);
            $('#ai-agent-reset').on('click', resetAgentForm);
            $('#ai-agent-close').on('click', function () {
                setPanelOpen('#ai-agent-manager', false);
            });
            $('#ai-agent-save').on('click', saveAgent);
            $('#ai-agent-tools-all').on('change', function () {
                $('#ai-agent-tools input').prop('disabled', $(this).prop('checked'));
            });
            $('#ai-agent-list').on('click', '.ai-agent-edit', function () {
                openAgentForm(parseInt($(this).attr('data-id'), 10));
            });
            $('#ai-agent-list').on('click', '.ai-agent-del', function () {
                deleteAgent(parseInt($(this).attr('data-id'), 10));
            });

            $('#ai-chat-records').on('click', function () {
                window.open(ea.url('aiassistant.chat/index'));
            });

            // 测试连接：发一条极短请求，把「地址/Key/模型」三件事一次验完
            $('#ai-chat-test').on('click', function () {
                var $btn = $(this);
                $btn.prop('disabled', true).addClass('layui-btn-disabled').text('测试中…');
                ea.request.post({
                    url: ea.url('aiassistant.index/test_llm'),
                    data: { agent_id: App.agentId }
                }, function (res) {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled').text('测试连接');
                    var d = res.data || {};
                    var u = d.usage || {};
                    var tips = '连接正常：' + (d.model || '') + '，耗时 ' + (parseInt(d.elapsed_ms, 10) || 0) + 'ms'
                        + (u.total_tokens ? '，本次 ' + u.total_tokens + ' tokens' : '');
                    if (window.layer && layer.msg) {
                        layer.msg(tips, {time: 4000, icon: 1});
                    } else {
                        ea.msg.success(tips);
                    }
                }, function (res) {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled').text('测试连接');
                    var msg = (res && res.msg) ? res.msg : '连接失败';
                    if (window.layer && layer.msg) {
                        layer.msg(msg, {time: 6000, icon: 2});
                    } else {
                        ea.msg.error(msg);
                    }
                    return false;
                }, function () {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled').text('测试连接');
                });
            });

            $log.on('click', '.ai-plan-confirm', function () {
                var $btn = $(this);
                var planId = $btn.attr('data-plan');
                $btn.prop('disabled', true).addClass('layui-btn-disabled');
                ea.request.post({
                    url: ea.url('aiassistant.index/confirm'),
                    data: {plan_id: planId}
                }, function (res) {
                    $btn.replaceWith('<span class="ai-plan-done">已执行</span>');
                    append('ai', '操作已执行：' + JSON.stringify(res.data));
                }, function (res) {
                    var msg = (res && res.msg) ? res.msg : '';
                    if (/无效|已过期|已执行|不存在/.test(msg)) {
                        // 计划已被消费（常见于模型按口头确认直接执行过）：置为已执行，不再反复点击反复报错
                        markPlanApplied(planId);
                        append('ai', '该计划已执行或已失效，不能再次执行；如需重做请在对话中重新发起。');
                        return false;
                    }
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                    append('ai', msg || '执行失败');
                    return false;
                }, function () {
                    $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                });
            });

            var data = initData();
            App.sessionId = parseInt(data.session_id, 10) || 0;
            App.agentId = parseInt(data.agent_id, 10) || 0;
            App.agents = data.agents || [];
            App.toolCatalog = data.tool_catalog || [];
            App.toolsSupported = data.tools_supported !== false;
            App.limits = data.usage_limits || {};
            App.canManageSystem = !!data.can_manage_system;
            App.allowUserAgents = data.allow_user_agents !== false;
            App.memoryEnabled = data.memory_enabled !== false;
            App.quick = data.quick_questions || [];
            fillSessions(data.sessions, App.sessionId);
            fillAgents(App.agentId);
            renderUsage(data.today_usage, data.usage_limits);
            renderAgentList();
            renderQuick(App.quick);
            renderHistory(data.history);
            renderResumeBar(data.resumable);
            if (!data.history || !data.history.length) {
                showWelcome(App.agentId);
            }
            $('#ai-chat-memory').toggle(!!App.memoryEnabled);
            $('#ai-agent-new').toggle(!!(App.canManageSystem || App.allowUserAgents));
            $('#ai-agent-system-row').toggle(!!App.canManageSystem);

            $(window).on('resize', function () {
                if ($(window).width() > 768) {
                    $('body').removeClass('ai-panel-open');
                }
            });

            initOnboarding();
            ea.listen();
        }
    };

    return Controller;
});
