<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 按累计积分评估会员等级。
 *
 * 口径（与 OrderPaidService 一致）：
 *   - 依据 user_levels.min_points 判定，取 min_points <= 当前积分 的最高档
 *   - 只升不降，避免积分消耗后被批量降级
 *   - 日志写入 user_level_logs(from_level_id / to_level_id)
 */
class EvaluateUserLevels extends Command
{
    protected $signature = 'user:evaluate-levels
                            {--allow-downgrade : 允许降级（默认只升不降）}
                            {--dry-run : 只打印不写库}';

    protected $description = '按累计积分评估会员等级（只升不降）';

    public function handle()
    {
        $allowDowngrade = (bool) $this->option('allow-downgrade');
        $dryRun = (bool) $this->option('dry-run');

        $levels = DB::table('user_levels')
            ->where('status', 1)
            ->orderBy('min_points', 'asc')
            ->get();

        if ($levels->isEmpty()) {
            $this->error('没有可用的用户等级');
            return 1;
        }

        $upgraded = 0;
        $downgraded = 0;
        $unchanged = 0;

        DB::table('users')->orderBy('id')->chunkById(500, function ($users) use ($levels, $allowDowngrade, $dryRun, &$upgraded, &$downgraded, &$unchanged) {
            foreach ($users as $user) {
                $points = (int) ($user->points ?? 0);

                $target = null;
                foreach ($levels as $level) {
                    if ($points >= (int) $level->min_points) {
                        $target = $level;
                    }
                }
                if (!$target) {
                    continue;
                }

                $currentLevelId = (int) ($user->level_id ?? 0);
                if ($currentLevelId === (int) $target->id) {
                    $unchanged++;
                    continue;
                }

                $current = $currentLevelId > 0
                    ? $levels->firstWhere('id', $currentLevelId)
                    : null;

                $isUp = !$current || (int) $target->level > (int) $current->level;
                if (!$isUp && !$allowDowngrade) {
                    $unchanged++;
                    continue;
                }

                $fromName = $current->name ?? '无等级';
                $this->line("用户ID:{$user->id} {$fromName} -> {$target->name}（积分 {$points}）");

                if (!$dryRun) {
                    DB::table('users')->where('id', $user->id)->update([
                        'level_id'   => $target->id,
                        'updated_at' => now(),
                    ]);

                    DB::table('user_level_logs')->insert([
                        'user_id'       => $user->id,
                        'from_level_id' => $currentLevelId ?: null,
                        'to_level_id'   => $target->id,
                        'reason'        => $isUp ? '积分自动升级' : '积分自动降级',
                        'operator_type' => 'system',
                        'operator_id'   => 0,
                        'created_at'    => now(),
                        'updated_at'    => now(),
                    ]);

                    if ($isUp) {
                        DB::table('user_notifications')->insert([
                            'user_id'    => $user->id,
                            'title'      => '等级升级通知',
                            'content'    => "恭喜您！您的会员等级已从【{$fromName}】升级为【{$target->name}】，享受更多专属权益。",
                            'type'       => 'level',
                            'is_read'    => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                $isUp ? $upgraded++ : $downgraded++;
            }
        });

        $this->info("评估完成：升级 {$upgraded} 人，降级 {$downgraded} 人，不变 {$unchanged} 人" . ($dryRun ? '（dry-run 未写库）' : ''));
        return 0;
    }
}
