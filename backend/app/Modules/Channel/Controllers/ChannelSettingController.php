<?php

namespace App\Modules\Channel\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Setting\Setting;
use Illuminate\Http\Request;

/**
 * 渠道（公众号/小程序等）设置。
 * 数据源：settings 表 group=channel（原 channel_settings 表已收编）。
 *
 * 键名规则：channel.{渠道}.{键}，例如 channel.oa.appid。
 * 对外接口按渠道切分，返回裸键名，与老接口一致。
 */
class ChannelSettingController extends BaseController
{
    protected string $group = 'channel';

    public function getConfig($channel)
    {
        $prefix = $channel . '.';
        $out    = [];

        foreach (Setting::group($this->group) as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                $out[substr($key, strlen($prefix))] = $value;
            }
        }

        return $this->success($out);
    }

    public function setConfig(Request $request, $channel)
    {
        $pairs = [];

        foreach ($request->all() as $key => $value) {
            if (! is_string($key) || $key === '' || str_starts_with($key, '_')) {
                continue;
            }

            $pairs[$channel . '.' . $key] = is_array($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE)
                : (string) $value;
        }

        if ($pairs !== []) {
            Setting::groupSet($this->group, $pairs);
        }

        return $this->success(null, '保存成功');
    }
}
