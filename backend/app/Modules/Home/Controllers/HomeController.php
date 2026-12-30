<?php

namespace App\Modules\Home\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Module\ModuleManager;
use App\Modules\Product\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HomeController extends BaseController
{
    public function index()
    {
        // 商城是一个可整包停用的业务包（bundle=mall）。首页是平台门面，
        // 不能让首页挂在商城上——商城停用时商品区降级为空，绝不能 500。
        $mallEnabled = app(ModuleManager::class)->isEnabled('product');

        // Redis缓存 - 首页数据缓存5分钟
        // 缓存键带商城状态：否则整包停用后仍会把缓存里的商品吐出来。
        $cacheKey = 'home_data:' . ($mallEnabled ? 'mall' : 'plain');
        if (Cache::has($cacheKey)) {
            // 缓存里存的是 homeData 本体，命中时仍要套 success 包装，
            // 否则首次请求与缓存命中返回结构不一致。
            return $this->success(Cache::get($cacheKey));
        }

        $banners = DB::table('banners')->where('position', 'home')->where('status', 1)
            ->where(function($q) { $q->whereNull('start_time')->orWhere('start_time', '<=', now()); })
            ->where(function($q) { $q->whereNull('end_time')->orWhere('end_time', '>=', now()); })
            ->orderBy('sort')->select('id', 'title', 'image', 'link_type', 'link_value')->get();

        $navigations = DB::table('navigations')->where('position', 'home')->where('status', 1)
            ->orderBy('sort')->select('id', 'name', 'icon', 'link_type', 'link_value')->limit(10)->get();

        // 商品分类从内容体系取（product_cat 分类法），
        // 不再读 product_categories —— 那是箱包皮具时代遗留的废表。
        $categories = DB::table('terms')->where('taxonomy', 'product_cat')
            ->where('count', '>', 0)
            ->orderByDesc('count')->orderBy('id')
            ->select('id', 'name', 'slug', 'count')->limit(8)->get();

        $hotProducts = [];
        $newProducts = [];
        $recommendProducts = [];
        $seckills = null;
        $seckillProducts = [];

        if ($mallEnabled) {
            $hotProducts = Product::where('status', 1)->where('is_hot', 1)
                ->select('id', 'name', 'main_image', 'price', 'market_price', 'sales')
                ->orderBy('sales', 'desc')->limit(6)->get();

            $newProducts = Product::where('status', 1)->where('is_new', 1)
                ->select('id', 'name', 'main_image', 'price', 'market_price', 'sales')
                ->orderBy('created_at', 'desc')->limit(6)->get();

            $recommendProducts = Product::where('status', 1)->where('is_recommend', 1)
                ->select('id', 'name', 'main_image', 'price', 'market_price', 'sales')
                ->orderBy('id', 'desc')->limit(10)->get();

            $seckills = DB::table('seckills')->where('status', 1)
                ->where('start_time', '<=', now())->where('end_time', '>=', now())
                ->orderBy('sort')->first();

            if ($seckills) {
                $seckillProducts = DB::table('seckill_products')->where('seckill_id', $seckills->id)
                    ->where('status', 1)->join('products', 'seckill_products.product_id', '=', 'products.id')
                    ->select('products.id', 'products.name', 'products.main_image', 'seckill_products.seckill_price',
                        'products.price as original_price', 'seckill_products.seckill_stock', 'seckill_products.sold_count')
                    ->orderBy('seckill_products.sort')->limit(10)->get();
            }
        }

        $homeData = [
            'banners' => $banners,
            'navigations' => $navigations,
            'categories' => $categories,
            'hot_products' => $hotProducts,
            'new_products' => $newProducts,
            'recommend_products' => $recommendProducts,
            'seckill' => $seckills,
            'seckill_products' => $seckillProducts,
            'mall' => ['enabled' => $mallEnabled],
        ];

        // 写入Redis缓存，有效期5分钟
        Cache::put($cacheKey, $homeData, 300);

        return $this->success($homeData);
    }

    public function config()
    {
        $configs = [];

        foreach (['basic', 'trade', 'user'] as $group) {
            $configs = array_merge($configs, \App\Core\Setting\Setting::group($group));
        }

        return $this->success($configs);
    }
}
