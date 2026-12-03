/**
 * 窄屏列表卡片化：把 layui 的表格行改造成手机上的「名片卡」。
 *
 * 为什么必须脚本参与：layui 渲染出的 td 只带 data-field（英文字段名）与 data-key，
 * 拿不到「用户名」这种中文表头，纯 CSS 无法在单元格前面写出中文标签；
 * 也无法靠 CSS 判断「哪一格适合当标题」「哪一格是勾选框或按钮」。
 *
 * 脚本只做三件事（都只写 attribute，不改 layui 的 DOM 结构）：
 * 1. 按 data-key 把 th 的中文表头写进 td 的 data-label；
 * 2. 给「既无文字也无控件」的空格打 data-empty，窄屏下整行隐掉；
 * 3. 每行挑一格当卡片标题（跳过 ID / 时间 / 操作），并标记勾选框 / 单选圈与操作按钮格。
 *
 * 约定：
 * 1. 只在窄屏（≤768px，与 public.css 的断点一致）工作，桌面端一行代码都不改；
 * 2. 分页 / 搜索 / 排序后 layui 会重绘 tbody，用 MutationObserver 重算；
 * 3. ES5 语法（var / function，无箭头函数、无模板串、无尾逗号），与后台其它脚本一致。
 */
(function () {
    if (!window.matchMedia || !window.MutationObserver || !document.querySelectorAll) {
        return;
    }

    var mq = window.matchMedia('(max-width: 768px)');
    var timer = null;

    function trim(text) {
        return (text || '').replace(/^[\s\u3000]+|[\s\u3000]+$/g, '');
    }

    /* 表头常把选项写在标题里（如「客户来源：1电话 2微信 3上门」），
       卡片上只保留冒号前的名字，值本身已经能说明选了哪个 */
    function shortLabel(text) {
        var name = trim((text || '').split('：')[0]);
        return name || trim(text);
    }

    /* 表头 key → 中文文案。th 与 td 上的 data-key 是一一对应的（形如 1-0-3） */
    function buildLabelMap(view) {
        var map = {};
        var header = view.querySelector('.layui-table-header');
        if (!header) {
            return map;
        }
        var ths = header.querySelectorAll('th[data-key]');
        for (var i = 0; i < ths.length; i++) {
            var key = ths[i].getAttribute('data-key');
            if (!key) {
                continue;
            }
            map[key] = shortLabel(ths[i].textContent);
        }
        return map;
    }

    /* 有控件（开关、图片、按钮、勾选框）算有内容，不能当空值隐掉 */
    var CONTENT_SELECTOR = 'input, select, textarea, button, img, video, .layui-btn, .layui-form-switch, .layui-form-checkbox, .layui-form-radio';

    function isEmptyCell(td) {
        if (td.querySelector(CONTENT_SELECTOR)) {
            return false;
        }
        return trim(td.textContent) === '';
    }

    function labelize(view) {
        var map = buildLabelMap(view);
        var body = view.querySelector('.layui-table-main');
        if (!body) {
            body = view.querySelector('.layui-table-body');
        }
        if (!body) {
            return;
        }
        var tds = body.querySelectorAll('td[data-key]');
        for (var i = 0; i < tds.length; i++) {
            var key = tds[i].getAttribute('data-key');
            if (!key || !map.hasOwnProperty(key)) {
                continue;
            }
            /* 已经有标签的不重复写，避免每次重绘都覆盖用户看到的内容 */
            if (tds[i].getAttribute('data-label') === null) {
                tds[i].setAttribute('data-label', map[key]);
                if (isEmptyCell(tds[i])) {
                    tds[i].setAttribute('data-empty', '1');
                }
            }
        }
    }

    /* 标题格挑选规则：跳过 ID、时间、操作，也跳过带控件或图片的格子，
       取第一个有值的普通文本格——客户列表就是「客户名称」，账号列表就是「用户名」 */
    function isTitleCandidate(td) {
        if (td.querySelector('input, select, textarea, .layui-form-switch, .layui-form-radio, img')) {
            return false;
        }
        var field = (td.getAttribute('data-field') || '').toLowerCase();
        var label = trim(td.getAttribute('data-label') || '');
        if (!label) {
            return false;
        }
        if (/(^|\.|_)id$/.test(field) || /time$/.test(field)) {
            return false;
        }
        if (/(时间|日期|操作|序号|编号|排序)/.test(label)) {
            return false;
        }
        return true;
    }

    /* 自增主键那一列手机上不占位置：只认字段名是 id / xxx_id 且表头就是「ID」的，
       业务编号（如「订单号」）不在此列，照常显示 */
    function isPrimaryId(td) {
        var field = (td.getAttribute('data-field') || '').toLowerCase();
        var label = trim(td.getAttribute('data-label') || '');
        if (!/(^|\.|_)id$/.test(field)) {
            return false;
        }
        return /^(id|编号)$/i.test(label);
    }

    /* 每次重算前先清掉上次的标记，避免分页后行被复用导致标记错位 */
    function clearMarks(tds) {
        for (var i = 0; i < tds.length; i++) {
            tds[i].removeAttribute('data-card-title');
            tds[i].removeAttribute('data-card-check');
            tds[i].removeAttribute('data-card-action');
            tds[i].removeAttribute('data-card-hide');
        }
    }

    function decorate(view) {
        var body = view.querySelector('.layui-table-main');
        if (!body) {
            body = view.querySelector('.layui-table-body');
        }
        if (!body) {
            return;
        }
        clearMarks(body.querySelectorAll('td'));

        var rows = body.querySelectorAll('tbody > tr');
        for (var r = 0; r < rows.length; r++) {
            var cells = rows[r].querySelectorAll('td');
            var gotTitle = false;
            for (var c = 0; c < cells.length; c++) {
                var td = cells[c];
                /* 勾选框与单选圈都浮到右上角：弹窗选表格（tableSelect）用的是单选 */
                if (td.querySelector('.layui-form-checkbox, .layui-form-radio')) {
                    td.setAttribute('data-card-check', '1');
                    continue;
                }
                if (td.querySelector('.layui-btn')) {
                    td.setAttribute('data-card-action', '1');
                    continue;
                }
                if (td.getAttribute('data-empty') === '1') {
                    continue;
                }
                if (isPrimaryId(td)) {
                    td.setAttribute('data-card-hide', '1');
                    continue;
                }
                if (!gotTitle && isTitleCandidate(td)) {
                    td.setAttribute('data-card-title', '1');
                    td.setAttribute('data-card-initial', trim(td.textContent).charAt(0).toUpperCase());
                    gotTitle = true;
                }
            }
        }
    }

    function run() {
        if (!mq.matches) {
            return;
        }
        var views = document.querySelectorAll('.layui-table-view');
        for (var i = 0; i < views.length; i++) {
            labelize(views[i]);
            decorate(views[i]);
        }
    }

    function schedule() {
        if (timer) {
            window.clearTimeout(timer);
        }
        timer = window.setTimeout(run, 60);
    }

    function boot() {
        run();
        var observer = new MutationObserver(schedule);
        observer.observe(document.body, { childList: true, subtree: true });
        if (mq.addEventListener) {
            mq.addEventListener('change', schedule);
        } else if (mq.addListener) {
            mq.addListener(schedule);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, false);
    } else {
        boot();
    }
})();
