<?php
namespace App\Modules\System\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class DashboardController extends BaseController
{
    public function overview()
    {
        try {
            $cacheKey = 'dashboard_overview_' . Carbon::today()->format('Ymd');
            $data = Cache::remember($cacheKey, 300, function () {
                $today = Carbon::today();
                $yesterday = Carbon::yesterday();

                $paidStatuses = [1, 2, 3, 5, 6];

                $totalGmv = DB::table('orders')->whereIn('status', $paidStatuses)->sum('pay_amount');
                $todayGmv = DB::table('orders')->whereIn('status', $paidStatuses)->whereDate('created_at', $today)->sum('pay_amount');
                $yesterdayGmv = DB::table('orders')->whereIn('status', $paidStatuses)->whereDate('created_at', $yesterday)->sum('pay_amount');

                $totalOrders = DB::table('orders')->count();
                $todayOrders = DB::table('orders')->whereDate('created_at', $today)->count();
                $totalUsers = DB::table('users')->count();
                $todayNewUsers = DB::table('users')->whereDate('created_at', $today)->count();
                $totalProducts = DB::table('products')->where('status', 1)->count();

                $pendingOrders = DB::table('orders')->where('status', 1)->count();
                $refundOrders = DB::table('orders')->where('status', 6)->count();
                $refundRate = $totalOrders > 0 ? round($refundOrders / $totalOrders * 100, 2) : 0;

                // 工作台扁平口径（与后台前端字段名对齐）
                $monthOrders = DB::table('orders')->where('created_at', '>=', Carbon::now()->startOfMonth())->count();
                $pendingMerchants = 0;
                $stockWarning = 0;
                try { $pendingMerchants = DB::table('shops')->where('status', 0)->count(); } catch (\Exception $e) {}
                try { $stockWarning = DB::table('products')->whereColumn('stock', '<=', 'warning_stock')->count(); } catch (\Exception $e) {}

                // 安全查询可能不存在的表
                $pendingAfterSales = 0;
                $pendingWithdraws = 0;
                $totalMerchants = 0;
                try { $pendingAfterSales = DB::table('order_after_sales')->where('status', 0)->count(); } catch (\Exception $e) {}
                try { $pendingWithdraws = DB::table('user_withdraws')->where('status', 0)->count(); } catch (\Exception $e) {}
                try { $totalMerchants = DB::table('merchants')->count(); } catch (\Exception $e) {}

                return [
                    'gmv' => ['total' => $totalGmv, 'today' => $todayGmv, 'yesterday' => $yesterdayGmv],
                    'orders' => ['total' => $totalOrders, 'today' => $todayOrders, 'pending' => $pendingOrders],
                    'users' => ['total' => $totalUsers, 'today_new' => $todayNewUsers],
                    'merchants' => ['total' => $totalMerchants],
                    'products' => ['total' => $totalProducts],
                    'refund_rate' => $refundRate,
                    'pending' => ['orders' => $pendingOrders, 'after_sales' => $pendingAfterSales, 'withdraws' => $pendingWithdraws],

                    // 扁平口径（前端 dashboard/index.vue 直接读取）
                    'total_users' => $totalUsers,
                    'today_new_users' => $todayNewUsers,
                    'total_orders' => $totalOrders,
                    'today_orders' => $todayOrders,
                    'total_sales' => $totalGmv,
                    'today_sales' => $todayGmv,
                    'total_products' => $totalProducts,
                    'total_merchants' => $totalMerchants,
                    'pending_orders' => $pendingOrders,
                    'pending_after_sales' => $pendingAfterSales,
                    'pending_merchants' => $pendingMerchants,
                    'pending_withdraws' => $pendingWithdraws,
                    'stock_warning_count' => $stockWarning,
                    'month_orders' => $monthOrders,
                ];
            });
            return $this->success($data);
        } catch (\Exception $e) {
            return $this->error('数据加载失败: ' . $e->getMessage());
        }
    }

    /**
     * 站点概览（J-05）：回答"这个站点上有什么内容"，
     * 与 overview() 的商城经营口径并列，不互相替代。
     */
    public function siteOverview()
    {
        try {
            $today = Carbon::today();

            $posts = DB::table('posts')->whereNull('deleted_at');
            $content = [
                'post'    => (clone $posts)->where('post_type', 'post')->where('status', 1)->count(),
                'page'    => (clone $posts)->where('post_type', 'page')->where('status', 1)->count(),
                // 草稿/待审只算文章：posts 表里还混着商品与页面，不限 post_type 会把商品草稿算成文章草稿
                'draft'   => (clone $posts)->where('post_type', 'post')->where('status', 0)->count(),
                'pending' => (clone $posts)->where('post_type', 'post')->where('status', 2)->count(),
                // 回收站：文章被软删后不再出现在榜单里，不单独给出这个数就会变成「文章凭空少了」
                'trashed' => DB::table('posts')
                    ->whereNotNull('deleted_at')
                    ->where('post_type', 'post')
                    ->count(),
            ];

            $media = [
                'total' => DB::table('media')->count(),
                'today' => DB::table('media')->whereDate('created_at', $today)->count(),
            ];

            $comments = ['total' => 0, 'pending' => 0];
            try {
                $comments['total']   = DB::table('product_comments')->count();
                $comments['pending'] = DB::table('product_comments')->where('status', 0)->count();
            } catch (\Exception $e) {}

            $terms = ['total' => 0, 'post_category' => 0, 'post_tag' => 0, 'product_cat' => 0, 'roots' => 0, 'dims' => []];
            try {
                $terms['total']         = DB::table('terms')->count();
                $terms['post_category'] = DB::table('terms')->where('taxonomy', 'post_category')->count();
                $terms['post_tag']      = DB::table('terms')->where('taxonomy', 'post_tag')->count();
                $terms['product_cat']   = DB::table('terms')->where('taxonomy', 'product_cat')->count();

                // 标签体系的骨架：根节点数 + 「哪个父级下挂了多少标签」。
                // total 是三类 taxonomy 的合计，不能当标签数单独说，故此处单独给出骨架口径。
                $terms['roots'] = DB::table('terms')
                    ->where('taxonomy', 'post_tag')
                    ->where('parent_id', 0)
                    ->count();

                // 维度不只看根的直接子级：货代/代理商/中间商挂在「贸易商」下，同样算维度。
                // 故对全部「含子项」的父级分组，按挂载量排序，前 12 条即实际使用的维度。
                $dimRows = DB::table('terms as t')
                    ->join('terms as p', 'p.id', '=', 't.parent_id')
                    ->where('t.taxonomy', 'post_tag')
                    ->where('p.taxonomy', 'post_tag')
                    ->select('p.id as id', 'p.name as name', DB::raw('COUNT(*) as c'))
                    ->groupBy('p.id', 'p.name')
                    ->orderByDesc('c')
                    ->limit(12)
                    ->get();

                $terms['dims'] = $dimRows->map(function ($r) {
                    return ['id' => (int) $r->id, 'name' => $r->name, 'count' => (int) $r->c];
                })->all();
            } catch (\Exception $e) {}

            $users = [
                'total'     => DB::table('users')->count(),
                'today_new' => DB::table('users')->whereDate('created_at', $today)->count(),
            ];

            $recentPosts = DB::table('posts')
                ->whereNull('deleted_at')
                ->whereIn('post_type', ['post', 'page'])
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get(['id', 'post_type', 'title', 'slug', 'status', 'updated_at'])
                ->map(function ($r) { return (array) $r; })
                ->all();

            $pendingComments = [];
            try {
                $pendingComments = DB::table('product_comments')
                    ->where('status', 0)
                    ->orderByDesc('created_at')
                    ->limit(5)
                    ->get(['id', 'product_id', 'content', 'rating', 'created_at'])
                    ->map(function ($r) { return (array) $r; })
                    ->all();
            } catch (\Exception $e) {}

            return $this->success([
                'content'          => $content,
                'media'            => $media,
                'comments'         => $comments,
                'terms'            => $terms,
                'users'            => $users,
                'recent_posts'     => $recentPosts,
                'pending_comments' => $pendingComments,
            ]);
        } catch (\Exception $e) {
            return $this->error('数据加载失败: ' . $e->getMessage());
        }
    }

    public function orderTrend(Request $request)
    {
        try {
            $days = min($request->days ?: 7, 30);
            $startDate = Carbon::today()->subDays($days - 1);
            $trend = [];
            for ($i = 0; $i < $days; $i++) {
                $date = $startDate->copy()->addDays($i);
                $dateStr = $date->format('Y-m-d');
                $trend[] = [
                    'date' => $dateStr,
                    'orders' => DB::table('orders')->whereDate('created_at', $date)->count(),
                    'gmv' => DB::table('orders')->whereIn('status', [1,2,3,5,6])->whereDate('created_at', $date)->sum('pay_amount'),
                ];
            }
            $days = array_column($trend, 'date');
            $sales = array_map(function ($r) { return (float) $r['gmv']; }, $trend);
            $orders = array_column($trend, 'orders');
            return $this->success(['trend' => $trend, 'days' => $days, 'sales' => $sales, 'orders' => $orders]);
        } catch (\Exception $e) {
            return $this->error('数据加载失败: ' . $e->getMessage());
        }
    }

    public function merchantRanking(Request $request)
    {
        try {
            $limit = min($request->limit ?: 10, 50);
            $merchants = DB::table('orders')
                ->join('merchants', 'orders.merchant_id', '=', 'merchants.id')
                ->whereIn('orders.status', [1,2,3,5,6])
                ->select('merchants.id', 'merchants.contact_name',
                    DB::raw('COUNT(orders.id) as order_count'),
                    DB::raw('SUM(orders.pay_amount) as total_sales'))
                ->groupBy('merchants.id', 'merchants.contact_name')
                ->orderByDesc('total_sales')
                ->limit($limit)
                ->get();
            return $this->success(['list' => $merchants]);
        } catch (\Exception $e) {
            return $this->success(['list' => [], 'error' => $e->getMessage()]);
        }
    }

    public function productRanking(Request $request)
    {
        try {
            $limit = min($request->limit ?: 10, 50);
            $products = DB::table('order_items')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->select('products.id', 'products.name', 'products.main_image',
                    DB::raw('SUM(order_items.quantity) as total_quantity'),
                    DB::raw('SUM(order_items.pay_amount) as total_sales'))
                ->groupBy('products.id', 'products.name', 'products.main_image')
                ->orderByDesc('total_sales')
                ->limit($limit)
                ->get();
            return $this->success(['list' => $products]);
        } catch (\Exception $e) {
            return $this->success(['list' => [], 'error' => $e->getMessage()]);
        }
    }

    public function userActivity()
    {
        try {
            $today = Carbon::today();
            $dau = DB::table('orders')->whereDate('created_at', $today)->distinct('user_id')->count('user_id');
            $weekStart = Carbon::now()->startOfWeek();
            $wau = DB::table('orders')->where('created_at', '>=', $weekStart)->distinct('user_id')->count('user_id');
            $monthStart = Carbon::now()->startOfMonth();
            $mau = DB::table('orders')->where('created_at', '>=', $monthStart)->distinct('user_id')->count('user_id');
            return $this->success(['dau' => $dau, 'wau' => $wau, 'mau' => $mau]);
        } catch (\Exception $e) {
            return $this->error('数据加载失败: ' . $e->getMessage());
        }
    }

    public function categoryStats()
    {
        try {
            $categories = DB::table('order_items')
                ->join('products', 'order_items.product_id', '=', 'products.id')
                ->join('product_categories', 'products.category_id', '=', 'product_categories.id')
                ->select('product_categories.id', 'product_categories.name',
                    DB::raw('SUM(order_items.quantity) as total_quantity'),
                    DB::raw('SUM(order_items.pay_amount) as total_sales'))
                ->groupBy('product_categories.id', 'product_categories.name')
                ->orderByDesc('total_sales')
                ->limit(10)
                ->get();
            return $this->success(['list' => $categories]);
        } catch (\Exception $e) {
            return $this->success(['list' => [], 'error' => $e->getMessage()]);
        }
    }

    public function recentOrders(Request $request)
    {
        try {
            $limit = min($request->limit ?: 10, 50);
            $orders = DB::table('orders')
                ->leftJoin('users', 'orders.user_id', '=', 'users.id')
                ->select('orders.id', 'orders.order_no', 'orders.status', 'orders.pay_amount',
                    'orders.total_amount', 'orders.created_at',
                    'users.nickname as user_nickname', 'users.mobile as user_mobile')
                ->orderByDesc('orders.created_at')
                ->limit($limit)
                ->get();

            // 状态映射
            $statusMap = [0 => '待支付', 1 => '待发货', 2 => '待收货', 3 => '已完成', 4 => '已关闭', 5 => '已退款', 6 => '退款中'];
            foreach ($orders as $order) {
                $order->status_text = $statusMap[$order->status] ?? '未知';
            }

            return $this->success(['list' => $orders]);
        } catch (\Exception $e) {
            return $this->success(['list' => [], 'error' => $e->getMessage()]);
        }
    }

}
