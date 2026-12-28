<?php

namespace App\Core\I18n;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 内容译文存取（多语言地基 G-I18N-3）
 *
 * 一张 content_translations 表通吃所有内容类型：
 *   (entity_type, entity_id, locale, field) → value
 *
 * 读取带回落链：目标语言 → en → 原文（原文在调用方的主表里，这里不返回）。
 * 写入按 (类型, id, 语言, 字段) 覆盖，空值等于删除该条译文。
 *
 * 用法：
 *   $store->get('product', 12, 'name', 'ja');          // 单条
 *   $store->bulk('product', [12,13], ['name'], 'ja');   // 批量，一次查询
 *   $store->put('product', 12, 'ja', ['name'=>'…']);    // 写入
 */
class TranslationStore
{
    /**
     * 回落顺序（不含原文）：目标语言 → en
     *
     * 例外（2026-12-29）：中文语系不回落英文。
     * 繁中 / 港台站没有译文时应显示简体原文，而不是英文。
     * 原先 zh-TW 会落到 en，导致 568 件商品在繁体界面全部显示成
     * "Pattern P01494 · 220×300" 这种占位编号——买家看得懂字，
     * 但看不出这是什么花型，比中文原名信息量更低。
     */
    protected function chain(string $locale): array
    {
        $chain = [$locale];

        if ($locale !== 'en' && ! str_starts_with($locale, 'zh')) {
            $chain[] = 'en';
        }

        return $chain;
    }

    public function tableReady(): bool
    {
        try {
            return Schema::hasTable('content_translations');
        } catch (Throwable $e) {
            return false;
        }
    }

    /** 单字段：按回落链找第一个非空译文 */
    public function get(string $type, int $id, string $field, ?string $locale = null): ?string
    {
        if ($id <= 0 || ! $this->tableReady()) {
            return null;
        }

        $locale = $locale ?: app()->getLocale();
        $chain = $this->chain($locale);

        $rows = DB::table('content_translations')
            ->where('entity_type', $type)
            ->where('entity_id', $id)
            ->where('field', $field)
            ->whereIn('locale', $chain)
            ->get(['locale', 'value']);

        $byLocale = [];
        foreach ($rows as $r) {
            $v = trim((string) $r->value);
            if ($v !== '') {
                $byLocale[(string) $r->locale] = $v;
            }
        }

        foreach ($chain as $l) {
            if (isset($byLocale[$l])) {
                return $byLocale[$l];
            }
        }

        return null;
    }

    /**
     * 批量：entity_id => field => value（只包含有译文的）
     *
     * @param  array<int,int|string>  $ids
     * @param  array<int,string>  $fields
     */
    public function bulk(string $type, array $ids, array $fields, ?string $locale = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === [] || $fields === [] || ! $this->tableReady()) {
            return [];
        }

        $locale = $locale ?: app()->getLocale();
        $chain = $this->chain($locale);

        $rows = DB::table('content_translations')
            ->where('entity_type', $type)
            ->whereIn('entity_id', $ids)
            ->whereIn('field', $fields)
            ->whereIn('locale', $chain)
            ->get(['entity_id', 'locale', 'field', 'value']);

        $out = [];
        foreach ($rows as $r) {
            $v = trim((string) $r->value);
            if ($v === '') {
                continue;
            }
            $id = (int) $r->entity_id;
            $field = (string) $r->field;
            $loc = (string) $r->locale;

            // 先到的语言优先（chain 顺序由查询结果不保证，所以按优先级覆盖）
            $rank = array_search($loc, $chain, true);
            if ($rank === false) {
                continue;
            }
            if (! isset($out[$id][$field]['rank']) || $rank < $out[$id][$field]['rank']) {
                $out[$id][$field] = ['rank' => $rank, 'value' => $v];
            }
        }

        $flat = [];
        foreach ($out as $id => $fieldsMap) {
            foreach ($fieldsMap as $field => $cell) {
                $flat[$id][$field] = $cell['value'];
            }
        }

        return $flat;
    }

    /**
     * 写入译文。$values 里空字符串表示删除该条（回落到上一级语言）。
     *
     * @param  array<string,string|null>  $values
     */
    public function put(string $type, int $id, string $locale, array $values): int
    {
        if ($id <= 0 || ! $this->tableReady()) {
            return 0;
        }

        $count = 0;
        foreach ($values as $field => $value) {
            $field = (string) $field;
            $value = $value === null ? '' : trim((string) $value);

            if ($value === '') {
                DB::table('content_translations')
                    ->where('entity_type', $type)
                    ->where('entity_id', $id)
                    ->where('locale', $locale)
                    ->where('field', $field)
                    ->delete();
                continue;
            }

            DB::table('content_translations')->updateOrInsert(
                [
                    'entity_type' => $type,
                    'entity_id' => $id,
                    'locale' => $locale,
                    'field' => $field,
                ],
                ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
            );
            $count++;
        }

        return $count;
    }

    /** 某条目某语言的全部字段译文（后台编辑页用） */
    public function fields(string $type, int $id, string $locale): array
    {
        if ($id <= 0 || ! $this->tableReady()) {
            return [];
        }

        return DB::table('content_translations')
            ->where('entity_type', $type)
            ->where('entity_id', $id)
            ->where('locale', $locale)
            ->pluck('value', 'field')
            ->map(fn ($v) => (string) $v)
            ->all();
    }

    /** 覆盖率统计：某类型有多少条内容在某语言下有 name/title 译文 */
    public function coverage(string $type, string $locale, string $field = 'name'): int
    {
        if (! $this->tableReady()) {
            return 0;
        }

        return (int) DB::table('content_translations')
            ->where('entity_type', $type)
            ->where('locale', $locale)
            ->where('field', $field)
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->distinct()
            ->count('entity_id');
    }
}
