<?php
namespace App\Modules\Order\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\OrderLog;
use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductSku;
use App\Modules\Cart\Models\Cart;
use App\Modules\Inventory\Services\InventoryLedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class OrderController extends BaseController
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $query = Order::with(['items:id,order_id,product_id,product_name,product_image,sku_text,price,quantity,pay_amount,is_commented'])
            ->where('user_id', $userId);

        if ($request->status !== null && $request->status !== '') {
            if ($request->status == 0) $query->where('status', 0);
            elseif ($request->status == 1) $query->whereIn('status', [1, 2]);
            elseif ($request->status == 3) $query->where('status', 3);
            elseif ($request->status == 4) $query->whereIn('status', [4, 5, 6]);
        }

        $list = $query->orderBy('id', 'desc')->paginate($request->limit ?: 10);
        $orders = $list->items();

        // 批量查售后状态
        $orderIds = array_column($orders, 'id');
        $afterSales = \DB::table('order_after_sales')
            ->whereIn('order_id', $orderIds)
            ->where('status', '<', 3)  // 未完成的售后
            ->get(['order_id', 'status as after_sale_status', 'type as after_sale_type'])
            ->keyBy('order_id');

        // 批量查退款进度：订单被退款关掉后，界面要说"已退款"，不能仍显示"已付款"
        $refundMap = [];
        if (!empty($orderIds)) {
            $rows = \DB::table('order_refunds')
                ->whereIn('order_id', $orderIds)
                ->orderByDesc('id')
                ->get(['order_id', 'status']);
            foreach ($rows as $r) {
                if (isset($refundMap[$r->order_id])) continue; // 只认最新一条
                $st = (int) $r->status;
                // 0 申请中 / 1 处理中 → 1（退款中）；5 成功 → 2（已退款）；其余视为无
                $refundMap[$r->order_id] = $st === 5 ? 2 : (in_array($st, [0, 1], true) ? 1 : 0);
            }
        }

        foreach ($orders as &$order) {
            $order->after_sale_status = $afterSales[$order->id]->after_sale_status ?? null;
            $order->after_sale_type = $afterSales[$order->id]->after_sale_type ?? null;
            $order->refund_status = $refundMap[$order->id] ?? 0;
            // 真正"钱付了、图案可取"只有 1/2/3；取消(4)与关闭(5)都不算
            $order->is_paid = in_array((int) $order->status, [1, 2, 3], true) ? 1 : 0;
        }
        unset($order);

        return $this->success(['list' => $orders, 'total' => $list->total(), 'page' => $list->currentPage()]);
    }

    public function show($id, Request $request)
    {
        $query = Order::with(['items', 'logs' => function($q) { $q->orderBy('id', 'asc'); }])
            ->where('user_id', $request->user()->id);
        if (is_numeric($id)) {
            $query->where('id', $id);
        } else {
            $query->where('order_no', $id);
        }
        $order = $query->first();
        if (!$order) return $this->error('订单不存在', 404);

        // 数字商品标记：用于订单详情页展示下载入口
        $productIds = $order->items->pluck('product_id')->filter()->unique()->values()->all();
        $virtualIds = [];
        if (!empty($productIds)) {
            $virtualIds = DB::table('products')
                ->whereIn('id', $productIds)
                ->where('is_virtual', 1)
                ->pluck('id')
                ->map(fn($v) => (int) $v)
                ->all();
        }
        foreach ($order->items as $item) {
            $item->is_virtual = in_array((int) $item->product_id, $virtualIds, true) ? 1 : 0;
        }
        $order->download_enabled = in_array((int) $order->status, [1, 2, 3], true) ? 1 : 0;

        // 退款进度：0 无 / 1 退款中 / 2 已退款（详情页据此把"已付款"改成"已退款"）
        $refund = DB::table('order_refunds')->where('order_id', $order->id)->orderByDesc('id')->first(['status']);
        $refundStatus = 0;
        if ($refund) {
            $st = (int) $refund->status;
            $refundStatus = $st === 5 ? 2 : (in_array($st, [0, 1], true) ? 1 : 0);
        }
        $order->refund_status = $refundStatus;

        return $this->success($order);
    }

    public function store(Request $request)
    {
        $request->validate([
            'items' => 'required|array',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
        ]);

        // 纯图案（虚拟商品）订单免填收货地址；含实物商品时仍强制填写
        $patternProductIds = collect($request->items)->pluck('product_id')->filter()->unique()->values()->all();
        $hasPhysical = DB::table('products')->whereIn('id', $patternProductIds)->where('is_virtual', 0)->exists();
        if ($hasPhysical) {
            $request->validate([
                'receiver_name' => 'required|string',
                'receiver_mobile' => 'required|string',
                'province_id' => 'required|integer',
                'city_id' => 'required|integer',
                'district_id' => 'required|integer',
                'province_name' => 'required|string',
                'city_name' => 'required|string',
                'district_name' => 'required|string',
                'receiver_address' => 'required|string',
            ]);
        } else {
            $request->merge([
                'receiver_name' => $request->input('receiver_name') ?: '图案下载用户',
                'receiver_mobile' => $request->input('receiver_mobile') ?: '00000000000',
                'province_id' => $request->input('province_id') ?: 0,
                'city_id' => $request->input('city_id') ?: 0,
                'district_id' => $request->input('district_id') ?: 0,
                'province_name' => $request->input('province_name') ?: '虚拟商品',
                'city_name' => $request->input('city_name') ?: '虚拟商品',
                'district_name' => $request->input('district_name') ?: '虚拟商品',
                'receiver_address' => $request->input('receiver_address') ?: '虚拟商品无需配送',
            ]);
        }

        $userId = $request->user()->id;

        // 数字图案不允许重复购买：已付款过的图案直接去「我的图案」下载
        $virtualIds = DB::table('products')->whereIn('id', $patternProductIds)->where('is_virtual', 1)->pluck('id')->all();
        if (!empty($virtualIds)) {
            $owned = DB::table('order_items as oi')
                ->join('orders as o', 'oi.order_id', '=', 'o.id')
                ->where('o.user_id', $userId)
                ->whereIn('o.status', [1, 2, 3])
                ->whereIn('oi.product_id', $virtualIds)
                ->pluck('oi.product_id')
                ->unique()->values()->all();
            if (!empty($owned)) {
                $names = DB::table('products')->whereIn('id', $owned)->pluck('name')->all();
                return $this->error('这些图案你已经买过了，可直接到「我的图案」或「订单下载」里下载：' . implode('、', $names), 400);
            }
        }

        $orderNo = 'TLL' . date('YmdHis') . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);

        DB::beginTransaction();
        try {
            $totalAmount = 0;
            $orderItems = [];
            $cartIds = [];

            foreach ($request->items as $item) {
                $product = Product::where('id', $item['product_id'])->where('status', 1)->lockForUpdate()->first();
                if (!$product) throw new \Exception('商品已下架');

                $sku = null;
                $price = $product->price;
                $stock = $product->stock;
                $skuText = '';
                $skuId = 0;

                if (!empty($item['sku_id'])) {
                    $sku = ProductSku::where('id', $item['sku_id'])->where('product_id', $product->id)->lockForUpdate()->first();
                    if (!$sku) throw new \Exception('规格不存在');
                    $price = $sku->price;
                    $stock = $sku->stock;
                    $skuText = $sku->spec_text;
                    $skuId = $sku->id;
                }

                if ($item['quantity'] > $stock) throw new \Exception("{$product->name} 库存不足");

                $subtotal = bcmul($price, $item['quantity'], 2);
                $totalAmount = bcadd($totalAmount, $subtotal, 2);

                if ($sku) $sku->decrement('stock', $item['quantity']);
                else $product->decrement('stock', $item['quantity']);
                // 销量不在下单时计，统一由 OrderPaidService::settle 在支付成功时累加（避免双计）

                $orderItems[] = [
                    'product_id' => $product->id,
                    'sku_id' => $skuId,
                    'product_name' => $product->name,
                    'product_image' => $sku->image ?? $product->main_image,
                    'sku_text' => $skuText,
                    'price' => $price,
                    'market_price' => $product->market_price,
                    'cost_price' => $sku->cost_price ?? $product->cost_price,
                    'quantity' => $item['quantity'],
                    'total_amount' => $subtotal,
                    'pay_amount' => $subtotal,
                ];

                if (!empty($item['cart_id'])) $cartIds[] = $item['cart_id'];
            }

            // 运费只接受 0~999 的非负值，服务端强制钳制（客户端传负数会把订单金额做成负数）
            $shippingFee = (float) ($request->input('shipping_fee') ?? 0);
            if ($shippingFee < 0 || $shippingFee > 999) {
                throw new \Exception('运费参数非法');
            }
            $payAmount = bcadd((string) $totalAmount, (string) $shippingFee, 2);
            if (bccomp($payAmount, '0', 2) < 0) {
                throw new \Exception('订单金额异常');
            }

            // 优惠券核销（下单即锁定；订单取消/超时关闭时自动退回）
            $couponId = (int) ($request->input('coupon_id') ?? 0);
            $couponAmount = 0.00;
            $usedUserCoupon = null;
            if ($couponId > 0) {
                $usedUserCoupon = DB::table('user_coupons')->where('id', $couponId)->lockForUpdate()->first();
                if (!$usedUserCoupon) throw new \Exception('优惠券不存在');
                if ((int) $usedUserCoupon->user_id !== (int) $userId) throw new \Exception('优惠券不属于当前用户');
                if ((int) $usedUserCoupon->status !== 0) throw new \Exception('优惠券已使用或已失效');
                if (!empty($usedUserCoupon->start_time) && strtotime($usedUserCoupon->start_time) > time()) throw new \Exception('优惠券未到可用时间');
                if (!empty($usedUserCoupon->end_time) && strtotime($usedUserCoupon->end_time) < time()) throw new \Exception('优惠券已过期');
                if (bccomp((string) $totalAmount, (string) $usedUserCoupon->min_amount, 2) < 0) {
                    throw new \Exception('订单金额未达到优惠券使用门槛');
                }
                if ((int) $usedUserCoupon->discount_type === 2) {
                    // 折扣券：discount_rate 为折扣百分比（85 = 8.5 折，付 85%）
                    $rate = (float) ($usedUserCoupon->discount_rate ?? 100);
                    if ($rate < 0) $rate = 0;
                    if ($rate > 100) $rate = 100;
                    $couponAmount = bcsub((string) $totalAmount, bcmul((string) $totalAmount, (string) ($rate / 100), 2), 2);
                } else {
                    $couponAmount = (string) $usedUserCoupon->discount_amount;
                }
                if (bccomp((string) $couponAmount, (string) $totalAmount, 2) > 0) $couponAmount = (string) $totalAmount;
                $couponAmount = round((float) $couponAmount, 2);
                $payAmount = bcsub($payAmount, (string) $couponAmount, 2);
                if (bccomp($payAmount, '0', 2) < 0) $payAmount = '0.00';
            }

            // 从商品获取商家ID
            $firstItem = $request->items[0] ?? [];
            $merchantId = 0;
            if (!empty($firstItem['product_id'])) {
                $merchantId = DB::table('products')->where('id', $firstItem['product_id'])->value('merchant_id') ?? 0;
            }

            // 查分销商（用户的 parent_id 对应的分销商）
            $agentId = 0;
            $currentUser = \DB::table('users')->where('id', $userId)->first();
            if ($currentUser && $currentUser->parent_id > 0) {
                $agent = \DB::table('distribute_agents')
                    ->where('user_id', $currentUser->parent_id)
                    ->where('status', 1)
                    ->first();
                if ($agent) $agentId = $agent->id;
            }

            $order = Order::create([
                'order_no' => $orderNo,
                'user_id' => $userId,
                'agent_id' => $agentId,
                'merchant_id' => $merchantId,
                'total_amount' => $totalAmount,
                'shipping_fee' => $shippingFee,
                'discount_amount' => 0,
                'coupon_amount' => $couponAmount,
                'coupon_id' => $couponId,
                'points_amount' => 0,
                'pay_amount' => $payAmount,
                'cost_amount' => 0,
                'commission' => 0,
                'merchant_amount' => $payAmount,
                'pay_type' => 0,
                'order_type' => 1,
                'status' => 0,
                'receiver_name' => $request->receiver_name,
                'receiver_mobile' => $request->receiver_mobile,
                'province_id' => $request->province_id,
                'city_id' => $request->city_id,
                'district_id' => $request->district_id,
                'province_name' => $request->province_name,
                'city_name' => $request->city_name,
                'district_name' => $request->district_name,
                'receiver_address' => $request->receiver_address,
                'user_remark' => $request->user_remark ?? '',
                'auto_cancel_at' => Carbon::now()->addMinutes(30),
            ]);

            foreach ($orderItems as &$item) {
                $item['order_id'] = $order->id;
                $item['order_no'] = $orderNo;
                $item['created_at'] = Carbon::now();
                $item['updated_at'] = Carbon::now();
            }
            OrderItem::insert($orderItems);

            // 券置为已使用（下单锁定），累计券使用量
            if ($usedUserCoupon) {
                DB::table('user_coupons')->where('id', $usedUserCoupon->id)->where('status', 0)->update([
                    'status' => 1,
                    'order_no' => $orderNo,
                    'used_time' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
                DB::table('coupons')->where('id', $usedUserCoupon->coupon_id)->increment('used_count');
            }

            OrderLog::create([
                'order_id' => $order->id, 'order_no' => $orderNo,
                'action' => 1, 'action_name' => '创建订单',
                'operator_type' => 'user', 'operator_id' => $userId,
                'remark' => '用户提交订单',
            ]);

            if (!empty($cartIds)) Cart::whereIn('id', $cartIds)->where('user_id', $userId)->delete();

            DB::commit();

            // P2-02: Record inventory SALE events (dual-write with ledger)
            try {
                $inventoryService = app(InventoryLedgerService::class);
                foreach ($orderItems as $item) {
                    if (!empty($item['sku_id'])) {
                        $inventoryService->sale(
                            $item['sku_id'],
                            $item['product_id'],
                            $item['quantity'],
                            $order->id,
                            $orderNo
                        );
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Inventory ledger event failed after order commit', [
                    'order_no' => $orderNo,
                    'error' => $e->getMessage(),
                ]);
            }

            // 扩展点（G-03）：订单创建后派发钩子，模块用 add_action('order.created', ...) 挂载
            do_action('order.created', $order->id, $order);

            return $this->success(['order_id' => $order->id, 'order_no' => $orderNo, 'pay_amount' => $payAmount], '订单创建成功');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error($e->getMessage());
        }
    }

    public function cancel($id, Request $request)
    {
        $order = Order::where('id', $id)->where('user_id', $request->user()->id)->first();
        if (!$order) return $this->error('订单不存在', 404);
        if ($order->status != 0) return $this->error('当前状态不能取消');

        DB::beginTransaction();
        try {
            $order->update(['status' => 4]);
            foreach ($order->items as $item) {
                if ($item->sku_id) ProductSku::where('id', $item->sku_id)->increment('stock', $item->quantity);
                else Product::where('id', $item->product_id)->increment('stock', $item->quantity);
            }
            // 取消订单：退回该单占用的优惠券
            $usedCoupons = DB::table('user_coupons')->where('order_no', $order->order_no)->where('status', 1)->get();
            foreach ($usedCoupons as $uc) {
                DB::table('user_coupons')->where('id', $uc->id)->update([
                    'status' => 0, 'order_no' => null, 'used_time' => null, 'updated_at' => Carbon::now(),
                ]);
                DB::table('coupons')->where('id', $uc->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
            }

            OrderLog::create([
                'order_id' => $order->id, 'order_no' => $order->order_no,
                'action' => 5, 'action_name' => '取消订单',
                'operator_type' => 'user', 'operator_id' => $request->user()->id,
                'remark' => $request->reason ?? '用户取消',
            ]);
            DB::commit();

            // 扩展点（G-03）：订单取消后派发钩子
            do_action('order.cancelled', $order->id, $order);

            // P2-02: Record inventory RELEASE events
            try {
                $inventoryService = app(InventoryLedgerService::class);
                foreach ($order->items as $item) {
                    if ($item->sku_id) {
                        $inventoryService->release(
                            $item->sku_id,
                            $item->product_id,
                            $item->quantity,
                            $order->id,
                            $order->order_no
                        );
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Inventory release event failed after order cancel', [
                    'order_no' => $order->order_no,
                    'error' => $e->getMessage(),
                ]);
            }

            // P2-UI-04: Send order cancelled notification
            try {
                $notificationService = app(\App\Modules\UserCenter\Services\NotificationService::class);
                $notificationService->sendOrderStatusChange(
                    $order->user_id,
                    $order->order_no,
                    'CANCELLED',
                    '订单已取消'
                );
            } catch (\Exception $e) {
                \Log::warning('Order cancel notification failed', ['order_no' => $order->order_no, 'error' => $e->getMessage()]);
            }

            return $this->success(null, '订单已取消');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('取消失败');
        }
    }

    public function confirm($id, Request $request)
    {
        $order = Order::where('id', $id)->where('user_id', $request->user()->id)->first();
        if (!$order) return $this->error('订单不存在', 404);
        if ($order->status != 2) return $this->error('当前状态不能确认收货');

        $order->update(['status' => 3, 'confirm_time' => Carbon::now()]);
        OrderLog::create([
            'order_id' => $order->id, 'order_no' => $order->order_no,
            'action' => 4, 'action_name' => '确认收货',
            'operator_type' => 'user', 'operator_id' => $request->user()->id,
        ]);

        // P2-UI-04: Send order completed notification
        try {
            $notificationService = app(\App\Modules\UserCenter\Services\NotificationService::class);
            $notificationService->sendOrderStatusChange(
                $order->user_id,
                $order->order_no,
                'COMPLETED',
                '订单已完成，感谢您的购买'
            );
        } catch (\Exception $e) {
            \Log::warning('Order complete notification failed', ['order_no' => $order->order_no, 'error' => $e->getMessage()]);
        }

        return $this->success(null, '已确认收货');
    }

    public function preview(Request $request)
    {
        $request->validate(['items' => 'required|array']);
        $userId = $request->user()->id;
        $totalAmount = 0;
        $list = [];

        foreach ($request->items as $item) {
            $product = Product::where('id', $item['product_id'])->where('status', 1)->first();
            if (!$product) continue;
            $price = $product->price;
            $skuText = '';
            if (!empty($item['sku_id'])) {
                $sku = ProductSku::where('id', $item['sku_id'])->where('product_id', $product->id)->first();
                if ($sku) { $price = $sku->price; $skuText = $sku->spec_text; }
            }
            $subtotal = bcmul($price, $item['quantity'], 2);
            $totalAmount = bcadd($totalAmount, $subtotal, 2);
            $list[] = [
                'product_id' => $product->id, 'name' => $product->name,
                'image' => $product->main_image, 'sku_text' => $skuText,
                'price' => $price, 'quantity' => $item['quantity'], 'subtotal' => $subtotal,
            ];
        }

        $addresses = \DB::table('user_addresses')->where('user_id', $userId)->orderBy('is_default', 'desc')->get();

        return $this->success([
            'items' => $list,
            'total_amount' => $totalAmount,
            'shipping_fee' => 0,
            'pay_amount' => $totalAmount,
            'addresses' => $addresses,
        ]);
    }
}
