# 上传组件

> 事实来源：[public/static/plugs/easy-admin/easy-admin.js](../../public/static/plugs/easy-admin/easy-admin.js)（`api.upload:2009-2152`）、
> [public/static/plugs/webupload/layWebupload.js](../../public/static/plugs/webupload/layWebupload.js)（封装层，**禁止改源码**）、
> [app/admin/controller/Ajax.php](../../app/admin/controller/Ajax.php)、
> [app/admin/controller/UpFiles.php](../../app/admin/controller/UpFiles.php)、
> [app/common/service/UploadService.php](../../app/common/service/UploadService.php)

一句话结构：**一个 `[data-upload]` 按钮 + 一个同名 `<input>`**，按钮负责选文件，input 负责存 URL 串，
缩略图列表由框架在 input 后面自动生成。

## 一、最小 HTML

```html
<div class="layui-form">
    <div class="layui-form-item">
        <label class="layui-form-label">产品图</label>
        <div class="layui-input-block layuimini-upload">
            <input name="images" class="layui-input layui-col-xs6 imgs"
                   value="{$row.images|default=''}" placeholder="请上传产品图">
            <div class="layuimini-upload-btn">
                <a class="layui-btn" data-upload="images" data-upload-number="100"
                   data-upload-exts="png,jpg,jpeg,gif" data-upload-icon="image">
                    <i class="fa fa-upload"></i> 上传
                </a>
            </div>
        </div>
    </div>
</div>
```

- `data-upload` 的值**必须等于 input 的 name**（内部拼 `input[name='...']`）；
- 整个块必须在 `.layui-form` 里：`ea.api.upload(container)` 默认 `container = '.layui-form'`，
  只在其内部 `find("[data-upload]")`。DOM 在别处就自己传：`ea.api.upload('#props-panel')`；
- 提交到后端的是 input 的值（URL 串），按钮本身不产生字段。

## 二、属性总表

| 属性 | 默认 | 作用 |
|---|---|---|
| `data-upload` | —— | 绑定的 input name（必需） |
| `data-upload-number` | `one` | `one` = 单文件（覆盖式）；其它值 = 数量语义，同时开启 webuploader 的 `multiple` 与缩略图拖拽排序。**该值只控制「能不能多选」，真正的张数上限由业务后端校验** |
| `data-upload-exts` | `init.upload_exts` | 允许的后缀串（逗号分隔），默认见下方「默认值」 |
| `data-upload-sign` | `\|` | 多值连接符，同时是缩略图拆分符 |
| `data-upload-icon` | `file` | 图片加载失败时回落的图标名：`static/admin/images/upload-icons/{icon}.png` |
| `data-upload-accept` | `file` | **读了但没用**（源码里算出 `uploadAccept` 却没传给插件），写了不生效 |
| `data-upload-mimetype` | `''` | 同上，**死属性** |

`init.upload_exts` 的默认串（[11-16 行](../../public/static/plugs/easy-admin/easy-admin.js#L11-L16)）：

```
doc,gif,ico,icon,jpg,mp3,mp4,p12,pem,png,rar,jpeg,csv,xls,xlsx,pdf
```

> 注意它和后端白名单 `upload_allow_ext`（[config/upload.php](../../config/upload.php)）**不是同一份**：
> 后者额外包含 `docx,zip,apk,txt,avif`。前端拦得住的只是文件选择框，
> **以服务端为准**，自定义字段想放宽就配 `option` 里的 `upload_exts`（见 [自定义字段渲染](../fhx/fields.md)）。

## 三、传给 layWebupload 的参数（当前实现固定）

[2047-2085 行](../../public/static/plugs/easy-admin/easy-admin.js#L2047-L2085)：

| 键 | 值 | 说明 |
|---|---|---|
| `url` | `CONFIG.MODULEURL + '/ajax/upload'` | **硬编码**，`init.upload_url` 虽有默认值 `ajax/upload` 但**这里没用它** |
| `fileCheckUrl` / `checkChunkUrl` | `.../UpFiles/md5Check` | 整文件与分片用同一个地址，靠 `checkType` 区分 |
| `mergeChunksUrl` | `.../UpFiles/merge` | 分片合并 |
| `size` | `2*1024*1024*1024` | 单文件上限（webuploader `fileSingleSizeLimit`） |
| `fileType` | `data-upload-exts` 或默认串 | 生成 `accept.extensions` 与 `mimeTypes`（`.后缀` 列表） |
| `fileNumLimit` | `200` | 队列数量上限（注释写的 500 是错的） |
| `fileBoxEle` | `#file_table_box` | 本仓库**没有任何页面提供该元素**，插件自带的上传表格 UI 没启用 |
| `multiple` | `uploadNumber !== 'one'` | 文件选择框可否多选 |
| `headers` | `admin.headers()` | 只用于三个校验/合并请求，**分片本体由 webuploader 直接 POST，不带自定义头**（服务端未校验该头，无影响） |
| `start` / `done` / `error` | 见下 | 提示层与回写 |

插件层默认（[layWebupload.js:44-76](../../public/static/plugs/webupload/layWebupload.js#L44-L76)）：
`chunked:true`、`chunkSize:5MB`、`threads:1`、`auto:true`（选完即传）、`duplicate:true`、
`prepareNextFile:false`、`fileSizeLimit:100GB`、`resize/compress:false`、`swf:'uploader/Uploader.swf'`。

## 四、一次上传的完整时序

```
选文件 → 算整文件 md5 → POST UpFiles/md5Check {checkType:1, zoneTotalMd5, ext, contentType}
        ├─ exist=1（秒传）→ skipFile → done(response)
        └─ exist=0 → 切成 5MB 分片，逐片：
              算分片 md5 → POST UpFiles/md5Check {checkType:2, zoneTotalMd5, zoneMd5}
              ├─ exist=1 → 跳过该分片（断点续传）
              └─ exist=0 → POST ajax/upload（multipart，字段名 file）
                           附 zoneMd5/zoneTotalMd5/zoneNowIndex/zoneTotalCount/zoneTotalSize/...
              全部分片完成 → POST UpFiles/merge {filemd5}
                           code=1 → done(resdata)
done(res) → res.code === 1 才取 res.data.url
          → 非 one 时把旧值按 sign 追加 → 写入 input → trigger('input') → 成功提示
```

后端三条落库路径（都在 `UploadService`）：

| 入口 | 方法 | 记录 |
|---|---|---|
| 普通上传（非分片，`zoneTotalCount` 为空） | `save()`，`instant:true` 命中同 md5+ext 直接复用 URL；`record:true` 登记 `system_uploadfile` | 完整校验：后缀 + 大小 + 真实 MIME + 图片结构 |
| 分片接收 | `saveChunk()` | 只校验后缀/大小，**跳过真实 MIME 与图片结构校验**（分片不具备完整特征），登记 `system_zone_uploadfile` |
| 合并 | `merge($filemd5, ['admin_id'=>...])` | 块数齐 → 顺序拼接、**删除分片文件与分片记录**、登记 `system_uploadfile`；缺块返回 `code:0 msg:块缺失` |

安全约束（改动这块前必读）：
`zoneMd5/zoneTotalMd5/filemd5` 必须是 32 位十六进制、`zoneNowIndex/zoneTotalCount` 必须是纯数字，
`source` 走白名单归一化，合并前扩展名再过一次 `upload_allow_ext`；不合规直接返回 `code:0` 并写日志。

失败提示分两层：

- 队列层（后缀/数量/大小被 webuploader 拦住）→ `error({msg})`，文案在 `onError` 里硬编码中文
  （`Q_TYPE_DENIED` / `Q_EXCEED_NUM_LIMIT` / `F_DUPLICATE` / `F_EXCEED_SIZE`）；
- 服务端层 → `onUploadAccept` 看 `response.code`，为假时转给 `error(response)`，
  easy-admin 的 `error` 会关掉「上传中」层并弹 `res.msg`。

> **大小限制的真实生效值是服务端 `upload_allow_size = 204800000`（单位：字节，约 195MB）**，
> 而前端 `size` 写的是 2GB。所以「前端能选、后端报`文件大小不符`」是预期行为，
> 想放宽必须改 [config/upload.php](../../config/upload.php)（改前端数字没用）。

## 五、缩略图区（自动生成，不要手写）

input 值变化后 **1 秒防抖**重建 `#bing-{name}`（[2089-2120 行](../../public/static/plugs/easy-admin/easy-admin.js#L2089-L2120)）：

```html
<ul id="bing-images" class="layui-input-block layuimini-upload-show"
    data-upload-input="images" data-upload-sign="|">
    <li data-upload-value="/upload/images/20260920/a.png">
        <img src="/upload/images/20260920/a.png" draggable="false" data-image
             onerror="this.src='.../upload-icons/image.png';this.onerror=null">
        <small class="uploads-delete-tip bg-red badge" data-upload-delete="images"
               data-upload-url="/upload/images/20260920/a.png" data-upload-sign="|">×</small>
    </li>
</ul>
```

| 行为 | 说明 |
|---|---|
| 地址处理 | `admin.attrUrl(v)`：`/` 开头补 `CONFIG.MY_PUBLIC`，其它原样 |
| 点击放大 | 走 `[data-image]` 委托，见 [内置监听事件](events.md) 第六节 |
| 拖拽排序 | 仅 `data-upload-number !== 'one'` 时启用 `jquery.dragsort`，`dragEnd` 按 DOM 新顺序回写 input（这就是多图排序的持久化方式） |
| 删除 | 确认框 → 从 input 值里摘掉该 URL → `trigger('input')`；**只剩一张时直接清空并移除整个 `<ul>`** |
| name 含 `[]` | 选择器里会转义（`images[0]` → `#bing-images\[0\]`），元素 id 仍是原始 name |

- 删除用 `currentUrl.search(deleteUrl) === 0` 判断「是不是第一张」，
  `search()` 把参数当**正则**处理；正常存储路径不含正则元字符所以工作正常，
  **自己拼过带 `?`/`+`/`(` 的 URL 时这张图可能删不掉**；
- 用 JS 改 input 值后想立刻看到缩略图，必须 `$("input[name='x']").val(v).trigger('input')`，
  而且要等满 1 秒防抖。

## 六、后端接收与入库

input 值形如 `/upload/images/20260920/a.png|/upload/images/20260920/b.png`，
**是字符串，不是数组**。落库时的三种正规做法：

| 场景 | 做法 |
|---|---|
| 自定义字段 `image/images/file/files/video` | 框架已处理，直接存字符串（渲染与回显见 [自定义字段渲染](../fhx/fields.md)） |
| CURD 生成的普通 varchar 字段 | 原样存串，展示列写 `templet: 'ea.table.image'` 并配 `imageSplit`（默认 `\|`） |
| 需要拆成多行（附件表） | 自己 `explode('|', $value)`，**连接符要和前端 `data-upload-sign` 一致** |

数据库字段长度：多张图的串很容易超过 `varchar(255)`，**多图字段请用 `varchar(1000)` 以上或 `text`**，
表结构规范见 [表结构与字段注释规范](../curd/table-spec.md)。

## 七、编程式调用

```js
// DOM 重建后重新绑定上传（只调 api，不要再调 ea.listen()）
ea.api.upload('#props-panel');

// 需要完全自定义时，直接用插件层（少用，等于绕过后端的秒传约定）
var ins = layWebupload.render({
    elem: '#my-btn', url: ea.url('ajax/upload'),
    fileCheckUrl: ea.url('UpFiles/md5Check'),
    checkChunkUrl: ea.url('UpFiles/md5Check'),
    mergeChunksUrl: ea.url('UpFiles/merge'),
    fileType: 'png,jpg', size: 5 * 1024 * 1024, multiple: true,
    headers: ea.headers(),
    start: function(){}, done: function(res){}, error: function(res){}
});
```

> `layWebupload` 里 `#extent-button-uploader`、`#extend-uploader-form` 两套「手动开始上传 + 进度表格」
> 的本仓库**没有对应 DOM**，`afterSendFile` 会调 `setTableBtn()` 但空集合上静默 no-op（不报错）。
> 想启用这套 UI 需要自己补齐那两个 id，属于改造而非使用。
