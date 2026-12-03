/**
 * 旧版 IE 内核提示条
 *
 * 背景：后台依赖 layui-v2.9 渲染，该文件内含 ES6 语法（箭头函数等），
 *       IE 内核（含 IE11）在解析阶段即报错，页面必然白屏且没有任何提示，
 *       用户只会反馈“后台打不开”，增加售后成本。
 *
 * 作用：检测到 IE 内核时插入一条固定提示，引导改用 Chrome / Edge
 *       或国产浏览器的“极速模式”。不涉及任何其它逻辑。
 *
 * 兼容：全部使用 ES5 写法（document.documentMode 只在 IE8~11 存在）。
 */
(function () {
    if (!document.documentMode) {
        return;
    }

    function show() {
        var bar = document.createElement('div');
        bar.setAttribute('style', [
            'position:fixed', 'left:0', 'right:0', 'top:0', 'z-index:2147483647',
            'padding:12px 16px', 'background:#fff4e5', 'border-bottom:1px solid #ffd8a8',
            'color:#8a4b00', 'text-align:center',
            'font:14px/22px "Microsoft YaHei", Arial, sans-serif'
        ].join(';'));
        bar.appendChild(document.createTextNode('当前使用的是 IE 内核浏览器，后台无法正常显示。请改用 Chrome、Edge 或国产浏览器的“极速模式”打开。'));
        (document.body || document.documentElement).appendChild(bar);
    }

    if (document.body) {
        show();
    } else if (document.addEventListener) {
        document.addEventListener('DOMContentLoaded', show, false);
    } else {
        window.attachEvent('onload', show);
    }
})();
