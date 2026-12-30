<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-05：回收站自动清理
 *
 * 删掉的内容先留在回收站，超过保留期才真删——但「超过」这条线必须由系统自己执行，
 * 否则回收站会无限长大，而运营不会记得手动清。
 *
 * 用法：
 *   php artisan content:prune-trash                 # 按设置里的保留天数（默认 30）
 *   php artisan content:prune-trash --days=7
 *   php artisan content:prune-trash --dry-run       # 只看会删谁，不动库
 */
class PruneTrashCommand extends Command
{
    protected $signature = 'content:prune-trash
        {--days=0 : 保留天数，0 表示用设置里的 trash_retention_days（默认 30）}
        {--dry-run : 只统计不删除}';

    protected $description = '清理回收站里超过保留期的内容';

    public function handle(): int
    {
        if (!Schema::hasTable('posts')) {
            $this->warn('posts 表不存在，跳过');

            return self::SUCCESS;
        }

        $days = (int) $this->option('days');
        if ($days <= 0) {
            $days = (int) (setting('trash_retention_days') ?: 30);
        }
        $days = max(1, $days);

        $cutoff = now()->subDays($days);
        $dry = (bool) $this->option('dry-run');

        $query = DB::table('posts')->whereNotNull('deleted_at')->where('deleted_at', '<', $cutoff);
        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info('回收站没有超过 ' . $days . ' 天的内容，无需清理');

            return self::SUCCESS;
        }

        if ($dry) {
            $this->info('将清理 ' . $count . ' 条（' . $days . ' 天前删除，早于 ' . $cutoff->toDateTimeString() . '），--dry-run 未执行删除');
            foreach ((clone $query)->limit(10)->get(['id', 'title', 'post_type', 'deleted_at']) as $row) {
                $this->line('  #' . $row->id . ' [' . $row->post_type . '] ' . $row->title . ' — 删除于 ' . $row->deleted_at);
            }

            return self::SUCCESS;
        }

        $ids = (clone $query)->pluck('id')->all();

        DB::transaction(function () use ($ids) {
            foreach (['post_revisions', 'post_relations', 'post_term'] as $table) {
                if (Schema::hasTable($table)) {
                    $column = $table === 'post_relations' ? 'post_id' : 'post_id';
                    DB::table($table)->whereIn($column, $ids)->delete();
                }
            }
            if (Schema::hasTable('comments')) {
                DB::table('comments')->whereIn('post_id', $ids)->delete();
            }
            DB::table('posts')->whereIn('id', $ids)->delete();
        });

        $this->info('已清理 ' . count($ids) . ' 条回收站内容（保留期 ' . $days . ' 天）');

        return self::SUCCESS;
    }
}
