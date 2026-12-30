<?php

namespace App\Core\Ops;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 站点健康检查（V-04）
 *
 * 一处判定，两个出口：`/healthz` 给监控用，`tllos:doctor` 给运维用。
 * 两边必须同源，否则会出现「页面说正常、命令行说异常」这种没人敢信的局面。
 *
 * 检查项只列「能自动判定的硬事实」：PHP 版本、目录可写、磁盘余量、
 * 数据库连接、待跑迁移、缓存读写、调度心跳、队列积压。
 * 每一项给 level（ok / warn / fail）与一句人话说明。
 */
class HealthService
{
    public function check(): array
    {
        $items = [
            $this->php(),
            $this->writable(),
            $this->disk(),
            $this->database(),
            $this->migrations(),
            $this->cache(),
            $this->scheduler(),
            $this->publishing(),
            $this->queue(),
        ];

        $fails = count(array_filter($items, fn ($i) => $i['level'] === 'fail'));
        $warns = count(array_filter($items, fn ($i) => $i['level'] === 'warn'));

        return [
            'status' => $fails > 0 ? 'fail' : ($warns > 0 ? 'warn' : 'ok'),
            'checked_at' => now()->toDateTimeString(),
            'counts' => ['ok' => count($items) - $fails - $warns, 'warn' => $warns, 'fail' => $fails],
            'items' => $items,
        ];
    }

    protected function item(string $key, string $label, string $level, string $detail, $value = null): array
    {
        return compact('key', 'label', 'level', 'detail', 'value');
    }

    protected function php(): array
    {
        $v = PHP_VERSION;
        $ok = version_compare($v, '8.2.0', '>=');

        return $this->item('php', 'PHP 版本', $ok ? 'ok' : 'fail', '当前 ' . $v . '，要求 ≥ 8.2', $v);
    }

    protected function writable(): array
    {
        $bad = [];
        foreach ([storage_path(), storage_path('app'), storage_path('logs'), storage_path('framework'), base_path('bootstrap/cache')] as $dir) {
            if (!is_dir($dir) || !is_writable($dir)) {
                $bad[] = str_replace(base_path() . '/', '', $dir);
            }
        }

        return $this->item(
            'writable',
            '目录可写',
            $bad === [] ? 'ok' : 'fail',
            $bad === [] ? 'storage 与 bootstrap/cache 均可写' : '不可写：' . implode('、', $bad),
            $bad
        );
    }

    protected function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $freeMb = $free ? (int) round($free / 1024 / 1024) : null;

        if ($freeMb === null) {
            return $this->item('disk', '磁盘余量', 'warn', '读取不到磁盘余量');
        }

        $level = $freeMb < 200 ? 'fail' : ($freeMb < 1024 ? 'warn' : 'ok');

        return $this->item('disk', '磁盘余量', $level, $freeMb . ' MB 可用', $freeMb);
    }

    protected function database(): array
    {
        $t0 = microtime(true);
        try {
            DB::select('select 1');
            $ms = round((microtime(true) - $t0) * 1000, 1);

            return $this->item('database', '数据库', $ms > 500 ? 'warn' : 'ok', '连接正常，耗时 ' . $ms . ' ms', $ms);
        } catch (Throwable $e) {
            return $this->item('database', '数据库', 'fail', '连接失败：' . $e->getMessage());
        }
    }

    protected function migrations(): array
    {
        try {
            $files = glob(database_path('migrations/*.php')) ?: [];
            $ran = Schema::hasTable('migrations')
                ? DB::table('migrations')->pluck('migration')->all()
                : [];

            $pending = 0;
            foreach ($files as $f) {
                if (!in_array(basename($f, '.php'), $ran, true)) {
                    $pending++;
                }
            }

            return $this->item(
                'migrations',
                '数据库迁移',
                $pending === 0 ? 'ok' : 'warn',
                $pending === 0 ? '全部已执行（' . count($files) . ' 个）' : $pending . ' 个迁移未执行，请跑 php artisan migrate',
                $pending
            );
        } catch (Throwable $e) {
            return $this->item('migrations', '数据库迁移', 'warn', '检查失败：' . $e->getMessage());
        }
    }

    protected function cache(): array
    {
        try {
            $key = 'tllos:health:' . uniqid('', true);
            Cache::put($key, '1', 10);
            $ok = Cache::get($key) === '1';
            Cache::forget($key);

            return $this->item(
                'cache',
                '缓存',
                $ok ? 'ok' : 'fail',
                $ok ? '读写正常（驱动 ' . config('cache.default') . '）' : '写入后读不回来',
                config('cache.default')
            );
        } catch (Throwable $e) {
            return $this->item('cache', '缓存', 'fail', '异常：' . $e->getMessage());
        }
    }

    /** 调度心跳：cron 每分钟跑 schedule:run，心跳任务写这个键；没有心跳说明 cron 没配或调度没跑 */
    protected function scheduler(): array
    {
        $beat = Cache::get('tllos:schedule:heartbeat');

        if (!$beat) {
            return $this->item('scheduler', '定时任务', 'warn', '没有心跳记录。检查服务器 cron 是否执行 schedule:run');
        }

        $ts = strtotime((string) $beat);
        $age = $ts ? time() - $ts : null;

        if ($age === null) {
            return $this->item('scheduler', '定时任务', 'warn', '心跳格式异常：' . $beat);
        }

        $level = $age > 300 ? 'warn' : 'ok';

        return $this->item('scheduler', '定时任务', $level, '最近心跳 ' . $age . ' 秒前', $age);
    }

    /**
     * 定时发布（C-06）
     *
     * 「定了未来时间但状态已是已发布」的内容，前台因 published_at > now 不显示，
     * 编辑常常以为内容丢了。这里把它数出来直接说明，而不是让人去猜时区。
     * 同时把应用时区与 PHP 时区是否一致摆出来——不一致是定时发布错点的根因。
     */
    protected function publishing(): array
    {
        $tz = (string) config('app.timezone');
        $phpTz = date_default_timezone_get();

        $pending = 0;
        try {
            if (Schema::hasTable('posts')) {
                $pending = (int) DB::table('posts')
                    ->whereNull('deleted_at')
                    ->where('status', 1)
                    ->whereNotNull('published_at')
                    ->where('published_at', '>', now())
                    ->count();
            }
        } catch (Throwable $e) {
            return $this->item('publishing', '定时发布', 'warn', '检查失败：' . $e->getMessage());
        }

        if ($tz !== $phpTz) {
            return $this->item(
                'publishing',
                '定时发布',
                'warn',
                '应用时区 ' . $tz . ' 与 PHP 时区 ' . $phpTz . ' 不一致，定时发布时刻可能偏移',
                ['tz' => $tz, 'php_tz' => $phpTz, 'pending' => $pending]
            );
        }

        $detail = $pending > 0
            ? '时区 ' . $tz . '，' . $pending . ' 条内容在等待定时发布（现在前台看不到是正常的）'
            : '时区 ' . $tz . '，没有等待中的定时发布';

        return $this->item('publishing', '定时发布', 'ok', $detail, ['tz' => $tz, 'pending' => $pending]);
    }

    protected function queue(): array    {
        try {
            $pending = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
            $failed = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;

            $level = $failed > 0 ? 'warn' : ($pending > 1000 ? 'warn' : 'ok');
            $detail = '待处理 ' . $pending . ' 个，失败 ' . $failed . ' 个';

            return $this->item('queue', '队列', $level, $detail, ['pending' => $pending, 'failed' => $failed]);
        } catch (Throwable $e) {
            return $this->item('queue', '队列', 'warn', '检查失败：' . $e->getMessage());
        }
    }
}
