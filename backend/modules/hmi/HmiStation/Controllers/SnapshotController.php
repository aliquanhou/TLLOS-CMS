<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\HmiStation\Support\SnapshotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * P5 设置快照：当前值 + 差异。
 *
 * 页面只有一个，但回答两个问题：
 *   "这台机现在的参数是什么"（当前值，取最新一版展开）
 *   "上次和这次差在哪"（选两版做 diff，只列变化行）
 */
class SnapshotController
{
    /** 现场手动拉一次 */
    public function pull(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        if (!$device) {
            return response()->json(['ok' => false, 'error' => '设备不存在'], 404);
        }

        $key = (string) $request->input('key', '');
        $r = SnapshotService::pull($device, $key);

        return response()->json($r, $r['ok'] ? 200 : 422);
    }

    public function index(Request $request, int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        $key = (string) $request->query('key', 'cd83');
        if (!isset(SnapshotService::KEYS[$key])) {
            $key = 'cd83';
        }

        $versions = DB::table('hmi_snapshots')
            ->select('id', 'snap_key', 'body_hash', 'taken_at')
            ->selectRaw('LENGTH(body) as size')
            ->where('device_id', $device->id)
            ->where('snap_key', $key)
            ->orderByDesc('taken_at')
            ->limit(40)
            ->get();

        $latest = $versions->first();
        $current = [];
        if ($latest) {
            $body = DB::table('hmi_snapshots')->where('id', $latest->id)->value('body');
            $current = SnapshotService::parse((string) $body);
        }

        // 差异：同时给了 a、b 才比
        $diff = null;
        $aId = (int) $request->query('a', 0);
        $bId = (int) $request->query('b', 0);

        if ($aId > 0 && $bId > 0) {
            $a = DB::table('hmi_snapshots')->where('id', $aId)->where('device_id', $device->id)->value('body');
            $b = DB::table('hmi_snapshots')->where('id', $bId)->where('device_id', $device->id)->value('body');
            if ($a !== null && $b !== null) {
                $diff = SnapshotService::diff((string) $a, (string) $b);
            }
        }

        return response()
            ->view('hmi::snapshots', [
                'device' => $device,
                'key' => $key,
                'keys' => SnapshotService::KEYS,
                'versions' => $versions,
                'current' => $current,
                'diff' => $diff,
                'aId' => $aId,
                'bId' => $bId,
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-TLLOS-Cache', 'BYPASS');
    }
}
