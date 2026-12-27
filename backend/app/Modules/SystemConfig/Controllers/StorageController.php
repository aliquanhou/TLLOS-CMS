<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Setting\KeyValueSettingController;
use App\Core\Setting\Setting;
use Illuminate\Http\Request;

/**
 * 存储设置。
 * 数据源：settings 表 group=storage（原 storage_settings 表已收编）。
 *
 * 与 StorageConfigController 的区别：后者管 storage_configs（多驱动实例：
 * 本地 / 阿里云 OSS / 腾讯云 COS 各一条，含 access_key 等凭证），属凭证类配置表，
 * 保留独立表结构；本控制器只管「当前启用哪种存储」这类开关型设置。
 */
class StorageController extends KeyValueSettingController
{
    protected string $group = 'storage';

    /** 列表形态：老接口返回 {list:[{key,value}],total} */
    public function lists()
    {
        $rows = [];

        foreach ($this->readAllIncludingDisabled() as $key => $value) {
            $rows[] = ['key' => $key, 'value' => $value];
        }

        return $this->success(['list' => $rows, 'total' => count($rows)]);
    }

    /** 详情形态：{key: value} */
    public function detail()
    {
        return $this->success($this->readAll());
    }

    public function setup(Request $request)
    {
        $this->writePairs($request->all());

        return $this->success(null, '保存成功');
    }

    public function change(Request $request)
    {
        $type = (string) $request->input('storage_type', 'local');

        Setting::set('storage.storage_type', $type, [
            'group_name' => 'storage',
            'title'      => '当前存储方式',
        ]);

        return $this->success(['storage_type' => $type], '切换成功');
    }
}
