<?php

namespace App\Console\Commands;

use App\Modules\Product\Services\PatternPricing;
use Illuminate\Console\Command;

/**
 * 花型定价命令（2026-12-30）
 *
 * 算法只在 App\Modules\Product\Services\PatternPricing 里有一份，
 * 后台「商品 → 定价与折扣」页面调的是同一个服务，命令只是免开浏览器的入口。
 *
 *   php artisan shop:pricing                  试算，打价格分布，不写库
 *   php artisan shop:pricing --apply          落价（先备份旧价 CSV）
 *   php artisan shop:pricing --only-empty     只补 price<=1 的
 *   php artisan shop:pricing --apply --strike 顺带写划线价
 *   php artisan shop:pricing --show           打印当前生效的规则 JSON
 */
class ShopPricingCommand extends Command
{
    protected $signature = 'shop:pricing
        {--apply : 真的写库（默认只算不写）}
        {--only-empty : 只处理 price 小于等于 1 的商品}
        {--strike : 同时写划线价}
        {--show : 只打印当前规则}';

    protected $description = '按针数档 × 色数 × 折扣给花型定价（与后台同一套算法）';

    public function handle(PatternPricing $pricing): int
    {
        $rules = $pricing->rules();

        if ($this->option('show')) {
            $this->line(json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        if ($this->option('strike')) {
            $rules['strike']['on'] = true;
        }

        $onlyEmpty = (bool) $this->option('only-empty');
        $plan = $pricing->preview($rules, $onlyEmpty);

        if (!$plan['count']) {
            $this->warn('没有需要定价的商品（跳过 ' . $plan['skipped'] . ' 件）');
            return self::SUCCESS;
        }

        $this->table(
            ['价格', '件数'],
            array_map(fn ($k) => [$k . ' 元', $plan['dist'][$k]], array_keys($plan['dist']))
        );

        $this->line('待处理 ' . $plan['count'] . ' 件，跳过 ' . $plan['skipped'] . ' 件，合计 '
            . number_format($plan['total']) . ' 元'
            . ($plan['discount_active'] ? '（折扣生效中）' : ''));

        if (!$this->option('apply')) {
            $this->info('只是试算，没有写库。加 --apply 才落价。');
            return self::SUCCESS;
        }

        $pricing->save($rules);
        $done = $pricing->apply($rules, $onlyEmpty);

        $this->info('旧价备份：' . $done['backup']);
        $this->info('已写库 ' . $done['applied'] . ' 件，全部置为上架（status=1）。');

        return self::SUCCESS;
    }
}
