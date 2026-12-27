<?php

namespace App\Core\I18n;

use Illuminate\Support\Facades\DB;

/**
 * 内容翻译读取器（多语言 P1）
 *
 * 主表存与语言无关的数据，文本字段按 locale 从 *_translations 附表取。
 * 翻译缺失时回落到主表原文——这样半翻译的站点也不会出现空白页。
 *
 * 用法（视图或控制器都可）：
 *   $t = app(ContentTranslator::class);
 *   $post = $t->post($post);            // 单条
 *   $list = $t->posts($list);           // 批量，内部一次查询，避免 N+1
 */
class ContentTranslator
{
    public function __construct(protected LocaleManager $locales)
    {
    }

    /** 当前语言；非默认语言才有翻译可查 */
    public function locale(): string
    {
        $cur = (string) app()->getLocale();

        return $cur !== '' ? $cur : $this->locales->defaultLocale();
    }

    /** 当前语言是否与默认语言不同（不同才需要查翻译表） */
    public function translating(): bool
    {
        return $this->locale() !== $this->locales->defaultLocale();
    }

    /** 单篇文章/页面 */
    public function post($post)
    {
        return $this->one('post_translations', 'post_id', $post, ['title', 'summary', 'content', 'content_blocks', 'seo_title', 'seo_keywords', 'seo_description']);
    }

    /** 批量文章/页面 */
    public function posts($rows)
    {
        return $this->many('post_translations', 'post_id', $rows, ['title', 'summary', 'content', 'content_blocks', 'seo_title', 'seo_keywords', 'seo_description']);
    }

    /** 单个商品 */
    public function product($product)
    {
        return $this->one('product_translations', 'product_id', $product, ['name', 'subtitle', 'description', 'detail', 'seo_title', 'seo_keywords', 'seo_description']);
    }

    /** 批量商品 */
    public function products($rows)
    {
        return $this->many('product_translations', 'product_id', $rows, ['name', 'subtitle', 'description', 'detail', 'seo_title', 'seo_keywords', 'seo_description']);
    }

    /** 分类/标签名 */
    public function terms($rows)
    {
        return $this->many('term_translations', 'term_id', $rows, ['name', 'description']);
    }

    /** 取某对象在当前语言的原始翻译行（正文块等需要自己渲染的字段用） */
    public function raw(string $table, string $fk, int $id): ?object
    {
        if (!$this->translating() || $id <= 0) {
            return null;
        }

        return DB::table($table)->where($fk, $id)->where('locale', $this->locale())->first();
    }

    /** 取某对象在指定语言的翻译行（后台编辑用，语言可指定） */
    public function translationRow(string $table, string $fk, int $id, string $locale): ?object
    {
        return DB::table($table)->where($fk, $id)->where('locale', $locale)->first();
    }

    // ---------------------------------------------------------------- 内部

    protected function one(string $table, string $fk, $row, array $fields)
    {
        if (!$row || !$this->translating()) {
            return $row;
        }

        $this->apply($table, $fk, [$row], $fields);

        return $row;
    }

    /**
     * 批量注入译文。
     * 传入的集合/数组/对象原样返回（只改对象属性），
     * 这样视图里 $categories->count() 这类用法不会因为类型变化而崩。
     */
    protected function many(string $table, string $fk, $rows, array $fields)
    {
        if (!$this->translating()) {
            return $rows;
        }

        $this->apply($table, $fk, $this->normalize($rows), $fields);

        return $rows;
    }

    protected function apply(string $table, string $fk, array $rows, array $fields): void
    {
        $ids = array_values(array_filter(array_map(fn ($r) => (int) ($r->id ?? 0), $rows)));
        if (!$ids) {
            return;
        }

        $trans = DB::table($table)
            ->whereIn($fk, $ids)
            ->where('locale', $this->locale())
            ->get()
            ->keyBy($fk);

        foreach ($rows as $row) {
            $t = $trans[(int) ($row->id ?? 0)] ?? null;
            if (!$t) {
                continue;
            }
            foreach ($fields as $f) {
                // 只有译文非空才覆盖，空值回落原文
                if (isset($t->$f) && trim((string) $t->$f) !== '') {
                    $row->$f = $t->$f;
                }
            }
        }
    }

    protected function normalize($rows): array
    {
        if ($rows instanceof \Illuminate\Support\Collection) {
            return $rows->all();
        }
        if (is_object($rows)) {
            return [$rows];
        }

        return is_array($rows) ? array_values($rows) : [];
    }
}
