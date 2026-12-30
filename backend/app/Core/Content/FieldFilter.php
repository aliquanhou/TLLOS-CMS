<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\DB;

/**
 * 任意字段 → 前台筛选 / 排序 / 分档计数（C-03）
 *
 * 解决的老问题：花型商品能按针数、色数筛，是因为 PatternFilter 里把这几个维度写死了；
 * 换成 FAQ、案例、新闻，哪怕字段已经声明在 field_defs 里，也没法筛。
 * 这里把筛选能力做成通用的：只要字段定义打了 filterable=1，前台立刻多一个筛选维度。
 *
 * 参数约定（都在查询串里，可分享、可被缓存）：
 *   f_<key>=<值>        等值筛选（select / bool / text）
 *   f_<key>=10-20       区间筛选（number，10- / -20 表示单边）
 *   f_<key>=2026        日期按年筛选
 *   sort=<key> | -<key> | newest | views | title   排序，- 表示降序
 *
 * 安全：字段名一律来自 field_defs，不接受请求里的任意 key；值按字段类型归一。
 */
class FieldFilter
{
    /** @var array<string,array> */
    protected array $defCache = [];

    protected const NUMERIC_TYPES = ['number', 'computed'];

    protected const ENUM_TYPES = ['select', 'bool'];

    public function __construct(protected FieldService $fields)
    {
    }

    /** 某类型下打了某个标记的字段定义（key => def） */
    public function defs(string $postType, string $flag = 'filterable'): array
    {
        $ck = $postType . ':' . $flag;
        if (isset($this->defCache[$ck])) {
            return $this->defCache[$ck];
        }

        $out = [];
        foreach ($this->fields->defs($postType) as $def) {
            if ((int) ($def[$flag] ?? 0) !== 1) {
                continue;
            }
            // 长文本与计算字段不适合当等值筛选维度（计算的可以排序，见 sortDefs）
            if ($flag === 'filterable' && in_array($def['type'], ['textarea', 'computed'], true)) {
                continue;
            }
            $out[$def['key']] = $def;
        }

        return $this->defCache[$ck] = $out;
    }

    /** 可排序字段：sortable=1，计算字段也允许（按存下来的计算值排） */
    public function sortDefs(string $postType): array
    {
        $out = [];
        foreach ($this->fields->defs($postType) as $def) {
            if ((int) ($def['sortable'] ?? 0) === 1) {
                $out[$def['key']] = $def;
            }
        }

        return $out;
    }

    /**
     * 从请求参数里取出本类型生效的筛选条件
     *
     * @return array<string,array> key => ['type'=>..,'label'=>..,'raw'=>原串,'value'=>归一值]
     */
    public function active(string $postType, array $params): array
    {
        $out = [];
        foreach ($this->defs($postType) as $key => $def) {
            $raw = $params['f_' . $key] ?? null;
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }
            $value = $this->normalize($def, trim($raw));
            if ($value === null) {
                continue; // 非法值直接忽略，不当成 0 条 —— 免得被人用怪参数刷出空页面还能进缓存
            }
            $out[$key] = [
                'type'  => $def['type'],
                'label' => $def['label'],
                'raw'   => trim($raw),
                'value' => $value,
                'text'  => $this->text($def, $value),
            ];
        }

        return $out;
    }

    /** 值归一：数字区间 / 枚举校验 / 日期前缀 */
    public function normalize(array $def, string $raw): array|string|null
    {
        $type = $def['type'] ?? 'text';

        if (in_array($type, self::NUMERIC_TYPES, true)) {
            if (preg_match('/^(-?\d+(?:\.\d+)?)?-(-?\d+(?:\.\d+)?)?$/', $raw, $m)) {
                $min = ($m[1] ?? '') !== '' ? (float) $m[1] : null;
                $max = ($m[2] ?? '') !== '' ? (float) $m[2] : null;
                if ($min === null && $max === null) {
                    return null;
                }
                if ($min !== null && $max !== null && $min > $max) {
                    [$min, $max] = [$max, $min];
                }

                return array_filter(['min' => $min, 'max' => $max], fn ($v) => $v !== null);
            }
            if (is_numeric($raw)) {
                return ['min' => (float) $raw, 'max' => (float) $raw];
            }

            return null;
        }

        if (in_array($type, self::ENUM_TYPES, true)) {
            $allowed = array_map('strval', $this->selectValues($def));

            return in_array($raw, $allowed, true) ? $raw : null;
        }

        if ($type === 'date') {
            if (preg_match('/^\d{4}(-\d{2})?(-\d{2})?$/', $raw)) {
                return ['prefix' => $raw];
            }

            return null;
        }

        return mb_substr($raw, 0, 64);
    }

    /** 把筛选条件套到查询上（全部用 whereExists 子查询，不改变主查询行数） */
    public function apply($query, string $postType, array $active, string $alias = 'posts'): void
    {
        $defs = $this->defs($postType);

        foreach ($active as $key => $item) {
            if (!isset($defs[$key])) {
                continue;
            }
            $value = $item['value'] ?? null;
            if ($value === null) {
                continue;
            }

            $query->whereExists(function ($sub) use ($alias, $key, $value) {
                $sub->select(DB::raw(1))
                    ->from('post_meta as ff')
                    ->whereColumn('ff.post_id', $alias . '.id')
                    ->where('ff.meta_key', $key);

                if (is_array($value)) {
                    if (isset($value['min'])) {
                        $sub->whereRaw('CAST(ff.meta_value AS DECIMAL(18,4)) >= ?', [$value['min']]);
                    }
                    if (isset($value['max'])) {
                        $sub->whereRaw('CAST(ff.meta_value AS DECIMAL(18,4)) <= ?', [$value['max']]);
                    }
                    if (isset($value['prefix'])) {
                        $sub->where('ff.meta_value', 'like', $value['prefix'] . '%');
                    }
                } else {
                    $sub->where('ff.meta_value', (string) $value);
                }
            });
        }
    }

    /**
     * 排序：返回实际生效的排序键（视图高亮用）
     *
     * @param string $sort 形如 -pattern_width / pattern_width / newest / views / title
     */
    public function applySort($query, string $postType, string $sort, string $alias = 'posts'): string
    {
        $sort = trim($sort);
        $desc = str_starts_with($sort, '-');
        $key = ltrim($sort, '-');
        $dir = $desc ? 'desc' : 'asc';

        if (in_array($key, ['newest', 'latest'], true)) {
            $query->orderByDesc($alias . '.published_at')->orderByDesc($alias . '.id');

            return 'newest';
        }
        if ($key === 'views') {
            $query->orderByDesc($alias . '.views');

            return 'views';
        }
        if ($key === 'title') {
            $query->orderBy($alias . '.title', $dir);

            return ($desc ? '-' : '') . 'title';
        }

        $def = $this->sortDefs($postType)[$key] ?? null;
        if (!$def) {
            return '';
        }

        // 用相关子查询而不是 join：join 会让 count() 出现重复行，子查询只影响排序，
        // 不改变主查询的行数与列，分页总数就不会算错。
        $expr = in_array($def['type'] ?? '', self::NUMERIC_TYPES, true)
            ? '(select CAST(fs.meta_value AS DECIMAL(18,4)) from post_meta fs where fs.post_id = ' . $alias . '.id and fs.meta_key = ? limit 1)'
            : '(select fs.meta_value from post_meta fs where fs.post_id = ' . $alias . '.id and fs.meta_key = ? limit 1)';

        // 空值一律排最后：先按 "是否为空" 排一位（0=有值，1=空），再按值排
        $query->orderByRaw($expr . ' IS NULL', [$key]);
        $query->orderByRaw($expr . ' ' . $dir, [$key]);

        return ($desc ? '-' : '') . $key;
    }

    /**
     * 各筛选维度的可选项与计数（在已应用其他条件的基础上算，选了一个维度不影响它自己的计数）
     *
     * @return array<string,array<string,int>> key => [值 => 条数]
     */
    public function buckets(string $postType, $baseQuery, array $active, string $alias = 'posts'): array
    {
        $defs = $this->defs($postType);
        if ($defs === []) {
            return [];
        }

        $out = array_fill_keys(array_keys($defs), []);

        // 每个维度单独算：其余维度先套上，本维度不套，这样「已选项」的计数始终可见
        foreach ($defs as $key => $def) {
            $q = (clone $baseQuery);
            $others = $active;
            unset($others[$key]);
            $this->apply($q, $postType, $others, $alias);

            $ids = $q->select($alias . '.id');

            $rows = DB::table('post_meta')
                ->where('meta_key', $key)
                ->whereIn('post_id', $ids)
                ->select('meta_value', DB::raw('count(*) as c'))
                ->groupBy('meta_value')
                ->get();

            $counts = [];
            foreach ($rows as $r) {
                $counts[(string) $r->meta_value] = (int) $r->c;
            }

            // 数字字段按档位聚合；枚举按选项聚合
            $out[$key] = $this->foldBuckets($def, $counts);
        }

        return $out;
    }

    /** 把原始值计数折叠成界面上的档位 */
    protected function foldBuckets(array $def, array $counts): array
    {
        $type = $def['type'] ?? 'text';
        $options = $this->options($def);

        // 显式声明的档位优先：options.facets = [{key,label,min,max}] 或 [{key,label}]
        if (!empty($options['facets']) && is_array($options['facets'])) {
            $out = [];
            foreach ($options['facets'] as $f) {
                $k = (string) ($f['key'] ?? '');
                if ($k === '') {
                    continue;
                }
                if (isset($f['min']) || isset($f['max'])) {
                    $min = isset($f['min']) ? (float) $f['min'] : null;
                    $max = isset($f['max']) ? (float) $f['max'] : null;
                    $n = 0;
                    foreach ($counts as $v => $c) {
                        $num = (float) $v;
                        if ($min !== null && $num < $min) {
                            continue;
                        }
                        if ($max !== null && $num > $max) {
                            continue;
                        }
                        $n += $c;
                    }
                    $out[$k] = $n;
                } else {
                    $out[$k] = (int) ($counts[(string) ($f['value'] ?? $k)] ?? 0);
                }
            }

            return $out;
        }

        if (in_array($type, self::NUMERIC_TYPES, true)) {
            // 没有档位声明就按原始值出（数值少时反而直观，比如「色数 3/4/5/6」）
            ksort($counts, SORT_NUMERIC);

            return $counts;
        }

        // 枚举：只保留定义里有的选项，顺序按定义
        $allowed = array_map('strval', $this->selectValues($def));
        if ($allowed !== []) {
            $out = [];
            foreach ($allowed as $v) {
                $out[$v] = (int) ($counts[$v] ?? 0);
            }

            return $out;
        }

        return $counts;
    }

    /** 界面上的档位标签：优先 options.facets 的 label，否则原值 + 单位 */
    public function labels(array $def): array
    {
        $options = $this->options($def);
        $out = [];

        if (!empty($options['facets']) && is_array($options['facets'])) {
            foreach ($options['facets'] as $f) {
                if (!empty($f['key'])) {
                    $out[(string) $f['key']] = (string) ($f['label'] ?? $f['key']);
                }
            }

            return $out;
        }

        foreach ($this->selectValues($def) as $v) {
            $out[(string) $v] = (string) $v;
        }

        return $out;
    }

    /** 某个档位键对应的筛选值（写回 URL 与套用到查询用） */
    public function valueOfBucket(array $def, string $bucket): array|string|null
    {
        $options = $this->options($def);

        if (!empty($options['facets']) && is_array($options['facets'])) {
            foreach ($options['facets'] as $f) {
                if ((string) ($f['key'] ?? '') !== $bucket) {
                    continue;
                }
                if (isset($f['min']) || isset($f['max'])) {
                    return array_filter([
                        'min' => isset($f['min']) ? (float) $f['min'] : null,
                        'max' => isset($f['max']) ? (float) $f['max'] : null,
                    ], fn ($v) => $v !== null);
                }

                return (string) ($f['value'] ?? $bucket);
            }
        }

        if (in_array($def['type'] ?? '', self::NUMERIC_TYPES, true) && is_numeric($bucket)) {
            return ['min' => (float) $bucket, 'max' => (float) $bucket];
        }

        return $bucket;
    }

    protected function text(array $def, array|string $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (isset($value['prefix'])) {
            return (string) $value['prefix'];
        }
        $min = $value['min'] ?? null;
        $max = $value['max'] ?? null;
        if ($min !== null && $max !== null && $min === $max) {
            return (string) $min;
        }

        return ($min !== null ? $this->num($min) : '') . '-' . ($max !== null ? $this->num($max) : '');
    }

    protected function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** options 可能是数组（模型已 cast），也可能是 JSON 串（老数据） */
    public function options(array $def): array
    {
        $o = $def['options'] ?? null;
        if (is_array($o)) {
            return $o;
        }
        if (is_string($o) && trim($o) !== '') {
            $d = json_decode($o, true);

            return is_array($d) ? $d : [];
        }

        return [];
    }

    /** select/bool 的可选值 */
    public function selectValues(array $def): array
    {
        $options = $this->options($def);
        $vals = [];

        // 后台下拉字段存的就是列表：[{value,label}, ...]
        if (array_is_list($options)) {
            foreach ($options as $v) {
                if (is_array($v)) {
                    $vals[] = (string) ($v['value'] ?? $v['key'] ?? '');
                } elseif (is_string($v) || is_numeric($v)) {
                    $vals[] = (string) $v;
                }
            }
        } else {
            foreach (['options', 'choices', 'items', 'values'] as $k) {
                if (empty($options[$k]) || !is_array($options[$k])) {
                    continue;
                }
                foreach ($options[$k] as $k2 => $v) {
                    $vals[] = is_array($v) ? (string) ($v['value'] ?? $v['key'] ?? '') : (string) (is_int($k2) ? $v : $k2);
                }
                break;
            }
        }

        if ($vals === [] && ($def['type'] ?? '') === 'bool') {
            $vals = ['1', '0'];
        }

        return array_values(array_filter(array_unique($vals), fn ($v) => $v !== ''));
    }
}
