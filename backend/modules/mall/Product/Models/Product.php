<?php
namespace App\Modules\Product\Models;

use App\Modules\Product\Services\ProductContentSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;
    protected $table = 'products';
    protected $fillable = [
        'merchant_id', 'category_id', 'brand_id', 'name', 'subtitle',
        'main_image', 'images', 'description', 'price', 'market_price',
        'cost_price', 'stock', 'sales', 'views', 'favorites', 'is_sku',
        'unit', 'weight', 'is_free_shipping', 'shipping_fee',
        'is_new', 'is_hot', 'is_recommend', 'status', 'on_sale_at',
        'cover_image', 'original_price', 'detail', 'video', 'video_poster',
        'source', 'source_url', 'is_virtual', 'download_file',
    ];
    protected $casts = [
        'images' => 'array',
        'price' => 'decimal:2',
        'status' => 'integer',
        'is_virtual' => 'integer',
        'specs' => 'array',
    ];

    public function category()
    {
        return $this->belongsTo(\App\Modules\Product\Models\ProductCategory::class, 'category_id');
    }

    public function skus()
    {
        return $this->hasMany(\App\Modules\Product\Models\ProductSku::class, 'product_id');
    }

    /**
     * 商品即内容：products 是 post_type=product 的结构化扩展（1:1，同 id）。
     *
     * 这里把商品的「内容侧变更」同步到 posts，保证内容接口与商城后台看到的是同一份数据。
     * 只监听内容敏感字段（见 ProductContentSync::TRACKED），销量 / 库存这类高频更新
     * 不触发镜像重写，避免写放大。
     */
    protected static function booted(): void
    {
        static::saved(function (Product $product) {
            // 列表缓存（hot/new）按状态类字段变化整体失效，避免下架后仍在列表展示
            if ($product->wasRecentlyCreated || $product->wasChanged(['status','is_new','is_hot','name','price','main_image','category_id'])) {
            \Illuminate\Support\Facades\Cache::forever('product_list_version', (int) \Illuminate\Support\Facades\Cache::get('product_list_version', 1) + 1);
            }
            $sync = app(\App\Modules\Product\Services\ProductContentSync::class);

            if ($product->wasRecentlyCreated || $product->wasChanged(ProductContentSync::TRACKED)) {
                $sync->sync($product);
            }
        });

        static::deleted(function (Product $product) {
            \Illuminate\Support\Facades\Cache::forever('product_list_version', (int) \Illuminate\Support\Facades\Cache::get('product_list_version', 1) + 1);
            if (! $product->isForceDeleting()) {
                app(\App\Modules\Product\Services\ProductContentSync::class)->remove($product);
            }
        });

        static::restored(function (Product $product) {
            \Illuminate\Support\Facades\Cache::forever('product_list_version', (int) \Illuminate\Support\Facades\Cache::get('product_list_version', 1) + 1);
            app(\App\Modules\Product\Services\ProductContentSync::class)->restore($product);
        });
    }
}
