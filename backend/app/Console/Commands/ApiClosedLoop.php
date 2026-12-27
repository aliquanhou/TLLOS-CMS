<?php

namespace App\Console\Commands;

use App\Modules\ApiHub\Services\ClosedLoopRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * 全量闭环测试：用真实 token 把接口串成「建 → 查 → 改 → 删」的业务闭环。
 *
 *   php artisan api:closedloop                  # 全部模块
 *   php artisan api:closedloop --module=product # 单模块
 *   php artisan api:closedloop --module=product --limit=5
 *   php artisan api:closedloop --keep          # 不清理测试数据
 */
class ApiClosedLoop extends Command
{
    protected $signature = 'api:closedloop
        {--module= : 只跑某个模块}
        {--limit= : 每个模块最多跑几个资源组}
        {--keep : 保留测试数据不清理}
        {--runid= : 自定义本次批次号}';

    protected $description = '用真实 token 跑站点接口的全量闭环测试（建-查-改-删）';

    public function handle(): int
    {
        $runner = new ClosedLoopRunner($this->option('runid'));

        $this->info('批次号：' . $runner->runId);
        $tokens = $runner->loginAll();
        foreach ($tokens as $k => $v) {
            $this->line(sprintf('  token[%s] = %s', $k, $v ? (strlen($v) > 12 ? substr($v, 0, 12) . '…' : $v) : '无'));
        }
        if (!$tokens['admin']) {
            $this->error('admin token 没拿到，先查后台登录。');
            return self::FAILURE;
        }

        $modules = $this->option('module')
            ? [$this->option('module')]
            : DB::table('api_endpoints')->distinct()->orderBy('module')->pluck('module')->all();

        $limit = $this->option('limit') ? (int) $this->option('limit') : null;
        $all = [];

        foreach ($modules as $m) {
            $this->line('');
            $this->info('▶ 模块 ' . $m);
            $report = $runner->runModule($m, $limit);
            $all += $report;
        }

        // 汇总
        $c = ['closed' => 0, 'partial' => 0, 'skipped' => 0, 'fail' => 0];
        foreach ($all as $r) {
            $c[$r['result']] = ($c[$r['result']] ?? 0) + 1;
        }

        $this->line('');
        $this->info('===== 闭环结果 =====');
        $this->table(['闭环', '部分', '跳过', '失败', '合计'], [[
            $c['closed'], $c['partial'], $c['skipped'], $c['fail'], count($all),
        ]]);

        // 落盘
        $dir = storage_path('app/e2e');
        File::ensureDirectoryExists($dir);
        $file = $dir . '/' . $runner->runId . '.json';
        File::put($file, json_encode([
            'run_id' => $runner->runId,
            'tokens' => array_map(fn ($t) => $t ? substr($t, 0, 8) . '…' : null, $tokens),
            'summary' => $c,
            'results' => $all,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $this->line('报告：' . $file);

        // 写库（方便后台看）
        try {
            $this->persist($runner->runId, $all);
        } catch (\Throwable $e) {
            $this->warn('写库失败（不影响报告文件）：' . $e->getMessage());
        }

        if (!$this->option('keep')) {
            $cl = $runner->cleanup();
            $this->line('清理：按接口删 ' . count($cl['by_api']) . ' 项；兜底删除 ' . json_encode($cl['fallback'], JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }

    private function persist(string $runId, array $results): void
    {
        if (!\Schema::hasTable('api_loop_results')) {
            \Schema::create('api_loop_results', function ($t) {
                $t->id();
                $t->string('run_id', 32)->index();
                $t->unsignedBigInteger('endpoint_id')->index();
                $t->string('result', 16);
                $t->integer('code')->nullable();
                $t->string('note', 500)->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }

        $now = now();
        $rows = [];
        foreach ($results as $r) {
            $rows[] = [
                'run_id'      => $runId,
                'endpoint_id' => $r['id'],
                'result'      => $r['result'],
                'code'        => $r['code'],
                'note'        => mb_substr((string) $r['note'], 0, 480),
                'created_at'  => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('api_loop_results')->insert($chunk);
        }

        // 闭环通过 = 比探活更强的证据，顺手把它写回台账状态，避免台账显示「未测」
        foreach ($results as $r) {
            if ($r['result'] !== 'closed') {
                continue;
            }
            DB::table('api_endpoints')->where('id', $r['id'])->update([
                'status'         => 1,
                'level'          => 'passed',
                'last_code'      => $r['code'],
                'last_ms'        => 0,
                'last_tested_at' => $now,
                'last_message'   => mb_substr('闭环通过：' . (string) $r['note'], 0, 240),
            ]);
        }
    }
}
