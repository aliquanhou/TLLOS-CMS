<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Setting\KeyValueSettingController;
use Illuminate\Http\Request;

/**
 * 订单设置。
 * 数据源：settings 表 group=order（原 order_settings 表已收编，见 config:collect-legacy）。
 * 对外接口与返回结构保持不变。
 */
class OrderSettingController extends KeyValueSettingController
{
    protected string $group = 'order';

    public function index(Request $request)
    {
        return $this->getConfig();
    }

    public function getConfig()
    {
        return $this->success($this->readAll());
    }

    public function saveConfig(Request $request)
    {
        $this->writePairs($request->all());

        return $this->success(null, '保存成功');
    }

    public function save(Request $request)
    {
        return $this->saveConfig($request);
    }
}
