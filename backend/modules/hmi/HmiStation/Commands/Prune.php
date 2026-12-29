<?php

namespace App\Modules\HmiStation\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 数据保留策略（W5-5）。
 *
 * 分四种活法：
 *   hmi_beats     明细只留几天（趋势靠小时表），否则一年就上千万行
 *   hmi_raw_posts 流水留一个月，只为排障对账
 *   hmi_alarms    已处理的留 90 天，**未处理的一条不删** —— 没解决的故障不能因为过期消失
 *   hmi_actions / hmi_snapshots  永久留 —— 这是售后证据
 *
 * 为什么报警要分 handled 判断：261 写的是"alarms 90 d"，
 * 但直接按天删会把三台机压着没人认领的老故障一起清掉，
 * 那正是最该被翻出来的东西。所以只删已经有人认领过的。
 */
class Prune extends Command
{
    protected $signature = 'hmi:prune {--beats-days=3} {--raw-days=30} {--alarm-days=90} {--dry}';

    protected $description = '清理心跳明细、上报流水与已处理报警（未处理报警与处置审计永久保留）';

    public function handle(): int
    {
        $beatsDays = max(1, (int) $this->option('beats-days'));
        $rawDays = max(1, (int) $this->option('raw-days'));
        $alarmDays = (int) $this->option('alarm-days');
        $dry = (bool) $this->option('dry');

        $beatsBefore = now()->subDays($beatsDays);
        $rawBefore = now()->subDays($rawDays);
        $alarmBefore = $alarmDays > 0 ? now()->subDays($alarmDays) : null;

        $beats = DB::table('hmi_beats')->where('recv_at', '<', $beatsBefore)->count();
        $raw = DB::table('hmi_raw_posts')->where('recv_at', '<', $rawBefore)->count();
        $alarms = $alarmBefore
            ? DB::table('hmi_alarms')->where('handled', true)->where('recv_at', '<', $alarmBefore)->count()
            : 0;

        if ($dry) {
            $this->info(sprintf(
                '[演练] 将删心跳明细 %d 行、上报流水 %d 行、已处理报警 %d 行（未处理报警不删）',
                $beats,
                $raw,
                $alarms
            ));

            return self::SUCCESS;
        }

        // 只删已被小时表覆盖的明细：留几天余量，聚合任务跑漏了也不会丢趋势
        $deletedBeats = DB::table('hmi_beats')->where('recv_at', '<', $beatsBefore)->delete();
        $deletedRaw = DB::table('hmi_raw_posts')->where('recv_at', '<', $rawBefore)->delete();
        $deletedAlarms = 0;

        if ($alarmBefore) {
            $deletedAlarms = DB::table('hmi_alarms')
                ->where('handled', true)
                ->where('recv_at', '<', $alarmBefore)
                ->delete();
        }

        $this->info(sprintf(
            '已清理：心跳明细 %d 行、上报流水 %d 行、已处理报警 %d 行',
            $deletedBeats,
            $deletedRaw,
            $deletedAlarms
        ));

        return self::SUCCESS;
    }
}
