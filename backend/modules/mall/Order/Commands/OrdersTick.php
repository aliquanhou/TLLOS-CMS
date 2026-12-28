<?php

namespace App\Modules\Order\Commands;

use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderLog;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductSku;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 订单时间维度推进器
 *
 * 订单表里有两个字段一直没人消费：auto_cancel_at、auto_confirm_at。
 * 没有这个命令，超时未支付订单永远躺在「待支付」，发货后也永远不会自动确认收货，
 * 收银台里的 pending 会越积越多，账永远清不掉。
 *
 * 做两件事：
 *  1. 待支付 + 已过 auto_cancel_at → 关闭（status=4）、回滚库存、写订单日志
 *  2. 已发货 + 已过 auto_confirm_at → 确认收货（status=3）、写订单日志
 *
 * 用法：
 *   php artisan shop:orders-tick --dry-run        只统计不动数据
 *   php artisan shop:orders-tick --limit=200      单次最多处理多少单
 *   php artisan shop:orders-tick --order=TLL202...  只推进指定订单（测试用）
 *
 * 正式环境建议 crontab 每分钟跑一次：
 *   * * * * * cd /var/www/tllos/_saas/tenants/{SLUG} && php artisan shop:orders-tick >> /dev/null 2>&1
 */
class OrdersTick extends Command
{
    protected $signature = 'shop:orders-tick
        {--dry-run : 只统计，不修改数据}
        {--limit=200 : 单类单次最多处理条数}
        {--order= : 只处理指定订单号}';

    protected $description = '推进订单时间状态：超时未支付自动关闭、发货到期自动确认收货';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));
        $only = trim((string) $this->option('order'));

        $cancelQ = Order::where('status', 0)
            ->whereNotNull('auto_cancel_at')
            ->where('auto_cancel_at', '<=', now());
        $confirmQ = Order::where('status', 2)
            ->whereNotNull('auto_confirm_at')
            ->where('auto_confirm_at', '<=', now());

        if ($only !== '') {
            $cancelQ->where('order_no', $only);
            $confirmQ->where('order_no', $only);
        }

        $cancels = $cancelQ->orderBy('id')->limit($limit)->get();
        $confirms = $confirmQ->orderBy('id')->limit($limit)->get();

        $this->info('待关闭（超时未支付）：' . $cancels->count() . ' 单');
        $this->info('待确认（发货到期）：' . $confirms->count() . ' 单');

        if ($dry) {
            foreach ($cancels as $o) {
                $this->line("  [dry] 关闭 {$o->order_no} 应付 ¥{$o->pay_amount} 截止 {$o->auto_cancel_at}");
            }
            foreach ($confirms as $o) {
                $this->line("  [dry] 确认 {$o->order_no} 发货 {$o->ship_time} 到期 {$o->auto_confirm_at}");
            }
            return self::SUCCESS;
        }

        $closed = 0;
        foreach ($cancels as $order) {
            try {
                DB::transaction(function () use ($order) {
                    $order->update(['status' => 4]);

                    foreach ($order->items as $item) {
                        if ($item->sku_id) {
                            ProductSku::where('id', $item->sku_id)->increment('stock', $item->quantity);
                        } else {
                            Product::where('id', $item->product_id)->increment('stock', $item->quantity);
                        }
                    }

                    // 超时关闭：退回该单占用的优惠券
                    $usedCoupons = DB::table('user_coupons')->where('order_no', $order->order_no)->where('status', 1)->get();
                    foreach ($usedCoupons as $uc) {
                        DB::table('user_coupons')->where('id', $uc->id)->update([
                            'status' => 0, 'order_no' => null, 'used_time' => null, 'updated_at' => now(),
                        ]);
                        DB::table('coupons')->where('id', $uc->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                    }

                    OrderLog::create([
                        'order_id'      => $order->id,
                        'order_no'      => $order->order_no,
                        'action'        => 5,
                        'action_name'   => '取消订单',
                        'operator_type' => 'system',
                        'operator_id'   => 0,
                        'remark'        => '超时未支付，系统自动关闭',
                    ]);
                });
                $closed++;
            } catch (\Throwable $e) {
                $this->error("  关闭 {$order->order_no} 失败：" . $e->getMessage());
            }
        }

        $confirmed = 0;
        foreach ($confirms as $order) {
            try {
                DB::transaction(function () use ($order) {
                    $order->update(['status' => 3, 'confirm_time' => now()]);

                    OrderLog::create([
                        'order_id'      => $order->id,
                        'order_no'      => $order->order_no,
                        'action'        => 4,
                        'action_name'   => '确认收货',
                        'operator_type' => 'system',
                        'operator_id'   => 0,
                        'remark'        => '发货超期，系统自动确认收货',
                    ]);
                });
                $confirmed++;
            } catch (\Throwable $e) {
                $this->error("  确认 {$order->order_no} 失败：" . $e->getMessage());
            }
        }

        $this->info("已关闭 {$closed} 单，已确认收货 {$confirmed} 单");

        return self::SUCCESS;
    }
}
