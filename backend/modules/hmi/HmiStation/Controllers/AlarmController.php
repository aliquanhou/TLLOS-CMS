<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\HmiStation\Http\Middleware\HmiAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 报警流的人工处置：标记已处理、留处理人。
 *
 * 不做"自动闭环"：报警是不是真解决了，只有人知道。
 * 所以这里只记"谁在什么时候说它好了"，不根据心跳自动改状态。
 */
class AlarmController
{
    public function handle(Request $request, int $id)
    {
        $alarm = DB::table('hmi_alarms')->where('id', $id)->first();
        if (!$alarm) {
            return back()->withErrors(['alarm' => '报警不存在']);
        }

        $admin = $request->session()->get(HmiAuth::SESSION_KEY);
        $actor = (string) ($admin['username'] ?? 'unknown');

        $undo = $request->boolean('undo');

        DB::table('hmi_alarms')->where('id', $id)->update([
            'handled' => !$undo,
            'handled_by' => $undo ? null : $actor,
            'handled_at' => $undo ? null : now(),
            'updated_at' => now(),
        ]);

        return back();
    }
}
