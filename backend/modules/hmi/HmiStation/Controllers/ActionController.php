<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\HmiStation\Http\Middleware\HmiAuth;
use App\Modules\HmiStation\Support\RcClient;
use App\Modules\HmiStation\Support\RcCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * 处置执行与操作审计（P3 的下半、P4）。
 *
 * 售后场景的核心就在这一个控制器：客户说"机器不对劲"，工程师在后台点一下，
 * 拿到的是 HMI 当下回的原文，不是我们翻译过的结论。
 *
 * 安全上的四个硬约束：
 *   1. 命令只能来自白名单，前端传上来的 verb 必须逐字命中
 *   2. 同一台机同时只允许一个请求（HMI 是一行一回，并发会串话）
 *   3. 超时不重发原命令，只补一次 GET safety 复核（重发"停机"等于停两次）
 *   4. 每次处置都落 hmi_actions，原文永久留 —— HMI 侧只有 200 条滚动日志
 */
class ActionController
{
    public function exec(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        if (!$device) {
            return response()->json(['ok' => false, 'reply' => '', 'error' => '设备不存在'], 404);
        }

        $verb = (string) $request->input('verb', '');
        if (!RcCommands::has($verb)) {
            return response()->json(['ok' => false, 'reply' => '', 'error' => '命令不在白名单内'], 422);
        }

        if (empty($device->rc_host) || empty($device->rc_port)) {
            return response()->json(['ok' => false, 'reply' => '', 'error' => '这台机器还没配远程地址'], 422);
        }

        try {
            $token = $device->rc_token_enc ? Crypt::decryptString($device->rc_token_enc) : '';
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'reply' => '', 'error' => '远程令牌无法解密（站点密钥可能变过），请重新填写令牌'], 422);
        }

        if ($token === '') {
            return response()->json(['ok' => false, 'reply' => '', 'error' => '这台机器还没设置远程令牌'], 422);
        }

        $admin = $request->attributes->get('hmi_admin') ?: $request->session()->get(HmiAuth::SESSION_KEY);
        $actor = (string) ($admin['username'] ?? 'unknown');

        $host = (string) $device->rc_host;
        $port = (int) $device->rc_port;

        // 串行：同一台机同一时刻只跑一条命令
        $lock = Cache::lock('hmi:rc:' . $device->machine, 10);

        if (!$lock->get()) {
            return response()->json(['ok' => false, 'reply' => '', 'error' => '这台机器上一条命令还没回来，稍后再点'], 429);
        }

        $startedAt = now();

        try {
            $result = RcClient::run($host, $port, $token, $verb);

            $reply = $result['reply'];
            $note = '';

            // 超时只复核、不重发：重发一条"停机"就是两次停机指令
            if ($result['stage'] === 'timeout') {
                $recheck = RcClient::run($host, $port, $token, 'GET safety');
                $note = '命令超时，已复核一次（未重发原命令）';
                $reply .= "\n[复核 GET safety] " . ($recheck['reply'] !== '' ? $recheck['reply'] : ($recheck['error'] ?? '无响应'));
            }

            DB::table('hmi_actions')->insert([
                'device_id' => $device->id,
                'machine' => $device->machine,
                'actor' => $actor,
                'cmd' => $verb,
                'result' => $reply !== '' ? $reply : ('[' . $result['stage'] . '] ' . $result['error']),
                'ok' => $result['ok'],
                'ms' => $result['ms'],
                'started_at' => $startedAt,
                'ended_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'ok' => $result['ok'],
                'reply' => $reply,
                'stage' => $result['stage'],
                'ms' => $result['ms'],
                'error' => $result['error'],
                'note' => $note,
            ]);
        } finally {
            $lock->release();
        }
    }

    /** P4 操作审计：谁 / 何时 / 哪台机 / 发了什么 / 回了什么 / 耗时 */
    public function index(Request $request)
    {
        $q = DB::table('hmi_actions');

        $machine = trim((string) $request->query('machine', ''));
        $actor = trim((string) $request->query('actor', ''));
        $days = (int) $request->query('days', 7);

        if ($machine !== '') {
            $q->where('machine', 'like', '%' . $machine . '%');
        }
        if ($actor !== '') {
            $q->where('actor', 'like', '%' . $actor . '%');
        }
        if ($days > 0) {
            $q->where('started_at', '>=', now()->subDays($days));
        }

        $page = $q->orderByDesc('started_at')->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return response()
            ->view('hmi::actions', [
                'page' => $page,
                'machine' => $machine,
                'actor' => $actor,
                'days' => $days,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-TLLOS-Cache', 'BYPASS');
    }
}
