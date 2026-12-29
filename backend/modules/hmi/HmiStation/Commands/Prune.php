<?php

namespace App\Modules\HmiStation\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 数据保留策略。
 *
 * 分三种活法：
 *   hmi_beats     明细只留几天（趋势靠小时表），否则一年就上千万行
 *   hmi_raw_posts 流水留一个月，只为排障对账
 *   hmi_alarms / hmi_actions / hmi_snapshots  永久留 —— 这是售后证据，不许自动删
 */
class Prune extends Command
{
    protected $signature = 'hmi:prune {--beats-days=3} {--raw-days=30} {--dry}';

    protected $description = '清理心跳明细与上报流水（报警、处置、快照永久保留）';

    public function handle(): int
    {
        $beatsDays = max(1, (int) $this->option('beats-days'));
        $rawDays = max(1, (int) $this->option('raw-days'));
        $dry = (bool) $this->option('dry');

        $beatsBefore = now()->subDays($beatsDays);
        $rawBefore = now()->subDays($rawDays);

        $beats = DB::table('hmi_beats')->where('recv_at', '<', $beatsBefore)->count();
        $raw = DB::table('hmi_raw_posts')->where('recv_at', '<', $rawBefore)->count();

        if ($dry) {
            $this->info(sprintf('[演练] 将删心跳明细 %d 行、上报流水 %d 行', $beats, $raw));

            return self::SUCCESS;
        }

        // 只删已被小时表覆盖的明细：留 3 天余量，聚合任务跑漏了也不会丢趋势
        $deletedBeats = DB::table('hmi_beats')->where('recv_at', '<', $beatsBefore)->delete();
        $deletedRaw = DB::table('hmi_raw_posts')->where('recv_at', '<', $rawBefore)->delete();

        $this->info(sprintf('已清理：心跳明细 %d 行、上报流水 %d 行', $deletedBeats, $deletedRaw));

        return self::SUCCESS;
    }
}
