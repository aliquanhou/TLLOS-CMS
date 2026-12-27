<?php

namespace App\Console\Commands;

use App\Core\Ops\HealthService;
use Illuminate\Console\Command;

/**
 * tllos:doctor —— 命令行体检（V-04）
 *
 * 与 /healthz 同源（同一个 HealthService），区别只在输出形式：
 * 命令行走表格，脚本可以看退出码（0 正常 / 1 有 fail / 2 只有 warn）。
 */
class DoctorCommand extends Command
{
    protected $signature = 'tllos:doctor {--json : 输出 JSON，便于接入监控}';

    protected $description = '检查 PHP/目录/磁盘/数据库/迁移/缓存/调度/队列，与 /healthz 同源';

    public function handle(HealthService $health): int
    {
        $report = $health->check();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            $this->newLine();
            $this->line('  <options=bold>TLLOS 体检</>  ' . $report['checked_at']);
            $this->newLine();

            $rows = array_map(fn ($i) => [
                $this->badge($i['level']),
                $i['label'],
                $i['detail'],
            ], $report['items']);

            $this->table(['状态', '项目', '说明'], $rows);

            $c = $report['counts'];
            $this->line(sprintf('  正常 %d · 警告 %d · 失败 %d', $c['ok'], $c['warn'], $c['fail']));
            $this->newLine();
        }

        return match ($report['status']) {
            'fail' => 1,
            'warn' => 2,
            default => 0,
        };
    }

    protected function badge(string $level): string
    {
        return match ($level) {
            'ok' => '<fg=green>正常</>',
            'warn' => '<fg=yellow>警告</>',
            default => '<fg=red>失败</>',
        };
    }
}
