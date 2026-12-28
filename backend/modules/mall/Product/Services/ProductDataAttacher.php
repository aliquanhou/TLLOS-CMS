<?php

namespace App\Modules\Product\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 给内容接口挂上商品交易摘要（2026-12-27）
 *
 * 内容内核（PostController）只把 posts 行抛出来并触发 content.products.attach，
 * 价格 / 库存 / 销量 / 下载文件这些「商城才知道的事」由本类补上。
 * 商城模块停用 → 这条钩子不注册 → 内容接口照常返回，只是没有 product 段。
 *
 * 注意：这里只读 products 的展示摘要，下载地址 / 成本价一律不往外给。
 */
class ProductDataAttacher
{
    /** HookManager 动作：rows 是 stdClass 对象数组，直接挂 ->product */
    public function attach(array $rows): void
    {
        if ($rows === [] || !Schema::hasTable('products')) {
            return;
        }

        $ids = [];
        foreach ($rows as $row) {
            if (($row->post_type ?? '') === 'product') {
                $ids[] = (int) $row->id;
            }
        }

        if ($ids === []) {
            return;
        }

        try {
            $products = DB::table('products')
                ->whereIn('id', $ids)
                ->whereNull('deleted_at')
                ->get([
                    'id', 'price', 'market_price', 'original_price', 'stock', 'sales',
                    'favorites', 'unit', 'main_image', 'images', 'is_virtual', 'is_sku',
                    'specs',
                ]);

            $map = [];
            foreach ($products as $p) {
                $map[(int) $p->id] = [
                    'id'             => $p->id,
                    'price'          => $p->price,
                    'market_price'   => $p->market_price,
                    'original_price' => $p->original_price,
                    'stock'          => (int) $p->stock,
                    'sales'          => (int) $p->sales,
                    'favorites'      => (int) $p->favorites,
                    'unit'           => $p->unit,
                    'main_image'     => $p->main_image,
                    'images'         => $p->images ? json_decode($p->images, true) : [],
                    'is_virtual'     => (int) $p->is_virtual,
                    'is_multi_spec'  => (int) $p->is_sku,
                    // 兼容字段：老的调用方还从 product.specs 取花型参数。
                    // 新代码请读内容接口的 fields（字段系统），那边才是真源。
                    'specs'          => $p->specs ? json_decode($p->specs, true) : null,
                ];
            }

            foreach ($rows as $row) {
                if (($row->post_type ?? '') === 'product') {
                    $row->product = $map[(int) $row->id] ?? null;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('[product] 交易摘要挂载失败', ['error' => $e->getMessage()]);
        }
    }
}
