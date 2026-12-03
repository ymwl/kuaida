/**
 * fhx-ui - 前台渲染内核（框架层，与后台 easy-admin.js 的 ea.listen() 机制同构）
 *
 * 三要素（与后台完全一致）：
 *   1. 页面统一挂载本脚本一行；
 *   2. 控件按声明式属性书写（属性名与后台保持一致，后台会用的写法前台直接复用）；
 *   3. 调用 fhx.listen() 后自动扫描 DOM，并按需异步加载第三方库完成渲染。
 *
 * 声明式属性表（与后台 easy-admin 同名同义）：
 *   [data-date]                  日期/时间选择（laydate）
 *       data-date="yyyy-MM-dd"                          格式
 *       data-date-type="date|datetime|year|month|time"  类型，缺省 datetime
 *       data-date-range="-"                             范围选择（false 关闭）
 *       data-date-min="..."                             最小可选值
 *   [data-toggle="select"]       下拉选择组件化（xm-select，原生 select 重建为触屏友好组件）
 *       data-search="0"                                 关闭搜索框
 *   [data-toggle="rate"]         评分组件（layui rate，选项全部走 lay-options）
 *       lay-options="{length:5, text:false, half:false, theme:'#FFB800'}"
 *   [data-toggle="city-picker"]  省市区三级联动（citypicker，同后台属性）
 *       data-level="district"                           联动级别（缺省 district）
 *       data-simple="0"                                 关闭简洁模式
 *   [data-upload]                文件上传（webuploader 本体，声明属性与后台 easy-admin 上传完全同构）
 *       data-upload-url="..."                           接收端点，必填
 *       data-upload-exts="jpg,png"                      后缀白名单（无点逗号表），缺省 FHX_CONFIG.upload_exts
 *       data-upload-number="one|more"                   单值覆盖 / 多值追加，缺省 one
 *       data-upload-sign="|"                            多值分隔符，缺省 |
 *       data-upload-icon="file"                         预览空图标名（upload-icons/{icon}.png）
 *       data-upload-size="10"                           单文件大小上限（MB），缺省 FHX_CONFIG.upload_max_size_mb
 *       data-upload-field="..."                         POST field 参数（插件字段级校验用），缺省同 data-upload
 *       data-upload-type="..."                          可选 POST type 参数（对接后台 Ajax::upload 的 type 校验时配置）
 *       data-upload-check-url / data-upload-merge-url   秒传/断点与合并端点（两者同时声明才启用分片协议）
 *
 * 依赖库按需加载：前缀跟随本文件实际部署路径自动推导（/static/fhx/ → /static/plugs/），
 * 可用脚本 data-libs 属性或 window.FHX_CONFIG.libs 覆盖；上传控件按需加载 webuploader 完整版
 * （plugs/webupload/uploader/webuploader.min.js，含 md5；加载前保证 window.jQuery 就绪，缺省自动
 * 加载 jquery-3.4.1），直接使用其本体而非 layWebupload 封装层（规避后者的全局钩子与模块级
 * 共享变量在多实例下互相覆盖的问题）。
 *
 * FHX_CONFIG 可选项：libs / lang / base / upload_exts（后缀缺省表）/ upload_max_size_mb（大小上限缺省值）/
 * upload_num_limit（队列上限）/ upload_chunk_size（分片阈值，缺省 2MB）/ upload_icon_base（预览图标目录）/
 * notify（提示出口函数，缺省控制台警告）。
 *
 * 兼容性说明（保守写法，为"仅替换 layui 版本"预留）：
 *   - 本文件不使用 Promise / 箭头函数 / let·const / 数组 ES5 方法（forEach 等）/ classList /
 *     String.trim / URLSearchParams 等 ES5+ 运行期 API；事件与加载均带旧 IE 兜底；
 *   - 语法层用 .tmp_verify/es5check.js（JScript 5.8，IE8 同代引擎）验证，必须 0 FAIL；
 *   - 渲染栈的浏览器兼容下限由 layui 版本决定（官方 2.9.x 兼容 IE8，2.10+ 最低 IE9+），
 *     届时仅需替换 public/static/plugs/layui-v2.9/ 下的发行文件即可，无需改本文件。
 *
 * 对外 API：
 *   fhx.listen(root?)  扫描并渲染（回调式，顺序 select → date → rate → citypicker → uploads）
 *   fhx.reload(root?)  listen 别名（语义化：动态插入 DOM 后重新扫描）
 *   fhx.value(el)      统一读取控件值（select 优先取组件值，rate 取回写值，其余取原生 value）
 *   fhx.version        内核版本
 *
 * 适用范围：所有前台页面（app 模块、插件 H5 页、嵌入脚本），不依赖插件框架，任何模块可平等引用。
 */
(function (window, document) {
    'use strict';

    var VERSION = '1.2.0';

    /* ================= 配置与基础路径 ================= */

    var CFG = window.FHX_CONFIG || {};

    // 定位自身脚本标签（异步加载时 currentScript 可能为空，按 src 反查兜底）
    var selfScript = document.currentScript || (function () {
        var scripts = document.getElementsByTagName('script');
        for (var i = scripts.length - 1; i >= 0; i--) {
            if (/fhx-ui(\.min)?\.js(\?.*)?$/.test(scripts[i].src || '')) { return scripts[i]; }
        }
        return null;
    })();

    var BASE = CFG.base || (selfScript && selfScript.src ? selfScript.src.replace(/[^\/]+$/, '') : (((window.CONFIG && window.CONFIG.MY_PUBLIC) || '') + '/static/fhx/'));
    var LIB = CFG.libs
        || (selfScript && selfScript.getAttribute ? (selfScript.getAttribute('data-libs') || '') : '')
        || (/\/fhx\/$/.test(BASE) ? BASE.replace(/\/fhx\/$/, '/plugs/') : BASE);
    var LANG = CFG.lang || 'cn';

    // 公共资源前缀：上传文件以 /upload/... 相对路径返回，web 根是否指向 public 决定是否需补前缀。
    // 优先取页面注入的 CONFIG.MY_PUBLIC，缺失时从本脚本部署路径（.../static/fhx/）反推。
    var PUBLIC_ORIGIN = (function () {
        var m = /^(.*?)\/static\/fhx\/$/.exec(BASE);
        return m ? m[1] : '';
    })();
    function assetUrl(path) {
        path = String(path == null ? '' : path);
        if (path === '' || path.charAt(0) !== '/' || path.indexOf('//') === 0) { return path; }
        return ((window.CONFIG && window.CONFIG.MY_PUBLIC) || PUBLIC_ORIGIN || '') + path;
    }

    function warn(msg) {
        if (window.console && window.console.warn) { window.console.warn('[fhx-ui] ' + msg); }
    }

    /* ================= 基础工具（ES3 保守写法，勿引入 ES5+ 语法/API） ================= */

    function each(list, fn) {
        for (var i = 0; i < list.length; i++) { fn(list[i], i); }
    }

    function scan(root, selector) {
        var nodes = (root || document).querySelectorAll(selector);
        var list = [];
        for (var i = 0; i < nodes.length; i++) {
            if (!isMarked(nodes[i])) { list.push(nodes[i]); }
        }
        return list;
    }
    function mark(el) { el.setAttribute('data-fhx-on', '1'); }
    function isMarked(el) { return el.getAttribute('data-fhx-on') === '1'; }

    function onReady(fn) {
        if (document.readyState === 'loading') {
            if (document.addEventListener) {
                document.addEventListener('DOMContentLoaded', fn, false);
            } else if (window.attachEvent) {
                window.attachEvent('onload', fn); // 旧 IE：无 DOMContentLoaded，退到 onload
            }
        } else {
            fn();
        }
    }

    /* ================= 资源按需加载（回调式；同 URL 只加载一次；失败清缓存可重试） ================= */

    var assets = {}; // url -> { state: 'load'|'done', ok: bool, queue: [fn] }

    function loadAsset(url, isStyle, cb) {
        var rec = assets[url];
        if (rec) {
            if (rec.state === 'done') { cb(rec.ok); } else { rec.queue.push(cb); }
            return;
        }
        rec = assets[url] = { state: 'load', ok: false, queue: [cb] };

        var el;
        if (isStyle) {
            el = document.createElement('link');
            el.rel = 'stylesheet';
            el.href = url;
        } else {
            el = document.createElement('script');
            el.src = url;
        }

        var settle = function (ok) {
            if (rec.state !== 'load') { return; }
            rec.state = 'done';
            rec.ok = ok;
            var q = rec.queue;
            rec.queue = [];
            if (!ok) { delete assets[url]; } // 失败清缓存：reload 可重试
            each(q, function (fn) { fn(ok); });
        };
        el.onload = function () { settle(true); };
        el.onerror = function () { settle(false); };
        el.onreadystatechange = function () { // 旧 IE：脚本/样式无可靠 onload，按 readyState 兜底
            if (el.readyState === 'loaded' || el.readyState === 'complete') { settle(true); }
        };
        // 个别环境不派发任何加载事件时按成功放行（后续均有存在性校验/降级，不会误判）
        setTimeout(function () { settle(true); }, 12000);

        (document.head || document.getElementsByTagName('head')[0] || document.documentElement).appendChild(el);
    }

    /* ================= 第三方库惰性加载（回调式） ================= */

    function ensureLayui(cb) {
        if (window.layui && window.layui.use) { cb(true); return; }
        loadAsset(LIB + 'layui-v2.9/css/layui.css', true, function () { // 样式失败不阻塞脚本（控件样式降级但可用）
            loadAsset(LIB + 'layui-v2.9/layui.min.js', false, function (ok) {
                cb(!!ok && !!window.layui && !!window.layui.use);
            });
        });
    }

    function ensureXmSelect(cb) {
        if (window.xmSelect) { cb(window.xmSelect); return; }
        loadAsset(LIB + 'xm-select/xm-select.min.js', false, function (ok) {
            if (window.xmSelect) { cb(window.xmSelect); return; }
            if (!ok) { cb(null); return; }
            // 页面已加载 layui 时脚本走 layui.define 分支注册模块，从模块系统取回
            if (window.layui && window.layui.use) {
                window.layui.use('xmSelect', function (mod) { cb(mod || null); });
            } else {
                cb(null);
            }
        });
    }

    function ensureJquery(cb) {
        // 优先复用 layui 内置 jQuery（官方 1.12.x，兼容旧浏览器）；页面无 layui 时才单独加载
        if (window.layui && window.layui.jquery) { cb(window.layui.jquery); return; }
        if (window.jQuery) { cb(window.jQuery); return; }
        loadAsset(LIB + 'jquery-3.4.1/jquery-3.4.1.min.js', false, function (ok) {
            cb(ok && window.jQuery ? window.jQuery : null);
        });
    }

    function ensureCityPicker(cb) {
        ensureJquery(function (jq) {
            if (!jq) { cb(false); return; }
            // citypicker 为 layui 模块（layui.define(['jquery'], ...)）：
            // 页面无 layui 时用垫片桥接（与框架内既有 H5 方案一致），有 layui 时走其模块系统
            if (!window.layui || !window.layui.define) {
                window.layui = {
                    jquery: jq,
                    define: function (deps, factory) { factory(function () {}); }
                };
            }
            loadAsset(LIB + 'city-picker/citypicker.min.js', false, function (ok) { cb(!!ok); });
        });
    }

    /* ================= 控件：下拉（xm-select，原生 select 重建） ================= */

    function renderSelects(root, done) {
        var els = scan(root, '[data-toggle="select"]');
        if (!els.length) { done(); return; }

        ensureXmSelect(function (xm) {
            if (!xm || typeof xm.render !== 'function') {
                warn('下拉组件加载失败，保留原生下拉');
                done();
                return;
            }
            each(els, function (el) {
                if (el.tagName === 'SELECT') { enhanceSelect(el, xm); }
            });
            done();
        });
    }

    function enhanceSelect(select, xm) {
        if (!select.parentNode) { return; }
        var multiple = !!select.multiple;
        var data = [];
        var tips = '';
        for (var i = 0; i < select.options.length; i++) {
            var op = select.options[i];
            if (op.value === '') { if (!tips) { tips = op.text; } continue; }
            data.push({ name: op.text, value: op.value, selected: op.selected });
        }

        // 原生 select 隐藏，容器插在其后承载组件 UI（页面可经 nextSibling 定位到容器做错误标红）
        var holder = document.createElement('div');
        holder.className = 'fhx-select';
        select.parentNode.insertBefore(holder, select.nextSibling);
        select.style.display = 'none';

        var inst;
        try {
            inst = xm.render({
                el: holder,
                data: data,
                radio: !multiple,
                filterable: select.getAttribute('data-search') !== '0',
                tips: tips || '请选择',
                on: function (info) { syncSelect(select, (info && info.arr) || []); }
            });
        } catch (e) {
            // 渲染异常回滚：恢复原生下拉
            select.style.display = '';
            if (holder.parentNode) { holder.parentNode.removeChild(holder); }
            warn('下拉组件渲染失败，已回退原生下拉：' + (e.message || e));
            return;
        }

        select._fhxSelect = inst;
        mark(select);
    }

    // 组件选中状态同步回原生 select，保证页面原有取值逻辑（含原生表单序列化）不受影响
    function syncSelect(select, arr) {
        var values = [];
        each(arr, function (it) {
            var v = (it && typeof it === 'object') ? it.value : it;
            values.push(v === undefined || v === null ? '' : String(v));
        });
        for (var i = 0; i < select.options.length; i++) {
            var op = select.options[i];
            var hit = false;
            for (var j = 0; j < values.length; j++) {
                if (values[j] === op.value) { hit = true; break; }
            }
            op.selected = hit;
        }
    }

    /* ================= 控件：日期时间（laydate，对齐后台 admin.api.date() 选项语义） ================= */

    function renderDates(root, done) {
        var els = scan(root, '[data-date]');
        if (!els.length) { done(); return; }

        var settled = false;
        var finish = function () { if (!settled) { settled = true; done(); } };
        // 兜底：模块加载异常时 layui.use 回调可能不触发，超时降级，避免阻塞后续控件渲染
        setTimeout(function () { degradeDates(els); finish(); }, 8000);

        ensureLayui(function (ok) {
            if (!ok) {
                degradeDates(els);
                warn('日期组件加载失败，已降级为手工输入');
                finish();
                return;
            }
            window.layui.use('laydate', function () {
                var laydate = window.layui.laydate;
                if (laydate) {
                    each(els, function (el) { renderOneDate(el, laydate); });
                }
                finish();
            });
        });
    }

    function renderOneDate(el, laydate) {
        if (isMarked(el)) { return; }
        var opts = {
            elem: el,
            type: el.getAttribute('data-date-type') || 'datetime',
            trigger: 'click',
            lang: LANG === 'en-us' ? 'en' : 'cn'
        };
        var format = el.getAttribute('data-date');
        if (format) { opts.format = format; }
        var range = el.getAttribute('data-date-range');
        if (range !== null) {
            if (range === '') { range = '-'; }
            if (range === 'false') { range = false; }
            opts.range = range;
        }
        var min = el.getAttribute('data-date-min');
        if (min) { opts.min = min; }
        laydate.render(opts);
        mark(el);
    }

    // 降级：放开只读并提示格式，允许手工输入（已渲染的元素不受影响）
    function degradeDates(els) {
        each(els, function (el) {
            if (isMarked(el)) { return; }
            el.removeAttribute('readonly');
            var type = el.getAttribute('data-date-type');
            if (type === 'date') { el.placeholder = '请输入日期，如 2026-09-30'; }
            else if (type === 'month') { el.placeholder = '请输入月份，如 2026-09'; }
            else if (type === 'year') { el.placeholder = '请输入年份，如 2026'; }
            else if (type === 'time') { el.placeholder = '请输入时间，如 15:30'; }
            else { el.placeholder = '请输入日期时间，如 2026-09-30 15:30'; }
        });
    }

    /* ================= 控件：评分（rate，layui 模块，选项全部走 lay-options） ================= */

    function renderRates(root, done) {
        var els = scan(root, '[data-toggle="rate"]');
        if (!els.length) { done(); return; }

        var settled = false;
        var finish = function () { if (!settled) { settled = true; done(); } };
        // 兜底：模块回调异常时按降级放行
        setTimeout(function () { degradeRates(els); finish(); }, 8000);

        ensureLayui(function (ok) {
            if (!ok) {
                degradeRates(els);
                warn('评分组件加载失败，已降级为数字输入');
                finish();
                return;
            }
            window.layui.use('rate', function () {
                var rate = window.layui.rate;
                if (rate) {
                    each(els, function (el) { renderOneRate(el, rate); });
                } else {
                    degradeRates(els);
                    warn('评分模块不可用，已降级为数字输入');
                }
                finish();
            });
        });
    }

    function renderOneRate(el, rate) {
        if (isMarked(el)) { return; }
        var opts = { elem: el };
        // 值载体：同容器内的隐藏输入（后台表单序列化取值）；前台无隐藏输入时值回写 data-value 供采集
        var name = el.getAttribute('data-field');
        var input = (name && el.parentNode)
            ? el.parentNode.querySelector('input[type="hidden"][name="' + name + '"]')
            : null;
        if (input) { opts.value = parseFloat(input.value) || 0; }
        opts.choose = function (value) {
            el.setAttribute('data-value', value);
            if (input) { input.value = value; }
        };
        try {
            rate.render(opts);
            mark(el);
        } catch (e) {
            degradeRates([el]);
            warn('评分组件渲染失败，已降级为数字输入：' + (e.message || e));
        }
    }

    // 降级：替换为原生数字输入，保留 data-toggle 等声明属性，页面原有取值/校验逻辑不变
    function degradeRates(els) {
        each(els, function (el) {
            if (isMarked(el) || el.tagName === 'INPUT') { return; }
            var max = 5;
            var m = /(?:length|"length")\s*:\s*(\d+)/.exec(el.getAttribute('lay-options') || '');
            if (m) { max = parseInt(m[1], 10) || 5; }
            var input = document.createElement('input');
            input.type = 'number';
            input.className = 'fc-input';
            input.min = '1';
            input.max = String(max);
            input.placeholder = '请输入 1-' + max + ' 的评分';
            input.setAttribute('data-toggle', 'rate');
            if (el.getAttribute('data-field') !== null) { input.setAttribute('data-field', el.getAttribute('data-field')); }
            if (el.getAttribute('data-required') !== null) { input.setAttribute('data-required', el.getAttribute('data-required')); }
            if (el.parentNode) { el.parentNode.replaceChild(input, el); }
            mark(el);
            mark(input);
        });
    }

    /* ================= 控件：省市区（citypicker，对齐后台 admin.api.cityPicker()） ================= */

    function renderCityPicker(root, done) {
        var els = scan(root, '[data-toggle="city-picker"]');
        if (!els.length) { done(); return; }

        ensureCityPicker(function (ok) {
            if (!ok) {
                each(els, function (el) { degradeDistrict(el); });
                warn('省市区组件加载失败，已降级为手工输入');
                done();
                return;
            }
            var jq = (window.layui && window.layui.jquery) || window.jQuery;
            each(els, function (el) {
                var $el = jq(el);
                if (typeof $el.citypicker !== 'function') {
                    degradeDistrict(el);
                    return;
                }
                $el.citypicker({
                    level: el.getAttribute('data-level') || 'district',
                    simple: el.getAttribute('data-simple') !== '0'
                });
                mark(el);
            });
            done();
        });
    }

    // 降级：放开只读，允许手填「省/市/区」
    function degradeDistrict(el) {
        if (isMarked(el)) { return; }
        el.removeAttribute('readonly');
        el.placeholder = '请输入省/市/区';
    }

    /* ================= 控件：文件上传（[data-upload]，声明属性与后台 easy-admin 完全同构） ================= */

    // 实现要点（对齐后台 easy-admin.js 的 upload 渲染，规避 layWebupload 的两个历史坑）：
    //   - 直接按需加载 webuploader 完整版本体（含 md5），每元素独立 create 实例，事件与选项全部实例级；
    //   - 分片/秒传/断点走一次性注册的协议组件（回调只读 this.options.fhxUpload 取各自上下文，
    //     无模块级共享状态），不使用 layWebupload 的闭包 that + 固定全局 DOM id 写法；
    //   - 小文件（≤ 分片阈值）不追加 zone 参数，后端按直传分支入库；分片文件才计算 md5 并询问秒传/断点。

    var uploadProto = { registered: false, md5: null }; // 协议组件注册标志与复用的 md5 计算器
    var uploadDeleteBound = false;                      // 预览删除的全局委托是否已绑定

    // 统一提示出口：页面可注入 FHX_CONFIG.notify 接自己的 toast，缺省走控制台警告
    function notify(msg) {
        if (typeof CFG.notify === 'function') {
            try { CFG.notify(msg); return; } catch (e) {}
        }
        warn(msg);
    }

    // 预览图标目录：缺省按本文件部署路径推导到静态资源层（/static/fhx/ → /static/admin/images/upload-icons/）
    function iconBase() {
        return CFG.upload_icon_base || LIB.replace(/\/plugs\/$/, '/admin/images/upload-icons/');
    }

    // 分片判定：与 webuploader 的 ceil(size/chunkSize) 分块逻辑严格一致（≤ 阈值为单块直传）
    function isChunkFile(up, file) {
        return !!(up.chunk && file && file.size > up.chunkSize);
    }

    // 响应 URL 归一：兼容 {code:1,data:{url}}（后台统一格式）与 {code:1,url}（formcollect 现状）
    function respUrl(res) {
        if (!res || !(res.code === 1 || res.code === '1')) { return ''; }
        if (res.data && res.data.url) { return String(res.data.url); }
        return res.url ? String(res.url) : '';
    }

    // 轻量表单 POST（x-www-form-urlencoded，ES3 写法，不依赖 jQuery.ajax）
    function postForm(url, data, onOk, onFail) {
        var xhr = new window.XMLHttpRequest();
        var body = [];
        var k;
        for (k in data) {
            if (Object.prototype.hasOwnProperty.call(data, k)) {
                body.push(encodeURIComponent(k) + '=' + encodeURIComponent(
                    data[k] === undefined || data[k] === null ? '' : data[k]
                ));
            }
        }
        var settled = false;
        var fail = function () { if (!settled) { settled = true; if (onFail) { onFail(); } } };
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4 || settled) { return; }
            settled = true;
            var res = null;
            try { res = window.JSON ? window.JSON.parse(xhr.responseText) : null; } catch (e) { res = null; }
            if (xhr.status === 200 && res) { if (onOk) { onOk(res); } }
            else { fail(); }
        };
        xhr.onerror = fail;
        try {
            xhr.open('POST', url, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send(body.join('&'));
        } catch (e) { fail(); }
    }

    // webuploader 客户端错误码文案（对齐 layWebupload 的 Q_*/F_* 处理）
    function uploadErrorText(code) {
        switch (code) {
            case 'Q_EXCEED_NUM_LIMIT': return '超过允许上传的文件数量';
            case 'Q_TYPE_DENIED': return '不允许上传此类文件';
            case 'Q_EXCEED_SIZE_LIMIT': return '文件总大小超出限制';
            case 'F_EXCEED_SIZE': return '文件大小超出限制';
            case 'F_DUPLICATE': return '文件重复添加';
            default: return '上传出错（' + code + '）';
        }
    }

    // 后缀表（无点逗号表）→ input accept 展示串（带点；文件校验按 extensions 执行）
    function buildMimeTypes(exts) {
        var ts = String(exts).split(',');
        var out = [];
        for (var i = 0; i < ts.length; i++) {
            if (ts[i] !== '') { out.push('.' + ts[i]); }
        }
        return out.join(',');
    }

    // 原生事件触发（隐藏 input 回写后通知页面监听；兼容旧 IE）
    function fireInput(el) {
        try {
            if (document.createEvent) {
                var ev = document.createEvent('HTMLEvents');
                ev.initEvent('input', true, true);
                el.dispatchEvent(ev);
                var ev2 = document.createEvent('HTMLEvents');
                ev2.initEvent('change', true, true);
                el.dispatchEvent(ev2);
            } else if (el.fireEvent) {
                el.fireEvent('onchange');
            }
        } catch (e) {}
    }

    // 多事件名绑定（addEventListener/attachEvent 双通道）
    function onDomEvent(el, names, fn) {
        var i;
        if (!el) { return; }
        if (el.addEventListener) {
            for (i = 0; i < names.length; i++) { el.addEventListener(names[i], fn, false); }
        } else if (el.attachEvent) {
            for (i = 0; i < names.length; i++) { el.attachEvent('on' + names[i], fn); }
        }
    }

    // 元素状态类切换（上传中/失败/降级用，供页面 CSS 呈现）
    function setClass(el, name, on) {
        var cls = ' ' + (el.className || '') + ' ';
        var has = cls.indexOf(' ' + name + ' ') >= 0;
        if (on && !has) {
            el.className = (el.className ? el.className + ' ' : '') + name;
        } else if (!on && has) {
            el.className = cls.split(' ' + name + ' ').join(' ').replace(/^\s+|\s+$/g, '');
        }
    }

    // 预览列表渲染（预览图 + 删除按钮，结构对齐后台 easy-admin 的 data-upload 值契约）
    function renderList(ctrl) {
        if (!ctrl.input) { return; }
        var old = document.getElementById('fhx-upload-' + ctrl.name);
        if (old && old.parentNode) { old.parentNode.removeChild(old); }
        var val = ctrl.input.value || '';
        if (val === '') { return; }

        var holder = ctrl.input.parentNode || ctrl.input;
        var ul = document.createElement('ul');
        ul.id = 'fhx-upload-' + ctrl.name;
        ul.className = 'fhx-upload-show';
        ul.setAttribute('data-upload-input', ctrl.name);
        ul.setAttribute('data-upload-sign', ctrl.sign);

        var values = val.split(ctrl.sign);
        for (var i = 0; i < values.length; i++) {
            if (values[i] === '') { continue; }
            var li = document.createElement('li');
            li.setAttribute('data-upload-value', values[i]);
            var img = document.createElement('img');
            img.alt = '';
            img.setAttribute('draggable', 'false');
            img.onerror = (function (icon) {
                return function () { this.src = iconBase() + icon + '.png'; this.onerror = null; };
            })(ctrl.icon);
            img.src = assetUrl(values[i]);
            li.appendChild(img);
            var del = document.createElement('small');
            del.className = 'fhx-upload-del';
            del.setAttribute('data-upload-delete', ctrl.name);
            del.setAttribute('data-upload-url', values[i]);
            del.setAttribute('data-upload-sign', ctrl.sign);
            del.innerHTML = '&times;';
            li.appendChild(del);
            ul.appendChild(li);
        }
        if (holder.parentNode) { holder.parentNode.insertBefore(ul, holder.nextSibling); }
        else { holder.appendChild(ul); }
    }

    // 值回写（对齐后台：one 覆盖 / 其他按 sign 追加），写完重建预览并触发 input/change
    function ctrlWrite(ctrl, url) {
        if (!ctrl || !ctrl.input || !url) { return; }
        var val = String(url);
        if (ctrl.number !== 'one') {
            var old = ctrl.input.value || '';
            if (old !== '') { val = old + ctrl.sign + val; }
        }
        ctrl.input.value = val;
        renderList(ctrl);
        fireInput(ctrl.input);
    }

    // 跳过文件（秒传命中：置 COMPLETE 并中止剩余分块）
    function ctrlSkip(ctrl, file) {
        if (!ctrl || !ctrl.uploader) { return; }
        try { ctrl.uploader.skipFile(file); } catch (e) {}
    }

    // 预览删除：全局委托一次（对齐后台的 data-upload-delete 契约；删除后按剩余 li 重建 input 值）
    function ensureUploadDelete() {
        if (uploadDeleteBound) { return; }
        uploadDeleteBound = true;
        var handler = function (e) {
            var node = e.target || e.srcElement;
            var btn = null;
            while (node && node !== document) {
                if (node.getAttribute && node.getAttribute('data-upload-delete') !== null) { btn = node; break; }
                node = node.parentNode;
            }
            if (!btn) { return; }
            if (e.preventDefault) { e.preventDefault(); } else { e.returnValue = false; }
            var name = btn.getAttribute('data-upload-delete');
            var input = document.querySelector("input[name='" + name + "']");
            var li = btn.parentNode;
            var ul = li && li.parentNode;
            if (!input || !li || !ul) { return; }
            ul.removeChild(li);
            var sign = ul.getAttribute('data-upload-sign') || '|';
            var values = [];
            var items = ul.getElementsByTagName('li');
            for (var i = 0; i < items.length; i++) {
                var v = items[i].getAttribute('data-upload-value');
                if (v !== null && v !== undefined) { values.push(v); }
            }
            input.value = values.join(sign);
            if (values.length === 0 && ul.parentNode) { ul.parentNode.removeChild(ul); }
            fireInput(input);
        };
        onDomEvent(document, ['click'], handler);
    }

    // 按需加载 webuploader 完整版（UMD globals 分支挂 window.WebUploader，与后台 RequireJS 引用同一份构建）
    function ensureWebUploader(cb) {
        if (window.WebUploader && typeof window.WebUploader.create === 'function') { cb(window.WebUploader); return; }

        var loadLib = function () {
            // 样式加载失败不阻塞（按钮样式降级但可用），与 ensureLayui 的容错策略一致
            loadAsset(LIB + 'webupload/uploader/webuploader.css', true, function () {
                loadAsset(LIB + 'webupload/uploader/webuploader.min.js', false, function (ok) {
                    cb(ok && window.WebUploader && typeof window.WebUploader.create === 'function' ? window.WebUploader : null);
                });
            });
        };

        // webuploader 的 globals 分支硬依赖 window.jQuery / window.Zepto（内部 dollar 解析链会先清空
        // window.__dollar，layui 内置 jQuery 又只挂在 layui 命名空间下，均不可依赖），
        // 故显式保证 window.jQuery 就绪后再加载：页面已有就复用，否则单独加载 jquery-3.4.1（加载即挂全局）
        if (window.jQuery || window.Zepto) { loadLib(); return; }
        loadAsset(LIB + 'jquery-3.4.1/jquery-3.4.1.min.js', false, function (ok) {
            if (!ok || !window.jQuery) { cb(null); return; }
            loadLib();
        });
    }

    // 一次性注册分片协议组件（所有 fhx-ui 上传实例共用；回调只读 this.options.fhxUpload，无共享状态）
    function ensureUploadProtocol(WU) {
        if (uploadProto.registered) { return; }
        uploadProto.registered = true;
        uploadProto.md5 = new WU.Uploader(); // 仅用于 md5File 计算，不参与上传

        WU.Uploader.register({
            name: 'fhxUploadProtocol',
            'before-send-file': 'onBeforeSendFile',
            'before-send': 'onBeforeSend',
            'after-send-file': 'onAfterSendFile'
        }, {
            // 时间点1：文件发送前计算 md5，并询问后台是否已存在（秒传命中则跳过发送直接回写）
            onBeforeSendFile: function (file) {
                var up = this.options && this.options.fhxUpload;
                if (!up || !isChunkFile(up, file)) { return; }
                var def = WU.Deferred();
                uploadProto.md5.md5File(file).then(function (val) {
                    file.fileMd5 = val;
                    postForm(up.checkUrl, {
                        checkType: 1,
                        contentType: file.type || '',
                        ext: file.ext || '',
                        zoneTotalMd5: val
                    }, function (res) {
                        if (res && res.exist) {
                            // 秒传：标记后跳过发送按成功回写（after-send/uploadSuccess 依标记跳过，避免重复处理）
                            file.fhxInstant = true;
                            ctrlWrite(up.ctrl, res.data && res.data.url ? res.data.url : res.url);
                            ctrlSkip(up.ctrl, file);
                        }
                        def.resolve();
                    }, function () { def.resolve(); }); // 校验接口异常不阻断上传，照常发送
                });
                return def.promise();
            },
            // 时间点2：分块发送前询问该块是否已存在（断点续传，已存在则跳过该块）
            onBeforeSend: function (block) {
                var up = this.options && this.options.fhxUpload;
                if (!up || !up.chunk || !block || !(block.chunks > 1)) { return; }
                var def = WU.Deferred();
                uploadProto.md5.md5File(block.file, block.start, block.end).then(function (val) {
                    block.zoneMd5 = val;
                    postForm(up.checkUrl, {
                        checkType: 2,
                        zoneTotalMd5: block.file.fileMd5,
                        zoneMd5: val
                    }, function (res) {
                        if (res && res.exist) { def.reject(); } // 该块已存在，跳过
                        else { def.resolve(); }
                    }, function () { def.resolve(); });
                });
                return def.promise();
            },
            // 时间点3：文件全部分块发送完成，通知后台合并并回写合并结果
            onAfterSendFile: function (file) {
                var up = this.options && this.options.fhxUpload;
                if (!up || !up.mergeUrl || !isChunkFile(up, file) || file.fhxInstant || file.skipped) { return; }
                var def = WU.Deferred();
                postForm(up.mergeUrl, { filemd5: file.fileMd5 }, function (res) {
                    var url = respUrl(res);
                    if (url) { ctrlWrite(up.ctrl, url); def.resolve(); }
                    else {
                        file.fhxMsg = res && res.msg ? res.msg : '文件合并失败';
                        def.reject('server');
                    }
                }, function () {
                    file.fhxMsg = '文件合并失败，请稍后重试';
                    def.reject('server');
                });
                return def.promise();
            }
        });
    }

    // 单元素绑定：解析声明属性 → 创建 uploader 实例 → 绑实例事件与预览交互
    function bindUpload(el, WU) {
        if (isMarked(el)) { return; }
        var name = el.getAttribute('data-upload') || '';
        var url = el.getAttribute('data-upload-url') || '';
        if (!name || !url) {
            warn('[data-upload] 缺少 data-upload 或 data-upload-url，控件未渲染');
            mark(el);
            return;
        }

        var input = document.querySelector("input[name='" + name + "']");
        var number = el.getAttribute('data-upload-number') || 'one';
        var sign = el.getAttribute('data-upload-sign') || '|';
        var icon = el.getAttribute('data-upload-icon') || 'file';
        var exts = el.getAttribute('data-upload-exts') || CFG.upload_exts || 'doc,docx,pdf,xls,xlsx,ppt,pptx,gif,jpg,jpeg,bmp,png,rar,zip';
        var sizeMb = parseInt(el.getAttribute('data-upload-size') || '', 10);
        if (!(sizeMb > 0)) { sizeMb = parseInt(CFG.upload_max_size_mb, 10) || 2048; }
        var checkUrl = el.getAttribute('data-upload-check-url') || '';
        var mergeUrl = el.getAttribute('data-upload-merge-url') || '';

        var up = {
            chunk: !!(checkUrl && mergeUrl),   // 分片协议启用条件：秒传/断点与合并端点双双声明
            chunkSize: parseInt(CFG.upload_chunk_size, 10) || 2097152, // 分片阈值，缺省 2MB
            checkUrl: checkUrl,
            mergeUrl: mergeUrl,
            ctrl: null
        };

        var formData = { field: el.getAttribute('data-upload-field') || name };
        var typeParam = el.getAttribute('data-upload-type') || '';
        if (typeParam !== '') { formData.type = typeParam; }

        var uploader = null;
        try {
            uploader = WU.create({
                pick: { id: el, multiple: number !== 'one' },
                server: url,
                accept: [{ title: 'file', extensions: exts, mimeTypes: buildMimeTypes(exts) }],
                fileSingleSizeLimit: sizeMb * 1048576,
                fileNumLimit: parseInt(CFG.upload_num_limit, 10) || 200,
                chunked: true, // 分片能力常开，小文件单块直传（zone 参数按需追加）
                chunkSize: up.chunkSize,
                threads: 1,
                prepareNextFile: false,
                auto: true,
                duplicate: true,
                formData: formData,
                fhxUpload: up
            });
        } catch (e) {
            degradeUpload(el);
            warn('上传控件初始化失败：' + (e.message || e));
            return;
        }

        var ctrl = {
            input: input,
            name: name,
            number: number,
            sign: sign,
            icon: icon,
            uploader: uploader
        };
        up.ctrl = ctrl;

        // picker 按钮节点（webuploader 在元素内生成，内容为元素原始 HTML）：进度文案写入与恢复用
        var pickNode = null;
        var nodes = el.getElementsByTagName('div');
        for (var i = 0; i < nodes.length; i++) {
            if ((' ' + (nodes[i].className || '') + ' ').indexOf(' webuploader-pick ') >= 0) { pickNode = nodes[i]; break; }
        }
        var pickHtml = pickNode ? pickNode.innerHTML : '';

        uploader.on('uploadStart', function () {
            setClass(el, 'fhx-upload-error', false);
            setClass(el, 'fhx-uploading', true);
        });

        // 分片参数追加（实例事件：后端按 zoneTotalCount 是否存在走分片/直传分支）
        uploader.on('uploadBeforeSend', function (block, data) {
            if (!isChunkFile(up, block.file)) { return; }
            data.zoneTotalMd5 = block.file.fileMd5 || '';
            data.zoneMd5 = block.zoneMd5 || '';
            data.zoneTotalCount = block.chunks;
            data.zoneNowIndex = block.chunk;
        });

        uploader.on('uploadProgress', function (file, percentage) {
            if (pickNode) { pickNode.innerHTML = '上传 ' + Math.round((percentage || 0) * 100) + '%'; }
        });

        // 服务端响应有效性（false 视为 server 错误，webuploader 会按 chunkRetry 自动重试分块）
        uploader.on('uploadAccept', function (block, ret) {
            if (ret && (ret.code === 1 || ret.code === '1')) { return true; }
            if (block && block.file) { block.file.fhxMsg = ret && ret.msg ? ret.msg : ''; }
            return false;
        });

        uploader.on('uploadSuccess', function (file, ret) {
            if (pickNode) { pickNode.innerHTML = pickHtml; }
            // 分片文件由合并钩子回写、秒传已回写——均跳过直传回写
            if (file.fhxInstant || file.skipped || isChunkFile(up, file)) { return; }
            var u = respUrl(ret);
            if (u) { ctrlWrite(ctrl, u); }
            else { notify((ret && ret.msg) ? ret.msg : '上传失败'); }
        });

        uploader.on('uploadError', function (file) {
            if (pickNode) { pickNode.innerHTML = pickHtml; }
            setClass(el, 'fhx-uploading', false);
            if (file && (file.fhxInstant || file.skipped)) { return; }
            setClass(el, 'fhx-upload-error', true);
            notify((file && file.fhxMsg) ? file.fhxMsg : '上传失败，请稍后重试');
        });

        uploader.on('error', function (code) {
            notify(uploadErrorText(code));
        });

        uploader.on('uploadFinished', function () {
            if (pickNode) { pickNode.innerHTML = pickHtml; }
            setClass(el, 'fhx-uploading', false);
        });

        // 监听 input 值变化（含页面程序化写入）：防抖重建预览列表（对齐后台 1s 防抖，前台取 300ms）
        onDomEvent(input, ['input', 'change', 'propertychange'], function () {
            if (input._fhxTimer) { clearTimeout(input._fhxTimer); }
            input._fhxTimer = setTimeout(function () { renderList(ctrl); }, 300);
        });

        ensureUploadDelete();
        if (input && input.value !== '') { renderList(ctrl); } // 非空初始化预览
        mark(el);
    }

    // 降级：保留元素原样并加禁用类（页面可自行接原生表单兜底）
    function degradeUpload(el) {
        mark(el);
        setClass(el, 'fhx-upload-disabled', true);
    }

    function renderUploads(root, done) {
        var els = scan(root, '[data-upload]');
        if (!els.length) { done(); return; }

        // 上传运行时依赖 HTML5 能力（Blob/FileReader/DataView/FormData），不具备时整体降级
        if (!(window.FormData && window.Blob && window.FileReader && window.DataView)) {
            each(els, degradeUpload);
            warn('当前浏览器不支持文件上传（缺少 HTML5 运行时），[data-upload] 控件未渲染');
            done();
            return;
        }

        ensureWebUploader(function (WU) {
            if (!WU) {
                each(els, degradeUpload);
                warn('上传组件加载失败，[data-upload] 控件未渲染');
                done();
                return;
            }
            ensureUploadProtocol(WU);
            each(els, function (el) { bindUpload(el, WU); });
            done();
        });
    }

    /* ================= 对外 API ================= */

    var fhx = {
        version: VERSION,
        config: CFG,

        /**
         * 扫描并渲染容器内的声明式控件
         * 顺序：select → date → rate → citypicker → uploads
         * （先加载 xm-select 再加载 layui，避免其 UMD 包装走 layui.define 分支的注册差异；
         *   citypicker 随后可复用已就绪的 layui 内置 jQuery；
         *   uploads 收尾，webuploader 的 jQuery 依赖亦可复用同一份）
         */
        listen: function (root) {
            root = root || document;
            renderSelects(root, function () {
                renderDates(root, function () {
                    renderRates(root, function () {
                        renderCityPicker(root, function () {
                            renderUploads(root, function () {});
                        });
                    });
                });
            });
        },

        /** 动态插入 DOM 后重新扫描（listen 别名） */
        reload: function (root) { fhx.listen(root); },

        /** 统一读取控件值：select 优先取组件值（多选为逗号串），rate 取回写值，其余取原生 value */
        value: function (el) {
            if (!el) { return ''; }
            if (el._fhxSelect && typeof el._fhxSelect.getValue === 'function') {
                var v = el._fhxSelect.getValue();
                if (Object.prototype.toString.call(v) === '[object Array]') {
                    var out = [];
                    each(v, function (it) {
                        var n = (it && typeof it === 'object') ? it.value : it;
                        out.push(n === undefined || n === null ? '' : String(n));
                    });
                    return out.join(',');
                }
            }
            if (el.getAttribute && el.getAttribute('data-toggle') === 'rate') {
                return el.tagName === 'INPUT' ? (el.value || '') : (el.getAttribute('data-value') || '');
            }
            return el.value || '';
        }
    };

    window.fhx = fhx;

    // data-auto：脚本标签带该属性时，DOM 就绪后自动初始化
    if (selfScript && selfScript.hasAttribute && selfScript.hasAttribute('data-auto')) {
        onReady(function () { fhx.listen(); });
    }
})(window, document);
