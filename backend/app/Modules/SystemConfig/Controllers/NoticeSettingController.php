<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Setting\KeyValueSettingController;
use Illuminate\Http\Request;

/**
 * 通知设置。
 * 数据源：settings 表 group=notice（原 notice_settings 表已收编）。
 */
class NoticeSettingController extends KeyValueSettingController
{
    protected string $group = 'notice';

    public function index(Request $request)
    {
        return $this->success($this->readAll());
    }

    public function update(Request $request, $id = 0)
    {
        $this->writePairs($request->all());

        return $this->success(null, '保存成功');
    }

    public function save(Request $request)
    {
        return $this->update($request, 0);
    }
}
