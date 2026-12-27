<?php

namespace App\Core\Content;

use App\Models\FieldDef;
use App\Models\ContentType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 字段服务：内容类型 / 字段定义 / 字段值 的唯一口径
 *
 * 后台表单、前台参数表、导出、计算字段都从这里取，避免三处各写一套。
 * 值的类型归一也在这里做：select 必须在选项内、number 必须能转数字、date 必须是日期。
 */
class FieldService
{
    protected ?array $typeCache = null;

    protected array $defCache = [];

    /** @return array<int,array> 启用中的内容类型 */
    public function types(bool $onlyActive = true): array
    {
        if ($this->typeCache === null) {
            if (!Schema::hasTable('content_types')) {
                return [];
            }
            $this->typeCache = ContentType::orderBy('sort')->orderBy('id')->get()->toArray();
        }

        return $onlyActive
            ? array_values(array_filter($this->typeCache, fn ($t) => (int) $t['status'] === 1))
            : $this->typeCache;
    }

    public function typeLabel(string $key): string
    {
        foreach ($this->types() as $t) {
            if ($t['key'] === $key) {
                return $t['label'];
            }
        }

        return $key;
    }

    /** 某内容类型下的字段定义（按 sort） */
    public function defs(string $postType, bool $onlyActive = true): array
    {
        $cacheKey = $postType . ($onlyActive ? ':1' : ':0');
        if (isset($this->defCache[$cacheKey])) {
            return $this->defCache[$cacheKey];
        }

        if (!Schema::hasTable('field_defs')) {
            return [];
        }

        $q = FieldDef::where('post_type', $postType);
        if ($onlyActive) {
            $q->where('status', 1);
        }
        $rows = $q->orderBy('sort')->orderBy('id')->get()->toArray();

        return $this->defCache[$cacheKey] = $rows;
    }

    /** 全部字段定义，按内容类型分组（后台字段页用） */
    public function defsGrouped(): array
    {
        $out = [];
        if (!Schema::hasTable('field_defs')) {
            return $out;
        }
        foreach (FieldDef::orderBy('post_type')->orderBy('sort')->orderBy('id')->get() as $row) {
            $out[$row->post_type][] = $row->toArray();
        }

        return $out;
    }

    /**
     * 取某条内容的所有字段值（含计算字段）
     *
     * @return array<string,mixed>
     */
    public function values(int $postId, string $postType): array
    {
        $defs = $this->defs($postType, false);
        if (!$defs) {
            return [];
        }

        $raw = [];
        if (Schema::hasTable('post_meta')) {
            $raw = DB::table('post_meta')
                ->where('post_id', $postId)
                ->pluck('meta_value', 'meta_key')
                ->toArray();
        }

        $values = [];
        foreach ($defs as $def) {
            if ($def['type'] === 'computed') {
                continue;
            }
            $values[$def['key']] = $raw[$def['key']] ?? ($def['default_value'] ?? '');
        }

        foreach ($this->ordered($defs, $values) as $def) {
            // 计算字段：用已算出的数字值代入公式
            if ($def['type'] === 'computed' && !empty($def['formula'])) {
                $values[$def['key']] = $this->compute($def['formula'], $values);
                continue;
            }
            $values[$def['key']] = $this->castValue($def, $values[$def['key']] ?? null);
        }

        return $values;
    }

    /**
     * 保存字段值：只接受定义里有的 key，空值删除 meta 行
     *
     * @return array<string,mixed> 保存后的完整值（含计算字段）
     */
    public function save(int $postId, string $postType, array $input): array
    {
        $defs = $this->defs($postType, false);
        if (!$defs) {
            return [];
        }

        $now = now();
        // 先取库里现有的值当基底：局部提交（只改了某一个字段）时，不能把其它字段和计算字段算成 0
        $current = $this->values($postId, $postType);
        $values = [];

        foreach ($defs as $def) {
            if ($def['type'] === 'computed') {
                continue;
            }
            $key = $def['key'];
            if (array_key_exists($key, $input)) {
                $values[$key] = $this->castValue($def, $input[$key]);
            } elseif (array_key_exists($key, $current)) {
                $values[$key] = $this->castValue($def, $current[$key]);
            }
        }

        // 计算字段
        foreach ($this->ordered($defs, $values) as $def) {
            if ($def['type'] === 'computed' && !empty($def['formula'])) {
                $values[$def['key']] = $this->compute($def['formula'], $values);
            }
        }

        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                DB::table('post_meta')->where('post_id', $postId)->where('meta_key', $key)->delete();
                continue;
            }
            DB::table('post_meta')->updateOrInsert(
                ['post_id' => $postId, 'meta_key' => $key],
                ['meta_value' => is_bool($value) ? (int) $value : (string) $value, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        return $values;
    }

    /** 前台参数行：只取 show_in_front 且有值的 */
    public function frontRows(int $postId, string $postType): array
    {
        $defs = $this->defs($postType);
        if (!$defs) {
            return [];
        }

        $values = $this->values($postId, $postType);
        $rows = [];
        foreach ($defs as $def) {
            if ((int) $def['show_in_front'] !== 1) {
                continue;
            }
            $v = $values[$def['key']] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            $rows[] = [
                'label' => $def['label'],
                'value' => $this->displayValue($def, $v),
                'unit' => $this->unit($def),
            ];
        }

        return $rows;
    }

    /**
     * 对外公开的字段值（只有勾了「前台显示」的字段）
     * 注意：对外口径与后台不同——后台能看到全部字段，这里只出公开字段，
     * 未标公开的内部字段（成本、备注之类）绝不外泄。
     *
     * @return array<string,mixed>
     */
    public function publicFields(int $postId, string $postType): array
    {
        return $this->publicFieldsBatch([$postId], $postType)[$postId] ?? [];
    }

    /**
     * 批量取公开字段（列表用，一次查完，避免 N+1）
     *
     * @param  array<int,int>  $postIds
     * @return array<int,array<string,mixed>>
     */
    public function publicFieldsBatch(array $postIds, string $postType): array
    {
        $postIds = array_values(array_unique(array_map('intval', $postIds)));
        if ($postIds === []) {
            return [];
        }

        $defs = $this->defs($postType);
        if (!$defs) {
            return [];
        }

        $rows = DB::table('post_meta')
            ->whereIn('post_id', $postIds)
            ->whereIn('meta_key', array_column($defs, 'key'))
            ->get(['post_id', 'meta_key', 'meta_value']);

        $bag = [];
        foreach ($rows as $r) {
            $bag[(int) $r->post_id][$r->meta_key] = $r->meta_value;
        }

        $out = [];
        foreach ($postIds as $id) {
            $raw = $bag[$id] ?? [];
            $values = [];
            foreach ($defs as $def) {
                if ($def['type'] !== 'computed') {
                    $values[$def['key']] = $raw[$def['key']] ?? ($def['default_value'] ?? '');
                }
            }
            foreach ($defs as $def) {
                if ($def['type'] === 'computed' && !empty($def['formula'])) {
                    $values[$def['key']] = $this->compute($def['formula'], $values);
                }
            }

            // 一条内容如果根本没填过任何普通字段，就不要把计算字段的 0 当成数据发出去
            $hasInput = false;
            foreach ($defs as $def) {
                if ($def['type'] === 'computed') {
                    continue;
                }
                $v = $values[$def['key']] ?? null;
                if ($v !== null && $v !== '') {
                    $hasInput = true;
                    break;
                }
            }

            $pub = [];
            foreach ($defs as $def) {
                if ((int) $def['show_in_front'] !== 1) {
                    continue;
                }
                if ($def['type'] === 'computed' && !$hasInput) {
                    continue;
                }
                $v = $values[$def['key']] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                $pub[$def['key']] = $this->castOutput($def, $v);
            }
            $out[$id] = $pub;
        }

        return $out;
    }

    /**
     * 公开字段的 schema：前端可以据此自动渲染筛选条、表格列、详情参数
     *
     * @return array<int,array>
     */
    public function publicSchema(string $postType): array
    {
        $out = [];
        foreach ($this->defs($postType) as $def) {
            if ((int) $def['show_in_front'] !== 1) {
                continue;
            }
            $opts = $def['options'];
            $out[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'type' => $def['type'],
                'unit' => is_array($opts) ? ($opts['unit'] ?? '') : '',
                'options' => $def['type'] === 'select' && is_array($opts) ? $opts : [],
                'computed' => $def['type'] === 'computed',
            ];
        }

        return $out;
    }

    // ---------- 内部 ----------

    /**
     * 按依赖顺序排：计算字段排在它引用的字段之后
     * （简单做法：非计算字段在前；计算字段按定义顺序，允许引用前面的计算结果）
     */
    protected function ordered(array $defs, array $values): array
    {
        $plain = array_filter($defs, fn ($d) => $d['type'] !== 'computed');
        $computed = array_filter($defs, fn ($d) => $d['type'] === 'computed');

        return array_merge(array_values($plain), array_values($computed));
    }

    protected function compute(string $formula, array $values): float|int|string
    {
        $vars = [];
        foreach ($values as $k => $v) {
            $vars[$k] = is_numeric($v) ? $v + 0 : 0;
        }
        try {
            return Formula::evaluate($formula, $vars);
        } catch (Throwable $e) {
            return 0;
        }
    }

    protected function castValue(array $def, mixed $value): mixed
    {
        $type = $def['type'];

        if ($value === null) {
            return null;
        }

        switch ($type) {
            case 'number':
            case 'computed':
                if ($value === '') {
                    return null;
                }
                if (!is_numeric($value)) {
                    return null;
                }
                $n = $value + 0;
                $opts = is_array($def['options'] ?? null) ? $def['options'] : [];
                if (isset($opts['min']) && $n < $opts['min']) {
                    $n = $opts['min'] + 0;
                }
                if (isset($opts['max']) && $n > $opts['max']) {
                    $n = $opts['max'] + 0;
                }

                return $n;

            case 'bool':
                return in_array($value, [1, '1', true, 'true', 'on'], true) ? 1 : 0;

            case 'select':
                $opts = $this->selectValues($def);
                $s = (string) $value;
                if ($s === '') {
                    return null;
                }

                return in_array($s, $opts, true) ? $s : null;

            case 'date':
                $s = trim((string) $value);
                if ($s === '') {
                    return null;
                }
                $ts = strtotime($s);

                return $ts ? date('Y-m-d', $ts) : null;

            case 'textarea':
                return mb_substr(trim((string) $value), 0, 20000);

            default:
                return mb_substr(trim((string) $value), 0, 2000);
        }
    }

    /**
     * 对外输出归一：数字出数字、布尔出 true/false、其余出字符串
     * 库里 meta_value 一律是字符串，但调用方不该自己猜类型
     */
    protected function castOutput(array $def, mixed $v): mixed
    {
        switch ($def['type']) {
            case 'number':
            case 'computed':
                return is_numeric($v) ? $v + 0 : $v;
            case 'bool':
                return ((int) $v) === 1;
            default:
                return (string) $v;
        }
    }

    protected function selectValues(array $def): array    {
        $opts = $def['options'] ?? [];
        if (!is_array($opts)) {
            return [];
        }
        // 兼容两种写法：["a","b"] 或 [{"value":"a","label":"A"}]
        $out = [];
        foreach ($opts as $o) {
            if (is_array($o)) {
                $out[] = (string) ($o['value'] ?? '');
            } else {
                $out[] = (string) $o;
            }
        }

        return array_values(array_filter($out, fn ($v) => $v !== ''));
    }

    protected function displayValue(array $def, mixed $v): string
    {
        switch ($def['type']) {
            case 'bool':
                return ((int) $v) === 1 ? '是' : '否';
            case 'select':
                $opts = $def['options'] ?? [];
                foreach ((array) $opts as $o) {
                    if (is_array($o) && (string) ($o['value'] ?? '') === (string) $v) {
                        return (string) ($o['label'] ?? $o['value']);
                    }
                }

                return (string) $v;
            case 'number':
            case 'computed':
                return (string) Formula::tidy(is_numeric($v) ? $v + 0 : 0);
            default:
                return (string) $v;
        }
    }

    protected function unit(array $def): string
    {
        $opts = $def['options'] ?? [];

        return is_array($opts) ? (string) ($opts['unit'] ?? '') : '';
    }
}
