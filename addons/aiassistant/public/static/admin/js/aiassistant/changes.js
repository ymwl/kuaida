define(["jquery", "easy-admin"], function ($, ea) {

    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'aiassistant.changes/index',
        detail_url: 'aiassistant.changes/detail',
        restore_url: 'aiassistant.changes/restore'
    };

    /**
     * 发起还原。force=0 时后端遇到「生成后又被改过」的文件会拒绝并说明；
     * 这时提示用户再点一次「强制还原」，带 force=1 重发。
     */
    function askRestore(dir, force, fromDetail) {
        $.post(ea.url(init.restore_url), {dir: dir, force: force}, function (res) {
            if (res && res.code === 1) {
                layer.msg(res.msg || '已还原', {icon: 1, time: 1800}, function () {
                    if (fromDetail) {
                        window.location.href = ea.url(init.index_url);
                    } else {
                        location.reload();
                    }
                });
                return;
            }
            var msg = (res && res.msg) ? String(res.msg) : '还原失败';
            if (!force && msg.indexOf('强制还原') > -1) {
                layer.confirm(msg.replace(/\n/g, '<br>'), {
                    title: '有文件被改过，确认强制还原',
                    btn: ['强制还原', '取消']
                }, function (i) {
                    layer.close(i);
                    askRestore(dir, 1, fromDetail);
                });
                return;
            }
            layer.msg(msg.replace(/\n/g, '<br>'), {icon: 2, time: 5000});
        }, 'json').fail(function () {
            layer.msg('请求失败，请刷新后重试', {icon: 2});
        });
    }

    function confirmRestore(dir, fromDetail) {
        if (!dir) {
            layer.msg('没取到批次号，请刷新后重试', {icon: 2});
            return;
        }
        layer.confirm(
            '还原会把这一批文件退回这一批写入之前：覆盖过的用备份写回，本次新建的删除。'
            + '<br>如果某个文件在这一批之后又被改过，默认不动它，只还原其余的。',
            {title: '还原这一批', btn: ['只还原没改过的', '连改过的一起退', '取消']},
            function (i) {
                layer.close(i);
                askRestore(dir, 0, fromDetail);
            },
            function (i) {
                layer.close(i);
                layer.confirm(
                    '「连改过的一起退」会用这一批之前的备份覆盖文件，这一批之后别人手改的内容会一起没掉。确定吗？',
                    {title: '确认强制还原', btn: ['确定', '取消']},
                    function (j) {
                        layer.close(j);
                        askRestore(dir, 1, fromDetail);
                    }
                );
            }
        );
    }

    function dirFromUrl(url) {
        var m = String(url || '').match(/[?&]dir=([^&]+)/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    var Controller = {

        index: function () {
            ea.table.render({
                init: init,
                limit: CONFIG.ADMINPAGESIZE,
                cols: [[
                    {field: 'label', title: '批次 / 文件', width: 220, search: false},
                    {field: 'time', title: '时间', width: 170, search: false},
                    {field: 'action', title: '动作', width: 150, search: false},
                    {field: 'status_text', title: '状态', width: 110, search: false},
                    {field: 'total', title: '文件数', width: 90, search: false},
                    {field: 'overwrote', title: '覆盖', width: 80, search: false},
                    {field: 'created', title: '新建', width: 80, search: false},
                    {field: 'restores', title: '还原次数', width: 100, search: false},
                    {field: 'admin_name', title: '操作人', width: 120, search: false},
                    {
                        width: 170, title: '操作', fixed: 'right', templet: ea.table.tool,
                        operat: [[{
                            text: '详情',
                            url: init.detail_url,
                            method: 'open',
                            auth: 'detail',
                            class: 'layui-btn layui-btn-xs layui-btn-normal'
                        }, {
                            text: '还原',
                            url: init.restore_url + '?dir={dir}',
                            method: 'none',
                            auth: 'restore',
                            class: 'layui-btn layui-btn-xs layui-btn-danger ai-change-restore',
                            hidden: function (data) {
                                return data.status !== 'ok';
                            }
                        }]]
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

            $('body').off('click', '.ai-change-restore').on('click', '.ai-change-restore', function () {
                confirmRestore(dirFromUrl($(this).attr('data-url')), false);
            });

            ea.listen();
        },

        detail: function () {
            $('#detailRestore').on('click', function () {
                confirmRestore($(this).attr('data-dir'), true);
            });
            ea.listen();
        }
    };

    return Controller;
});
