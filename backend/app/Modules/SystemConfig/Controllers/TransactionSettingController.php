<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Setting\KeyValueSettingController;
use Illuminate\Http\Request;

/**
 * 交易设置。
 * 数据源：settings 表 group=transaction（原 transaction_settings 表已收编）。
 */
class TransactionSettingController extends KeyValueSettingController
{
    protected string $group = 'transaction';

    public function index(Request $request)
    {
        return $this->getConfig();
    }

    public function getConfig()
    {
        return $this->success($this->readAll());
    }

    public function setConfig(Request $request)
    {
        $this->writePairs($request->all());

        return $this->success(null, '保存成功');
    }

    public function saveConfig(Request $request)
    {
        return $this->setConfig($request);
    }
}
