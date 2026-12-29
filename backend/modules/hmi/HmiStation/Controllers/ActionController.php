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
 * 安全上的五个硬约束：
 *   1. 命令只能来自白名单，前端传上来的 verb 必须逐字命中
 *   2. 只有 operate 权限能下发；只有 view 的人点了也留审计（W4-3）
 *   3. 同一台机同时只允许一个请求，后来的排队等，等不到才拒（W3-6）
 *   4. 5 秒内重复点同一条命令，直接回上一次结果，不重复下发（W4-6 防误触）
 *   5. 超时不重发原命令，只补一次 GET safety 复核（重发"停机"等于停两次）
 */
class ActionController
{
    /** 每机每分钟最多 5 次处置，超出提示等待 */
    private const PER_MINUTE = 5;

    /** 同机同命令的合并窗口（秒）：双击、网络重发都落在这个窗口里 */
    private const MERGE_SECONDS = 5;

    /** 排队等锁的上限（秒），超过就明说"还在跑" */
    private const QUEUE_WAIT = 3.0;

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

        $admin = $request->attributes->get('hmi_admin') ?: $request->session()->get(HmiAuth::SESSION_KEY);
        $admin = is_array($admin) ? $admin : [];
        $actor = (string) ($admin['username'] ?? 'unknown');

        // W4-3：只读账号点处置 —— 拒，但必须留审计，否则"谁点过"查不出来
        if (!HmiAuth::canOperate($admin)) {
            $this->record($device, $actor, $verb, false, '权限不足：该账号只有查看权限，命令未下发', 0);

            return response()->json([
                'ok' => false,
                'reply' => '',
                'error' => '该账号只有查看权限，不能下发处置命令',
            ], 403);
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

        // 防误触：同机同命令在窗口内只下发一次，重复点击回上一次的原文。
        // key 里带上地址与令牌指纹 —— 换过令牌/地址后再点，必须真连一次，
        // 否则页面会拿旧结果骗人（"令牌改对了怎么还是 OK"这种误判最要命）。
        $mergeKey = 'hmi:last:' . $device->machine . ':' . sha1($verb . '|' . $device->rc_host . '|' . $device->rc_port . '|' . $device->rc_token_enc);
        $prev = Cache::get($mergeKey);
        if (is_array($prev)) {
            $prev['note'] = '与上次结果相同（' . self::MERGE_SECONDS . ' 秒内重复点击，未重复下发）';

            return response()->json($prev);
        }

        // 频次闸：每机每分钟 5 次。连点 10 次的人不是在处置，是在慌。
        $capKey = 'hmi:cap:' . $device->machine . ':' . now()->format('YmdHi');
        if (Cache::add($capKey, 1, 120) === false) {
            $n = (int) Cache::increment($capKey);
            if ($n > self::PER_MINUTE) {
                return response()->json([
                    'ok' => false,
                    'reply' => '',
                    'error' => '这台机器本分钟已处置 ' . self::PER_MINUTE . ' 次，请等下一分钟再试',
                ], 429);
            }
        }

        $host = (string) $device->rc_host;
        $port = (int) $device->rc_port;

        // 串行：同一台机同一时刻只跑一条命令。后来的排队等，而不是直接撞回去
        $lock = Cache::lock('hmi:rc:' . $device->machine, 15);
        $got = $lock->get();
        if (!$got) {
            $deadline = microtime(true) + self::QUEUE_WAIT;
            while (microtime(true) < $deadline) {
                usleep(150000);
                if ($lock->get()) {
                    $got = true;
                    break;
                }
            }
        }

        if (!$got) {
            return response()->json([
                'ok' => false,
                'reply' => '',
                'error' => '这台机器上一条命令还没回来（已排队 ' . self::QUEUE_WAIT . ' 秒），请稍后再点',
            ], 429);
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

            $this->record($device, $actor, $verb, $result['ok'], $reply !== '' ? $reply : ('[' . $result['stage'] . '] ' . $result['error']), $result['ms']);

            $payload = [
                'ok' => $result['ok'],
                'reply' => $reply,
                'stage' => $result['stage'],
                'ms' => $result['ms'],
                'error' => $result['error'],
                'note' => $note,
            ];

            // 只缓存真连成功的结果：失败要让人能立刻重试，不能被合并吞掉
            if ($result['stage'] === 'done') {
                Cache::put($mergeKey, $payload, self::MERGE_SECONDS);
            }

            return response()->json($payload);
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

    private function record($device, string $actor, string $verb, bool $ok, string $result, int $ms): void
    {
        try {
            DB::table('hmi_actions')->insert([
                'device_id' => $device->id,
                'machine' => $device->machine,
                'actor' => $actor,
                'cmd' => $verb,
                'result' => $result,
                'ok' => $ok,
                'ms' => $ms,
                'started_at' => now(),
                'ended_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            // 审计写失败不能掩盖处置结果，但要留痕到日志
            \Illuminate\Support\Facades\Log::warning('hmi action audit failed', ['machine' => $device->machine ?? '?', 'cmd' => $verb]);
        }
    }
}
