<?php

namespace App\Console\Commands;

use App\Modules\ApiHub\Services\ApiRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * 把当前路由表同步进 API 总成台账。
 *
 * 幂等：路由改了不会重复建行，只更新 method + uri 对应的那一行。
 * 部署新模块后跑一次，台账就跟路由对齐了，不用去后台点按钮。
 *
 *   php artisan api:sync            同步
 *   php artisan api:sync --dry      只看会同步多少条，不写库
 */
class ApiSync extends Command
{
    protected $signature = 'api:sync {--dry : 只统计不写库}';

    protected $description = '同步路由表到 API 总成台账（幂等）';

    public function handle(ApiRegistry $registry): int
    {
        if ($this->option('dry')) {
            $count = 0;
            foreach (Route::getRoutes() as $route) {
                if (!str_starts_with($route->uri(), 'api/')) {
                    continue;
                }
                $methods = array_diff($route->methods(), ['HEAD', 'OPTIONS']);
                $count += count($methods);
            }
            $this->info("路由表里共有 {$count} 条 API（dry-run，未写库）");
            return self::SUCCESS;
        }

        $r = $registry->sync();
        $added = (int) ($r['added'] ?? 0);
        $updated = (int) ($r['updated'] ?? 0);
        $total = (int) ($r['total'] ?? 0);

        $this->info("台账同步完成：新增 {$added} 条，更新 {$updated} 条，台账现有 {$total} 条");

        return self::SUCCESS;
    }
}
