<?php

namespace App\Modules\Product\Services;

use App\Core\Content\PatternAttrs;
use App\Modules\Product\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 商品 → 内容体系镜像同步。
 *
 * 商品是内容系统里的 post（post_type=product），products 表是它的结构化扩展（1:1，同 id）。
 * 本服务负责在商品被创建 / 修改 / 删除 / 恢复时，把「内容侧字段」同步到 posts，
 * 保证内容接口（列表、详情、分类、搜索、导航）看到的商品与后台看到的一致。
 *
 * 只同步内容侧字段，价格 / 库存 / 销量留在 products，避免高频写放大：
 * 销量 +1 这类更新不会触发镜像重写。
 */
class ProductContentSync
{
    /** 触发镜像重写的字段：只有这些变了才需要动 posts */
    public const TRACKED = [
        'name', 'subtitle', 'detail', 'description', 'status',
        'main_image', 'images', 'category_id', 'merchant_id',
        'specs',
    ];

    /**
     * 写入或更新内容镜像。任何异常都不阻断商品本身的保存。
     */
    public function sync(Product $product): void
    {
        if (! Schema::hasTable('posts')) {
            return;
        }

        try {
            $payload = $this->payload($product);

            $exists = DB::table('posts')->where('id', $product->id)->exists();

            if ($exists) {
                DB::table('posts')->where('id', $product->id)->update($payload);
            } else {
                DB::table('posts')->insert(array_merge([
                    'id'         => $product->id,
                    'post_type'  => 'product',
                    'slug'       => 'product-' . $product->id,
                    'parent_id'  => 0,
                    'is_top'     => 0,
                    'sort'       => 0,
                    'created_at' => $product->created_at ?: now(),
                ], $payload));
            }

            $this->syncTerms($product);
            $this->syncPatternAttrs($product);
        } catch (\Throwable $e) {
            Log::warning('[product] 内容镜像同步失败', [
                'product_id' => $product->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * 花型工艺参数落到字段系统（post_meta），
     * 让内容内核的花型筛选 / 参数表不再依赖 products.specs。
     */
    protected function syncPatternAttrs(Product $product): void
    {
        $specs = $product->specs;
        if (! is_array($specs) || $specs === []) {
            return;
        }

        try {
            PatternAttrs::save((int) $product->id, $specs);
        } catch (\Throwable $e) {
            Log::warning('[product] 花型参数落库失败', [
                'product_id' => $product->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * 商品被软删除时，内容侧同步隐藏，避免前台还列出一个已下架商品。
     */
    public function remove(Product $product): void
    {
        if (! Schema::hasTable('posts')) {
            return;
        }

        try {
            DB::table('posts')
                ->where('id', $product->id)
                ->where('post_type', 'product')
                ->update(['deleted_at' => now(), 'status' => 0, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('[product] 内容镜像删除失败', [
                'product_id' => $product->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    /**
     * 商品恢复（取消软删除）时，把内容侧重新放出。
     */
    public function restore(Product $product): void
    {
        if (! Schema::hasTable('posts')) {
            return;
        }

        try {
            DB::table('posts')
                ->where('id', $product->id)
                ->where('post_type', 'product')
                ->update([
                    'deleted_at' => null,
                    'status'     => (int) $product->status === 1 ? 1 : 0,
                    'updated_at' => now(),
                ]);
        } catch (\Throwable $e) {
            Log::warning('[product] 内容镜像恢复失败', [
                'product_id' => $product->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }

    protected function payload(Product $p): array
    {
        return [
            'title'          => $p->name !== '' ? $p->name : ('商品 #' . $p->id),
            'summary'        => mb_substr((string) $p->subtitle, 0, 490),
            'content'        => $p->detail ?: $p->description,
            'cover_media_id' => null,
            'author_id'      => (int) $p->merchant_id,
            'status'         => (int) $p->status === 1 ? 1 : 0,
            'views'          => (int) $p->views,
            'meta'           => json_encode([
                'legacy_product_id' => $p->id,
                'main_image'        => $p->main_image,
                'cover_image'       => $p->cover_image,
                'images'            => $p->images ?: [],
                'price'             => (string) $p->price,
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
            'updated_at'     => now(),
        ];
    }

    /**
     * 同步商品分类关联（taxonomy=product_cat）。
     * 分类还没迁进 terms 时按需补建，避免商品挂在不存在的分类上。
     */
    protected function syncTerms(Product $p): void
    {
        $catIds = DB::table('terms')->where('taxonomy', 'product_cat')->pluck('id')->all();

        if ($catIds !== []) {
            DB::table('term_relationships')
                ->where('post_id', $p->id)
                ->whereIn('term_id', $catIds)
                ->delete();
        }

        if ((int) $p->category_id <= 0) {
            return;
        }

        $termId = DB::table('terms')
            ->where('taxonomy', 'product_cat')
            ->where('slug', 'cat-' . $p->category_id)
            ->value('id');

        if (! $termId) {
            $cat = DB::table('categories')->where('id', $p->category_id)->first();

            if (! $cat) {
                return;
            }

            $termId = DB::table('terms')->insertGetId([
                'taxonomy'    => 'product_cat',
                'parent_id'   => 0,
                'name'        => $cat->name,
                'slug'        => 'cat-' . $cat->id,
                'description' => null,
                'icon'        => $cat->icon ?? null,
                'sort'        => $cat->sort ?? 0,
                'count'       => 0,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }

        DB::table('term_relationships')->updateOrInsert(
            ['term_id' => $termId, 'post_id' => $p->id],
            ['created_at' => now()]
        );

        DB::table('terms')->where('id', $termId)->update([
            'count'      => DB::table('term_relationships')->where('term_id', $termId)->count(),
            'updated_at' => now(),
        ]);
    }
}
