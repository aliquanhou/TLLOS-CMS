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
 *   - 出错也只记日志，尽量给 200（拒绝只在鉴权/超限时发生）
 *
 * 鉴权：machine + key，库里只存 HMAC；错 5 次封 600 秒（按 machine 计）。
 */
class IntakeController
{
    /** 站侧接收上限：契约说单条 ≤1400B，这里放大到 4KB 兜住固件多带字段 */
    private const MAX_BODY = 4096;

    private const FAIL_LIMIT = 5;

    private const BAN_SECONDS = 600;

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
        $key = (string) ($body['key'] ?? '');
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

        $banKey = 'hmi:ban:' . $machine;
        if (Cache::get($banKey)) {
            $this->logRaw($machine, $kind, $len, $ip, 429);

            return $this->say(429, 'banned');
        }

        $device = DB::table('hmi_devices')->where('machine', $machine)->first();

        if (!$device || !HmiKey::verify($key, $device->key_hash)) {
            $this->markFail($machine);
            $this->logRaw($machine, $kind, $len, $ip, 401);

            return $this->say(401, 'bad key');
        }

        Cache::forget('hmi:fail:' . $machine);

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
            foreach (['hmi_devices', 'hmi_alarms', 'hmi_beats'] as $t) {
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

        // 去重键：设备时钟 + 代码 + 原文。离线补传的同一条会得到同一个键。
        $dedup = sha1($machine . '|' . $code . '|' . $text . '|' . ($deviceTs?->timestamp ?? $rev ?? ''));

        $exists = DB::table('hmi_alarms')->where('dedup_key', $dedup)->first();
        if ($exists) {
            DB::table('hmi_alarms')->where('id', $exists->id)->increment('dup_count');

            return (int) $exists->id;
        }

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
