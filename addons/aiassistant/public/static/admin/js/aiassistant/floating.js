/**
 * AI 快搭助手浮动图标（后台 + 前台共用）
 *
 * 功能：悬浮入口 → 元素拾取模式（高亮/点选页面区块）→ 携带页面上下文对话 →
 *       展示代码修改计划的 diff 预览 → 「确认执行」落盘（两段式）。
 *
 * 约定：
 * - 纯 ES5、零依赖（不 require jQuery/easy-admin），后台/前台页面直接以 script 加载；
 * - 后台取 window.CONFIG，前台取 PHP 注入的 window.AIASSISTANT_BOOT（字段同名对齐）；
 * - 与「AI对话」页共用同一套后端契约：POST {apiBase}/aiassistant.index/chat|confirm，
 *   响应 {code:1, msg, data:{session_id, reply, pending}}；pending 项带 applied=false + plan_id。
 */
(function () {
    'use strict';

    if (window.__AI_ASSISTANT_FLOAT__) { return; }
    window.__AI_ASSISTANT_FLOAT__ = 1;

    var BOOT = window.AIASSISTANT_BOOT || {};
    var CFG0 = window.CONFIG || {};
    var CFG = {
        apiBase:    BOOT.apiBase || CFG0.MODULEURL || '',
        publicBase: BOOT.publicBase || CFG0.MY_PUBLIC || '',
        surface:    BOOT.surface || 'admin',
        module:     BOOT.module || CFG0.MODULE || '',
        controller: BOOT.controller || CFG0.CONTROLLER || '',
        action:     BOOT.action || CFG0.ACTION || '',
        jspath:     BOOT.jspath || CFG0.JSPATH || ''
    };

    // 在「AI对话」页自身不显示（避免自引用）
    if (CFG.jspath === 'aiassistant/index') { return; }

    var state = {
        sessionId: 0,
        agentId: 0,
        picking: false,
        picked: null,
        hover: null,
        hoverOutline: '',
        hoverBg: '',
        busy: false,
        // 生成中主动断开用：abortCtrl 只在当前这一轮有效，stoppedByUser 区分「用户停」与「真失败」
        abortCtrl: null,
        stoppedByUser: false,
        open: false,
        historyLoading: false,
        renderedPlans: {}
    };
    try { state.sessionId = parseInt(sessionStorage.getItem('aiassistant_sid') || '0', 10) || 0; } catch (e) { state.sessionId = 0; }

    var root = null, panel = null, logBox = null, inputBox = null, pickBtn = null,
        pickedBox = null, hintBar = null, sendBtn = null, sessionSelect = null;

    /* ------------------------------------------------------------------ 工具 */

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function ce(tag, cls, html) {
        var node = document.createElement(tag);
        if (cls) { node.className = cls; }
        if (html !== undefined && html !== null) { node.innerHTML = html; }
        return node;
    }

    /**
     * 极简 Markdown：先整体转义再识别标题/列表/引用/加粗/行内代码/代码块/链接。
     * 与对话页 index.js 保持同一套规则（两份内联，避免多引一个静态文件）。
     */
    function md(text) {
        var src = esc(text);
        var blocks = [];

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

    /** 复制：优先剪贴板 API（需 https/localhost），否则退回隐藏 textarea + execCommand */
    function copyText(text, btn) {
        var raw = text === null || text === undefined ? '' : String(text);
        var old = btn ? btn.innerHTML : '';
        var done = function () {
            if (!btn) { return; }
            btn.innerHTML = '已复制';
            setTimeout(function () { btn.innerHTML = old; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(raw).then(done, function () { fallbackCopy(raw, done); });
            return;
        }
        fallbackCopy(raw, done);
    }

    function fallbackCopy(raw, done) {
        var ta = document.createElement('textarea');
        ta.value = raw;
        ta.style.position = 'fixed';
        ta.style.top = '-1000px';
        ta.style.left = '-1000px';
        (document.body || document.documentElement).appendChild(ta);
        var ok = false;
        try {
            ta.select();
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        ta.parentNode.removeChild(ta);
        if (ok) {
            done();
        } else {
            appendNote('复制失败，请手动选中文本复制');
        }
    }

    /**
     * 去掉发给模型用的【页面上下文】块，只留用户自己写的那句。
     * 该块以「【页面上下文】」开头、与提问之间用空行分隔，历史回放与标题展示共用。
     */
    function stripContextBlock(text) {
        var s = String(text === null || text === undefined ? '' : text);
        if (s.indexOf('【页面上下文】') === 0) {
            var pos = s.indexOf('\n\n');
            if (pos !== -1) { s = s.substring(pos + 2); }
        }
        return s;
    }

    function saveSid() {
        try { sessionStorage.setItem('aiassistant_sid', String(state.sessionId || 0)); } catch (e) {}
    }

    function scrollLog() {
        if (logBox) { logBox.scrollTop = logBox.scrollHeight; }
    }

    /* ------------------------------------------------------------------ 样式 */

    function injectCss() {
        var css = [
            '#ai-fx-root{position:fixed;right:22px;bottom:22px;z-index:999998;font-family:-apple-system,"Microsoft YaHei",Arial,sans-serif;}',
            '#ai-fx-bubble{width:46px;height:46px;border-radius:50%;background:linear-gradient(135deg,#1e9fff,#0aa47c);color:#fff;',
            'box-shadow:0 4px 14px rgba(0,0,0,.25);cursor:pointer;text-align:center;line-height:46px;font-size:15px;font-weight:700;',
            'user-select:none;-webkit-user-select:none;}',
            '#ai-fx-bubble:hover{opacity:.9;}',
            '#ai-fx-panel{display:none;position:fixed;right:22px;bottom:80px;width:400px;max-width:92vw;height:560px;max-height:76vh;',
            'background:#fff;border:1px solid #dcdfe6;border-radius:8px;box-shadow:0 8px 30px rgba(0,0,0,.18);z-index:999999;flex-direction:column;}',
            '#ai-fx-panel.ai-fx-open{display:flex;}',
            '.ai-fx-head{display:flex;align-items:center;justify-content:space-between;padding:10px 12px;border-bottom:1px solid #eef0f3;}',
            '.ai-fx-title{font-weight:700;color:#1e9fff;font-size:14px;}',
            '.ai-fx-close{cursor:pointer;color:#999;font-size:16px;line-height:1;padding:2px 6px;}',
            '.ai-fx-bar{display:flex;align-items:center;gap:8px;padding:8px 12px;border-bottom:1px solid #eef0f3;flex-wrap:wrap;}',
            '.ai-fx-btn{border:1px solid #1e9fff;color:#1e9fff;background:#fff;border-radius:4px;padding:4px 10px;font-size:12px;cursor:pointer;}',
            '.ai-fx-btn:hover{background:#f0f8ff;}',
            '.ai-fx-btn[disabled]{opacity:.5;cursor:not-allowed;}',
            '.ai-fx-btn-main{background:#1e9fff;color:#fff;}',
            '.ai-fx-btn-main:hover{background:#3aa9ff;}',
            '.ai-fx-btn-danger{border-color:#ff5722;color:#ff5722;}',
            '.ai-fx-btn-stop{background:#ff5722;border-color:#ff5722;color:#fff;}',
            '.ai-fx-btn-stop:hover{background:#ff7043;}',
            '.ai-fx-select{flex:1;min-width:96px;max-width:180px;height:26px;border:1px solid #dcdfe6;border-radius:4px;',
            'font-size:12px;color:#333;background:#fff;padding:0 2px;}',
            '.ai-fx-select[disabled]{opacity:.5;}',
            '.ai-fx-picked{display:none;margin:8px 12px 0;padding:6px 8px;background:#f2fbf9;border:1px solid #b7e4d8;border-radius:4px;font-size:12px;color:#0a7a5f;word-break:break-all;}',
            '.ai-fx-picked.ai-fx-show{display:block;}',
            '.ai-fx-picked b{color:#096;}',
            '.ai-fx-log{flex:1;overflow-y:auto;padding:10px 12px;font-size:13px;line-height:1.65;background:#fafbfc;}',
            '.ai-fx-msg{margin-bottom:10px;word-break:break-word;}',
            '.ai-fx-role{font-weight:700;margin-right:6px;}',
            '.ai-fx-msg-user .ai-fx-role{color:#009688;}',
            '.ai-fx-msg-ai .ai-fx-role{color:#1e9fff;}',
            '.ai-fx-ai-body{white-space:pre-wrap;word-break:break-word;}',
            '.ai-fx-actions{margin:2px 0 8px 20px;}',
            '.ai-fx-actions .ai-fx-btn{padding:2px 8px;font-size:11px;margin-right:6px;}',
            '.ai-fx-ai-body code{background:#f2f3f5;border-radius:3px;padding:0 3px;font-family:Consolas,Monaco,monospace;font-size:12px;}',
            '.ai-fx-ai-body pre.ai-md-code{background:#282c34;color:#e6e6e6;border-radius:4px;padding:6px 8px;margin:4px 0;overflow:auto;max-height:220px;font-size:12px;white-space:pre;}',
            '.ai-fx-ai-body pre.ai-md-code code{background:none;color:inherit;padding:0;}',
            '.ai-fx-ai-body .ai-md-h{font-weight:700;margin:4px 0 2px;}',
            '.ai-fx-ai-body ul,.ai-fx-ai-body ol{margin:2px 0 2px 18px;}',
            '.ai-fx-ai-body blockquote{border-left:3px solid #d2d2d2;margin:4px 0;padding:2px 0 2px 6px;color:#666;}',
            '.ai-fx-ai-body table.ai-md-table{border-collapse:collapse;margin:4px 0;font-size:12px;}',
            '.ai-fx-ai-body table.ai-md-table th,.ai-fx-ai-body table.ai-md-table td{border:1px solid #e3e5e8;padding:3px 6px;text-align:left;vertical-align:top;word-break:break-word;}',
            '.ai-fx-ai-body table.ai-md-table th{background:#f5f7fa;font-weight:700;}',
            '.ai-fx-note{color:#b8860b;font-size:12px;margin:4px 0;}',
            '.ai-fx-pagecheck{border:1px solid #ffb800;border-radius:4px;padding:8px 10px;margin:8px 0;background:#fffbf0;}',
            '.ai-fx-pagecheck .ai-fx-note{color:#8a6d3b;margin:0 0 4px 0;}',
            '.ai-fx-pagecheck-item{color:#8a6d3b;font-size:12px;line-height:1.7;word-break:break-all;}',
            '.ai-fx-pagecheck .ai-fx-btn{margin-top:6px;}',
            '.ai-fx-plan{border:1px solid #ffb800;border-radius:4px;padding:8px 10px;margin:8px 0;background:#fffbf0;}',
            '.ai-fx-plan-title{font-weight:700;color:#b8860b;margin-bottom:6px;font-size:12px;}',
            '.ai-fx-pre{max-height:200px;overflow:auto;background:#fff;border:1px solid #eee;border-radius:3px;padding:6px 8px;',
            'font-size:12px;white-space:pre-wrap;word-break:break-all;margin:4px 0;font-family:Consolas,Monaco,monospace;}',
            '.ai-fx-pre .add{color:#0a7a5f;background:#eafaf4;display:block;}',
            '.ai-fx-pre .del{color:#c0392b;background:#fdf0ef;display:block;}',
            '.ai-fx-pre .ctx{color:#888;display:block;}',
            '.ai-fx-done{color:#009688;font-weight:700;font-size:12px;}',
            '.ai-fx-input{display:flex;border-top:1px solid #eef0f3;padding:8px 12px;gap:8px;align-items:flex-end;}',
            '.ai-fx-input textarea{flex:1;height:56px;resize:none;border:1px solid #dcdfe6;border-radius:4px;padding:6px 8px;font-size:13px;font-family:inherit;}',
            '#ai-fx-hint{display:none;position:fixed;top:14px;left:50%;transform:translateX(-50%);background:#1e9fff;color:#fff;',
            'padding:8px 16px;border-radius:20px;font-size:13px;z-index:999999;box-shadow:0 4px 14px rgba(30,159,255,.4);}',
            '#ai-fx-hint.ai-fx-show{display:block;}',
            'body.ai-fx-picking,body.ai-fx-picking *{cursor:crosshair !important;}'
        ].join('');
        var style = ce('style');
        style.type = 'text/css';
        style.appendChild(document.createTextNode(css));
        (document.head || document.documentElement).appendChild(style);
    }

    /* ------------------------------------------------------------------ 元素上下文 */

    /** 向上拼 CSS 路径（≤6 层，带 nth-of-type 兜底） */
    function pathOf(node) {
        if (!node || node.nodeType !== 1) { return ''; }
        var parts = [], depth = 0;
        while (node && node.nodeType === 1 && depth < 6) {
            var tag = node.tagName.toLowerCase();
            if (tag === 'body' || tag === 'html') { break; }
            var seg = tag;
            if (node.id) {
                seg += '#' + node.id;
                parts.unshift(seg);
                break;
            }
            var cls = (node.className && typeof node.className === 'string')
                ? node.className.replace(/^\s+|\s+$/g, '').split(/\s+/).slice(0, 2).join('.') : '';
            if (cls) { seg += '.' + cls; }
            var parent = node.parentNode;
            if (parent) {
                var same = 0, idx = 0, kids = parent.childNodes, i, k;
                for (i = 0; i < kids.length; i++) {
                    k = kids[i];
                    if (k.nodeType === 1 && k.tagName === node.tagName) {
                        same++;
                        if (k === node) { idx = same; }
                    }
                }
                if (same > 1) { seg += ':nth-of-type(' + idx + ')'; }
            }
            parts.unshift(seg);
            node = parent;
            depth++;
        }
        return parts.join(' > ');
    }

    /** 紧凑 outerHTML：去注释/svg 内容、折叠空白、截断 4000 */
    function compactHtml(node) {
        var html = '';
        try { html = node.outerHTML || ''; } catch (e) { html = ''; }
        html = html.replace(/<!--[\s\S]*?-->/g, '');
        html = html.replace(/<svg[\s\S]*?<\/svg>/gi, '<svg/>');
        html = html.replace(/\s+/g, ' ');
        html = html.replace(/>\s+</g, '><');
        return html.substring(0, 4000);
    }

    /** 组装页面上下文（后端 Index::parseContext 会再次白名单 + 截断） */
    function buildContext(node) {
        var attrs = {}, i, a, name;
        var list = node.attributes || [];
        for (i = 0; i < list.length; i++) {
            a = list[i];
            name = String(a.name);
            if (name === 'id' || name === 'class' || name === 'name' || name.indexOf('data-') === 0) {
                attrs[name] = String(a.value).substring(0, 200);
            }
        }
        var text = '';
        try { text = String(node.innerText || node.textContent || ''); } catch (e) { text = ''; }
        text = text.replace(/\s+/g, ' ').replace(/^\s+|\s+$/g, '').substring(0, 600);

        return {
            url: location.href,
            surface: CFG.surface,
            module: CFG.module,
            controller: CFG.controller,
            action: CFG.action,
            jspath: CFG.jspath,
            selector: pathOf(node),
            tag: node.tagName ? node.tagName.toLowerCase() : '',
            attrs: attrs,
            html: compactHtml(node),
            text: text
        };
    }

    /**
     * 页面级基础上下文（不含元素信息）。
     *
     * 未拾取元素时也要随请求发送：后端据此按 URL/控制器定位「当前页面」，
     * 否则用户直接文字提问时 AI 拿不到当前页，只能靠猜控制器名而定位失败。
     */
    function pageContext() {
        return {
            url: location.href,
            surface: CFG.surface,
            module: CFG.module,
            controller: CFG.controller,
            action: CFG.action,
            jspath: CFG.jspath
        };
    }

    /* ------------------------------------------------------------------ 拾取模式 */

    function setHighlight(node) {
        if (state.hover === node) { return; }
        restoreHighlight();
        if (!node) { return; }
        state.hover = node;
        state.hoverOutline = node.style.outline || '';
        state.hoverBg = node.style.backgroundColor || '';
        node.style.outline = '2px solid #1e9fff';
        node.style.outlineOffset = '1px';
        node.style.backgroundColor = 'rgba(30,159,255,.10)';
    }

    function restoreHighlight() {
        if (state.hover) {
            state.hover.style.outline = state.hoverOutline;
            state.hover.style.backgroundColor = state.hoverBg;
            state.hover = null;
        }
    }

    function onPickOver(e) {
        var node = e.target;
        if (!node || (root && root.contains && root.contains(node))) { return; }
        setHighlight(node);
    }

    function onPickClick(e) {
        if (!state.picking) { return; }
        var node = e.target;
        if (root && root.contains && root.contains(node)) { return; }
        e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) { e.stopImmediatePropagation(); }

        state.picked = buildContext(node);
        stopPick();
        showPicked();
        if (!state.open) { togglePanel(true); }
        if (inputBox) { inputBox.focus(); }
    }

    function onPickKey(e) {
        if (e.keyCode === 27) { stopPick(); }
    }

    function startPick() {
        if (state.picking) { return; }
        state.picking = true;
        document.addEventListener('mouseover', onPickOver, true);
        document.addEventListener('click', onPickClick, true);
        document.addEventListener('keydown', onPickKey, true);
        if (document.body) { document.body.className += ' ai-fx-picking'; }
        if (hintBar) { hintBar.className = 'ai-fx-show'; }
        if (pickBtn) { pickBtn.innerHTML = '取消选择（Esc）'; }
        if (!state.open) { togglePanel(true); }
    }

    function stopPick() {
        if (!state.picking) { return; }
        state.picking = false;
        document.removeEventListener('mouseover', onPickOver, true);
        document.removeEventListener('click', onPickClick, true);
        document.removeEventListener('keydown', onPickKey, true);
        restoreHighlight();
        if (document.body) {
            document.body.className = document.body.className.replace(/\s*ai-fx-picking/g, '');
        }
        if (hintBar) { hintBar.className = ''; }
        if (pickBtn) { pickBtn.innerHTML = '选择页面元素'; }
    }

    function showPicked() {
        if (!pickedBox || !state.picked) { return; }
        var ctx = state.picked;
        pickedBox.innerHTML = '<b>已选中</b> ' + esc(ctx.selector || ctx.tag)
            + (ctx.attrs && ctx.attrs.id ? '（#' + esc(ctx.attrs.id) + '）' : '')
            + ' <span style="color:#888">' + esc((ctx.text || '').substring(0, 40)) + '</span>'
            + ' <a href="javascript:;" id="ai-fx-unpick" style="margin-left:6px;">移除</a>';
        pickedBox.className = 'ai-fx-picked ai-fx-show';
        var un = document.getElementById('ai-fx-unpick');
        if (un) {
            un.onclick = function () {
                state.picked = null;
                pickedBox.className = 'ai-fx-picked';
                pickedBox.innerHTML = '';
            };
        }
    }

    /* ------------------------------------------------------------------ 对话 */

    function append(role, text) {
        if (!logBox) { return null; }
        var cls = role === 'user' ? 'ai-fx-msg ai-fx-msg-user' : 'ai-fx-msg ai-fx-msg-ai';
        var label = role === 'user' ? '我' : 'AI';
        var body = role === 'user' ? esc(text).replace(/\n/g, '<br>') : md(text);
        var box = ce('div', cls);
        box.appendChild(ce('span', 'ai-fx-role', label));
        box.appendChild(ce('span', 'ai-fx-ai-body', body));
        box.aiRaw = text === null || text === undefined ? '' : String(text);
        logBox.appendChild(box);
        scrollLog();
        return box;
    }

    function appendNote(text) {
        if (!logBox) { return null; }
        var node = ce('div', 'ai-fx-note', esc(text));
        logBox.appendChild(node);
        scrollLog();
        return node;
    }

    function renderPlan(item, clickable) {
        if (!logBox) { return null; }
        var box = ce('div', 'ai-fx-plan');
        var title = (clickable ? '待确认' : '历史计划') + '：' + esc(item.action || '') +
            (item.table ? '（' + esc(item.table) + '）' : '') +
            (item.file ? '（' + esc(item.file) + '）' : '');
        box.appendChild(ce('div', 'ai-fx-plan-title', title));

        if (item.diff && item.diff.length) {
            var lines = [], i, line, cls;
            for (i = 0; i < item.diff.length; i++) {
                line = String(item.diff[i]);
                cls = '';
                if (line.indexOf('+ ') === 0) { cls = ' class="add"'; }
                else if (line.indexOf('- ') === 0) { cls = ' class="del"'; }
                else if (line.indexOf('  ') === 0) { cls = ' class="ctx"'; }
                lines.push('<span' + cls + '>' + esc(line) + '</span>');
            }
            var pre = ce('div', 'ai-fx-pre');
            pre.innerHTML = lines.join('');
            box.appendChild(pre);
            if (item.stats) {
                box.appendChild(ce('div', 'ai-fx-note', '变更：+' + (item.stats.added || 0) + ' 行 / -' + (item.stats.removed || 0) + ' 行'
                    + (item.truncated ? '（预览已截断）' : '')));
            }
        }
        if (item.ddl) {
            var preDdl = ce('div', 'ai-fx-pre');
            preDdl.innerHTML = esc(item.ddl);
            box.appendChild(preDdl);
        }
        if (item.files && item.files.length) {
            var preFiles = ce('div', 'ai-fx-pre');
            preFiles.innerHTML = esc(item.files.join('\n'));
            box.appendChild(preFiles);
        }
        if (item.backup) {
            box.appendChild(ce('div', 'ai-fx-note', esc(String(item.backup))));
        }

        if (clickable) {
            var btn = ce('button', 'ai-fx-btn ai-fx-btn-danger', '确认执行');
            btn.setAttribute('data-plan', item.plan_id || '');
            btn.onclick = function () { confirmPlan(item.plan_id, btn); };
            box.appendChild(btn);
        } else {
            box.appendChild(ce('div', 'ai-fx-note', '该计划为历史记录，如需执行请在对话中重新发起。'));
        }
        logBox.appendChild(box);
        scrollLog();
        return box;
    }

    /** 渲染待确认计划，返回本次真正新建的卡片（已渲染过的 plan_id 跳过） */
    function renderPending(items) {
        var made = [];
        if (!items || !items.length) { return made; }
        for (var i = 0; i < items.length; i++) {
            var item = items[i];
            if (item && item.plan_id) {
                if (state.renderedPlans[item.plan_id]) { continue; }
                state.renderedPlans[item.plan_id] = 1;
            }
            made.push(renderPlan(item, true));
        }
        return made;
    }

    /**
     * 本轮的待确认计划统一落到最后一条回复下方。
     * 流式时「plan」事件先到、卡片先插在日志末尾，回复文本的气泡随后才建在它后面，
     * 不搬一下「确认执行」按钮会跑到文字上方，跟助手「请在下方点」的说法对不上。
     */
    function placePlansAfterReply(nodes) {
        if (!logBox || !nodes || !nodes.length) { return; }
        var ais = logBox.querySelectorAll('.ai-fx-msg-ai');
        var tail = ais.length ? ais[ais.length - 1].nextSibling : null;
        for (var i = 0; i < nodes.length; i++) {
            if (!nodes[i] || !nodes[i].parentNode) { continue; }
            logBox.insertBefore(nodes[i], tail);
        }
        scrollLog();
    }

    /** 计划已在别处执行（模型按口头确认直接 apply）：把对应按钮置为已执行，避免变成点了就报错的死按钮 */
    function markPlanApplied(planId) {
        if (!planId || !logBox) { return; }
        state.renderedPlans[planId] = 1;
        var btns = logBox.querySelectorAll('button[data-plan="' + planId + '"]');
        for (var i = 0; i < btns.length; i++) {
            btns[i].parentNode.replaceChild(ce('div', 'ai-fx-done', '✔ 已执行'), btns[i]);
        }
    }

    /* ------------------------------------------------------------------ 会话历史 */

    /** 历史消息回放：只还原提问、回复文本与「待确认计划」，与对话页口径一致 */
    function renderHistory(messages) {
        if (!logBox) { return; }
        logBox.innerHTML = '';
        state.renderedPlans = {};
        var shown = 0, i, m, data;
        // 连续几轮纯工具调用合并成一行，但带上「读了哪个文件、第几行」，与对话页同一口径
        var toolGroups = [], toolMap = {}, hasTools = false;
        function addTools(calls) {
            for (var k = 0; k < calls.length; k++) {
                var title = toolTitle(calls[k] && calls[k].name);
                var target = toolTarg(calls[k] && calls[k].args);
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
            var parts = [], k, j, group, sub, one;
            for (k = 0; k < toolGroups.length; k++) {
                group = toolGroups[k];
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
            appendNote('调用工具：' + parts.join('、'));
            toolGroups = [];
            toolMap = {};
            hasTools = false;
        }
        for (i = 0; i < (messages || []).length; i++) {
            m = messages[i];
            if (!m) { continue; }
            if (m.role === 'user') {
                flushTools();
                append('user', stripContextBlock(m.content));
                shown++;
            } else if (m.role === 'assistant') {
                if (m.content) {
                    flushTools();
                    append('ai', m.content);
                    shown++;
                }
                if (m.tool_calls && m.tool_calls.length) {
                    addTools(m.tool_calls);
                }
            } else if (m.role === 'tool') {
                // 后端已把工具原文摘掉，只留历史计划卡要的字段；兼容老数据里的完整 content
                data = (m.plan && m.plan.plan_id) ? m.plan : null;
                if (!data && m.content) {
                    try { data = JSON.parse(m.content || '{}'); } catch (e) { data = null; }
                }
                // 历史计划只展示不给按钮：计划是一次性消费的，旧 id 点了只会报失效
                // 只有计划卡才打断合并，普通工具结果继续攒到同一行
                if (data && data.applied === false && data.plan_id) {
                    flushTools();
                    renderPlan(data, false);
                    shown++;
                }
            }
        }
        flushTools();
        if (!shown) {
            appendNote('还没有对话记录。点「选择页面元素」后点页面上的区块，AI 会带着页面上下文定位代码；写操作都会先给预览，确认后才执行。');
        }
        var ais = logBox.querySelectorAll('.ai-fx-msg-ai');
        if (shown && ais.length) { attachActions(ais[ais.length - 1]); }
        scrollLog();
    }

    /** 会话下拉：value=0 是「新对话」，其余是历史会话 id */
    function fillSessions(list, activeId) {
        if (!sessionSelect) { return; }
        var current = parseInt(activeId, 10) || 0;
        var html = '<option value="0"' + (current === 0 ? ' selected' : '') + '>＋ 新对话</option>';
        var found = false, i, s, id, text;
        for (i = 0; i < (list || []).length; i++) {
            s = list[i];
            if (!s) { continue; }
            id = parseInt(s.id, 10) || 0;
            if (id <= 0) { continue; }
            if (id === current) { found = true; }
            text = stripContextBlock(s.title || ('会话 #' + id)) + (s.update_text ? '（' + s.update_text + '）' : '');
            html += '<option value="' + id + '"' + (id === current ? ' selected' : '') + '>' + esc(text) + '</option>';
        }
        if (!found && current > 0) {
            html += '<option value="' + current + '" selected>会话 #' + current + '</option>';
        }
        sessionSelect.innerHTML = html;
        sessionSelect.value = String(current);
    }

    /**
     * 拉取会话内容并回放：sessionId 传 0 表示「最近一次会话」（面板刚打开时用）。
     * 响应同时带 sessions，用来填充切换下拉。
     */
    function loadHistory(sessionId) {
        if (state.busy) { return; }
        state.historyLoading = true;
        apiGet('aiassistant.index/messages', { session_id: sessionId || 0 }, function (res) {
            state.historyLoading = false;
            var d = res.data || {};
            state.sessionId = parseInt(d.session_id, 10) || 0;
            state.agentId = parseInt(d.agent_id, 10) || 0;
            saveSid();
            fillSessions(d.sessions, state.sessionId);
            renderHistory(d.messages);
        }, function (res) {
            state.historyLoading = false;
            if (logBox) { logBox.innerHTML = ''; }
            fillSessions([], state.sessionId);
            appendNote('历史会话加载失败：' + ((res && res.msg) ? res.msg : '未知原因'));
            appendNote('仍可直接输入需求开始新对话。');
        });
    }

    /** 新对话：只清当前会话指针，不建库；下一次发送时后端按 session_id=0 自动建会话 */
    function startNew() {
        if (state.busy) { return; }
        state.sessionId = 0;
        state.agentId = 0;
        saveSid();
        if (sessionSelect) { sessionSelect.value = '0'; }
        if (logBox) { logBox.innerHTML = ''; }
        state.renderedPlans = {};
        appendNote('已开启新对话，直接输入需求即可（发送后自动保存为一条会话记录）。');
    }

    function onSelectSession() {
        if (!sessionSelect) { return; }
        var id = parseInt(sessionSelect.value, 10) || 0;
        if (state.busy) {
            sessionSelect.value = String(state.sessionId || 0);
            appendNote('正在回复中，请等这一轮结束再切换会话');
            return;
        }
        if (id === state.sessionId) { return; }
        if (id === 0) { startNew(); return; }
        loadHistory(id);
    }

    /** 每轮结束后刷新下拉里的标题与时间（会话在首条消息落库后标题才会从「新会话」变成提问） */
    function refreshSessions() {
        var sid = state.sessionId || 0;
        if (!sid || state.historyLoading) { return; }
        apiGet('aiassistant.index/messages', { session_id: sid, list_only: 1 }, function (res) {
            var d = res.data || {};
            fillSessions(d.sessions, state.sessionId);
        }, function () {});
    }

    /* ------------------------------------------------------------------ 流式对话 */

    /** 工具名 → 中文说明（与 index.js 的 TOOL_TITLES 保持同一份，缺一项就会显示英文工具名） */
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
     * 从工具参数里拼出定位说明：读了哪个文件、第几行、点了哪个元素。
     * 与对话页（index.js）同一口径，改动时要两边一起改，否则两处提示会对不上。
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

    /** 追加一条提示行，返回该节点（便于后续更新文案） */
    function noteEl(text) {
        if (!logBox) { return null; }
        var node = ce('div', 'ai-fx-note', esc(text));
        logBox.appendChild(node);
        scrollLog();
        return node;
    }

    /* ------------------------------------------------ 页面自检（同源 iframe） */

    /**
     * 改完页面后在浏览器里真打开一次：同源 iframe 读 DOM、点页签、比样式、看报错。
     * 不需要服务器装 Node，也不需要装浏览器插件；前台没有统一的后台地址可推导，不跑。
     */
    var pageCheckLoading = false, pageCheckWaiters = [];

    function ensurePageCheck(cb) {
        if (window.AIPageCheck) { cb(null, window.AIPageCheck); return; }
        pageCheckWaiters.push(cb);
        if (pageCheckLoading) { return; }
        pageCheckLoading = true;
        var s = document.createElement('script');
        s.src = (CFG.publicBase || '') + '/static/admin/js/aiassistant/pagecheck.js';
        s.async = true;
        s.onload = function () {
            var list = pageCheckWaiters, mod = window.AIPageCheck || null, i;
            pageCheckWaiters = []; pageCheckLoading = false;
            for (i = 0; i < list.length; i++) { list[i](mod ? null : new Error('自检脚本未初始化'), mod); }
        };
        s.onerror = function () {
            var list = pageCheckWaiters, i;
            pageCheckWaiters = []; pageCheckLoading = false;
            for (i = 0; i < list.length; i++) { list[i](new Error('自检脚本加载失败'), null); }
        };
        document.head.appendChild(s);
    }

    /** 后台页面地址：有 admin.url 就用它（带 /admin.php/ 入口），否则按 MODULEURL 拼 */
    function pageCheckUrl(page) {
        var path = page.controller + '/' + page.action + '.html';
        var api = window.admin || null;
        if (api && typeof api.url === 'function') { return api.url(path); }
        var base = String(CFG0.MODULEURL || '');
        if (!base) { return ''; }
        return base.replace(/\/+$/, '') + '/' + path;
    }

    /** 从工具参数推断刚改了哪个后台页面（与对话页 index.js 同一口径） */
    function pageFromTool(name, args) {
        args = args || {};
        var hit = null, paths = [], i, m, c;
        if (name === 'code_edit') {
            if (args.path) { paths.push(args.path); }
            if (args.files && args.files.length) { paths = paths.concat(args.files); }
            for (i = 0; i < paths.length && !hit; i++) {
                m = /app[\\/]admin[\\/]view[\\/]([A-Za-z0-9_]+)[\\/]([A-Za-z0-9_]+)[\\/]([A-Za-z0-9_]+)\.html$/i.exec(String(paths[i]));
                if (m) { hit = { controller: m[1] + '.' + m[2], action: m[3] }; }
            }
        } else if (name === 'modeling_generate_crud' && args.controller) {
            c = String(args.controller).replace(/[\\/]/g, '.').replace(/^\.+|\.+$/g, '');
            if (c) { hit = { controller: c, action: 'index' }; }
        }
        if (!hit) { return null; }
        hit.key = hit.controller + '/' + hit.action;
        return hit;
    }

    /** 本轮改过页面就真打开验一遍，最多 2 个 */
    function runPageCheck(pages) {
        var keys = [], k, list = [], i;
        for (k in pages) { if (Object.prototype.hasOwnProperty.call(pages, k)) { keys.push(k); } }
        if (!keys.length) { return; }
        for (i = 0; i < keys.length && list.length < 2; i++) { list.push(pages[keys[i]]); }
        if (!pageCheckUrl(list[0])) { return; }
        var row = noteEl('页面已改完，正在浏览器里打开自检（点一遍页签、看样式与报错）…');
        ensurePageCheck(function (err, checker) {
            if (err || !checker) {
                if (row) { row.innerHTML = esc('页面自检没跑起来：' + (err && err.message ? err.message : '脚本不可用') + '（可以人工刷新页面确认）'); }
                return;
            }
            var results = [], idx = 0;
            function next() {
                if (idx >= list.length) { renderPageCheck(row, results); return; }
                var page = list[idx++];
                var url = pageCheckUrl(page);
                if (!url) { next(); return; }
                checker.run(url).then(function (r) {
                    results.push(r || { problems: [] });
                    next();
                }, function (e) {
                    results.push({ url: url, problems: [
                        { text: '', detail: '自检没跑起来：' + (e && e.message ? e.message : e), fix: '人工刷新页面确认。' }
                    ] });
                    next();
                });
            }
            next();
        });
    }

    function renderPageCheck(row, results) {
        var problems = [], urls = [], i, p;
        for (i = 0; i < results.length; i++) {
            urls.push((results[i] && results[i].url) || '');
            problems = problems.concat((results[i] && results[i].problems) || []);
        }
        if (!problems.length) {
            if (row) {
                row.className = 'ai-fx-done';
                row.innerHTML = esc('页面自检通过：已真实打开并点过页签，没有发现样式或报错问题。');
            }
            return;
        }
        if (row && row.parentNode) { row.parentNode.removeChild(row); }
        var box = ce('div', 'ai-fx-pagecheck');
        box.appendChild(ce('div', 'ai-fx-note', esc('页面自检发现 ' + problems.length + ' 处问题（' + urls.join('、') + '）：')));
        for (i = 0; i < problems.length && i < 6; i++) {
            p = problems[i];
            box.appendChild(ce('div', 'ai-fx-pagecheck-item', esc((i + 1) + '. ' + (p.text ? '「' + p.text + '」' : '') + p.detail)));
        }
        if (problems.length > 6) {
            box.appendChild(ce('div', 'ai-fx-pagecheck-item', esc('…还有 ' + (problems.length - 6) + ' 处')));
        }
        var btn = ce('button', 'ai-fx-btn ai-fx-btn-main', '让助手修');
        btn.onclick = function () {
            var lines = ['我刚在浏览器里真实打开了页面做自检，发现下面这些问题，请逐条修掉：'], j, q;
            for (j = 0; j < problems.length; j++) {
                q = problems[j];
                lines.push((j + 1) + '. ' + (q.text ? '「' + q.text + '」' : '') + q.detail + (q.fix ? ' 改法：' + q.fix : ''));
            }
            if (box.parentNode) { box.parentNode.removeChild(box); }
            inputBox.value = lines.join('\n');
            send();
        };
        box.appendChild(btn);
        if (logBox) { logBox.appendChild(box); scrollLog(); }
    }

    /** 新建可增量追加的 AI 气泡（文本用 textNode 追加，避免转义/换行丢失） */
    function beginAiMessage() {
        var box = ce('div', 'ai-fx-msg ai-fx-msg-ai');
        var body = ce('span', 'ai-fx-ai-body', '');
        box.appendChild(ce('span', 'ai-fx-role', 'AI'));
        box.appendChild(body);
        if (logBox) { logBox.appendChild(box); }
        scrollLog();
        return { box: box, body: body, text: '' };
    }

    function appendText(bubble, text) {
        if (!bubble || !text) { return; }
        bubble.text += text;
        bubble.body.appendChild(document.createTextNode(text));
        scrollLog();
    }

    /** 流式结束：把纯文本气泡换成 Markdown（流式过程仍用纯文本，避免逐字重排） */
    function renderBubble(bubble) {
        if (!bubble || !bubble.box) { return; }
        bubble.body.innerHTML = md(bubble.text);
        bubble.box.aiRaw = bubble.text;
    }

    function finishBubble(bubble) {
        if (!bubble || !bubble.box) { return; }
        renderBubble(bubble);
        attachActions(bubble.box);
    }

    /** 只保留最后一轮的按钮：老回复留着「重新生成」会让人误以为能重跑那一轮 */
    function attachActions(box) {
        if (!logBox || !box) { return; }
        var old = logBox.querySelectorAll('.ai-fx-actions');
        for (var i = 0; i < old.length; i++) { old[i].parentNode.removeChild(old[i]); }

        var row = ce('div', 'ai-fx-actions');
        var copy = ce('button', 'ai-fx-btn', '复制');
        copy.onclick = function () { copyText(box.aiRaw || '', copy); };
        row.appendChild(copy);
        if (state.sessionId) {
            var again = ce('button', 'ai-fx-btn', '重新生成');
            again.onclick = regenerate;
            row.appendChild(again);
        }
        if (box.nextSibling) {
            box.parentNode.insertBefore(row, box.nextSibling);
        } else {
            box.parentNode.appendChild(row);
        }
        scrollLog();
    }

    /** 重新生成：先抹掉界面上这条回复，再让后端拿库里最后一条提问重跑 */
    function regenerate() {
        if (state.busy || state.historyLoading) { return; }
        if (!state.sessionId) {
            appendNote('当前会话还没有提问，直接输入需求即可');
            return;
        }
        if (logBox) {
            var rows = logBox.querySelectorAll('.ai-fx-actions');
            for (var i = 0; i < rows.length; i++) { rows[i].parentNode.removeChild(rows[i]); }
            var ais = logBox.querySelectorAll('.ai-fx-msg-ai');
            if (ais.length) { ais[ais.length - 1].parentNode.removeChild(ais[ais.length - 1]); }
        }
        send({ regenerate: true });
    }

    /**
     * 流式对话：POST 后读取 SSE，逐事件回调。
     * 浏览器不支持流式读取时回退到原 chat 接口（一次性返回）。
     */
    function streamChat(data, onEvent, onDone, onError) {
        if (!window.fetch || !window.TextDecoder) {
            api('aiassistant.index/chat', data, function (res) {
                var d = res.data || {};
                if (d.reply) { onEvent({ type: 'text', text: d.reply }); }
                onDone(d);
            }, onError);
            return;
        }

        var headers = {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'text/event-stream'
        };
        if (CFG0.CSRF_TOKEN) { headers['X-CSRF-TOKEN'] = CFG0.CSRF_TOKEN; }

        var parts = [], k;
        for (k in data) {
            if (data.hasOwnProperty(k) && data[k] !== undefined && data[k] !== null) {
                parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(data[k]));
            }
        }

        fetch(CFG.apiBase + '/aiassistant.index/stream', {
            method: 'POST',
            headers: headers,
            body: parts.join('&'),
            credentials: 'same-origin',
            // 用户点「停止」时 abort 掉这个请求：后端探测到断连会中止整轮并标记「中断可续跑」
            signal: state.abortCtrl ? state.abortCtrl.signal : undefined
        }).then(function (resp) {
            var ct = resp.headers ? (resp.headers.get('content-type') || '') : '';
            if (ct.indexOf('text/event-stream') === -1) {
                // 未按 SSE 响应：多为未登录/校验失败返回的 JSON
                return resp.text().then(function (body) {
                    var msg = '请求失败（HTTP ' + resp.status + '）';
                    try { var j = JSON.parse(body); if (j && j.msg) { msg = j.msg; } } catch (e) {}
                    onError({ msg: msg });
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
            onError({ msg: e && e.message ? e.message : '请求失败' });
        });
    }

    function confirmPlan(planId, btn) {
        if (!planId) { return; }
        btn.disabled = true;
        btn.innerHTML = '执行中…';
        api('aiassistant.index/confirm', { plan_id: planId }, function (res) {
            var d = res.data || {};
            btn.parentNode.removeChild(btn);
            logBox.appendChild(ce('div', 'ai-fx-done', '✔ 已执行' + (d.file ? '：' + esc(d.file) : '')));
            if (d.backup) { appendNote('备份：' + d.backup); }
            if (d.lint && d.lint !== 'ok' && d.lint !== 'skipped') { appendNote('lint：' + d.lint); }
            if (d.cleared_temp && d.cleared_temp.length) { appendNote('已清模板编译缓存 ' + d.cleared_temp.length + ' 个'); }
            scrollLog();
        }, function (res) {
            var msg = (res && res.msg) ? res.msg : '';
            if (/无效|已过期|已执行|不存在/.test(msg)) {
                // 计划已被消费（常见于模型按口头确认直接执行过）：置为已执行，不再反复点击反复报错
                markPlanApplied(planId);
                appendNote('该计划已执行或已失效，不能再次执行；如需重做请在对话中重新发起。');
                return;
            }
            btn.disabled = false;
            btn.innerHTML = '确认执行';
            appendNote(msg || '执行失败');
        });
    }

    function request(method, path, data, ok, fail) {
        var xhr = new XMLHttpRequest();
        var parts = [], k, body = '', url = CFG.apiBase + '/' + path;
        for (k in data) {
            if (data.hasOwnProperty(k) && data[k] !== undefined && data[k] !== null) {
                parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(data[k]));
            }
        }
        if (method === 'GET') {
            if (parts.length) { url += (url.indexOf('?') === -1 ? '?' : '&') + parts.join('&'); }
        } else {
            body = parts.join('&');
        }
        xhr.open(method, url, true);
        if (method !== 'GET') {
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
        }
        // 关键：后端按 isAjax()/isJson() 决定返回 JSON 还是 HTML 跳转页
        // （jQuery 的 $.ajax 会自动带 X-Requested-With，原生 XHR 必须手动设置）
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('Accept', 'application/json, text/javascript, */*; q=0.01');
        if (CFG0.CSRF_TOKEN) { xhr.setRequestHeader('X-CSRF-TOKEN', CFG0.CSRF_TOKEN); }
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            var res = {};
            try { res = JSON.parse(xhr.responseText); } catch (e) { res = {}; }
            if (res && res.code === 1) {
                ok(res);
            } else if (!res || res.code === undefined) {
                // 非 JSON 响应：多半是会话失效被重定向到登录页，或接口地址/请求头不对
                fail({ msg: '服务端返回了非 JSON 响应（HTTP ' + xhr.status + '），请确认已登录后台且接口地址正确' });
            } else {
                fail(res);
            }
        };
        xhr.send(body === '' ? null : body);
    }

    function api(path, data, ok, fail) {
        request('POST', path, data, ok, fail);
    }

    function apiGet(path, data, ok, fail) {
        request('GET', path, data, ok, fail);
    }

    /** 发送按钮三态：发送 / 停止 / 发送中…（stoppable=false 表示浏览器不支持主动断开） */
    function setSendBusy(on, stoppable) {
        state.busy = !!on;
        if (sessionSelect) { sessionSelect.disabled = !!on; }
        if (!sendBtn) { return; }
        if (!on) {
            state.abortCtrl = null;
            state.stoppedByUser = false;
            sendBtn.disabled = false;
            sendBtn.innerHTML = '发送';
            sendBtn.className = 'ai-fx-btn ai-fx-btn-main';
            return;
        }
        if (stoppable === false) {
            sendBtn.disabled = true;
            sendBtn.innerHTML = '发送中…';
            sendBtn.className = 'ai-fx-btn ai-fx-btn-main';
        } else {
            // 生成中按钮必须可点：点它就是停止
            sendBtn.disabled = false;
            sendBtn.innerHTML = '停止';
            sendBtn.className = 'ai-fx-btn ai-fx-btn-stop';
        }
    }

    function stopGenerating() {
        if (!state.busy || !state.abortCtrl) { return; }
        state.stoppedByUser = true;
        try { state.abortCtrl.abort(); } catch (e) {}
    }

    /** 停止后查一次断点：跑过工具轮才能接着跑，否则只能直接重发 */
    function offerResume(attempt) {
        attempt = attempt || 0;
        if (!state.sessionId) {
            appendNote('这一轮还没执行到工具步骤，直接重新发送即可。');
            return;
        }
        var sid = state.sessionId;
        apiGet('aiassistant.index/messages', { session_id: sid }, function (res) {
            if (sid !== state.sessionId || state.busy || state.historyLoading) { return; }
            var info = (res.data && res.data.resumable) || null;
            // 服务端要到下一个事件输出时才发现断连，这之前 run 仍是「执行中」：等它收尾再判断
            if (info && info.running && attempt < 10) {
                setTimeout(function () { offerResume(attempt + 1); }, 1500);
                return;
            }
            var saved = (info && !info.running) ? (parseInt(info.saved, 10) || 0) : 0;
            if (saved <= 0 || !logBox) {
                appendNote(info && info.running
                    ? '服务端还在收尾，稍后再发一句或重新打开面板会看到「继续」。'
                    : '这一轮还没执行到工具步骤，直接重新发送即可。');
                return;
            }
            var row = ce('div', 'ai-fx-note');
            row.appendChild(document.createTextNode('已保存 ' + saved + ' 条进度，可以从断点接着跑：'));
            var btn = ce('button', 'ai-fx-btn ai-fx-btn-main', '继续');
            btn.onclick = function () {
                btn.disabled = true;
                send({ resume: true });
            };
            row.appendChild(btn);
            logBox.appendChild(row);
            scrollLog();
        }, function () {
            appendNote('这一轮还没执行到工具步骤，直接重新发送即可。');
        });
    }

    function send(opts) {
        opts = opts || {};
        var regen = opts.regenerate === true;
        var resume = opts.resume === true;
        if (state.busy || !inputBox) { return; }
        if (state.historyLoading) {
            appendNote('正在加载历史会话，请稍候再发送');
            return;
        }
        var text = String(inputBox.value || '').replace(/^\s+|\s+$/g, '');
        if (!text && !regen && !resume) { return; }

        // 只在浏览器能主动断开时才允许点「停止」；否则按钮只显示「发送中…」
        var canStop = !!(window.AbortController && window.fetch && window.TextDecoder);
        state.abortCtrl = canStop ? new AbortController() : null;
        setSendBusy(true, canStop);

        var data;
        if (resume) {
            appendNote('继续上次中断的执行…');
            data = { resume: 1, session_id: state.sessionId };
            if (state.agentId > 0) { data.agent_id = state.agentId; }
        } else if (regen) {
            appendNote('正在重新生成…');
            data = { regenerate: 1, session_id: state.sessionId };
            // 重新生成沿用会话绑定的智能体，不能带掉
            if (state.agentId > 0) { data.agent_id = state.agentId; }
        } else {
            append('user', text);
            inputBox.value = '';
            data = { message: text, session_id: state.sessionId };
            // 继续历史会话时带上它绑定的智能体，否则后端会把它改绑成默认助手
            if (state.agentId > 0) { data.agent_id = state.agentId; }
            // 无条件携带页面上下文：拾取元素时用 picked（含元素信息），否则用页面级基础上下文
            data.context = JSON.stringify(state.picked || pageContext());
        }

        var bubble = null;   // 当前正在流式输出的 AI 气泡
        var toolNote = null; // 「正在调用 …」提示行
        // 本轮改过的页面：结束后要在浏览器里真打开自检（key 为「控制器/动作」）
        var touchedPages = {};
        // 本轮新建的计划卡：收尾时统一挪到回复文本下方，按钮才和「请在下方点」对得上
        var roundPlans = [];
        // 本轮是否已收尾：停止与服务端 done 可能同时到，后到的回调一律忽略，不重复提示
        var settled = false;

        /** 用户主动停止：不当失败处理，只说清「做到的已经存好了、怎么接着跑」 */
        function onStopped() {
            if (settled) { return; }
            settled = true;
            setSendBusy(false);
            if (bubble) {
                finishBubble(bubble);
                bubble = null;
            }
            placePlansAfterReply(roundPlans);
            if (toolNote) {
                if (toolNote.parentNode) { toolNote.parentNode.removeChild(toolNote); }
                toolNote = null;
            }
            // 跑过工具轮就能从断点接着跑；一轮都没跑过只能重发
            appendNote('已停止生成。已完成的工具轮已保存。');
            offerResume();
            refreshSessions();
        }

        streamChat(data, function (ev) {
            if (ev.type === 'text') {
                if (!bubble) { bubble = beginAiMessage(); }
                appendText(bubble, ev.text || '');
            } else if (ev.type === 'tool') {
                // 工具调用前先截断：已有文字先渲染成 Markdown，下一轮文本另起气泡
                renderBubble(bubble);
                bubble = null;
                toolNote = noteEl('正在调用 ' + toolTitle(ev.name) + toolSuffix(ev.args) + ' …');
                var touched = pageFromTool(ev.name, ev.args);
                if (touched) { touchedPages[touched.key] = touched; }
            } else if (ev.type === 'tool_result') {
                if (toolNote) {
                    toolNote.innerHTML = esc('已调用 ' + toolTitle(ev.name) + toolSuffix(ev.args));
                    toolNote = null;
                }
            } else if (ev.type === 'plan') {
                roundPlans = roundPlans.concat(renderPending([ev.item]));
            } else if (ev.type === 'plan_applied') {
                markPlanApplied(ev.plan_id);
            }
        }, function (d) {
            if (settled) { return; }
            settled = true;
            setSendBusy(false);
            if (d && d.session_id) { state.sessionId = parseInt(d.session_id, 10) || 0; saveSid(); }
            if (d && d.agent_id !== undefined) { state.agentId = parseInt(d.agent_id, 10) || 0; }
            if (!bubble && d && d.reply) {
                bubble = beginAiMessage();
                appendText(bubble, d.reply);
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
                for (var k = 0; k < d.applied_plans.length; k++) {
                    markPlanApplied(d.applied_plans[k]);
                }
            }
            refreshSessions();
            // 重新生成：以库里为准重放整段会话，避免旧回复/旧提示残留
            if (regen) { loadHistory(state.sessionId); }
            // 改过页面就真打开验一遍：样式崩坏、资源 404、页面报错都能当场发现
            runPageCheck(touchedPages);
        }, function (res) {
            if (settled) { return; }
            // 用户点的「停止」也会走到这里（AbortError），不能当成请求失败去吓人
            if (state.stoppedByUser) {
                onStopped();
                return;
            }
            settled = true;
            setSendBusy(false);
            var msg = (res && res.msg) ? res.msg : '请求失败';
            appendNote(msg);
            // 会话绑定的智能体已被删除 / 停用：解除绑定，下一次发送按默认助手继续，不至于卡死在这个会话
            if (state.agentId && msg.indexOf('智能体') !== -1) {
                state.agentId = 0;
                appendNote('该会话绑定的智能体已不可用，下次发送将改用默认助手。');
            }
        });
    }

    /* ------------------------------------------------------------------ 界面骨架 */

    function togglePanel(open) {
        var wasOpen = state.open;
        state.open = !!open;
        if (panel) {
            panel.className = state.open ? 'ai-fx-panel ai-fx-open' : 'ai-fx-panel';
        }
        // 每次从「收起」变「展开」都回到最近一次会话：图标是全局入口，用户默认想接着上次往下说
        if (state.open && !wasOpen && !state.busy && !state.historyLoading) {
            loadHistory(0);
        }
    }

    function buildUi() {
        root = ce('div', '');
        root.id = 'ai-fx-root';

        var bubble = ce('div', '', 'AI');
        bubble.id = 'ai-fx-bubble';
        bubble.title = 'AI 快搭助手（可拾取页面元素）';
        bubble.onclick = function () {
            if (state.picking) { stopPick(); }
            togglePanel(!state.open);
        };

        panel = ce('div', '');
        panel.id = 'ai-fx-panel';

        var head = ce('div', 'ai-fx-head');
        head.appendChild(ce('span', 'ai-fx-title', 'AI 快搭助手'));
        var closeBtn = ce('span', 'ai-fx-close', '×');
        closeBtn.title = '关闭';
        closeBtn.onclick = function () { stopPick(); togglePanel(false); };
        head.appendChild(closeBtn);
        panel.appendChild(head);

        var bar = ce('div', 'ai-fx-bar');
        pickBtn = ce('button', 'ai-fx-btn ai-fx-btn-main', '选择页面元素');
        pickBtn.onclick = function () {
            if (state.picking) { stopPick(); } else { startPick(); }
        };
        bar.appendChild(pickBtn);
        var clearBtn = ce('button', 'ai-fx-btn', '新对话');
        clearBtn.onclick = function () { startNew(); };
        bar.appendChild(clearBtn);
        sessionSelect = document.createElement('select');
        sessionSelect.className = 'ai-fx-select';
        sessionSelect.title = '切换历史会话';
        sessionSelect.onchange = onSelectSession;
        bar.appendChild(sessionSelect);
        panel.appendChild(bar);

        pickedBox = ce('div', 'ai-fx-picked');
        panel.appendChild(pickedBox);

        logBox = ce('div', 'ai-fx-log');
        logBox.appendChild(ce('div', 'ai-fx-note', '正在加载最近一次会话…'));
        panel.appendChild(logBox);

        var inputWrap = ce('div', 'ai-fx-input');
        inputBox = document.createElement('textarea');
        inputBox.placeholder = '描述要做什么，如：把这个按钮文字改成「提交」（Ctrl+Enter 发送）';
        inputBox.onkeydown = function (e) {
            if (e.keyCode === 13 && (e.ctrlKey || e.metaKey)) { send(); }
        };
        inputWrap.appendChild(inputBox);
        sendBtn = ce('button', 'ai-fx-btn ai-fx-btn-main', '发送');
        sendBtn.onclick = function () {
            if (state.busy) {
                stopGenerating();
                return;
            }
            send();
        };
        inputWrap.appendChild(sendBtn);
        panel.appendChild(inputWrap);

        root.appendChild(panel);
        root.appendChild(bubble);
        (document.body || document.documentElement).appendChild(root);

        hintBar = ce('div', '', '点击要修改的区块（Esc 取消）');
        hintBar.id = 'ai-fx-hint';
        (document.body || document.documentElement).appendChild(hintBar);
    }

    function init() {
        if (document.getElementById('ai-fx-root')) { return; }
        injectCss();
        buildUi();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
