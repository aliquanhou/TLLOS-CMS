<?php

namespace App\Modules\Announcement\Listeners;

use Illuminate\Support\Facades\File;

/**
 * 订单支付事件审计留痕（G-03 声明式钩子示例）
 *
 * 本类**没有**在任何地方被手动注册。它的挂载方式写在
 * app/Modules/Announcement/module.json 的 hooks 段：
 *
 *   "hooks": {
 *     "actions": [
 *       {"name": "order.paid", "handler": "App\\Modules\\Announcement\\Listeners\\OrderPaidAudit@handle", "priority": 20}
 *     ]
 *   }
 *
 * 平台启动时由 ModuleServiceProvider 读取并注册；模块停用则一条都不会挂上。
 * 用一个独立模块去挂商城钩子，正好验证「跨模块扩展不必改对方代码」。
 *
 * 落盘位置刻意用独立文件而不是 Log::info：本站 LOG_LEVEL=warning，
 * info 级别不会落盘，审计留痕必须与日志级别无关。
 */
class OrderPaidAudit
{
    /**
     * @param  int|string|null  $orderId
     * @param  mixed            $row       结算行
     * @param  float|null       $amount    实付金额
     */
    public function handle($orderId = null, $row = null, $amount = null): void
    {
        File::append(
            storage_path('logs/order-paid-audit.log'),
            sprintf(
                "[%s] order.paid order_id=%s amount=%s\n",
                now()->toDateTimeString(),
                $orderId ?? '-',
                $amount ?? '-'
            )
        );
    }
}
