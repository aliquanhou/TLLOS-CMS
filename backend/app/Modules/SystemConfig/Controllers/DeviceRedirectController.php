<?php
namespace App\Modules\SystemConfig\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceRedirectController extends BaseController
{
    // 获取设备跳转配置
    public function getConfig()
    {
        $configs = \App\Core\Setting\Setting::group('device_redirect');

        $default = [
            'pc_redirect_url' => '/pc/',
            'mobile_redirect_url' => '/pc/',
            'tablet_redirect_url' => '/pc/',
            'auto_redirect_enabled' => '1',
            'default_redirect_url' => '/pc/',
        ];

        $result = array_merge($default, $configs);

        return $this->success($result);
    }

    // 保存设备跳转配置
    public function saveConfig(Request $request)
    {
        $data = $request->only([
            'pc_redirect_url',
            'mobile_redirect_url',
            'tablet_redirect_url',
            'auto_redirect_enabled',
            'default_redirect_url',
        ]);

        \App\Core\Setting\Setting::groupSet('device_redirect', $data);

        return $this->success(null, '配置保存成功');
    }

    // 公开API：获取设备跳转配置（供前端智能入口使用）
    public function getPublicConfig()
    {
        return $this->getConfig();
    }
}
