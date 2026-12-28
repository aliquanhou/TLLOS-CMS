<?php

namespace App\Modules\Product\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 把 products 表的商品导入内容体系，使其成为真正的 post（post_type=product）。
 *
 * 形态（与 WooCommerce 同构）：
 *   posts      —— 商品主体：标题 / 摘要 / 详情 / 封面 / 状态 / 浏览量 / SEO / 发布时间
 *   products   —— 商品扩展（等价于 postmeta 的结构化版）：价格 / 库存 / 销量 / 商户 /
 *                 虚拟商品 / 下载文件；与 posts 是 1:1，且 **id 完全相同**
 *
 * 为什么 id 保持相同：
 *   历史业务表（order_items、carts、product_comments、user_collections、
 *   distribute_goods、inventory_ledger、seckill_products）全部按 products.id 引用商品。
 *   只要 post.id == product.id，这些表一行都不用改，历史订单（本身带商品快照）也不受影响。
 *
 * 幂等：post_type=product 的 id 已存在则跳过（--force 才覆盖）。
 *
 * 用法：
 *   php artisan content:import-products --dry
 *   php artisan content:import-products
 *   php artisan content:import-products --force
 */
class ImportProductsToContent extends Command
{
    protected $signature = 'content:import-products
                            {--dry : 只统计不写库}
                            {--force : 覆盖已存在的 product post}';

    protected $description = '把 products 导入内容体系（post_type=product），并迁移商品分类到 terms';

    public function handle(): int
    {
        $dry   = (bool) $this->option('dry');
        $force = (bool) $this->option('force');

        if (! Schema::hasTable('posts') || ! Schema::hasTable('products')) {
            $this->error('posts 或 products 表不存在。');

            return self::FAILURE;
        }

        [$catCreated, $catReused, $relLinked] = $this->syncCategories($dry);
        [$prodCreated, $prodSkipped, $prodUpdated] = $this->syncProducts($dry, $force);

        if (! $dry) {
            $maxId = (int) DB::table('posts')->max('id');
            DB::statement('ALTER TABLE posts AUTO_INCREMENT = ' . ($maxId + 1));
        }

        $this->table(
            ['对象', '新建', '复用/跳过', '更新'],
            [
                ['商品分类 → terms(product_cat)', $catCreated, $catReused, '-'],
                ['商品 ↔ 分类关联', $relLinked, '-', '-'],
                ['商品 → posts(product)', $prodCreated, $prodSkipped, $prodUpdated],
            ]
        );

        if ($dry) {
            $this->warn('--dry：未写库。');
        } else {
            $this->info('完成。posts 自增已推进到 ' . ((int) DB::table('posts')->max('id') + 1));
        }

        return self::SUCCESS;
    }

    /**
     * 只迁移「仍被商品引用」的分类，历史遗留分类（箱包皮具等无商品引用）不搬。
     *
     * @return array{0:int,1:int,2:int} [新建分类数, 复用数, 建立关联数]
     */
    protected function syncCategories(bool $dry): array
    {
        $usedIds = DB::table('products')
            ->whereNull('deleted_at')
            ->where('category_id', '>', 0)
            ->distinct()
            ->pluck('category_id')
            ->all();

        if ($usedIds === []) {
            return [0, 0, 0];
        }

        $cats = DB::table('categories')->whereIn('id', $usedIds)->get();

        $map      = [];  // 旧分类 id => term id
        $created  = 0;
        $reused   = 0;

        foreach ($cats as $cat) {
            $slug = 'cat-' . $cat->id;

            $term = DB::table('terms')
                ->where('taxonomy', 'product_cat')
                ->where('slug', $slug)
                ->first();

            if ($term) {
                $map[$cat->id] = $term->id;
                $reused++;

                continue;
            }

            $created++;

            if ($dry) {
                $map[$cat->id] = -1;

                continue;
            }

            $map[$cat->id] = DB::table('terms')->insertGetId([
                'taxonomy'    => 'product_cat',
                'parent_id'   => 0,   // 父分类若未被商品引用则不一并迁移，暂挂根级
                'name'        => $cat->name,
                'slug'        => $slug,
                'description' => null,
                'icon'        => $cat->icon ?? null,
                'sort'        => $cat->sort ?? 0,
                'count'       => 0,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        // 建立商品与分类的关联，并回写 count
        $linked = 0;

        foreach ($usedIds as $oldCatId) {
            $termId = $map[$oldCatId] ?? null;
            if (! $termId || $termId < 0) {
                continue;
            }

            $productIds = DB::table('products')
                ->whereNull('deleted_at')
                ->where('category_id', $oldCatId)
                ->pluck('id')
                ->all();

            foreach ($productIds as $pid) {
                $linked++;

                if ($dry) {
                    continue;
                }

                DB::table('term_relationships')->updateOrInsert(
                    ['term_id' => $termId, 'post_id' => $pid],
                    ['created_at' => now()]
                );
            }

            if (! $dry) {
                DB::table('terms')->where('id', $termId)->update([
                    'count'      => count($productIds),
                    'updated_at' => now(),
                ]);
            }
        }

        return [$created, $reused, $linked];
    }

    /**
     * @return array{0:int,1:int,2:int} [新建数, 跳过数, 覆盖数]
     */
    protected function syncProducts(bool $dry, bool $force): array
    {
        $existing = DB::table('posts')
            ->where('post_type', 'product')
            ->pluck('id')
            ->flip()
            ->all();

        $created = 0;
        $skipped = 0;
        $updated = 0;

        DB::table('products')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunk(200, function ($rows) use (&$created, &$skipped, &$updated, $existing, $dry, $force) {
                foreach ($rows as $p) {
                    $isExisting = isset($existing[$p->id]);

                    if ($isExisting && ! $force) {
                        $skipped++;

                        continue;
                    }

                    $row = [
                        'id'             => $p->id,
                        'post_type'      => 'product',
                        'title'          => $p->name !== '' ? $p->name : ('商品 #' . $p->id),
                        'slug'           => 'product-' . $p->id,
                        'summary'        => mb_substr((string) $p->subtitle, 0, 490),
                        'content'        => $p->detail ?: $p->description,
                        'cover_media_id' => null,
                        'author_id'      => (int) $p->merchant_id,
                        'parent_id'      => 0,
                        'status'         => (int) $p->status === 1 ? 1 : 0,
                        'is_top'         => 0,
                        'sort'           => 0,
                        'views'          => (int) $p->views,
                        'meta'           => json_encode([
                            'legacy_product_id' => $p->id,
                            'main_image'        => $p->main_image,
                            'cover_image'       => $p->cover_image,
                            'images'            => $p->images ? json_decode($p->images, true) : [],
                            'price'             => $p->price,
                            'market_price'      => $p->market_price,
                            'stock'             => (int) $p->stock,
                            'sales'             => (int) $p->sales,
                            'unit'              => $p->unit,
                            'is_virtual'        => (int) $p->is_virtual,
                            'download_file'     => $p->download_file,
                            'merchant_id'       => (int) $p->merchant_id,
                            'category_id'       => (int) $p->category_id,
                        ], JSON_UNESCAPED_UNICODE),
                        'published_at'   => $p->created_at,
                        'created_at'     => $p->created_at ?: now(),
                        'updated_at'     => now(),
                    ];

                    if ($isExisting) {
                        $updated++;
                        if (! $dry) {
                            DB::table('posts')->where('id', $p->id)->update($row);
                        }
                    } else {
                        $created++;
                        if (! $dry) {
                            DB::table('posts')->insert($row);
                            $existing[$p->id] = true;
                        }
                    }
                }
            });

        return [$created, $skipped, $updated];
    }
}
