define(["jquery", "easy-admin"], function ($, ea) {
    return {
        email: function () {
            // 测试发送：地址固定为 system/trySend，失败走 ea 默认错误提示
            $('#trySend').on('click', function () {
                ea.request.post({
                    url: 'system/trySend',
                    data: {email: $('#test_eamil').val()}
                }, function (res) {
                    ea.msg.success(res.msg);
                });
            });
            // 保存：本页是菜单打开的整页（不是弹窗），成功后重载当前 iframe 回显最新配置；
            // 不用后端返回的 url（myurl 生成的是 /system/email.html，不带 /admin.php 前缀）
            ea.listen(null, function (res) {
                ea.msg.success(res.msg, function () {
                    window.location.reload();
                });
            });
        }
    };
});
