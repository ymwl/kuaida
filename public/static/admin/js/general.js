define(["jquery", "easy-admin"], function ($, ea) {
    return {
        profile: function () {
            // 个人资料从主框架页用 data-open 弹窗打开，沿用 ea 默认成功回调：提示后关闭当前弹窗
            // （模板里按钮已加 data-refresh="false"，父页没有表格时不去刷新表格）
            ea.listen();
        }
    };
});