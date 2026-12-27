<?php

namespace App\Modules\UserCenter\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 会员中心顶部概览
 *
 * 之前页面要并发打 4 个接口（图案数、订单数、余额、等级），手机网络慢时
 * 会长时间停在一排"—"上。这里一次给全，页面只等一个请求。
 */
class SummaryController extends BaseController
{
    public function index(Request $request)
    {
        $user = $request->user();
        $uid = (int) $user->id;

        // 已购图案：已支付订单（1/2/3）里的商品按 product_id 去重。
        // 口径与「我的图案」一致；订单被退款关闭(4/5)后图案即不可取，这里也不算。
        $patternCount = (int) DB::table('orders as o')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('o.user_id', $uid)
            ->whereIn('o.status', [1, 2, 3])
            ->distinct()
            ->count('oi.product_id');

        $orderCount = (int) DB::table('orders')->where('user_id', $uid)->count();
        $paidCount = (int) DB::table('orders')->where('user_id', $uid)->whereIn('status', [1, 2, 3])->count();
        $waitCount = (int) DB::table('orders')->where('user_id', $uid)->where('status', 0)->count();

        $unread = (int) DB::table('user_notifications')
            ->where('user_id', $uid)
            ->where('is_read', 0)
            ->whereNull('deleted_at')
            ->count();

        return $this->success([
            'pattern_count'     => $patternCount,
            'order_count'       => $orderCount,
            'paid_count'        => $paidCount,
            'wait_count'        => $waitCount,
            'unread_count'      => $unread,
            'balance'           => (float) ($user->balance ?? 0),
            'points'            => (int) ($user->points ?? 0),
            'total_consumption' => (float) ($user->total_consumption ?? 0),
        ]);
    }
}
