<?php

namespace App\Core\Content;

use App\Core\Content\Contracts\PurchaseVerifier;

/**
 * 默认实现：不认任何购买凭据（2026-12-27）
 *
 * 商城模块没启用、或订单模块被单独停用时用这个。
 * 表现是「没有购买记录」——评论入口不会因此报错，只是不允许提交带门槛的评价。
 */
class NullPurchaseVerifier implements PurchaseVerifier
{
    public function hasPurchased(int $userId, int $postId, ?int $orderId = null): bool
    {
        return false;
    }
}
