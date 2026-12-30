<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\HmiStation\Http\Middleware\HmiAuth;
use App\Modules\HmiStation\Support\CommCheck;
use App\Modules\HmiStation\Support\HmiKey;
use App\Modules\HmiStation\Support\RcClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 通信配置（W6）：客户自己把一条机台的通信配通，不用等我们去现场。
 *
 * 一张页面按三步走，每步都能独立验证：
 *   1. 站点侧给机器看的东西：上报地址、机器号、key（生成那一次能看见明文）
 *   2. 机器侧给站点看的东西：8899 地址、端口、远程令牌（可代生成，明文只显示一次）
 *   3. 双向自检：A 看最近一次成功上报，B 真连一次 8899 读一条，两条都通才算成功
 *
 * 三条边界（与整站一致）：
 *   - 明文 key / 令牌只在生成那一次显示，库里只有 HMAC / 密文
 *   - 自检也要留审计：真连过一次就是一次真连
 *   - 不允许在页面上自由敲命令，B 通道永远是白名单里的只读一条
 */
class SetupController
{
    public function show(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        $pushUrl = CommCheck::pushUrl((string) url('/'));

        $lastAt = DB::table('hmi_raw_posts')
            ->where('machine', $device->machine)
            ->where('http_status', 200)
            ->orderByDesc('recv_at')
            ->value('recv_at');

        $age = CommCheck::ageSeconds($lastAt === null ? null : (string) $lastAt);

        $a = CommCheck::aState($age === null ? null : (int) $age, $lastAt ? (string) $lastAt : null);

        $hasToken = !empty($device->rc_token_enc);
        $hasRemote = !empty($device->rc_host) && !empty($device->rc_port);
        $b = CommCheck::bState(null, $hasRemote && $hasToken);

        $newKey = (string) $request->session()->get('hmi_new_key', '');
        $newToken = (string) $request->session()->get('hmi_new_token', '');

        return response()
            ->view('hmi::setup', [
                'device' => $device,
                'pushUrl' => $pushUrl,
                'siteUrl' => (string) url('/'),
                'a' => $a,
                'b' => $b,
                'verdict' => CommCheck::verdict($a, $b),
                'hasToken' => $hasToken,
                'newKey' => $newKey,
                'newToken' => $newToken,
                'commands' => CommCheck::commands(
                    (string) $device->machine,
                    $pushUrl,
                    $newKey !== '' ? $newKey : null,
                    $newToken !== '' ? $newToken : null
                ),
                'lastAt' => $lastAt ? (string) $lastAt : null,
                'age' => $age === null ? null : (int) $age,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-TLLOS-Cache', 'BYPASS');
    }

    /** 保存 B 通道参数；同时可按需生成一把新令牌（明文随页面显示一次） */
    public function save(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        if (!HmiAuth::canOperate($this->admin($request))) {
            return back()->withErrors(['rc_host' => '该账号只有查看权限，不能改通信配置']);
        }

        $data = $request->validate([
            'rc_host' => ['nullable', 'string', 'max:64'],
            'rc_port' => ['nullable', 'integer', 'between:1,65535'],
            'rc_allow_ip' => ['nullable', 'string', 'max:64'],
            'rc_token' => ['nullable', 'string', 'max:64'],
            'gen_token' => ['nullable'],
        ]);

        $patch = [
            'rc_host' => $data['rc_host'] ?? null,
            'rc_port' => $data['rc_port'] ?? null,
            'rc_allow_ip' => $data['rc_allow_ip'] ?? null,
            'updated_at' => now(),
        ];

        $plainToken = '';

        if (!empty($data['rc_token'])) {
            $plainToken = (string) $data['rc_token'];
        } elseif (!empty($data['gen_token'])) {
            // 站点代生成：客户不用自己想一个，直接把这里显示的值填到 HMI 的 rc.tok
            $plainToken = HmiKey::generateToken();
        }

        if ($plainToken !== '') {
            $patch['rc_token_enc'] = Crypt::encryptString($plainToken);
        }

        DB::table('hmi_devices')->where('id', $id)->update($patch);

        $redirect = redirect('/hmi/setup/' . $id);

        if ($plainToken !== '') {
            $redirect->with('hmi_new_token', $plainToken);
        }

        return $redirect;
    }

    /** 重置上报 key：明文只在这一次显示 */
    public function rotateKey(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        if (!HmiAuth::canOperate($this->admin($request))) {
            return back()->withErrors(['rc_host' => '该账号只有查看权限，不能重置上报 key']);
        }

        $raw = HmiKey::generate();

        DB::table('hmi_devices')->where('id', $id)->update([
            'key_hash' => HmiKey::hash($raw),
            'key_hint' => HmiKey::hint($raw),
            'updated_at' => now(),
        ]);

        return redirect('/hmi/setup/' . $id)->with('hmi_new_key', $raw);
    }

    /**
     * 双向自检（AJAX）。
     *
     * 返回 {a, b, verdict}；B 每次都是真连一次 8899 并读一条只读命令，
     * 与处置面板走同一个 RcClient，所以这里的结论就是处置通道的结论。
     */
    public function probe(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        if (!$device) {
            return response()->json(['error' => '设备不存在'], 404);
        }

        $lastAt = DB::table('hmi_raw_posts')
            ->where('machine', $device->machine)
            ->where('http_status', 200)
            ->orderByDesc('recv_at')
            ->value('recv_at');
        $age = CommCheck::ageSeconds($lastAt === null ? null : (string) $lastAt);
        $a = CommCheck::aState($age === null ? null : (int) $age, $lastAt ? (string) $lastAt : null);

        $hasRemote = !empty($device->rc_host) && !empty($device->rc_port);
        $token = '';
        if (!empty($device->rc_token_enc)) {
            try {
                $token = Crypt::decryptString($device->rc_token_enc);
            } catch (\Throwable) {
                // 站点密钥变过：密文解不开，按"未配令牌"处理，别把 500 甩给客户
                $token = '';
            }
        }

        $configured = $hasRemote && $token !== '';
        $probe = null;

        if ($configured) {
            $probe = RcClient::probe((string) $device->rc_host, (int) $device->rc_port, $token);
            $this->audit($device, $this->actor($request), $probe);
        }

        $b = CommCheck::bState($probe, $configured);

        return response()->json([
            'a' => $a,
            'b' => $b,
            'verdict' => CommCheck::verdict($a, $b),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** 自检的每一次真连都落审计，和处置面板同一张表 */
    private function audit($device, string $actor, array $probe): void
    {
        try {
            DB::table('hmi_actions')->insert([
                'device_id' => $device->id,
                'machine' => $device->machine,
                'actor' => $actor,
                'cmd' => 'GET safety（通信自检）',
                'result' => $probe['reply'] !== '' ? $probe['reply'] : ('[' . $probe['stage'] . '] ' . (string) $probe['error']),
                'ok' => !empty($probe['ok']),
                'ms' => (int) $probe['ms'],
                'started_at' => now(),
                'ended_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            Log::warning('hmi setup probe audit failed', ['machine' => $device->machine ?? '?']);
        }
    }

    private function admin(Request $request): array
    {
        $admin = $request->attributes->get('hmi_admin') ?: $request->session()->get(HmiAuth::SESSION_KEY);

        return is_array($admin) ? $admin : [];
    }

    private function actor(Request $request): string
    {
        return (string) ($this->admin($request)['username'] ?? 'unknown');
    }
}
