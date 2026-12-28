<?php

namespace App\Modules\Product\Support;

use App\Core\I18n\LocaleManager;
use App\Core\I18n\TranslationStore;

/**
 * 名称本地化（多语言）
 *
 * 前台接口输出的商品名/分类名按请求语言替换，主表原文与后台数据一律不动。
 *
 * 取值优先级：
 *   1) content_translations 里该语言的译文（通用译文表，任意语言都走它）
 *   2) 回落链里的下一级语言（ja → en）
 *   3) 历史 name_en 列（兼容：迁移已把数据灌进译文表，这里只是兜底）
 *   4) 原文
 *
 * 站点默认语言下不翻译——原文就是那个语言，翻译只会引入歧义。
 */
class Localize
{
    protected static ?string $locale = null;

    protected static ?bool $skip = null;

    /** 请求语言（locale）；等于站点默认语言时返回 null 表示「不需要翻译」 */
    public static function targetLocale(): ?string
    {
        if (self::$locale !== null) {
            return self::$locale === '' ? null : self::$locale;
        }

        $raw = (string) (request()->query('locale') ?: '');
        if ($raw === '') {
            $raw = (string) (request()->header('Accept-Language') ?: '');
        }
        // Accept-Language 形如 "en-US,en;q=0.9"，取第一段
        $raw = trim(explode(',', $raw)[0] ?? '');
        $raw = trim(explode(';', $raw)[0] ?? '');

        if ($raw === '') {
            self::$locale = '';

            return null;
        }

        $locale = null;
        try {
            /** @var LocaleManager $manager */
            $manager = app(LocaleManager::class);
            $locale = $manager->localeOf($raw) ?? $manager->localeOf(strtolower($raw));
            if ($locale === null) {
                // zh-CN / en-US 这类带地区的写法，取主语言段再匹配一次
                $primary = strtolower(substr($raw, 0, 2));
                $locale = $manager->localeOf($primary);
            }
            if ($locale === null) {
                $locale = $raw;
            }

            if ($locale === $manager->defaultLocale()) {
                self::$locale = '';

                return null;
            }
        } catch (\Throwable $e) {
            $locale = $raw;
        }

        self::$locale = (string) $locale;

        return self::$locale;
    }

    /** 请求语言是不是英文（保留旧接口，避免外部调用失效） */
    public static function en(): bool
    {
        $l = self::targetLocale();

        return $l !== null && str_starts_with(strtolower($l), 'en');
    }

    /** 单条对象的名称 */
    public static function name($obj, string $field = 'name')
    {
        if (! $obj) {
            return null;
        }

        $locale = self::targetLocale();
        $original = $obj->{$field} ?? null;
        if ($locale === null) {
            return $original;
        }

        [$type, $id] = self::typeAndId($obj);
        if ($type !== null && $id > 0) {
            try {
                $val = app(TranslationStore::class)->get($type, $id, $field, $locale);
                if ($val !== null && $val !== '') {
                    return $val;
                }
            } catch (\Throwable $e) {
                // 译文表不可用就继续走兼容列
            }
        }

        // 兼容：历史 name_en 列（英文请求才用）
        $legacy = $field . '_en';
        if (self::en() && ! empty($obj->{$legacy})) {
            return $obj->{$legacy};
        }

        return $original;
    }

    /** 单个对象就地替换 name */
    public static function row($obj)
    {
        if (! $obj) {
            return $obj;
        }
        $v = self::name($obj);
        if ($v !== null && isset($obj->name)) {
            $obj->name = $v;
        }

        return $obj;
    }

    /** 批量就地替换 name（一次查询，不做 N+1） */
    public static function rows($rows)
    {
        if (! $rows || self::targetLocale() === null) {
            return $rows;
        }

        $list = is_array($rows) ? $rows : (is_iterable($rows) ? iterator_to_array($rows) : []);
        if ($list === []) {
            return $rows;
        }

        // 按内容类型分组，每组一次批量查询
        $groups = [];
        foreach ($list as $i => $obj) {
            if (! is_object($obj)) {
                continue;
            }
            [$type, $id] = self::typeAndId($obj);
            if ($type === null || $id <= 0) {
                continue;
            }
            $groups[$type][$id] = $i;
        }

        if ($groups === []) {
            return $rows;
        }

        $store = app(TranslationStore::class);
        $values = [];
        foreach ($groups as $type => $ids) {
            $values[$type] = $store->bulk($type, array_keys($ids), ['name'], self::targetLocale());
        }

        foreach ($groups as $type => $ids) {
            foreach ($ids as $id => $i) {
                $obj = $list[$i];
                $v = $values[$type][$id]['name'] ?? null;
                if ($v !== null && $v !== '' && isset($obj->name)) {
                    $obj->name = $v;
                } elseif (self::en() && isset($obj->name_en) && ! empty($obj->name_en)) {
                    $obj->name = $obj->name_en;
                }
            }
        }

        return $rows;
    }

    /** 每类内容可翻译的字段（与后台译文管理页保持一致） */
    public const FIELDS = [
        'product' => ['name', 'subtitle', 'description', 'detail'],
        'category' => ['name', 'description'],
    ];

    /** 单条商品：名称 + 副标题 + 描述 + 详情 */
    public static function product($obj)
    {
        return self::fillAs($obj, 'product');
    }

    /** 单条分类：名称 + 描述 */
    public static function category($obj)
    {
        return self::fillAs($obj, 'category');
    }

    /** 批量商品 */
    public static function products($rows)
    {
        return self::fillManyAs($rows, 'product');
    }

    /** 批量分类（含 children 时逐个传进来即可） */
    public static function categories($rows)
    {
        return self::fillManyAs($rows, 'category');
    }

    /** 类型明确的单条填充 */
    protected static function fillAs($obj, string $type)
    {
        if (! $obj || ! is_object($obj)) {
            return $obj;
        }
        $locale = self::targetLocale();
        $id = (int) ($obj->id ?? 0);
        if ($locale === null || $id <= 0) {
            return $obj;
        }

        $fields = self::FIELDS[$type] ?? ['name'];
        try {
            $vals = app(TranslationStore::class)->bulk($type, [$id], $fields, $locale)[$id] ?? [];
        } catch (\Throwable $e) {
            $vals = [];
        }

        foreach ($fields as $f) {
            if (isset($vals[$f]) && trim((string) $vals[$f]) !== '' && self::has($obj, $f)) {
                $obj->{$f} = $vals[$f];
            }
        }

        // 历史 name_en 列只给英文请求兜底；繁中 / 日文等语言没有译文时应保留中文原文
        if (self::en() && self::has($obj, 'name_en') && empty($vals['name']) && trim((string) ($obj->name_en ?? '')) !== '') {
            $obj->name = $obj->name_en;
        }

        return $obj;
    }

    /** 类型明确的批量填充（一次查询） */
    protected static function fillManyAs($rows, string $type)
    {
        if (! $rows || self::targetLocale() === null) {
            return $rows;
        }

        $list = is_array($rows) ? $rows : (is_iterable($rows) ? iterator_to_array($rows) : []);
        if ($list === []) {
            return $rows;
        }

        $ids = [];
        foreach ($list as $r) {
            $id = (int) (is_object($r) ? ($r->id ?? 0) : 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return $rows;
        }

        $fields = self::FIELDS[$type] ?? ['name'];
        try {
            $all = app(TranslationStore::class)->bulk($type, $ids, $fields, self::targetLocale());
        } catch (\Throwable $e) {
            return $rows;
        }

        foreach ($list as $obj) {
            if (! is_object($obj)) {
                continue;
            }
            $id = (int) ($obj->id ?? 0);
            $vals = $all[$id] ?? [];
            foreach ($fields as $f) {
                if (isset($vals[$f]) && trim((string) $vals[$f]) !== '' && self::has($obj, $f)) {
                    $obj->{$f} = $vals[$f];
                }
            }
            if (self::en() && self::has($obj, 'name_en') && empty($vals['name']) && trim((string) ($obj->name_en ?? '')) !== '') {
                $obj->name = $obj->name_en;
            }
        }

        return $rows;
    }

    /**
     * 推断内容类型与主键。
     * 商城模块里同一套 Localize 服务于商品、分类、订单联表行，
     * 靠对象自带的字段特征判断，避免给每个调用点加参数。
     *
     * 注意：判断字段「存在」不能用 isset —— 查询只 select 部分列时值常为 null，
     * isset(null) 为 false 会把分类当成未知类型（实测：分类英文没生效就是这个原因）。
     */
    protected static function typeAndId($obj): array
    {
        $id = (int) ($obj->id ?? 0);

        // 订单联表行：name 来自 products
        if (self::has($obj, 'product_id') && self::has($obj, 'order_no')) {
            return ['product', (int) $obj->product_id];
        }

        // 商品：价格/主图/虚拟标记/销量/副标题任一存在
        foreach (['price', 'market_price', 'is_virtual', 'main_image', 'sales', 'subtitle'] as $key) {
            if (self::has($obj, $key)) {
                return ['product', $id];
            }
        }

        // 分类：父子关系、图标、图片、排序 或 带统计数量
        foreach (['parent_id', 'icon', 'image', 'sort', 'count'] as $key) {
            if (self::has($obj, $key)) {
                return ['category', $id];
            }
        }

        return [null, 0];
    }

    /** 字段是否存在（含值为 null 的列） */
    protected static function has($obj, string $key): bool
    {
        if (is_array($obj)) {
            return array_key_exists($key, $obj);
        }
        if (! is_object($obj)) {
            return false;
        }
        // Eloquent / DB 结果行：真实列在 attributes 里，不是对象属性
        if (method_exists($obj, 'getAttributes')) {
            return array_key_exists($key, $obj->getAttributes());
        }
        if ($obj instanceof \ArrayAccess) {
            return $obj->offsetExists($key);
        }

        return property_exists($obj, $key);
    }
}
