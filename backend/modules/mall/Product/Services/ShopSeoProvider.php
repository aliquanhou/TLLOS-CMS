<?php

namespace App\Modules\Product\Services;

use Illuminate\Support\Facades\DB;

/**
 * 商城页取数（供内容内核的商城入口门 / SEO 上下文调用）
 *
 * 内核不碰商城表：ShopEntryController 走 content.shop.catalog / content.shop.product
 * 两个过滤器要数据，商品表的读写全部收在这个模块里。
 * 2027-01-01 由「内核直接查 products」改为钩子取数，消除 core:audit 越界。
 */
class ShopSeoProvider
{
    /**
     * content.shop.catalog
     *
     * 在售商品总数 + 前 N 件（含花型参数），供商城首页/列表页的 SEO 静态清单用。
     *
     * @param  array{total:int,items:array}  $ctx
     * @return array{total:int,items:array}
     */
    public function catalog(array $ctx, int $limit = 24): array
    {
        $base = DB::table('products')->where('status', 1)->whereNull('deleted_at');

        $total = (clone $base)->count();

        $items = (clone $base)
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'name', 'name_en', 'main_image', 'cover_image']);

        // 规格一次 whereIn 取完，不逐条查表
        $metas = DB::table('pattern_files')
            ->whereIn('product_id', $items->pluck('id')->all())
            ->get(['product_id', 'width', 'height', 'colors_used'])
            ->keyBy('product_id');

        $rows = [];
        foreach ($items as $it) {
            $meta = $metas->get($it->id);
            $rows[] = [
                'id'          => (int) $it->id,
                'name'        => (string) $it->name,
                'name_en'     => (string) ($it->name_en ?? ''),
                'main_image'  => (string) ($it->main_image ?: ''),
                'cover_image' => (string) ($it->cover_image ?: ''),
                'width'       => $meta->width ?? null,
                'height'      => $meta->height ?? null,
                'colors_used' => $meta->colors_used ?? null,
            ];
        }

        return ['total' => (int) $total, 'items' => $rows];
    }

    /**
     * content.shop.product
     *
     * 单件在售商品：SEO 用的名称/图/价/花型参数/分类名/同类 3 件，
     * 另带 is_virtual 与 download_file 供免费样张下载校验。
     * 查不到返回 null（调用方转 404）。
     */
    public function product(?array $ctx, int $id = 0): ?array
    {
        $p = DB::table('products')
            ->where('id', $id)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        if (!$p) {
            return null;
        }

        $meta = DB::table('pattern_files')->where('product_id', $id)->first();

        $catName = null;
        $catNameEn = null;
        $catId = (int) ($p->category_id ?? 0);

        if ($catId > 0) {
            $cat = DB::table('product_categories')->where('id', $catId)->first(['name', 'name_en']);
            if ($cat) {
                $catName = (string) $cat->name;
                $catNameEn = (string) ($cat->name_en ?? '');
            }
        }

        $siblings = [];
        if ($catId > 0) {
            $sib = DB::table('products')
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->where('category_id', $catId)
                ->where('id', '!=', $id)
                ->orderByDesc('id')
                ->limit(3)
                ->get(['id', 'name', 'name_en']);

            foreach ($sib as $s) {
                $siblings[] = [
                    'id'      => (int) $s->id,
                    'name'    => (string) $s->name,
                    'name_en' => (string) ($s->name_en ?? ''),
                ];
            }
        }

        return [
            'id'               => (int) $p->id,
            'name'             => (string) $p->name,
            'name_en'          => (string) ($p->name_en ?? ''),
            'main_image'       => (string) ($p->main_image ?: ''),
            'cover_image'      => (string) ($p->cover_image ?: ''),
            'subtitle'         => (string) ($p->subtitle ?? ''),
            'description'      => (string) ($p->description ?? ''),
            'price'            => (float) $p->price,
            'width'            => $meta->width ?? null,
            'height'           => $meta->height ?? null,
            'colors_used'      => $meta->colors_used ?? null,
            'category_name'    => $catName,
            'category_name_en' => $catNameEn,
            'siblings'         => $siblings,
            'is_virtual'       => (int) ($p->is_virtual ?? 0),
            'download_file'    => (string) ($p->download_file ?? ''),
        ];
    }
}
