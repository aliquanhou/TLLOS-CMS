<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 花型定价命令（2026-12-30）
 *
 * 花型是要卖的货，不是免费料。这里按"针数档 × 色数系数"给全库花型打价，
 * 一次定价、可重复执行、可随时改规则重打。
 *
 *   php artisan shop:pricing                 只算价、报分布，不写库（默认）
 *   php artisan shop:pricing --apply         写库（先把旧价备份成 CSV）
 *   php artisan shop:pricing --only-empty    只给 price<=1 的补价，已有价的不动
 *   php artisan shop:pricing --strike        同时把划线价 market_price 设成 1.5 倍
 *
 * 定价规则（改这里就是改全库价）：
 *   针数档   ≤192 → 19 元 ｜ 193–300 → 39 元 ｜ 301–600 → 69 元 ｜ ≥601 → 99 元
 *   色数系数 ≤3 色 ×0.90 ｜ 4–5 色 ×1.00 ｜ ≥6 色 ×1.15
 *   落价    化整到"x9"尾数（29 / 39 / 69 / 99 这种，不像随手写的数）
 *   兜底    最低 19 元、最高 199 元
 */
class ShopPricingCommand extends Command
{
    protected $signature = 'shop:pricing
        {--apply : 真的写库（默认只算不写）}
        {--only-empty : 只处理 price 小于等于 1 的商品}
        {--strike : 同时写划线价 market_price（1.5 倍并化整到 x9）}';

    protected $description = '按针数档与色数给花型定价（可重复执行，写库前自动备份旧价）';

    /** 针数档：上限 => 基准价 */
    private const TIERS = [
        192  => 19,
        300  => 39,
        600  => 69,
        5000 => 99,
    ];

    public function handle(): int
    {
        $apply     = (bool) $this->option('apply');
        $onlyEmpty = (bool) $this->option('only-empty');
        $strike    = (bool) $this->option('strike');

        $cols = ['p.id', 'p.name', 'p.price', 'f.width', 'f.height', 'f.colors_used'];
        $hasStrike = \Illuminate\Support\Facades\Schema::hasColumn('products', 'market_price');
        if ($hasStrike) {
            $cols[] = 'p.market_price';
        }

        $rows = DB::table('products as p')
            ->leftJoin('pattern_files as f', 'f.product_id', '=', 'p.id')
            ->whereNull('p.deleted_at')
            ->where('p.is_virtual', 1)
            ->get($cols);

        $plan = [];
        $skip = 0;

        foreach ($rows as $r) {
            if ($onlyEmpty && (float) $r->price > 1.0) {
                $skip++;
                continue;
            }

            $w = (int) ($r->width ?? 0);
            $c = (int) ($r->colors_used ?? 0);

            // 没有工艺参数的花型不猜价，留着人工定
            if ($w <= 0) {
                $skip++;
                continue;
            }

            $base = self::TIERS[5000];
            foreach (self::TIERS as $limit => $price) {
                if ($w <= $limit) {
                    $base = $price;
                    break;
                }
            }

            $factor = $c <= 3 ? 0.90 : ($c <= 5 ? 1.00 : 1.15);
            $price  = $this->snap((float) $base * $factor);

            $plan[] = [
                'id'    => (int) $r->id,
                'name'  => (string) $r->name,
                'w'     => $w,
                'c'     => $c,
                'old'   => (float) $r->price,
                'price' => $price,
                'strike' => $strike ? max($this->snap($price * 1.5), $price + 10) : null,
            ];
        }

        if (!$plan) {
            $this->warn('没有需要定价的商品（跳过 ' . $skip . ' 件）');
            return self::SUCCESS;
        }

        // 分布：按最终价统计，先看再写
        $dist = [];
        foreach ($plan as $p) {
            $dist[$p['price']] = ($dist[$p['price']] ?? 0) + 1;
        }
        ksort($dist);

        $this->table(
            ['价格', '件数'],
            array_map(fn ($k) => [$k . ' 元', $dist[$k]], array_keys($dist))
        );
        $this->line('待处理 ' . count($plan) . ' 件，跳过 ' . $skip . ' 件，'
            . '总价 ' . number_format(array_sum(array_map(fn ($p) => $p['price'], $plan))) . ' 元');

        if (!$apply) {
            $this->info('只是试算，没有写库。加 --apply 才落价。');
            return self::SUCCESS;
        }

        $backup = storage_path('app/price-backup-' . date('Ymd-His') . '.csv');
        @mkdir(dirname($backup), 0775, true);
        $fh = fopen($backup, 'w');
        fputcsv($fh, ['id', 'name', 'old_price', 'new_price', 'new_market_price']);
        foreach ($plan as $p) {
            fputcsv($fh, [$p['id'], $p['name'], $p['old'], $p['price'], $p['strike'] ?? '']);
        }
        fclose($fh);
        $this->info('旧价已备份：' . $backup);

        $n = 0;
        DB::transaction(function () use ($plan, &$n) {
            foreach ($plan as $p) {
                $set = [
                    'price'      => $p['price'],
                    'status'     => 1,
                    'updated_at' => now(),
                ];
                if ($p['strike'] !== null && $hasStrike) {
                    $set['market_price'] = $p['strike'];
                }
                DB::table('products')->where('id', $p['id'])->update($set);
                $n++;
            }
        });

        $this->info('已写库 ' . $n . ' 件，全部置为上架（status=1）。');
        return self::SUCCESS;
    }

    /** 化整到 x9 尾数，并夹在 19–199 之间 */
    private function snap(float $v): int
    {
        $v = max(19.0, min(199.0, $v));
        $n = (int) (round($v / 10) * 10) - 1;

        return max(19, min(199, $n));
    }
}
