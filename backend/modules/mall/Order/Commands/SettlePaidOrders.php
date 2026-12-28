<?php

namespace App\Modules\Order\Commands;

use App\Modules\Payment\Services\OrderPaidService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 历史已支付订单补结算
 *
 * 背景：settled_at 上线前已支付的订单，从未把消费额写进 users.total_consumption，
 * 导致后台会员中心「累计消费 / 付费会员数」长期为 0。本命令按订单补算，幂等可重跑。
 *
 * 用法：
 *   php artisan shop:settle-orders --dry-run     先看清楚要动哪些单
 *   php artisan shop:settle-orders               真正结算
 *   php artisan shop:settle-orders --user=28     只结算某个会员
 */
class SettlePaidOrders extends Command
{
    protected $signature = 'shop:settle-orders
                            {--dry-run : 只统计不写库}
                            {--user= : 只处理指定 user_id}
                            {--limit=0 : 最多处理多少单，0=不限}';

    protected $description = '补结算历史已支付订单（累计消费/积分/等级/销量）';

    public function handle()
    {
        if (!Schema::hasColumn('orders', 'settled_at')) {
            $this->error('orders.settled_at 不存在，请先执行 php artisan migrate');
            return 1;
        }

        $dryRun = (bool) $this->option('dry-run');
        $userId = (int) $this->option('user');
        $limit = (int) $this->option('limit');

        $query = DB::table('orders')
            ->whereNull('settled_at')
            ->where('status', '>=', 1)
            ->where('status', '!=', 4)
            ->whereNull('deleted_at')
            ->orderBy('id');

        if ($userId > 0) {
            $query->where('user_id', $userId);
        }
        if ($limit > 0) {
            $query->limit($limit);
        }

        $orders = $query->get(['id', 'order_no', 'user_id', 'pay_amount', 'status']);

        if ($orders->isEmpty()) {
            $this->info('没有待结算的已支付订单。');
            return 0;
        }

        $this->info('待结算订单 ' . $orders->count() . ' 笔，合计 ¥' . number_format($orders->sum('pay_amount'), 2));

        $ok = 0;
        $skip = 0;
        $fail = 0;
        $totalAmount = 0.0;

        foreach ($orders as $o) {
            if ($dryRun) {
                $this->line(sprintf('  [dry] %s  user=%d  ¥%.2f', $o->order_no, $o->user_id, $o->pay_amount));
                $totalAmount += (float) $o->pay_amount;
                $ok++;
                continue;
            }

            $res = OrderPaidService::settle($o->id);
            if (!empty($res['success'])) {
                if (!empty($res['skipped'])) {
                    $skip++;
                } else {
                    $ok++;
                    $totalAmount += (float) ($res['amount'] ?? 0);
                    $this->line(sprintf(
                        '  ✓ %s  user=%d  ¥%.2f  积分+%d  销量%d  等级%s',
                        $o->order_no,
                        $o->user_id,
                        $res['amount'] ?? 0,
                        $res['points'] ?? 0,
                        $res['sales_updated'] ?? 0,
                        $res['level_up']['to_level_name'] ?? '无变化'
                    ));
                }
            } else {
                $fail++;
                $this->warn('  ✗ ' . $o->order_no . '  ' . ($res['message'] ?? '未知错误'));
            }
        }

        $this->info(sprintf(
            '%s完成：结算 %d 笔，跳过 %d 笔，失败 %d 笔，累计消费入账 ¥%s',
            $dryRun ? '[dry-run] ' : '',
            $ok,
            $skip,
            $fail,
            number_format($totalAmount, 2)
        ));

        return 0;
    }
}
