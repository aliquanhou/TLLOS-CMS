<?php

namespace App\Modules\HmiStation\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 心跳小时聚合。
 *
 * 明细心跳 90 天后会被清掉，趋势图靠这张小时表撑着。
 * 聚合是幂等的：同一小时重复跑只是覆盖同一行。
 */
class AggregateBeats extends Command
{
    protected $signature = 'hmi:aggregate {--hours=1 : 往前聚合几个小时}';

    protected $description = '把心跳明细聚合成小时统计（同小时重复执行会覆盖）';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $done = 0;

        for ($i = $hours; $i >= 1; $i--) {
            $from = now()->subHours($i)->startOfHour();
            $to = $from->copy()->addHour();
            $label = $from->format('Y-m-d H:00:00');

            $rows = DB::table('hmi_beats')
                ->select('machine')
                ->selectRaw('count(*) as beats')
                ->selectRaw('avg(rpm) as avg_rpm')
                ->selectRaw('max(rpm) as max_rpm')
                ->selectRaw("sum(case when state in ('RUNNING','READY') then 1 else 0 end) as ok_beats")
                ->where('recv_at', '>=', $from)
                ->where('recv_at', '<', $to)
                ->groupBy('machine')
                ->get();

            foreach ($rows as $r) {
                DB::table('hmi_beats_hourly')->updateOrInsert(
                    ['machine' => $r->machine, 'hour_at' => $label],
                    [
                        'beats' => (int) $r->beats,
                        'ok_beats' => (int) $r->ok_beats,
                        'avg_rpm' => round((float) $r->avg_rpm, 2),
                        'max_rpm' => round((float) $r->max_rpm, 2),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
                $done++;
            }
        }

        $this->info('聚合完成：' . $done . ' 行');

        return self::SUCCESS;
    }
}
