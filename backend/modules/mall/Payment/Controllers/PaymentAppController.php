<?php

namespace App\Modules\Payment\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Payment\Services\AlipayAppService;
use App\Modules\Order\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PaymentAppController extends BaseController
{
    public function alipay(Request $request)
    {
        $request->validate([
            'order_id' => 'required|integer',
        ]);

        $userId = $request->user()->id;
        $order = Order::where('id', $request->order_id)
            ->where('user_id', $userId)
            ->first();

        if (!$order) {
            return $this->error('订单不存在', 404);
        }

        if ($order->status != 0) {
            return $this->error('订单状态不正确');
        }

        $payNo = 'PAY' . date('YmdHis') . str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);

        \DB::table('payments')->insert([
            'payment_no' => $payNo,
            'order_no' => $order->order_no,
            'user_id' => $userId,
            'type' => 1,
            'pay_type' => 2,
            'amount' => $order->pay_amount,
            'status' => 0,
            'provider' => 'alipay',
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $service = new AlipayAppService();
        $result = $service->appPay([
            'out_trade_no' => $payNo,
            'amount' => $order->pay_amount,
            'description' => '订单支付-' . $order->order_no,
        ]);

        if (!$result['success']) {
            return $this->error('支付宝下单失败: ' . ($result['message'] ?? ''));
        }

        return $this->success([
            'order_no' => $order->order_no,
            'pay_amount' => $order->pay_amount,
            'order_string' => $result['order_string'],
        ], '支付宝下单成功');
    }
}
