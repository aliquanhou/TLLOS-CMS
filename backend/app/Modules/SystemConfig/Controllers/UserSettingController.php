<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Setting\KeyValueSettingController;
use Illuminate\Http\Request;

/**
 * 会员端设置。
 * 数据源：settings 表 group=user（原 user_settings 表已收编）。
 * register_* 一组管注册相关开关（是否开放注册、是否强制绑定手机号、协议版本等）。
 */
class UserSettingController extends KeyValueSettingController
{
    protected string $group = 'user';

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
        return $this->saveOrFail($request);
    }

    public function saveConfig(Request $request)
    {
        return $this->setConfig($request);
    }

    /** 注册相关设置：统一按 register_ 前缀落库 */
    public function setRegisterConfig(Request $request)
    {
        return $this->saveOrFail($request, 'register_');
    }

    public function getRegisterConfig()
    {
        return $this->success($this->readPrefix('register_'));
    }
}
