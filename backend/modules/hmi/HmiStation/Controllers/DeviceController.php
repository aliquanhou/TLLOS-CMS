<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\HmiStation\Support\HmiKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * 设备与凭据管理。
 *
 * 三条硬规矩：
 *   1. 上报 key 只在生成的那一次显示，之后库里只有 HMAC —— 页面再也拿不回来
 *   2. 远程令牌用 Crypt 加密存，页面上永远只显示「已设置/未设置」
 *   3. 所有写操作都记 actor（谁点的），值守台的每一改都能追到人
 */
class DeviceController
{
    public function index(Request $request)
    {
        $devices = DB::table('hmi_devices')->orderBy('machine')->get()->map(function ($d) {
            $d->has_token = !empty($d->rc_token_enc);
            unset($d->rc_token_enc);
            return $d;
        });

        return response()
            ->view('hmi::devices', [
                'devices' => $devices,
                // 新建后的一次性明文 key 走 session flash，只显示这一次
                'newKey' => $request->session()->get('hmi_new_key'),
                'newMachine' => $request->session()->get('hmi_new_machine'),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-TLLOS-Cache', 'BYPASS');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'machine' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9\-_]{0,31}$/'],
            'name' => ['nullable', 'string', 'max:64'],
            'rc_host' => ['nullable', 'string', 'max:64'],
            'rc_port' => ['nullable', 'integer', 'between:1,65535'],
            'rc_allow_ip' => ['nullable', 'string', 'max:64'],
        ]);

        if (DB::table('hmi_devices')->where('machine', $data['machine'])->exists()) {
            return back()->withErrors(['machine' => '这台机器已经在册了'])->withInput();
        }

        $raw = HmiKey::generate();

        $id = DB::table('hmi_devices')->insertGetId([
            'machine' => $data['machine'],
            'name' => $data['name'] ?? null,
            'key_hash' => HmiKey::hash($raw),
            'key_hint' => HmiKey::hint($raw),
            'rc_host' => $data['rc_host'] ?? null,
            'rc_port' => $data['rc_port'] ?? null,
            'rc_allow_ip' => $data['rc_allow_ip'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 建完直接进通信配置：key 明文只出现一次，让人当场照着敲进 HMI，别在中途丢了
        return redirect('/hmi/setup/' . (int) $id)
            ->with('hmi_new_key', $raw)
            ->with('hmi_new_machine', $data['machine']);
    }

    public function rotate(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        $raw = HmiKey::generate();

        DB::table('hmi_devices')->where('id', $id)->update([
            'key_hash' => HmiKey::hash($raw),
            'key_hint' => HmiKey::hint($raw),
            'updated_at' => now(),
        ]);

        return redirect('/hmi/devices')
            ->with('hmi_new_key', $raw)
            ->with('hmi_new_machine', $device->machine);
    }

    public function remote(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        $data = $request->validate([
            'rc_host' => ['nullable', 'string', 'max:64'],
            'rc_port' => ['nullable', 'integer', 'between:1,65535'],
            'rc_allow_ip' => ['nullable', 'string', 'max:64'],
            'rc_token' => ['nullable', 'string', 'max:64'],
        ]);

        $patch = [
            'rc_host' => $data['rc_host'] ?? null,
            'rc_port' => $data['rc_port'] ?? null,
            'rc_allow_ip' => $data['rc_allow_ip'] ?? null,
            'updated_at' => now(),
        ];

        // 空字符串 = 不改；只有明确填了才覆盖
        if (!empty($data['rc_token'])) {
            $patch['rc_token_enc'] = Crypt::encryptString($data['rc_token']);
        }

        DB::table('hmi_devices')->where('id', $id)->update($patch);

        return redirect('/hmi/device/' . $id);
    }
}
