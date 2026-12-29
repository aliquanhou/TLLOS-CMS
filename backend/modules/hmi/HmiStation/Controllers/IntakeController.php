<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\HmiStation\Support\HmiKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 设备上报接收（通道 A）。
 *
 * 261 契约里最关键的一条不是字段，是**速度**：设备侧 3 秒超时，
 * 站点必须在 1 秒内返回 200，否则设备认为站点挂了、开始本地补传，
 * 补传洪峰会反过来压垮站点。所以这里的写法是：
 *   - 不做任何网络外呼（不发通知、不连 HMI 的 8899）
 *   - 单条 insert，不事务包大块
 *   - 出错也只记日志，尽量给 200（拒绝只在鉴权/超限/版本不符时发生）
 *
 * 状态码按 261 §10 的验收命令行来，不按"REST 品味"来：
 *   错 key → 403（§10 第 2 条期望 403）
 *   坏 JSON → 400
 *   > 4 KB → 413
 *   单 IP 超 20 req/s → 429
 *   v 不是 1 → 200 + note=unsupported-v，只进 raw_posts，不进业务表
 */
class IntakeController
{
    /** 站侧接收上限：契约说单条 ≤1400B，这里放大到 4KB 兜住固件多带字段 */
    private const MAX_BODY = 4096;

    private const FAIL_LIMIT = 5;

    private const BAN_SECONDS = 600;

    /** W1-6：单 IP 每秒最多 20 条，超出回 429 */
    private const RATE_PER_SEC = 20;

    /** 契约冻结的上报版本；别的版本只留原始报文 */
    private const SUPPORTED_V = 1;

    /** W1-2：同一条报警在这个窗口内重复上报只累加 dup_count */
    private const DEDUP_MINUTES = 5;

    public function push(Request $request)
    {
        $raw = (string) $request->getContent();
        $len = strlen($raw);
        $ip = (string) $request->ip();

        if ($len > self::MAX_BODY) {
            $this->logRaw(null, null, $len, $ip, 413);

            return $this->say(413, 'too large');
        }

        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $this->logRaw(null, null, $len, $ip, 400);

            return $this->say(400, 'bad json');
        }

        $machine = trim((string) ($body['machine'] ?? ''));
        // 真机固件（ui_push.c）把 key 放在请求头里，body 永远没有 key；
        // 联调脚本则习惯塞 body —— 两种都认，头优先（头是固件唯一来源，不能被 body 覆盖）
        $key = trim((string) ($request->header('X-HMI-Key') ?: ($body['key'] ?? '')));
        $kind = (string) ($body['kind'] ?? '');

        // 老固件打 /hmi/alarm 时不带 kind，按报警处理
        if ($kind === '') {
            $kind = str_contains($request->path(), 'alarm') ? 'alarm' : 'beat';
        }
        $kind = in_array($kind, ['alarm', 'beat'], true) ? $kind : 'alarm';

        if ($machine === '' || $key === '') {
            $this->logRaw($machine ?: null, $kind, $len, $ip, 422);

            return $this->say(422, 'machine/key required');
        }

        // 限流放在鉴权之前：洪水先挡住，不给它逐条算 HMAC 的机会
        if ($this->overRate($ip)) {
            $this->logRaw($machine, $kind, $len, $ip, 429);

            return $this->say(429, 'rate limited');
        }

        $banKey = 'hmi:ban:' . $machine;
        if (Cache::get($banKey)) {
            $this->logRaw($machine, $kind, $len, $ip, 429);

            return $this->say(429, 'banned');
        }

        $device = DB::table('hmi_devices')->where('machine', $machine)->first();

        if (!$device || !HmiKey::verify($key, $device->key_hash)) {
            $this->markFail($machine);
            $this->logRaw($machine, $kind, $len, $ip, 403);

            return $this->say(403, 'bad key');
        }

        Cache::forget('hmi:fail:' . $machine);

        // W1-7：版本不认识就只留证，绝不猜着入库 —— 猜错了比不入库更糟
        $v = isset($body['v']) ? (int) $body['v'] : self::SUPPORTED_V;
        if ($v !== self::SUPPORTED_V) {
            $this->logRaw($machine, 'v' . $v, $len, $ip, 200);

            return response()->json(['ok' => true, 'note' => 'unsupported-v']);
        }

        $now = now();

        try {
            if ($kind === 'alarm') {
                $id = $this->storeAlarm($machine, $body, $now);
                $this->touchDevice($device->id, $body, $now);
            } else {
                $id = $this->storeBeat($machine, $body, $now);
                $this->touchDevice($device->id, $body, $now);
            }
        } catch (\Throwable $e) {
            // 入库失败也不能让设备端重试风暴：记日志、回 200，人工补
            Log::warning('hmi intake failed: ' . $e->getMessage(), ['machine' => $machine, 'kind' => $kind]);

            return $this->say(200, 'logged', 0);
        }

        $this->logRaw($machine, $kind, $len, $ip, 200);

        return $this->say(200, 'ok', $id);
    }

    public function health()
    {
        $db = 'ok';
        $tables = [];

        try {
            DB::select('select 1');
            foreach (['hmi_devices', 'hmi_alarms', 'hmi_beats', 'hmi_actions', 'hmi_snapshots'] as $t) {
                $tables[$t] = \Illuminate\Support\Facades\Schema::hasTable($t);
            }
        } catch (\Throwable $e) {
            $db = 'fail: ' . $e->getMessage();
        }

        $ok = $db === 'ok' && !in_array(false, $tables, true);

        return response()->json([
            'ok' => $ok,
            'db' => $db,
            'tables' => $tables,
            'time' => now()->toDateTimeString(),
        ], $ok ? 200 : 503);
    }

    /**
     * W5-1：/metrics 的数字版。
     *
     * 只给值班看得懂的几个数，不做 Prometheus 格式 —— 需求书要的是"数字与接口一致"，
     * P6 页面直接吃这个 JSON，不另算一遍，所以页面永远不会和接口打架。
     */
    public function metrics()
    {
        $now = now();
        $offline = $now->copy()->subSeconds(150);

        return response()->json([
            'online' => DB::table('hmi_devices')->where('last_seen_at', '>=', $offline)->count(),
            'offline' => DB::table('hmi_devices')
                ->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', $offline))
                ->count(),
            'devices' => DB::table('hmi_devices')->count(),
            'alarms_today' => DB::table('hmi_alarms')->where('recv_at', '>=', $now->copy()->startOfDay())->count(),
            'alarms_open' => DB::table('hmi_alarms')->where('handled', false)->count(),
            'actions_today' => DB::table('hmi_actions')->where('started_at', '>=', $now->copy()->startOfDay())->count(),
            'last_beat_at' => (string) (DB::table('hmi_beats')->max('recv_at') ?? ''),
            'last_snapshot_at' => (string) (DB::table('hmi_snapshots')->max('taken_at') ?? ''),
            'time' => $now->toDateTimeString(),
        ]);
    }

    private function storeAlarm(string $machine, array $body, $now): int
    {
        $code = mb_substr((string) ($body['code'] ?? ''), 0, 32);
        $text = mb_substr((string) ($body['text'] ?? ''), 0, 512);
        $item = mb_substr((string) ($body['item'] ?? ''), 0, 64);
        $rev = isset($body['rev']) ? (int) $body['rev'] : null;
        $rpm = isset($body['rpm']) ? (float) $body['rpm'] : null;

        $deviceTs = null;
        if (!empty($body['ts'])) {
            try {
                $deviceTs = \Illuminate\Support\Carbon::parse((string) $body['ts']);
            } catch (\Throwable) {
                $deviceTs = null;
            }
        }

        // W1-2：同机、同码、5 分钟内、还没人处理的，视作同一条，只累加 dup_count。
        // 这样设备端"补传 + 实时"两条都到了，值班只会看到一条，不会被刷屏。
        $recent = DB::table('hmi_alarms')
            ->where('machine', $machine)
            ->where('code', $code)
            ->where('handled', false)
            ->where('recv_at', '>=', $now->copy()->subMinutes(self::DEDUP_MINUTES))
            ->orderByDesc('id')
            ->first();

        if ($recent) {
            DB::table('hmi_alarms')->where('id', $recent->id)->increment('dup_count');

            return (int) $recent->id;
        }

        // 离线补传的同一条（间隔超过 5 分钟）靠 dedup_key 兜住，不重复上墙
        $dedup = sha1($machine . '|' . $code . '|' . $text . '|' . ($deviceTs?->timestamp ?? $rev ?? ''));

        $exists = DB::table('hmi_alarms')->where('dedup_key', $dedup)->first();
        if ($exists) {
            DB::table('hmi_alarms')->where('id', $exists->id)->increment('dup_count');

            return (int) $exists->id;
        }

        try {
            return (int) DB::table('hmi_alarms')->insertGetId([
                'machine' => $machine,
                'code' => $code,
                'item' => $item,
                'text' => $text,
                'rev' => $rev,
                'rpm' => $rpm,
                'device_ts' => $deviceTs,
                'recv_at' => $now,
                'dedup_key' => $dedup,
                'dup_count' => 1,
                'handled' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable) {
            // 并发插入撞了唯一键：说明另一个请求刚写进去，转成累加
            $row = DB::table('hmi_alarms')->where('dedup_key', $dedup)->first();
            if ($row) {
                DB::table('hmi_alarms')->where('id', $row->id)->increment('dup_count');

                return (int) $row->id;
            }

            throw new \RuntimeException('alarm insert failed');
        }
    }

    private function storeBeat(string $machine, array $body, $now): int
    {
        return (int) DB::table('hmi_beats')->insertGetId([
            'machine' => $machine,
            'rpm' => isset($body['rpm']) ? (float) $body['rpm'] : null,
            'rev' => isset($body['rev']) ? (int) $body['rev'] : null,
            'state' => mb_substr((string) ($body['state'] ?? ''), 0, 16),
            'recv_at' => $now,
        ]);
    }

    private function touchDevice(int $id, array $body, $now): void
    {
        $patch = ['last_seen_at' => $now, 'updated_at' => $now];

        if (isset($body['rpm'])) {
            $patch['rpm'] = (float) $body['rpm'];
        }
        if (isset($body['rev'])) {
            $patch['rev'] = (int) $body['rev'];
        }
        if (!empty($body['state'])) {
            $patch['state'] = mb_substr((string) $body['state'], 0, 16);
        }

        DB::table('hmi_devices')->where('id', $id)->update($patch);
    }

    private function markFail(string $machine): void
    {
        $key = 'hmi:fail:' . $machine;

        // Cache::increment 在键不存在时会返回 false，先 add 兜住
        if (Cache::add($key, 1, self::BAN_SECONDS) === false) {
            $n = (int) Cache::increment($key);
            if ($n >= self::FAIL_LIMIT) {
                Cache::put('hmi:ban:' . $machine, 1, self::BAN_SECONDS);
                Log::warning('hmi machine banned for bad key: ' . $machine);
            }
        }
    }

    /**
     * W1-6：按 IP 的秒级滑动窗口。
     * 用"秒"做桶而不是精确滑动窗口：一秒 20 条的阈值下，桶误差可以忽略，
     * 而精确窗口要额外存时间戳列表，洪水时本身就是负担。
     */
    private function overRate(string $ip): bool
    {
        if ($ip === '') {
            return false;
        }

        // 阈值三级取值：运行时 config（测试/压测用）→ 环境变量（现场调）→ 契约默认 20
        $limit = (int) (config('hmi.rate_per_sec') ?? (env('HMI_RATE_PER_SEC') ?: self::RATE_PER_SEC));

        $key = 'hmi:rl:' . sha1($ip) . ':' . now()->format('YmdHis');

        if (Cache::add($key, 1, 2) === false) {
            return (int) Cache::increment($key) > $limit;
        }

        return false;
    }

    private function logRaw(?string $machine, ?string $kind, int $len, string $ip, int $status): void
    {
        try {
            DB::table('hmi_raw_posts')->insert([
                'machine' => $machine,
                'kind' => $kind,
                'body_len' => $len,
                'src_ip' => $ip,
                'http_status' => $status,
                'recv_at' => now(),
            ]);
        } catch (\Throwable) {
            // 流水表写失败不影响主链路
        }
    }

    private function say(int $status, string $message, int $id = 0)
    {
        return response()->json(
            $id > 0 ? ['ok' => $status === 200, 'msg' => $message, 'id' => $id] : ['ok' => $status === 200, 'msg' => $message],
            $status
        );
    }
}
