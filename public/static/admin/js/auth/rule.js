define(["jquery", "easy-admin", "treeGrid"], function ($, ea) {
    var form = layui.form;
    // 保存成功后关闭弹窗并刷新父页的菜单树表（treeGrid 不认 ea 默认的 table.reload）
    var savedCallback = function () {
        return function (res) {
            ea.msg.success(res.msg, function () {
                var index = parent.layer.getFrameIndex(window.name);
                parent.layer.close(index);
                parent.$('[data-treetable-refresh]').trigger('click');
            });
        };
    };
    var Controller = {
        index: function () {
            var tableId = 'treeTable';
            ptable = layui.treeGrid.render({
                id: tableId,
                elem: '#' + tableId,
                idField: 'id',
                url: ea.url('auth.rule/index'),
                method: 'post',
                cellMinWidth: 100,
                treeId: 'id',
                treeUpId: 'pid',
                treeShowName: 'title',
                height: 'full-140',
                isFilter: false,
                iconOpen: true,
                isOpenDefault: true,
                response: {
                    statusCode: 1
                },
                cols: [[
                    {field: 'id', title: 'ID', width: 70, fixed: true},
                    {field: 'icon', align: 'center', title: '图标', width: 60, templet: '#icon'},
                    {field: 'title', title: "菜单名称", width: 200},
                    {field: 'href', title: '控制器/方法', width: 200},
                    {field: 'authopen', align: 'center', title: '是否验证权限', width: 150, toolbar: '#auth'},
                    {field: 'menustatus', align: 'center', title: '菜单', width: 150, toolbar: '#status'},
                    {field: 'sort', align: 'center', title: '排序', width: 80, templet: '#order'},
                    {width: 200, align: 'center', "title": '操作', toolbar: '#action'}
                ]],
                page: false,
                statusCode: 1
            });

            $('body').on('click', '[data-treetable-refresh]', function () {
                layui.treeGrid.reload(tableId);
            });

            $(document).on('click', '#openAll', function () {
                var treedata = layui.treeGrid.getDataTreeList(tableId);
                layui.treeGrid.treeOpenAll(tableId, !treedata[0][layui.treeGrid.config.cols.isOpen]);
            });

            // 删除事件处理
            layui.treeGrid.on('tool(' + tableId + ')', function (obj) {
                var data = obj.data;
                if (obj.event === 'del') {
                    layer.confirm(fy('Are you sure you want to delete the node') + '？', function (index) {
                        var loading = layer.load(1, {shade: [0.1, '#fff']});
                        $.post(ea.url('auth.rule/delete'), {id: data.id}, function (res) {
                            layer.close(loading);
                            if (res.code == 1) {
                                layer.msg(res.msg, {time: 2000, icon: 1});
                                layui.treeGrid.reload(tableId);
                            } else {
                                layer.msg(res.msg, {time: 2000, icon: 2});
                            }
                        });
                        layer.close(index);
                    });
                }
            });

            // 监听弹窗关闭，刷新树表格（用于添加/编辑后刷新）
            // 重写 parent.layui.table.reload 让 treeGrid 也能被刷新
            var originalTableReload = parent.layui.table.reload;
            parent.layui.table.reload = function (tableIdParam, options) {
                // 如果是 treeTable，使用 treeGrid.reload
                if (tableIdParam === 'treeTable' || tableIdParam === tableId) {
                    layui.treeGrid.reload(tableId);
                    return;
                }
                // 否则使用原始方法
                return originalTableReload.call(this, tableIdParam, options);
            };

            form.on('switch(authopen)', function (obj) {
                var loading = layer.load(1, {shade: [0.1, '#fff']});
                var id = this.value;
                var authopen = obj.elem.checked === true ? 1 : 0;
                $.post(ea.url("auth.rule/tz"), {'id': id, 'authopen': authopen}, function (res) {
                    layer.close(loading);
                    if (res.code == 1) {
                        ea.msg.success(res.msg);
                    } else {
                        ea.msg.error(res.msg);
                    }
                });
            });

            form.on('switch(menustatus)', function (obj) {
                var loading = layer.load(1, {shade: [0.1, '#fff']});
                var id = this.value;
                var menustatus = obj.elem.checked === true ? 1 : 0;
                $.post(ea.url("auth.rule/state"), {'id': id, 'menustatus': menustatus}, function (res) {
                    layer.close(loading);
                    if (res.code == 1) {
                        ea.msg.success(res.msg);
                    } else {
                        ea.msg.error(res.msg);
                    }
                });
            });

            $('body').on('blur', '.list_order', function () {
                var id = $(this).attr('data-id');
                var sort = $(this).val();
                $.post(ea.url("auth.rule/order"), {id: id, sort: sort}, function (res) {
                    if (res.code == 1) {
                        ea.msg.success(res.msg);
                    } else {
                        ea.msg.error(res.msg);
                    }
                });
            });

            ea.listen();
        },
        add: function () {
            // 模板引了 lay-config.min.js（布局默认不带），图标选择器才能拿到 layui 扩展模块
            layui.use(['form', 'iconPickerFa'], function () {
                layui.iconPickerFa.render({
                    elem: '#icon',
                    url: PATH_CONFIG.iconLess,
                    search: true,
                    page: true,
                    limit: 300,
                    click: function (data) {
                        $('#icon').val('fa ' + data.icon);
                    }
                });
                ea.listen(null, savedCallback());
            });
        },
        edit: function () {
            layui.use(['form', 'iconPickerFa'], function () {
                layui.iconPickerFa.render({
                    elem: '#icon',
                    url: PATH_CONFIG.iconLess,
                    search: true,
                    page: true,
                    limit: 300,
                    click: function (data) {
                        $('#icon').val('fa ' + data.icon);
                    }
                });
                ea.listen(null, savedCallback());
            });
        }
    };
    return Controller;
});
