<?php

/**
 * 一次性验证脚本：验证 OrderPaidService 的累加与幂等
 * 用真实订单 62 做一次，验证完立即还原，不留脏数据。
 */

require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Modules\Payment\Services\OrderPaidService;

$oid = 62;
$order = DB::table('orders')->where('id', $oid)->first();
if (!$order) { echo "订单不存在\n"; exit(1); }

$uid = (int) $order->user_id;
$u0 = DB::table('users')->where('id', $uid)->first();

$items = DB::table('order_items')->where('order_id', $oid)->get();
$prodBefore = [];
foreach ($items as $it) {
    if ((int) $it->product_id > 0) {
        $prodBefore[$it->product_id] = DB::table('products')->where('id', $it->product_id)->value('sales');
    }
}

echo "订单 {$order->order_no}  用户 {$uid}  实付 {$order->pay_amount}\n";
echo "初始 累计消费={$u0->total_consumption} 积分={$u0->points} 等级={$u0->level_id} 结算标记=" . ($order->settled_at ?? 'NULL') . "\n";

// 临时清空结算标记，模拟一次新的支付成功
DB::table('orders')->where('id', $oid)->update(['settled_at' => null]);

$r1 = OrderPaidService::settle($oid);
$u1 = DB::table('users')->where('id', $uid)->first();
echo "第1次: success=" . var_export($r1['success'], true) . " amount=" . ($r1['amount'] ?? '-') . " points=" . ($r1['points'] ?? 0) . " sales=" . ($r1['sales_updated'] ?? 0) . "\n";
echo "   → 累计消费={$u1->total_consumption} 积分={$u1->points} 等级={$u1->level_id}\n";

$r2 = OrderPaidService::settle($oid);
$u2 = DB::table('users')->where('id', $uid)->first();
echo "第2次: skipped=" . var_export($r2['skipped'] ?? false, true) . "  → 累计消费={$u2->total_consumption}（应等于第1次，证明幂等）\n";

$salesOk = true;
foreach ($prodBefore as $pid => $before) {
    $after = DB::table('products')->where('id', $pid)->value('sales');
    echo "  商品 {$pid} 销量 {$before} → {$after}\n";
    DB::table('products')->where('id', $pid)->update(['sales' => $before]);
}

// 还原
DB::table('users')->where('id', $uid)->update(['total_consumption' => $u0->total_consumption, 'points' => $u0->points, 'level_id' => $u0->level_id]);
DB::table('orders')->where('id', $oid)->update(['settled_at' => $order->settled_at]);

$u3 = DB::table('users')->where('id', $uid)->first();
echo "还原后 累计消费={$u3->total_consumption}（应回到 {$u0->total_consumption}）\n";
echo "DONE\n";
