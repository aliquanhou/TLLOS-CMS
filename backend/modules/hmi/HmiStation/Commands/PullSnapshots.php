<?php

namespace App\Modules\HmiStation\Commands;

use App\Modules\HmiStation\Support\SnapshotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 定时拉设置快照（通道 C）。
 *
 * 默认只拉三轻类（cd83 / nd.cfg / nd.actpat），jcq 体量大，由 --only=jcq 单独跑，
 * 调度上是 10 分钟 / 60 分钟两个节奏。内容没变就不写新版本，所以库不会膨胀。
 */
class PullSnapshots extends Command
{
    protected $signature = 'hmi:snapshots {--only= : 只拉某一类（cd83|nd.cfg|nd.actpat|jcq）} {--limit=100}';

    protected $description = '从各机台 HMI 拉设置快照并入库（内容未变则跳过）';

    public function handle(): int
    {
        $only = (string) $this->option('only');
        $keys = $only !== '' ? [$only] : ['cd83', 'nd.cfg', 'nd.actpat'];

        foreach ($keys as $k) {
            if (!isset(SnapshotService::KEYS[$k])) {
                $this->error('不支持的快照类型：' . $k);

                return self::FAILURE;
            }
        }

        $devices = DB::table('hmi_devices')
            ->whereNotNull('rc_host')
            ->whereNotNull('rc_port')
            ->whereNotNull('rc_token_enc')
            ->orderBy('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $saved = 0;
        $unchanged = 0;
        $failed = 0;

        foreach ($devices as $device) {
            foreach ($keys as $key) {
                $r = SnapshotService::pull($device, $key);

                if (!$r['ok']) {
                    $failed++;
                    $this->line(sprintf('  × %s %s：%s', $device->machine, $key, $r['error'] ?? '失败'));
                    continue;
                }

                if ($r['saved']) {
                    $saved++;
                    $this->info(sprintf('  ✓ %s %s 新版本（%d 项）', $device->machine, $key, $r['lines']));
                } else {
                    $unchanged++;
                }
            }
        }

        $this->info(sprintf('快照完成：新版本 %d，无变化 %d，失败 %d', $saved, $unchanged, $failed));

        return $failed > 0 && $saved === 0 ? self::FAILURE : self::SUCCESS;
    }
}
