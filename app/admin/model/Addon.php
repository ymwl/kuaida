<?php

namespace app\admin\model;

use app\common\model\TimeModel;
use think\facade\Db;

class Addon extends TimeModel
{

    protected $name = "addon";

    protected $deleteTime = false;

    /**
     * 本地来源字段及其默认值
     *
     * 由插件目录 info.json 提供。本地插件消失时按此整体清空，
     * 因此 `version <> ''` 即代表「本地存在该插件」。
     *
     * @var array
     */
    protected $localDefaults = [
        'version'           => '',
        'build'             => null,
        'install'           => 0,
        'is_set'            => 0,
        'status'            => 1,
        'url'               => '',
        'requires'          => '',
        'is_hook'           => 0,
        'is_admin'          => 0,
        'is_index'          => 0,
        'require_framework' => '',
    ];

    /**
     * 云端来源字段及其默认值
     *
     * 由云端接口提供。云端下架时按此整体清空，
     * 因此 `net_version <> ''` 即代表「云端存在该插件」。
     *
     * @var array
     */
    protected $netDefaults = [
        'net_version' => '',
        'net_build'   => null,
        'no'          => '',
    ];

    /**
     * 两来源共享的展示字段，谁同步谁覆盖
     *
     * @var array
     */
    protected $sharedFields = [
        'title',
        'description',
        'author',
        'website',
        'thumb',
    ];

    /**
     * 各字段的兜底默认值
     *
     * 插件 info.json 的字段集合并不一致（如 source 含 url、zhengshu 含 require_framework），
     * 缺省字段按此补齐，避免写入 null 或触发 NOT NULL 约束。
     *
     * @var array
     */
    protected $rowDefaults = [
        'title'             => '',
        'name'              => '',
        'no'                => '',
        'thumb'             => '',
        'description'       => '',
        'author'            => '',
        'url'               => '',
        'version'           => '',
        'build'             => null,
        'net_version'       => '',
        'net_build'         => null,
        'requires'          => '',
        'website'           => null,
        'is_hook'           => 0,
        'is_admin'          => 0,
        'is_index'          => 0,
        'is_set'            => 0,
        'install'           => 0,
        'status'            => 1,
        'require_framework' => '',
    ];

    /**
     * 同步本地插件目录到数据库投影
     *
     * @param array $addons 插件目录扫描结果
     */
    public function sync($addons)
    {
        $this->rebuild('local', $this->normalizeRows(is_array($addons) ? $addons : []));
    }

    /**
     * 同步云端插件目录到数据库投影
     *
     * @param array $addons 云端接口返回的插件数据
     */
    public function net_sync($addons)
    {
        $rows = $this->normalizeRows(is_array($addons) ? $addons : []);
        // 云端行不代表本地存在，显式清空本地来源字段，
        // 避免新建的纯云端行被本地列表（version <> ''）误收
        foreach ($rows as &$row) {
            $row = array_merge($row, $this->localDefaults);
        }
        unset($row);

        $this->rebuild('net', $rows);
    }

    /**
     * 以某一来源的本次结果为准，重建该来源在投影表中的字段
     *
     * ymwl_addon 只是插件目录信息的可查询投影（权威源是插件 info.json 与云端接口），
     * 一行代表一个插件、同时承载本地与云端两套字段。因此「全量重建」不能直接
     * DELETE + INSERT（会连带抹掉另一来源的字段），改为三步：
     *   1. 把该来源整体置为「不存在」（清空其字段）；
     *   2. 用本次结果 upsert 回来（name 冲突时只覆盖本来源字段，不动另一来源）；
     *   3. 两个来源都不存在的行，才是真正该删除的插件。
     * 这样既保住了 name 唯一，也无需再靠 update_time 做差集对账。
     *
     * @param string $source 'local' 或 'net'
     * @param array  $rows   本次归一化后的数据行
     */
    protected function rebuild($source, array $rows)
    {
        $isLocal    = 'local' === $source;
        $reset      = $isLocal ? $this->localDefaults : $this->netDefaults;
        $ownFields  = array_keys($reset);
        // 来源标记字段：非空即代表该来源存在
        $markField  = $isLocal ? 'version' : 'net_version';
        $otherField = $isLocal ? 'net_version' : 'version';

        $time = time();

        Db::startTrans();
        try {
            // 1) 该来源先整体置为「不存在」，本次仍存在的会在下一步写回
            Db::name($this->name)
                ->where($markField, '<>', '')
                ->update($reset + ['update_time' => $time]);

            // 2) upsert 本次结果（name 冲突时只更新本来源字段与共享展示字段）
            if ($rows) {
                $update = $this->valueUpdates(array_merge($ownFields, $this->sharedFields));
                $update['update_time'] = $time;
                foreach ($rows as &$row) {
                    $row['update_time'] = $time;
                }
                unset($row);

                Db::name($this->name)->duplicate($update)->insertAll($rows);
            }

            // 3) 两个来源都不存在的行才真正删除
            Db::name($this->name)
                ->where($markField, '=')
                ->where($otherField, '=')
                ->delete();

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 生成 ON DUPLICATE KEY UPDATE 的赋值段（取本次 insert 的值）
     *
     * @param array $fields 字段列表
     * @return array
     */
    protected function valueUpdates(array $fields)
    {
        $update = [];
        foreach ($fields as $field) {
            $update[$field] = Db::raw("VALUES(`{$field}`)");
        }
        return $update;
    }

    /**
     * 归一化待写入的数据行，保证批量插入时每一行的字段与顺序完全一致
     *
     * insertAll 以第一行的字段作为插入列，字段数不同的行会触发
     * "Column count doesn't match value count"。这里统一按数据表字段对齐：
     * 已有值优先、其次取默认值、最后交由数据库默认值（DEFAULT）。
     *
     * @param array $rows 待写入的数据集
     * @return array
     */
    protected function normalizeRows(array $rows)
    {
        $tableFields = Db::name($this->name)->getTableFields();
        // 自增主键与时间戳由框架/数据库处理，不参与行列归一化
        $tableFields = array_values(array_diff($tableFields, ['id', 'create_time', 'update_time']));

        $result = [];
        foreach ($rows as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = [];
            foreach ($tableFields as $field) {
                if (array_key_exists($field, $row)) {
                    $value = $row[$field];
                    // info.json 中可能存在数组字段（如 url），转成字符串后再写入 varchar 列
                    if (is_array($value)) {
                        $value = $value ? json_encode($value, JSON_UNESCAPED_UNICODE) : '';
                    }
                    $item[$field] = $value;
                } elseif (array_key_exists($field, $this->rowDefaults)) {
                    $item[$field] = $this->rowDefaults[$field];
                } else {
                    $item[$field] = Db::raw('DEFAULT');
                }
            }
            $result[$key] = $item;
        }

        return $result;
    }

}
