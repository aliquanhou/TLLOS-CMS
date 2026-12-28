<?php
namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use App\Modules\Product\Models\ProductSku;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class ProductController extends BaseController
{
    public function index(Request $request)
    {
        $query = Product::where('status', 1);
        if ($request->category_id) $query->where('category_id', $request->category_id);
        if ($request->keyword) {
            $kw = $request->keyword;
            $query->where(function ($q) use ($kw) {
                $q->where('name', 'like', "%{$kw}%")->orWhere('name_en', 'like', "%{$kw}%");
            });
        }
        if ($request->is_hot) $query->where('is_hot', 1);
        if ($request->is_new) $query->where('is_new', 1);
        if ($request->is_recommend) $query->where('is_recommend', 1);
        if ($request->is_virtual) $query->where('is_virtual', 1);
        if ($request->min_price) $query->where('price', '>=', $request->min_price);
        if ($request->max_price) $query->where('price', '<=', $request->max_price);

        // 图案工艺参数筛选（specs 为 JSON：width/height/colors/bits）
        if ($request->filled('width_min')) {
            $query->whereRaw("CAST(JSON_EXTRACT(specs, '$.width') AS UNSIGNED) >= ?", [(int) $request->width_min]);
        }
        if ($request->filled('width_max')) {
            $query->whereRaw("CAST(JSON_EXTRACT(specs, '$.width') AS UNSIGNED) <= ?", [(int) $request->width_max]);
        }
        if ($request->filled('height_min')) {
            $query->whereRaw("CAST(JSON_EXTRACT(specs, '$.height') AS UNSIGNED) >= ?", [(int) $request->height_min]);
        }
        if ($request->filled('height_max')) {
            $query->whereRaw("CAST(JSON_EXTRACT(specs, '$.height') AS UNSIGNED) <= ?", [(int) $request->height_max]);
        }
        if ($request->filled('colors')) {
            // 传档位键（256 / mid / low / none）= 按档筛；传数字数组 = 按原值精确筛（兼容老调用）
            if (self::isBucket($request->colors)) {
                \App\Core\Content\PatternFilter::apply($query, 'colors', (string) $request->colors, 'products');
            } else {
                $colors = array_values(array_filter(array_map('intval', (array) $request->colors)));
                if ($colors) $query->whereRaw("CAST(JSON_EXTRACT(specs, '$.colors') AS UNSIGNED) IN (" . implode(',', $colors) . ")");
            }
        }
        if ($request->filled('bits')) {
            if (self::isBucket($request->bits)) {
                \App\Core\Content\PatternFilter::apply($query, 'bits', (string) $request->bits, 'products');
            } else {
                $bits = array_values(array_filter(array_map('intval', (array) $request->bits)));
                if ($bits) $query->whereRaw("CAST(JSON_EXTRACT(specs, '$.bits') AS UNSIGNED) IN (" . implode(',', $bits) . ")");
            }
        }

        $sort = $request->sort ?: 'default';
        if ($sort == 'sales') $query->orderBy('sales', 'desc');
        elseif ($sort == 'price_asc') $query->orderBy('price', 'asc');
        elseif ($sort == 'price_desc') $query->orderBy('price', 'desc');
        elseif ($sort == 'new') $query->orderBy('created_at', 'desc');
        else $query->orderBy('id', 'desc');

        $page = $request->page ?: 1;
        $limit = $request->limit ?: 20;
        $list = $query->select('id', 'name', 'name_en', 'main_image', 'price', 'market_price', 'sales', 'is_hot', 'is_new', 'specs', 'is_virtual')
            ->paginate($limit, ['*'], 'page', $page);

        return $this->success([
            'list' => \App\Modules\Product\Support\Localize::rows($list->items()),
            'total' => $list->total(),
            'page' => $page,
            'limit' => $limit,
        ]);
    }

    /** 传的是档位键（mid/low/none）而不是原值数字？ */
    private static function isBucket($v): bool
    {
        if (!is_string($v) || $v === '' || is_numeric($v)) {
            return false;
        }

        return \App\Core\Content\PatternFilter::validKey('colors', $v) !== ''
            || \App\Core\Content\PatternFilter::validKey('bits', $v) !== '';
    }

    /**
     * 筛选档位与真实款数（花型库左侧用）
     * 之前前端写死 [8,16,256]，而实际 8 色只有 2 款，属体验坑；改成从数据算。
     */
    public function facets(Request $request)
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $facets = \App\Core\Content\PatternFilter::facets($keyword);

        $dims = [];
        foreach (\App\Core\Content\PatternFilter::ranges() as $dim => $conf) {
            $items = [];
            foreach ($conf['items'] as $key => $item) {
                $items[] = ['key' => $key, 'label' => $item['label'], 'count' => (int) ($facets[$dim][$key] ?? 0)];
            }
            $dims[] = ['dim' => $dim, 'label' => $conf['label'], 'items' => $items];
        }

        return $this->success(['total' => $facets['total'], 'dims' => $dims]);
    }

    public function show($id)
    {
        $product = Product::with(['category:id,name,name_en', 'skus' => function($q) { $q->where('status', 1); }])->find($id);
        if (!$product || $product->status != 1) return $this->error('商品不存在或已下架', 404);

        $product->increment('views');

        // 多语言：名称/副标题/描述/详情按请求语言替换（译文缺失回落原文）
        \App\Modules\Product\Support\Localize::product($product);

        // 评价汇总：详情页要显示"评价 N 条 · 好评率"，只统计已展示的
        $cStat = DB::table('product_comments')
            ->where('product_id', $product->id)
            ->where('is_show', 1)
            ->selectRaw('COUNT(*) as cnt, AVG(rating) as avg_rating, SUM(CASE WHEN rating>=4 THEN 1 ELSE 0 END) as good')
            ->first();

        return $this->success([
            'id' => $product->id,
            'name' => $product->name,
            'subtitle' => $product->subtitle,
            'main_image' => $product->main_image,
            'images' => $product->images ?: [$product->main_image],
            'price' => $product->price,
            'market_price' => $product->market_price,
            'original_price' => $product->original_price,
            'stock' => $product->stock,
            'sales' => $product->sales,
            'views' => $product->views,
            'favorites' => (int) $product->favorites,
            'comment_count' => (int) ($cStat->cnt ?? 0),
            'rating_avg' => $cStat && $cStat->cnt ? round((float) $cStat->avg_rating, 1) : 0,
            'good_rate' => $cStat && $cStat->cnt ? (int) round($cStat->good / $cStat->cnt * 100) : 0,
            'unit' => $product->unit,
            'is_sku' => $product->is_sku,
            'description' => $product->description,
            'detail' => $product->detail,
            'video' => $product->video,
            'video_poster' => $product->video_poster,
            'category' => \App\Modules\Product\Support\Localize::category($product->category),
            'skus' => $product->skus,
            'is_free_shipping' => $product->is_free_shipping,
            'shipping_fee' => $product->shipping_fee,
            'weight' => $product->weight,
            'is_virtual' => (int) $product->is_virtual,
            'download_file' => $product->download_file,
            'specs' => $product->specs ? (is_string($product->specs) ? json_decode($product->specs, true) : $product->specs) : null,
        ]);
    }

    public function categories()
    {
        $categories = ProductCategory::where('status', 1)->where('parent_id', 0)
            ->with(['children' => function($q) { $q->where('status', 1)->select('id', 'parent_id', 'name', 'name_en', 'icon', 'sort'); }])
            ->select('id', 'name', 'name_en', 'icon', 'image', 'sort')
            ->orderBy('sort')->get();
        \App\Modules\Product\Support\Localize::categories($categories);
        foreach ($categories as $c) { \App\Modules\Product\Support\Localize::categories($c->children ?? []); }
        return $this->success($categories);
    }

    public function hot(Request $request)
    {
        $limit = $request->limit ?: 10;
        $cacheKey = 'hot_products_' . $limit . '_v' . (int) Cache::get('product_list_version', 1);
        $list = Cache::remember($cacheKey, 600, function () use ($limit) {
            return Product::where('status', 1)->where('is_hot', 1)
                ->select('id', 'name', 'main_image', 'price', 'market_price', 'sales')
                ->orderBy('sales', 'desc')->limit($limit)->get();
        });
        return $this->success($list);
    }

    public function new(Request $request)
    {
        $limit = $request->limit ?: 10;
        $cacheKey = 'new_products_' . $limit . '_v' . (int) Cache::get('product_list_version', 1);
        $list = Cache::remember($cacheKey, 600, function () use ($limit) {
            return Product::where('status', 1)->where('is_new', 1)
                ->select('id', 'name', 'main_image', 'price', 'market_price', 'sales')
                ->orderBy('created_at', 'desc')->limit($limit)->get();
        });
        return $this->success($list);
    }
}
