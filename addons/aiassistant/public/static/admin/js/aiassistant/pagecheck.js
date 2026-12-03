/**
 * 后台页面自检（浏览器端，零服务端依赖）
 *
 * AI 快搭助手与后台页面同源，因此可以直接在管理员浏览器里新建一个隐藏 iframe
 * 打开目标页面，读它的 DOM、点它的按钮、比对样式——不需要服务器装 Node，
 * 也不需要给 Chrome 装任何东西。
 *
 * 检测三类只有「真打开过」才暴露的问题：
 *   1. 页签 / 分段按钮点击后样式崩坏（例如把基础类 layui-btn 删了，按钮掉回浏览器原生样式）；
 *   2. 静态资源 404 / 5xx（JS、CSS 路径写错时页面静默少功能）；
 *   3. 页面本身报错白屏（控制器不存在、模板不存在、SQL 报错）。
 *
 * 用法：
 *   AIPageCheck.run('/admin.php/repair.order/index.html').then(function (r) {
 *       // r.ok 为 true 表示没发现问题；r.problems 是问题清单
 *   });
 *
 * 约定：只读检查。除了「点一下页签再点回来」，不提交任何表单、不触发任何写接口。
 */
(function (window, document) {
    'use strict';

    // 这些 data-* 属性对应的按钮可能触发真实操作，一律不点
    var SKIP_ATTRS = [
        'data-confirm', 'data-url', 'data-request', 'data-auth', 'data-id', 'data-title',
        'data-target', 'data-open', 'data-none', 'data-table', 'data-field', 'data-index',
        'data-href', 'data-src'
    ];
    var SKIP_TEXT = /删除|移除|清空|重置|退出|注销|删除全部|delete|remove|logout|reset/i;
    var MAX_GROUPS = 3;
    var MAX_PER_GROUP = 8;
    var CLICK_WAIT = 450;      // 点击后等多久再读样式
    var RENDER_WAIT = 1200;    // 页面 load 后再等多久，让 RequireJS / 异步表格渲染完

    function trim(s) {
        return String(s === null || s === undefined ? '' : s).replace(/^\s+|\s+$/g, '');
    }

    function textOf(el) {
        return trim(el.textContent).replace(/\s+/g, ' ').slice(0, 24);
    }

    function delay(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function hasClass(cls, name) {
        return (' ' + cls + ' ').indexOf(' ' + name + ' ') !== -1;
    }

    function styleOf(el, prop) {
        var win = el.ownerDocument.defaultView || window;
        return win.getComputedStyle(el)[prop];
    }

    function snapshot(el) {
        return {
            cls: el.className || '',
            borderStyle: styleOf(el, 'borderTopStyle'),
            radius: styleOf(el, 'borderTopLeftRadius'),
            text: textOf(el)
        };
    }

    /** 按「第一个 data-* 属性名」把按钮分组：同一属性名下有 2 个以上才算页签组 */
    function collectGroups(doc) {
        var groups = {};
        var nodes = doc.querySelectorAll('button, a.layui-btn, .layui-btn');
        for (var i = 0; i < nodes.length; i++) {
            var el = nodes[i];
            var attrs = el.attributes || [];
            for (var j = 0; j < attrs.length; j++) {
                var name = attrs[j].name;
                if (name.indexOf('data-') !== 0 || SKIP_ATTRS.indexOf(name) !== -1) { continue; }
                if (!groups[name]) { groups[name] = []; }
                groups[name].push(el);
                break;
            }
        }
        var result = [];
        for (var key in groups) {
            if (!Object.prototype.hasOwnProperty.call(groups, key)) { continue; }
            if (groups[key].length < 2 || groups[key].length > MAX_PER_GROUP) { continue; }
            result.push({ attr: key, items: groups[key] });
        }
        return result.slice(0, MAX_GROUPS);
    }

    /** 逐个点击页签按钮，比对前后 class 与边框，点完把第一个点回去 */
    function inspectButtons(doc) {
        var problems = [];
        var groups = collectGroups(doc);
        var chain = Promise.resolve();

        groups.forEach(function (group) {
            var clicked = [];
            group.items.forEach(function (el, idx) {
                chain = chain.then(function () {
                    if (!el.isConnected) { return null; }
                    if (String(el.getAttribute('type') || '').toLowerCase() === 'submit') { return null; }
                    if (SKIP_TEXT.test(textOf(el))) { return null; }
                    var before = snapshot(el);
                    var mark = group.attr + '#' + idx;
                    el.setAttribute('data-ai-pagecheck', mark);
                    clicked.push(el);
                    try { el.click(); } catch (e) { return null; }
                    return delay(CLICK_WAIT).then(function () {
                        var again = doc.querySelector('[data-ai-pagecheck="' + mark + '"]');
                        if (!again) {
                            problems.push({
                                kind: 'button_removed',
                                selector: group.attr,
                                text: before.text,
                                detail: '点一下「' + before.text + '」后按钮从页面上消失了，可能是被 JS 重绘掉。',
                                fix: '确认这个按钮是否应该有固定位置；如果被重绘，重绘后要重新绑定事件。'
                            });
                            return null;
                        }
                        var after = snapshot(again);
                        var hadBase = hasClass(before.cls, 'layui-btn');
                        var hasBase = hasClass(after.cls, 'layui-btn');
                        if (hadBase && !hasBase) {
                            problems.push({
                                kind: 'class_lost',
                                selector: group.attr,
                                text: after.text,
                                detail: '点击「' + after.text + '」后 class 从「' + before.cls + '」变成「' + after.cls
                                    + '」，丢了基础类 layui-btn，按钮会掉回浏览器原生方角灰样式。',
                                fix: '切换选中态只加/删 layui-btn-primary，不要 removeClass("layui-btn")。'
                            });
                        } else if (before.borderStyle !== 'outset' && after.borderStyle === 'outset') {
                            problems.push({
                                kind: 'native_style',
                                selector: group.attr,
                                text: after.text,
                                detail: '点击「' + after.text + '」后按钮边框变成浏览器原生 outset 样式，layui 皮肤没生效。',
                                fix: '检查有没有删掉 layui-btn 等基础类，或切换时把整组 class 覆盖掉了。'
                            });
                        }
                        // data-xxx-panel="panel-stat" 这种：点完目标面板应该显示出来
                        var panelId = String(again.getAttribute(group.attr) || '');
                        var panel = panelId ? doc.getElementById(panelId) : null;
                        if (panel && hasClass(panel.className || '', 'layui-hide')) {
                            problems.push({
                                kind: 'panel_not_switched',
                                selector: group.attr,
                                text: after.text,
                                detail: '点击「' + after.text + '」后目标区域 #' + panelId + ' 仍然是隐藏的，页签切换没生效。',
                                fix: '检查点击事件里是否对 #' + panelId + ' 做了 removeClass("layui-hide")。'
                            });
                        }
                        return null;
                    });
                });
            });
            // 一组点完还原，避免留在别的页签
            chain = chain.then(function () {
                if (clicked.length) {
                    try { clicked[0].click(); } catch (e) { /* 忽略 */ }
                }
            });
        });

        return chain.then(function () { return problems; });
    }

    /** 静态资源 4xx/5xx：JS、CSS 路径写错时页面不报错，只是少功能 */
    function inspectResources(doc) {
        var problems = [];
        try {
            var win = doc.defaultView;
            var entries = win.performance.getEntriesByType('resource') || [];
            for (var i = 0; i < entries.length && problems.length < 6; i++) {
                var status = entries[i].responseStatus;
                if (status && status >= 400) {
                    problems.push({
                        kind: 'resource_' + status,
                        selector: '',
                        text: entries[i].name.split('/').pop(),
                        detail: '页面资源返回 ' + status + '：' + entries[i].name,
                        fix: '核对这个静态文件的路径、文件名大小写与是否已上传。'
                    });
                }
            }
        } catch (e) { /* 老浏览器没有 responseStatus，跳过 */ }
        return problems;
    }

    /** 页面本身是否报错白屏 */
    function inspectPageBody(doc) {
        var problems = [];
        var body = doc.body;
        if (!body) {
            problems.push({
                kind: 'empty_body', selector: '', text: '',
                detail: '页面没有 body，基本等于打开失败。',
                fix: '先确认这个地址能正常访问、控制器与模板都在。'
            });
            return problems;
        }
        var raw = (body.innerText || body.textContent || '');
        var flat = trim(raw).replace(/\s+/g, ' ');
        var title = '';
        try { title = String(doc.title || ''); } catch (e) { title = ''; }
        // 错误页的特征：框架异常页有「#0 [0] 堆栈 / in xxx.php line N」或中文「方法不存在」，
        // 并把页面标题一起算进来（异常页标题就是「系统发生错误」）。
        var errorPattern = /(Fatal error|Parse error|Uncaught |#0 \[\d+\]|in \S+\.php line \d+|SQLSTATE\[|方法不存在|模板文件不存在|控制器不存在|Controller not found|Call to undefined|Undefined (variable|index|constant)|页面错误|系统发生错误)/;
        if (errorPattern.test(title + ' ' + flat)) {
            problems.push({
                kind: 'page_error',
                selector: '',
                text: title,
                detail: '页面打开就是报错页：' + (title ? '『' + title + '』' : '') + flat.slice(0, 160),
                fix: '先按报错把页面修到能正常打开，再谈交互。'
            });
        } else if (flat.length < 10 && !doc.querySelector('table, form')) {
            problems.push({
                kind: 'blank_page', selector: '', text: '',
                detail: '页面几乎是空白的（可见文字不到 10 个字），可能模板没渲染出来。',
                fix: '检查视图文件是否存在、控制器 action 是否与之同名。'
            });
        }
        return problems;
    }

    /** 在顶层窗口里开一个离屏 iframe 加载页面，load 后等渲染完成 */
    function openHiddenFrame(url, timeout) {
        var host = window;
        var hostDoc = document;
        try { host = window.top; hostDoc = host.document; } catch (e) { host = window; hostDoc = document; }

        var frame = hostDoc.createElement('iframe');
        frame.setAttribute('data-ai-pagecheck-frame', '1');
        frame.style.cssText = 'position:fixed;left:-99999px;top:0;width:1366px;height:900px;border:0;';
        frame.src = url;
        (hostDoc.body || hostDoc.documentElement).appendChild(frame);

        var timer = null;
        var onload = new Promise(function (resolve) {
            frame.addEventListener('load', function () { resolve('load'); });
            timer = setTimeout(function () { resolve('timeout'); }, timeout || 15000);
        });

        return onload.then(function (state) {
            if (timer) { clearTimeout(timer); }
            return delay(RENDER_WAIT).then(function () { return { frame: frame, host: host, state: state }; });
        });
    }

    function removeFrame(frame) {
        try {
            if (frame && frame.parentNode) { frame.parentNode.removeChild(frame); }
        } catch (e) { /* 忽略 */ }
    }

    /**
     * 检查一个后台页面
     * @param {string} url   站内地址，如 /admin.php/repair.order/index.html
     * @param {object} opts  可选：{ timeout: 15000 }
     * @returns {Promise<object>}
     */
    function run(url, opts) {
        opts = opts || {};
        var started = Date.now();
        var abs = url;
        if (!/^https?:/i.test(abs)) {
            var base = '';
            try {
                var host = window.top.location;
                base = host.protocol + '//' + host.host;
            } catch (e) { base = window.location.protocol + '//' + window.location.host; }
            abs = base + (abs.charAt(0) === '/' ? abs : '/' + abs);
        }

        return openHiddenFrame(abs, opts.timeout).then(function (opened) {
            var frame = opened.frame;
            var finish = function (payload) {
                removeFrame(frame);
                payload.url = abs;
                payload.elapsed = Date.now() - started;
                payload.ok = !payload.problems.length;
                return payload;
            };

            var doc;
            var win;
            try {
                doc = frame.contentDocument;
                win = frame.contentWindow;
            } catch (e) {
                return finish({ problems: [{
                    kind: 'cross_origin', selector: '', text: '',
                    detail: '打不开页面内容（跨域被拦截）。请确认后台与助手在同一域名下。',
                    fix: '把助手页面与目标页面放在同一域名，或改用人工验收。'
                }] });
            }
            if (!doc || !win) {
                return finish({ problems: [{
                    kind: 'no_document', selector: '', text: '',
                    detail: 'iframe 没有拿到 document，可能被浏览器策略拦截。',
                    fix: '换一个入口地址再试，或人工打开确认。'
                }] });
            }

            var href = '';
            try { href = String(win.location.href || ''); } catch (e) { href = ''; }
            var problems = [];
            if (opened.state === 'timeout') {
                problems.push({
                    kind: 'load_timeout', selector: '', text: '',
                    detail: '页面 15 秒内没加载完，可能卡在某个接口或脚本上。',
                    fix: '先人工打开看是不是很慢，再查接口耗时。'
                });
            }
            // 被踢回登录页：说明当前登录态没带过去
            if (/\/login\b|\/login\.html|\/login\?/i.test(href) && !/\/login\b/i.test(abs)) {
                problems.push({
                    kind: 'need_login', selector: '', text: '',
                    detail: '打开后被跳到了登录页，当前账号可能已退出或没有该页面权限。',
                    fix: '先确认账号仍有访问权限；权限不足时页面本身不会报错，只会跳登录。'
                });
            }

            problems = problems.concat(inspectPageBody(doc)).concat(inspectResources(doc));

            return inspectButtons(doc).then(function (buttonProblems) {
                var title = '';
                try { title = String(doc.title || ''); } catch (e) { title = ''; }
                return finish({ title: title, problems: problems.concat(buttonProblems) });
            });
        }).catch(function (err) {
            return {
                ok: false, url: abs, elapsed: Date.now() - started,
                problems: [{
                    kind: 'exception', selector: '', text: '',
                    detail: '自检本身出错：' + (err && err.message ? err.message : String(err)),
                    fix: '请人工打开该页面确认。'
                }]
            };
        });
    }

    /** 把结果压成一句给模型看的话 */
    function toMessage(result) {
        if (!result || !result.problems || !result.problems.length) {
            return '页面自检通过：' + (result && result.url ? result.url : '') + ' 打开正常，页签点击无样式问题。';
        }
        var lines = ['页面自检发现 ' + result.problems.length + ' 个问题（' + (result.url || '') + '）：'];
        for (var i = 0; i < result.problems.length; i++) {
            var p = result.problems[i];
            lines.push((i + 1) + '. ' + (p.text ? '「' + p.text + '」' : '') + p.detail + (p.fix ? ' 改法：' + p.fix : ''));
        }
        return lines.join('\n');
    }

    window.AIPageCheck = {
        run: run,
        toMessage: toMessage
    };
})(window, document);