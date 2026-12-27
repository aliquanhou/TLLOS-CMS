<?php

namespace App\Core\Content\Contracts;

/**
 * 购买凭据校验契约（2026-12-27）
 *
 * 内容内核的评论功能需要判断「这个人是不是买过」，但订单属于商城模块。
 * 内核不许直接查 orders / order_items —— 商城一停用、表一搬走，评论就崩。
 * 所以内核只认这个契约，默认实现什么都不认；商城模块启用时由模块注册真实现。
 */
interface PurchaseVerifier
{
    /**
     * 该用户是否购买过这条内容（商品）
     *
     * @param  int       $userId   会员 id
     * @param  int       $postId   内容 id（商品即 post，同 id）
     * @param  int|null  $orderId  指定订单号（可为空，表示任意一单）
     */
    public function hasPurchased(int $userId, int $postId, ?int $orderId = null): bool;
}
