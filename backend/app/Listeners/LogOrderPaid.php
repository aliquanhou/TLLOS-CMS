<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 订单支付成功 → 留痕（扩展点样板）
 *
 * 两个作用：
 *   1) 把「支付成功」落一张可查的表 order_paid_events，便于对账与排障；
 *   2) 作为其他模块的抄写模板 —— 新需求加一个 Listener 即可，结算代码不动。
 *
 * 约定：Listener 必须自己吞异常，不能把异常抛回结算流程。
 * 注：站点 LOG_LEVEL=warning，Log::info 不会落盘，所以证据落在表里而非日志。
 */
class LogOrderPaid
{
    public function handle(OrderPaid $event): void
    {
        try {
            DB::table('order_paid_events')->insert([
                'order_id'   => $event->orderId,
                'order_no'   => $event->orderNo,
                'user_id'    => $event->userId,
                'pay_amount' => $event->payAmount,
                'pay_type'   => $event->payType,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // 留痕失败不影响支付
        }
    }
}
