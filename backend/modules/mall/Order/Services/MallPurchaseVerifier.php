<?php

namespace App\Modules\Order\Services;

use App\Core\Content\Contracts\PurchaseVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 商城侧的购买凭据实现（2026-12-27）
 *
 * 订单表属于商城模块，这个类也只活在商城模块里；
 * 内容内核只通过 PurchaseVerifier 契约调用它，不直接碰 orders / order_items。
 */
class MallPurchaseVerifier implements PurchaseVerifier
{
    /** 判定「已成交」的订单状态：1 已支付 / 2 已发货 / 3 已完成 */
    public const PAID_STATUS = [1, 2, 3];

    public function hasPurchased(int $userId, int $postId, ?int $orderId = null): bool
    {
        if ($userId <= 0 || $postId <= 0) {
            return false;
        }

        if (!Schema::hasTable('orders') || !Schema::hasTable('order_items')) {
            return false;
        }

        return DB::table('orders as o')
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->where('o.user_id', $userId)
            ->where('oi.product_id', $postId)
            ->whereIn('o.status', self::PAID_STATUS)
            ->when($orderId !== null && $orderId > 0, fn ($q) => $q->where('o.id', $orderId))
            ->exists();
    }
}
