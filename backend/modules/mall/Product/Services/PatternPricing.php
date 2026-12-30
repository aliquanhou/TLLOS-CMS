<?php

namespace App\Modules\Product\Services;

use App\Core\Setting\SettingManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 花型定价与折扣（2026-12-30）
 *
 * 花型是货，要卖钱；CAD 分解是另一回事（在独立站免费给用户用）。
 * 这里只管一件事：把全库花型的标价算出来，并且只算一次、只认一处口径。
 *
 * 规则存在 settings 表 group=shop_pricing / key=rules（JSON），后台改、命令改都走这里，
 * 命令只是这个服务的另一个入口，不允许两套算法并存。
 *
 * 价格构成：
 *   基准价 base   ← 针数档（宽）
 *   色数加减      ← 加减元数，不是乘数：色多换色多、路数多，值钱；色少往下压
 *   折扣          ← 折扣率 × 生效时段（不在时段内不折）
 *   price         = 化整(base + 色数加减) × 折扣率   ← 顾客实付
 *   original_price= 化整(base + 色数加减)            ← 原价，可被前台划横线
 *   market_price  = 化整(原价 × 划线倍数)            ← 划线价（可选）
 *
 * 化整：四舍五入到 1 元；如果正落在整十（40、70 这种），退到 39、69。
 * 为什么不按 10 元一档取"x9"：那样九折对 39 元档等于不打折（35.1 又被抬回 39），
 * 折扣在低价段全被吞掉。1 元粒度才让折扣和色数差看得出差别。
 */
class PatternPricing
{
    public const GROUP = 'shop_pricing';
    public const KEY   = 'rules';

    /** 出厂规则：针数档（上限 => 基准价）、色数加减（元）、划线倍数、折扣 */
    public const DEFAULTS = [
        'tiers'   => [
            ['max' => 192,  'price' => 19],
            ['max' => 300,  'price' => 39],
            ['max' => 600,  'price' => 69],
            ['max' => 5000, 'price' => 99],
        ],
        'adjust'   => ['low' => -10, 'mid' => 0, 'high' => 10],
        'strike'  => ['on' => false, 'times' => 1.5],
        'discount' => ['on' => false, 'rate' => 0.90, 'from' => null, 'to' => null],
        'floor'   => 19,
        'ceil'    => 199,
    ];

    /** 读规则（缺项用出厂值补，老版本存下的半截 JSON 也能跑） */
    public function rules(): array
    {
        $raw = [];
        try {
            $all = app(SettingManager::class)->group(self::GROUP);
            $raw = json_decode((string) ($all[self::KEY] ?? ''), true) ?: [];
        } catch (\Throwable $e) {
            $raw = [];
        }

        return $this->normalize($raw);
    }

    public function save(array $rules): array
    {
        $rules = $this->normalize($rules);

        app(SettingManager::class)->groupSet(self::GROUP, [
            self::KEY => json_encode($rules, JSON_UNESCAPED_UNICODE),
        ], ['title' => [self::KEY => '花型定价与折扣规则'], 'type' => 'json']);

        return $rules;
    }

    /** 补全 + 夹值，保证任何来源的输入都不会算出负价或天价 */
    public function normalize(array $in): array
    {
        // 档位表整表替换，不按下标跟出厂值合并——合并会把"删掉一档"变成
        // 出厂值里同下标的另一档顶上，价目表悄悄变形。
        $tiers = null;
        if (isset($in['tiers']) && is_array($in['tiers'])) {
            $tiers = $in['tiers'];
            unset($in['tiers']);
        }

        $r = array_replace_recursive(self::DEFAULTS, $in);

        $rows = [];
        foreach ((array) ($tiers ?? self::DEFAULTS['tiers']) as $t) {
            $max = (int) ($t['max'] ?? 0);
            $raw = (float) ($t['price'] ?? 0);
            // 明显填错的行直接丢掉，交给出厂规则兜底，不拿 1 元假价混进来
            if ($max <= 0 || $raw <= 0) {
                continue;
            }
            $rows[] = ['max' => $max, 'price' => max(1, min(9999, $raw))];
        }
        usort($rows, fn ($a, $b) => $a['max'] <=> $b['max']);
        // 一档都不剩（或者连最大档都没覆盖到）就整表回退出厂规则
        $r['tiers'] = ($rows && (int) end($rows)['max'] >= 5000) ? $rows : self::DEFAULTS['tiers'];

        foreach (['low', 'mid', 'high'] as $k) {
            $r['adjust'][$k] = max(-500, min(500, (int) round((float) ($r['adjust'][$k] ?? 0))));
        }

        $r['strike']['on']    = (bool) ($r['strike']['on'] ?? false);
        $r['strike']['times'] = max(1.0, min(5.0, (float) ($r['strike']['times'] ?? 1.5)));

        $r['discount']['on']   = (bool) ($r['discount']['on'] ?? false);
        $r['discount']['rate'] = max(0.1, min(1.0, (float) ($r['discount']['rate'] ?? 0.9)));
        $r['discount']['from'] = $this->cleanDate($r['discount']['from'] ?? null);
        $r['discount']['to']   = $this->cleanDate($r['discount']['to'] ?? null);

        $r['floor'] = max(1, (int) ($r['floor'] ?? 19));
        $r['ceil']  = max($r['floor'], (int) ($r['ceil'] ?? 199));

        return $r;
    }

    private function cleanDate($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $ts = strtotime($v);

        return $ts ? date('Y-m-d H:i', $ts) : null;
    }

    /** 当前是否处于折扣时段（没设时段=常开） */
    public function discountActive(array $rules, ?int $now = null): bool
    {
        $d = $rules['discount'];
        if (!$d['on']) {
            return false;
        }

        $now = $now ?? time();
        if ($d['from'] && $now < strtotime($d['from'])) {
            return false;
        }
        if ($d['to'] && $now > strtotime($d['to'])) {
            return false;
        }

        return true;
    }

    /** 一件花型的价：base 原价、price 实付、market 划线价 */
    public function priceFor(int $width, int $colors, array $rules, ?int $now = null): array
    {
        $base = (float) end($rules['tiers'])['price'];
        foreach ($rules['tiers'] as $t) {
            if ($width <= (int) $t['max']) {
                $base = (float) $t['price'];
                break;
            }
        }

        $f    = $colors <= 3 ? $rules['adjust']['low'] : ($colors <= 5 ? $rules['adjust']['mid'] : $rules['adjust']['high']);
        $list = $this->snap($base + $f, $rules);

        $rate  = $this->discountActive($rules, $now) ? (float) $rules['discount']['rate'] : 1.0;
        $price = $this->snap($list * $rate, $rules);

        $market = $rules['strike']['on']
            ? max($this->snap($list * (float) $rules['strike']['times'], $rules), $list)
            : null;

        return ['list' => $list, 'price' => $price, 'market' => $market, 'rate' => $rate];
    }

    /** 化整：四舍五入到元，整十退一（40→39），再夹在 floor..ceil */
    public function snap(float $v, array $rules): int
    {
        $n = (int) round($v);
        if ($n > 0 && $n % 10 === 0) {
            $n -= 1;
        }
        $n = max((int) $rules['floor'], min((int) $rules['ceil'], $n));

        // 夹完可能又落回整十（比如 floor=40），再退一次
        if ($n % 10 === 0 && $n - 1 >= (int) $rules['floor']) {
            $n -= 1;
        }

        return $n;
    }

    /**
     * 算全库（不写库）。跳过没有花宽数据的商品——不猜价。
     */
    public function preview(array $rules, bool $onlyEmpty = false): array
    {
        $cols = ['p.id', 'p.name', 'p.price', 'f.width', 'f.height', 'f.colors_used'];
        foreach (['original_price', 'market_price'] as $c) {
            if (Schema::hasColumn('products', $c)) {
                $cols[] = 'p.' . $c;
            }
        }

        $rows = DB::table('products as p')
            ->leftJoin('pattern_files as f', 'f.product_id', '=', 'p.id')
            ->whereNull('p.deleted_at')
            ->where('p.is_virtual', 1)
            ->get($cols);

        $items = [];
        $skip  = 0;
        $dist  = [];
        $total = 0;

        foreach ($rows as $r) {
            $w = (int) ($r->width ?? 0);
            if ($w <= 0 || ($onlyEmpty && (float) $r->price > 1.0)) {
                $skip++;
                continue;
            }

            $p = $this->priceFor($w, (int) ($r->colors_used ?? 0), $rules);

            $items[] = [
                'id'     => (int) $r->id,
                'name'   => (string) $r->name,
                'width'  => $w,
                'height' => (int) ($r->height ?? 0),
                'colors' => (int) ($r->colors_used ?? 0),
                'old'    => (float) $r->price,
                'list'   => $p['list'],
                'price'  => $p['price'],
                'market' => $p['market'],
            ];

            $dist[$p['price']] = ($dist[$p['price']] ?? 0) + 1;
            $total += $p['price'];
        }

        ksort($dist);

        return [
            'items'   => $items,
            'dist'    => $dist,
            'count'   => count($items),
            'skipped' => $skip,
            'total'   => round($total, 2),
            'discount_active' => $this->discountActive($rules),
        ];
    }

    /**
     * 落库。先把旧价写成 CSV 再改，出问题能照着文件退回去。
     */
    public function apply(array $rules, bool $onlyEmpty = false): array
    {
        $plan = $this->preview($rules, $onlyEmpty);

        if (!$plan['items']) {
            return $plan + ['applied' => 0, 'backup' => null];
        }

        $hasOriginal = Schema::hasColumn('products', 'original_price');
        $hasMarket   = Schema::hasColumn('products', 'market_price');

        $backup = storage_path('app/price-backup-' . date('Ymd-His') . '.csv');
        @mkdir(dirname($backup), 0775, true);
        if ($fh = @fopen($backup, 'w')) {
            fputcsv($fh, ['id', 'name', 'old_price', 'list_price', 'sale_price', 'market_price']);
            foreach ($plan['items'] as $it) {
                fputcsv($fh, [$it['id'], $it['name'], $it['old'], $it['list'], $it['price'], $it['market'] ?? '']);
            }
            fclose($fh);
        }

        $n = 0;
        DB::transaction(function () use ($plan, $hasOriginal, $hasMarket, &$n) {
            foreach ($plan['items'] as $it) {
                $set = [
                    'price'      => $it['price'],
                    'status'     => 1,
                    'updated_at' => now(),
                ];
                if ($hasOriginal) {
                    $set['original_price'] = $it['list'];
                }
                if ($hasMarket && $it['market'] !== null) {
                    $set['market_price'] = $it['market'];
                }
                DB::table('products')->where('id', $it['id'])->update($set);
                $n++;
            }
        });

        return $plan + ['applied' => $n, 'backup' => $backup];
    }
}
