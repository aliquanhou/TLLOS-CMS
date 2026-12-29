<?php

namespace App\Modules\HmiStation\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 值守台的页面：总览、报警流、单机详情、站点自检。
 *
 * 在线判定放在服务端算（150 秒），不交给浏览器 —— 页面开着不动时，
 * 状态也不能自己骗自己。
 */
class PageController
{
    /** 超过这么久没心跳就算离线，与 261 契约一致 */
    private const OFFLINE_SECONDS = 150;

    public function overview()
    {
        $now = now();
        $devices = DB::table('hmi_devices')->orderBy('machine')->get();

        $rows = $devices->map(function ($d) use ($now) {
            $age = $d->last_seen_at ? $now->diffInSeconds($d->last_seen_at) : null;
            $d->age = $age;
            $d->online = $age !== null && $age <= self::OFFLINE_SECONDS;
            return $d;
        });

        $today = $now->copy()->startOfDay();

        return $this->page('hmi::overview', [
            'rows' => $rows,
            'stat' => [
                'total' => $rows->count(),
                'online' => $rows->where('online', true)->count(),
                'offline' => $rows->where('online', false)->count(),
                'alarm_today' => DB::table('hmi_alarms')->where('recv_at', '>=', $today)->count(),
                'alarm_open' => DB::table('hmi_alarms')->where('handled', false)->count(),
            ],
            'latest' => DB::table('hmi_alarms')->orderByDesc('recv_at')->limit(10)->get(),
        ]);
    }

    public function alarms(Request $request)
    {
        $machine = trim((string) $request->query('machine', ''));
        $only = (string) $request->query('only', '');

        $q = DB::table('hmi_alarms');
        if ($machine !== '') {
            $q->where('machine', 'like', '%' . $machine . '%');
        }
        if ($only === 'open') {
            $q->where('handled', false);
        }

        $page = $q->orderByDesc('recv_at')->orderByDesc('id')->simplePaginate(50)->withQueryString();

        return $this->page('hmi::alarms', [
            'page' => $page,
            'machine' => $machine,
            'only' => $only,
        ]);
    }

    public function device(int $id)
    {
        $device = DB::table('hmi_devices')->where('id', $id)->first();
        abort_if(!$device, 404, '设备不存在');

        $age = $device->last_seen_at ? now()->diffInSeconds($device->last_seen_at) : null;

        return $this->page('hmi::device', [
            'device' => $device,
            'age' => $age,
            'online' => $age !== null && $age <= self::OFFLINE_SECONDS,
            'alarms' => DB::table('hmi_alarms')->where('machine', $device->machine)->orderByDesc('recv_at')->limit(20)->get(),
            'beats' => DB::table('hmi_beats')->where('machine', $device->machine)->orderByDesc('recv_at')->limit(30)->get(),
            'snapshots' => DB::table('hmi_snapshots')->where('device_id', $device->id)->orderByDesc('taken_at')->limit(10)->get(),
            'actions' => DB::table('hmi_actions')->where('device_id', $device->id)->orderByDesc('started_at')->limit(20)->get(),
            'hasToken' => !empty($device->rc_token_enc),
        ]);
    }

    public function system()
    {
        $counts = [];
        foreach (['hmi_devices', 'hmi_alarms', 'hmi_beats', 'hmi_snapshots', 'hmi_actions', 'hmi_raw_posts'] as $t) {
            $counts[$t] = DB::table($t)->count();
        }

        return $this->page('hmi::system', [
            'counts' => $counts,
            'raw' => DB::table('hmi_raw_posts')->orderByDesc('recv_at')->limit(20)->get(),
            'php' => PHP_VERSION,
            'app' => (string) config('app.name'),
        ]);
    }

    /**
     * 统一出口：view() 本身只是 View 对象，加响应头必须走 response()->view()。
     * 值守台一律 no-store —— 机台状态不能被浏览器或中间层留存。
     */
    private function page(string $view, array $data)
    {
        return response()
            ->view($view, $data)
            ->header('Cache-Control', 'no-store, private')
            ->header('X-TLLOS-Cache', 'BYPASS');
    }
}
