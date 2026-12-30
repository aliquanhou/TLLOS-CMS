<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 定时发布执行器（W-10）
 *
 * status=4（定时发布）且 published_at <= now() → status=1，并补被正文发布时间缺失的情况。
 * 每分钟跑一次，注册在 routes/console.php。
 */
class PublishScheduledPosts extends Command
{
    protected $signature = 'content:publish-scheduled {--dry : 只统计不更新}';

    protected $description = '把到点的定时内容转为已发布';

    public function handle(): int
    {
        $now = now();

        $query = DB::table('posts')
            ->whereNull('deleted_at')
            ->where('status', 4)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now);

        $count = (clone $query)->count();

        if ($this->option('dry')) {
            $this->info("待发布：{$count} 条（演练模式，未写库）");

            return self::SUCCESS;
        }

        if ($count === 0) {
            $this->line('没有到点的定时内容');

            return self::SUCCESS;
        }

        $ids = (clone $query)->pluck('id')->all();

        DB::table('posts')->whereIn('id', $ids)->update([
            'status'     => 1,
            'updated_at' => $now,
        ]);

        $this->info('已发布 ' . count($ids) . ' 条：' . implode(',', $ids));

        return self::SUCCESS;
    }
}
