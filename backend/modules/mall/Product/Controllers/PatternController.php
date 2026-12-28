<?php

namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 图案商城目录接口：图案分类、图案库概览、我的图案（已购）。
 */
class PatternController extends BaseController
{
    private const PAID_STATUSES = [1, 2, 3];

    /** 图案分类（只返回有在售图案的分类，带数量） */
    public function categories()
    {
        $rows = DB::table('products as p')
            ->join('product_categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.status', 1)
            ->where('p.is_virtual', 1)
            ->whereNull('p.deleted_at')
            ->select('c.id', 'c.name', 'c.name_en', DB::raw('COUNT(*) as count'))
            ->groupBy('c.id', 'c.name', 'c.name_en', 'c.sort')
            ->orderBy('c.sort')
            ->get();

        \App\Modules\Product\Support\Localize::rows($rows);
        return $this->success($rows);
    }

    /** 图案库概览：总数、价格区间、最新入库编号 */
    public function stats()
    {
        $base = DB::table('products')->where('status', 1)->where('is_virtual', 1)->whereNull('deleted_at');

        $total = (clone $base)->count();
        $min = (clone $base)->min('price');
        $max = (clone $base)->max('price');
        $latest = DB::table('products')
            ->where('status', 1)->where('is_virtual', 1)->whereNull('deleted_at')
            ->orderByDesc('id')->value('name');

        // 全站人气面：首页/花型库顶部展示，让新站看起来有人气
        $downloads = (int) DB::table('products')
            ->where('status', 1)->where('is_virtual', 1)->whereNull('deleted_at')
            ->sum('sales');
        $favorites = (int) DB::table('products')
            ->where('status', 1)->where('is_virtual', 1)->whereNull('deleted_at')
            ->sum('favorites');
        $comments = (int) DB::table('product_comments')->where('is_show', 1)->count();
        $members = (int) DB::table('users')->where('status', 1)->count();

        return $this->success([
            'total' => $total,
            'min_price' => $min,
            'max_price' => $max,
            'latest' => $latest,
            'downloads' => $downloads,
            'favorites' => $favorites,
            'comments' => $comments,
            'members' => $members,
        ]);
    }

    /** 我的图案：本人已支付订单中包含的图案，按商品去重，保留最近一次订单号用于下载 */
    public function mine(Request $request)
    {
        $userId = (int) $request->user()->id;

        $rows = DB::table('orders as o')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('products as p', 'p.id', '=', 'oi.product_id')
            ->where('o.user_id', $userId)
            ->whereIn('o.status', self::PAID_STATUSES)
            ->where('p.is_virtual', 1)
            ->orderByDesc('o.id')
            ->select(
                'p.id as product_id',
                'p.name', 'p.name_en',
                'p.main_image',
                'p.price',
                'p.specs',
                'p.download_file',
                'o.order_no',
                'o.pay_time',
                'o.created_at as order_created_at',
                'oi.total_amount as item_amount'
            )
            ->get();

        $seen = [];
        $list = [];
        foreach ($rows as $r) {
            if (isset($seen[$r->product_id])) continue;
            $seen[$r->product_id] = true;
            $list[] = [
                'product_id' => (int) $r->product_id,
                'name' => \App\Modules\Product\Support\Localize::name($r),
                'main_image' => $r->main_image,
                'price' => $r->price,
                'specs' => $r->specs ? json_decode($r->specs, true) : null,
                'download_file' => $r->download_file,
                'order_no' => $r->order_no,
                'pay_time' => $r->pay_time,
                'order_created_at' => $r->order_created_at,
                'download_url' => '/api/v1/patterns/' . $r->product_id . '/download?order_no=' . urlencode($r->order_no),
            ];
        }

        return $this->success([
            'list' => $list,
            'total' => count($list),
        ]);
    }
}
