<?php

namespace App\Modules\LanguagePack\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\I18n\LanguageRegistry;
use App\Core\I18n\TranslationStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 内容译文管理（后台）
 *
 * 任何内容的一条译文都由 (entity_type, entity_id, locale, field) 定位，
 * 所以这里不需要给每种内容写一套接口——商品、分类、文章、会员等级共用四个端点。
 *
 * 支持的 entity_type：product / category / post / term / user_level
 * 每类的「原文字段」由 self::FIELDS 声明，后台据此生成语言页签。
 */
class TranslationsController extends BaseController
{
    /** 每类内容可翻译的字段（后台语言页签就按这个渲染） */
    public const FIELDS = [
        'product' => ['name', 'subtitle', 'description', 'detail'],
        'category' => ['name', 'description'],
        'post' => ['title', 'summary', 'content'],
        'term' => ['name', 'description'],
        'user_level' => ['name'],
    ];

    /** 每类内容的主表与主键，用于取原文 */
    protected const SOURCE = [
        'product' => ['products', 'name'],
        'category' => ['product_categories', 'name'],
        'post' => ['posts', 'title'],
        'term' => ['terms', 'name'],
        'user_level' => ['user_levels', 'name'],
    ];

    /** 每类内容的「对外可见」条件：下架商品、草稿文章不算待译 */
    protected const STATUS = [
        'product' => ['status', 1],
        'category' => ['status', 1],
        'post' => ['status', 'publish'],
    ];

    public function __construct(
        protected TranslationStore $store,
        protected LanguageRegistry $registry
    ) {
    }

    /** 字段清单（后台建表单用） */
    public function fields()
    {
        return $this->success([
            'fields' => self::FIELDS,
            'locales' => array_values(array_map(
                fn ($m) => ['locale' => $m['locale'], 'code' => $m['code'], 'native' => $m['native']],
                $this->registry->enabled()
            )),
        ]);
    }

    /** 某条内容在所有语言的译文 + 原文 */
    public function show(string $type, int $id)
    {
        if (! isset(self::FIELDS[$type])) {
            return $this->error('不支持的内容类型', 422);
        }

        $original = $this->original($type, $id);
        if ($original === null) {
            return $this->error('内容不存在', 404);
        }

        $fields = self::FIELDS[$type];
        $translations = [];

        foreach (array_keys($this->registry->enabled()) as $locale) {
            $translations[$locale] = [];
            foreach ($fields as $f) {
                $translations[$locale][$f] = $this->store->fields($type, $id, $locale)[$f] ?? '';
            }
        }

        return $this->success([
            'type' => $type,
            'id' => $id,
            'fields' => $fields,
            'original' => $original,
            'translations' => $translations,
        ]);
    }

    /** 保存某条内容某语言的译文 */
    public function save(Request $request, string $type, int $id)
    {
        if (! isset(self::FIELDS[$type])) {
            return $this->error('不支持的内容类型', 422);
        }

        $locale = trim((string) $request->input('locale', ''));
        if ($locale === '') {
            return $this->error('缺少 locale', 422);
        }

        $input = (array) $request->input('fields', []);
        $values = [];
        foreach (self::FIELDS[$type] as $f) {
            if (array_key_exists($f, $input)) {
                $values[$f] = $input[$f];
            }
        }

        if ($values === []) {
            return $this->error('没有要保存的字段', 422);
        }

        $n = $this->store->put($type, $id, $locale, $values);

        return $this->success([
            'type' => $type,
            'id' => $id,
            'locale' => $locale,
            'saved' => $n,
        ], '已保存');
    }

    /**
     * 待翻译清单：某类型在某语言下还没有译全的条目
     *
     * 判定口径（宁可严一点，也不给运营一个假的 100%）：
     * 主表里该字段有内容，才算「需要译」；需要译的字段全部有非空译文，才算「已译」。
     * 所以商品名译了、描述没译，仍然会出现在待译清单里。
     */
    public function pending(Request $request, string $type)
    {
        if (! isset(self::FIELDS[$type])) {
            return $this->error('不支持的内容类型', 422);
        }

        $locale = trim((string) $request->input('locale', 'en'));
        $limit = min(200, max(1, (int) $request->input('limit', 50)));

        [$table, $titleCol] = self::SOURCE[$type];
        if (! Schema::hasTable($table)) {
            return $this->error('内容表不存在', 404);
        }

        // 不同内容类型的字段集不同（terms 没有 description），只留真实存在的列
        $fields = array_values(array_filter(
            self::FIELDS[$type],
            fn ($f) => Schema::hasColumn($table, $f)
        ));
        if ($fields === []) {
            $fields = [$titleCol];
        }

        // 只统计「对外可见」的条目：软删除的不算，下架/草稿的不算
        // 否则会出现「已译 487 / 共 484」这种超过 100% 的怪数
        $visible = function ($query, string $alias = '') use ($table, $type) {
            $p = $alias !== '' ? $alias . '.' : '';
            if (Schema::hasColumn($table, 'deleted_at')) {
                $query->whereNull($p . 'deleted_at');
            }
            $status = self::STATUS[$type] ?? null;
            if ($status && Schema::hasColumn($table, $status[0])) {
                $query->where($p . $status[0], $status[1]);
            }

            return $query;
        };

        $needExpr = implode(' + ', array_map(fn ($f) => "(COALESCE(t.{$f}, '') <> '')", $fields));
        $inList = "'" . implode("','", $fields) . "'";

        $query = function () use ($table, $type, $locale, $inList, $needExpr, $titleCol, $visible) {
            return $visible(DB::table($table . ' as t'), 't')
                ->leftJoin('content_translations as tr', function ($j) use ($type, $locale, $inList) {
                    $j->on('tr.entity_id', '=', 't.id')
                        ->where('tr.entity_type', '=', $type)
                        ->where('tr.locale', '=', $locale)
                        ->whereRaw("tr.field IN ({$inList})");
                })
                ->selectRaw(
                    "t.id as id, MAX(t.{$titleCol}) as title, MAX({$needExpr}) as need, "
                    . "COUNT(DISTINCT CASE WHEN tr.value IS NOT NULL AND tr.value <> '' THEN tr.field END) as have"
                )
                ->groupBy('t.id')
                ->havingRaw('have < need');
        };

        $rows = $query()->orderBy('t.id')->limit($limit)->get()->map(fn ($r) => [
            'id' => (int) $r->id,
            'title' => (string) ($r->title ?? ''),
            'value' => (string) ($r->title ?? ''),
            'need' => (int) $r->need,
            'have' => (int) $r->have,
        ])->all();

        $total = (int) $visible(DB::table($table), '')->count();
        $pending = (int) DB::query()->fromSub($query(), 'x')->count();
        $doneCount = max(0, $total - $pending);

        return $this->success([
            'type' => $type,
            'locale' => $locale,
            'field' => $fields[0],
            'fields' => $fields,
            'total' => $total,
            'translated' => $doneCount,
            'pending' => $pending,
            'percent' => $total > 0 ? round($doneCount / $total * 100, 1) : 0.0,
            'list' => $rows,
        ]);
    }

    /** 批量导入译文（给机器翻译结果用） */
    public function bulkSave(Request $request)
    {
        $type = (string) $request->input('type', '');
        $locale = (string) $request->input('locale', '');
        $items = (array) $request->input('items', []);

        if (! isset(self::FIELDS[$type]) || $locale === '' || $items === []) {
            return $this->error('参数不完整', 422);
        }

        $count = 0;
        foreach ($items as $row) {
            $id = (int) ($row['id'] ?? 0);
            $fields = (array) ($row['fields'] ?? []);
            if ($id <= 0 || $fields === []) {
                continue;
            }
            $clean = [];
            foreach (self::FIELDS[$type] as $f) {
                if (array_key_exists($f, $fields)) {
                    $clean[$f] = $fields[$f];
                }
            }
            $count += $this->store->put($type, $id, $locale, $clean);
        }

        return $this->success(['saved' => $count], '已导入');
    }

    protected function original(string $type, int $id): ?array
    {
        [$table, $titleCol] = self::SOURCE[$type];
        if (! Schema::hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('id', $id)->first();
        if (! $row) {
            return null;
        }

        $out = [];
        foreach (self::FIELDS[$type] as $f) {
            $out[$f] = (string) ($row->{$f} ?? '');
        }
        // 主键列名可能与字段名不同（posts.title），也一并回传便于前端展示
        $out['_title'] = (string) ($row->{$titleCol} ?? '');

        return $out;
    }
}
