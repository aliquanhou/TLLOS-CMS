<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\DB;

/**
 * 花型参数筛选（2026-12-27 收口）
 *
 * 花型的工艺参数真源在字段系统（post_meta，键见 PatternAttrs::MAP），
 * 本类只按 post_meta 读数，**不再 join products、不再解析 specs JSON**。
 *
 * 为什么按「档位」而不是原值：色数实际分布是 268 款 256 色、115 款 16 色及以下，
 * 中间散落着 182/187/242 这类异常值，按原值筛选会出现「选 8 色只有 2 款」的坑。
 */
class PatternFilter
{
    /** 档位定义：field 是字段系统的 meta_key，min/max 为闭区间，max=null 表示不封顶 */
    public static function ranges(): array
    {
        return [
            'needle' => [
                'label' => '花幅针数',
                'field' => 'pattern_width',
                'items' => [
                    's'  => ['label' => '100 针以内',    'min' => 0,   'max' => 100],
                    'm'  => ['label' => '101 – 200 针',  'min' => 101, 'max' => 200],
                    'l'  => ['label' => '201 – 300 针',  'min' => 201, 'max' => 300],
                    'xl' => ['label' => '300 针以上',    'min' => 301, 'max' => null],
                ],
            ],
            'colors' => [
                'label' => '色数',
                'field' => 'repeat_colors',
                'items' => [
                    '256'  => ['label' => '256 色',      'min' => 256, 'max' => 256],
                    'mid'  => ['label' => '17 – 255 色', 'min' => 17,  'max' => 255],
                    'low'  => ['label' => '16 色及以下', 'min' => 1,   'max' => 16],
                    'none' => ['label' => '未标注',      'min' => 0,   'max' => 0],
                ],
            ],
            'bits' => [
                'label' => '位深',
                'field' => 'color_bits',
                'items' => [
                    '8'    => ['label' => '8 bit',        'min' => 8,  'max' => 8],
                    '24'   => ['label' => '24 bit',       'min' => 24, 'max' => 24],
                    'low'  => ['label' => '4 bit 及以下', 'min' => 1,  'max' => 7],
                    'none' => ['label' => '未标注',       'min' => 0,  'max' => 0],
                ],
            ],
        ];
    }

    /** 校验并归一化某个维度的取值，非法值一律当「不筛」 */
    public static function validKey(string $dim, $value): string
    {
        $value = is_string($value) ? trim($value) : '';
        $conf = self::ranges()[$dim] ?? null;

        return $conf && isset($conf['items'][$value]) ? $value : '';
    }

    /** 把某个维度的档位条件加到查询上（别名默认 p，指 posts） */
    public static function apply($query, string $dim, string $key, string $alias = 'p'): void
    {
        if ($key === '') {
            return;
        }
        $conf = self::ranges()[$dim] ?? null;
        if (!$conf || !isset($conf['items'][$key])) {
            return;
        }
        $item = $conf['items'][$key];
        $metaKey = $conf['field'];

        // 「未标注」档 = 没有这一行，或者值为 0
        if ($item['min'] === 0 && $item['max'] === 0) {
            $query->whereNotExists(function ($sub) use ($metaKey, $alias) {
                $sub->select(DB::raw(1))
                    ->from('post_meta as pm')
                    ->whereColumn('pm.post_id', "{$alias}.id")
                    ->where('pm.meta_key', $metaKey)
                    ->whereRaw('CAST(pm.meta_value AS UNSIGNED) > 0');
            });

            return;
        }

        $query->whereExists(function ($sub) use ($metaKey, $alias, $item) {
            $sub->select(DB::raw(1))
                ->from('post_meta as pm')
                ->whereColumn('pm.post_id', "{$alias}.id")
                ->where('pm.meta_key', $metaKey);

            $value = 'CAST(pm.meta_value AS UNSIGNED)';
            if ($item['max'] === null) {
                $sub->whereRaw("{$value} >= ?", [$item['min']]);
            } elseif ($item['min'] === $item['max']) {
                $sub->whereRaw("{$value} = ?", [$item['min']]);
            } else {
                $sub->whereRaw("{$value} BETWEEN ? AND ?", [$item['min'], $item['max']]);
            }
        });
    }

    /** 各档位款数：维度之间互不干扰（算某维度时不含该维度自身的筛选） */
    public static function facets(string $keyword = '', string $category = ''): array
    {
        $base = DB::table('posts')
            ->where('posts.post_type', 'product')
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at');

        if ($keyword !== '') {
            $base->where(function ($q) use ($keyword) {
                $q->where('posts.title', 'like', '%' . $keyword . '%')
                    ->orWhere('posts.summary', 'like', '%' . $keyword . '%');
            });
        }

        if ($category !== '') {
            $termId = DB::table('terms')
                ->where('taxonomy', 'product_cat')
                ->where('slug', $category)
                ->value('id');
            if ($termId) {
                $base->whereIn('posts.id', function ($q) use ($termId) {
                    $q->select('post_id')->from('term_relationships')->where('term_id', $termId);
                });
            } else {
                $base->whereRaw('1 = 0');
            }
        }

        $out = [];
        foreach (self::ranges() as $dim => $conf) {
            $expr = self::bucketExpr($conf);

            // 每个维度只 join 自己那份 meta，维度之间不互相影响
            $counts = (clone $base)
                ->leftJoin('post_meta as pm', function ($join) use ($conf) {
                    $join->on('pm.post_id', '=', 'posts.id')
                        ->where('pm.meta_key', '=', $conf['field']);
                })
                ->selectRaw("{$expr} AS k, COUNT(*) AS c")
                ->groupBy('k')
                ->pluck('c', 'k')
                ->all();

            $out[$dim] = [];
            foreach ($conf['items'] as $key => $item) {
                $out[$dim][$key] = (int) ($counts[$key] ?? 0);
            }
        }
        $out['total'] = (int) (clone $base)->count();

        return $out;
    }

    /** 把连续值折成档位键的 SQL CASE 表达式（值来自 post_meta 左连接后的 pm.meta_value） */
    protected static function bucketExpr(array $conf): string
    {
        $field = 'CAST(pm.meta_value AS UNSIGNED)';
        $sql = 'CASE';

        // 先处理 0 与 null（未标注）
        $noneKey = null;
        foreach ($conf['items'] as $key => $item) {
            if ($item['min'] === 0 && $item['max'] === 0) {
                $noneKey = $key;
                break;
            }
        }
        if ($noneKey !== null) {
            $sql .= " WHEN {$field} IS NULL OR {$field} = 0 THEN '{$noneKey}'";
        } else {
            // 没有「未标注」档时，NULL 归到最小档，别掉进 ELSE 被算成最大档
            $firstKey = array_key_first($conf['items']);
            $sql .= " WHEN {$field} IS NULL THEN '{$firstKey}'";
        }

        // 其余按区间，从小到大，最后一个若 max=null 用 ELSE 收尾
        $last = null;
        foreach ($conf['items'] as $key => $item) {
            if ($item['min'] === 0 && $item['max'] === 0) {
                continue;
            }
            if ($item['max'] === null) {
                $last = $key;
                continue;
            }
            if ($item['min'] === $item['max']) {
                $sql .= " WHEN {$field} = {$item['min']} THEN '{$key}'";
            } else {
                $sql .= " WHEN {$field} BETWEEN {$item['min']} AND {$item['max']} THEN '{$key}'";
            }
        }
        if ($last !== null) {
            $sql .= " ELSE '{$last}'";
        }

        return $sql . ' END';
    }
}
