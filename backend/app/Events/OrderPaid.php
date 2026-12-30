<?php

namespace App\Events;

/**
 * 订单支付成功事件（P-05 扩展点样板）
 *
 * 触发点：Payment\Services\OrderPaidService::settle() 完成账务结算之后。
 * 用途：任何模块想「支付成功后做点事」（发短信、加积分、通知商户、写外部账），
 *      只需新增一个 Listener 监听本事件，不必改结算代码。
 *
 * 注意：派发包在 try/catch 里，监听器抛异常不会影响订单结算与支付返回。
 */
class OrderPaid
{
    public function __construct(
        public int $orderId,
        public string $orderNo,
        public int $userId,
        public float $payAmount,
        public int $payType = 0,
    ) {
    }
}
