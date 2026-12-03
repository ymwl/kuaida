// 取本文件所在目录。不能依赖“页面里最后一个 script”：脚本加了 defer 或页面后续再插入 script 时，
// document.scripts 会包含其它脚本，BASE_URL 会算成其它目录，整个后台的模块都会 404。
var BASE_URL = (function () {
    var scripts = document.getElementsByTagName("script");
    for (var i = scripts.length - 1; i >= 0; i--) {
        var src = scripts[i].src || "";
        if (src.indexOf("config-admin") !== -1) {
            return src.substring(0, src.lastIndexOf("/") + 1);
        }
    }
    return "";
})();
window.BASE_URL = BASE_URL;
require.config({
    // 网络较慢时给模块加载多留些时间，避免默认 7 秒就放弃导致整页 JS 失效
    waitSeconds: 30,
    urlArgs: "v=" + CONFIG.VERSION,
    baseUrl: BASE_URL,
    paths: {
        "lang": [CONFIG.MODULEURL+"/ajax/lang?callback=define&controller="+CONFIG.JSPATH+"&lang="+CONFIG.LANG],
        "jquery": ["plugs/jquery-3.4.1/jquery-3.4.1.min"],
        "citypicker": ["plugs/city-picker/citypicker.min"],
        "layWebupload": ["plugs/webupload/layWebupload.min"],
        "webuploader": ["plugs/webupload/uploader/webuploader.min"],
        "layui": ["plugs/layui-v2.9/layui.min"],
        "easy-admin": ["plugs/easy-admin/easy-admin.min"],
        "jquery-particleground": ["plugs/jq-module/jquery.particleground.min"],
        "echarts": ["plugs/echarts/echarts.min"],
        "selectPage": ["plugs/lay-module/selectPage/selectpage.min"],
        "echarts-theme": ["plugs/echarts/echarts-theme.min"],
        "xm-select": ["plugs/xm-select/xm-select.min"],
        "miniAdmin": ["plugs/lay-module/layuimini/miniAdmin.min"],
        "miniMenu": ["plugs/lay-module/layuimini/miniMenu.min"],
        "miniTab": ["plugs/lay-module/layuimini/miniTab.min"],
        "miniTheme": ["plugs/lay-module/layuimini/miniTheme.min"],
        "treetable": ["plugs/lay-module/treetable-lay/treetable.min"],
        "tableSelect": ["plugs/lay-module/tableSelect/tableSelect.min"],
        "iconPickerFa": ["plugs/lay-module/iconPicker/iconPickerFa.min"],
        "autocomplete": ["plugs/lay-module/autocomplete/autocomplete.min"],
        "treeGrid": ["plugs/lay-module/extend/treeGrid.min"],
        "vue": ["plugs/vue-2.6.10/vue.min"],
        "qrcode": ["plugs/qrcode/qrcode.min"],
    },
    shim: {
        // qrcodejs 非 AMD 模块，通过 shim 导出全局 QRCode
        "qrcode": { exports: "QRCode" }
    }
});

// 路径配置信息
window.PATH_CONFIG  = {
    iconLess: BASE_URL + "plugs/font-awesome-4.7.0/less/variables.less",
};
// 初始化控制器对应的JS自动加载
if ("undefined" != typeof CONFIG.AUTOLOAD_JS && CONFIG.AUTOLOAD_JS) {
    require([BASE_URL + CONFIG.CONTROLLER_JS_PATH], function (Controller) {
        if (eval('Controller.' + CONFIG.ACTION)) {
            eval('Controller.' + CONFIG.ACTION + '()');
        }
    });
}

