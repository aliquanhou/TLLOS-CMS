<?php

namespace App\Modules\UserCenter\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 会员端 · 钱包（余额）
 *
 * 口径（全站统一，别再分裂出第三张流水表）：
 *  - 唯一余额流水表：user_balance_logs
 *  - type：1 充值 / 2 消费 / 3 退款 / 4 人工调整
 *  - 每次变动必须写 before/after，保证任意时刻可以用流水复原余额
 *
 * 充值单在 user_recharges：
 *  - status 0 待支付 / 1 已到账 / 2 已取消
 *  - 到账金额 = amount + give_amount
 *  - 到账出口只有两个：会员端 mock-pay（沙箱）、后台 rechargeConfirm（人工补单）
 */
class BalanceController extends BaseController
{
    /** 钱包概览：当前余额 + 累计充值 + 累计消费 + 待支付充值单 */
    public function overview(Request $request)
    {
        $userId = (int) $request->user()->id;

        $user = DB::table('users')->where('id', $userId)
            ->select('balance', 'points', 'total_consumption')->first();

        $recharged = DB::table('user_balance_logs')
            ->where('user_id', $userId)->where('type', 1)->sum('amount');
        $consumed = DB::table('user_balance_logs')
            ->where('user_id', $userId)->where('type', 2)->sum('amount');
        $pending = DB::table('user_recharges')
            ->where('user_id', $userId)->where('status', 0)->count();

        return $this->success([
            'balance'           => round((float) ($user->balance ?? 0), 2),
            'points'            => round((float) ($user->points ?? 0), 1),
            'total_consumption' => round((float) ($user->total_consumption ?? 0), 2),
            'recharged_total'   => round((float) $recharged, 2),
            'consumed_total'    => round((float) $consumed, 2),
            'pending_count'     => $pending,
        ]);
    }

    /** 申请充值：创建一条待支付充值单 */
    public function create(Request $request)
    {
        $v = $request->validate([
            'amount'      => 'required|numeric|min:1|max:5000',
            'give_amount' => 'nullable|numeric|min:0|max:5000',
        ]);

        $userId = (int) $request->user()->id;
        $amount = round((float) $v['amount'], 2);
        $give   = round((float) ($v['give_amount'] ?? 0), 2);

        $payNo = 'RC' . now()->format('YmdHis') . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        $id = DB::table('user_recharges')->insertGetId([
            'user_id'     => $userId,
            'pay_no'      => $payNo,
            'amount'      => $amount,
            'give_amount' => $give,
            'pay_type'    => 0,
            'status'      => 0,
            'remark'      => '会员自助申请充值',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return $this->success([
            'id'          => $id,
            'recharge_no' => $payNo,
            'amount'      => $amount,
            'give_amount' => $give,
            'total'       => round($amount + $give, 2),
            'status'      => 0,
        ], '充值单已创建，待支付');
    }

    /**
     * 模拟支付到账（沙箱）
     *
     * 生产接真实网关后，这个入口由支付回调取代；现在用它把「充值 → 余额」跑通，
     * 单笔上限 1000 元，且流水 remark 明确标注「模拟」。
     */
    public function mockPay(Request $request, $id)
    {
        // A-03：模拟支付到账只允许在非生产环境使用，生产环境直接下线该入口
        if (config('app.env') === 'production') {
            return $this->error('该接口仅在测试环境可用', 404);
        }

        $userId = (int) $request->user()->id;

        $order = DB::table('user_recharges')->where('id', (int) $id)->where('user_id', $userId)->first();
        if (!$order) return $this->error('充值单不存在', 404);
        if ((int) $order->status === 1) return $this->error('该充值单已到账，请勿重复支付');
        if ((int) $order->status === 2) return $this->error('该充值单已取消');

        $total = round((float) $order->amount + (float) $order->give_amount, 2);
        if ($total <= 0 || $total > 1000) {
            return $this->error('模拟充值单笔上限 1000 元');
        }

        try {
            $result = DB::transaction(function () use ($order, $total) {
                $before = (float) DB::table('users')->where('id', $order->user_id)->lockForUpdate()->value('balance');
                DB::table('users')->where('id', $order->user_id)->increment('balance', $total);
                $after = round($before + $total, 2);

                DB::table('user_recharges')->where('id', $order->id)->update([
                    'status'     => 1,
                    'pay_type'   => 3,
                    'paid_at'    => now(),
                    'remark'     => trim((string) $order->remark . ' | 模拟支付到账'),
                    'updated_at' => now(),
                ]);

                DB::table('user_balance_logs')->insert([
                    'user_id'        => $order->user_id,
                    'type'           => 1,
                    'amount'         => $total,
                    'balance_before' => $before,
                    'balance_after'  => $after,
                    'order_no'       => $order->pay_no,
                    'remark'         => '模拟充值到账，充值 ' . $order->amount . ' 元，赠送 ' . $order->give_amount . ' 元',
                    'created_at'     => now(),
                ]);

                DB::table('user_notifications')->insert([
                    'user_id'    => $order->user_id,
                    'title'      => '充值到账通知',
                    'content'    => '您的充值单 ' . $order->pay_no . ' 已到账 ' . $total . ' 元，当前余额 ' . $after . ' 元。',
                    'type'       => 'system',
                    'is_read'    => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return ['recharge_no' => $order->pay_no, 'amount' => $total, 'balance' => $after];
            });

            return $this->success($result, '充值到账 ' . $total . ' 元');
        } catch (\Exception $e) {
            return $this->error('充值失败: ' . $e->getMessage());
        }
    }

    /** 我的充值记录 */
    public function recharges(Request $request)
    {
        $userId = (int) $request->user()->id;
        $page   = max(1, (int) $request->input('page', 1));
        $limit  = min(50, max(1, (int) $request->input('limit', 20)));

        $q = DB::table('user_recharges')->where('user_id', $userId);
        $total = (clone $q)->count();
        $list  = $q->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
        ]);
    }

    /** 余额流水 */
    public function logs(Request $request)
    {
        $userId = (int) $request->user()->id;
        $page   = max(1, (int) $request->input('page', 1));
        $limit  = min(50, max(1, (int) $request->input('limit', 20)));
        $type   = $request->input('type');

        $q = DB::table('user_balance_logs')->where('user_id', $userId);
        if ($type !== null && $type !== '') {
            $q->where('type', (int) $type);
        }

        $total = (clone $q)->count();
        $list  = $q->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
        ]);
    }

    /** 取消待支付充值单 */
    public function cancel(Request $request, $id)
    {
        $userId = (int) $request->user()->id;
        $order = DB::table('user_recharges')->where('id', (int) $id)->where('user_id', $userId)->first();
        if (!$order) return $this->error('充值单不存在', 404);
        if ((int) $order->status !== 0) return $this->error('只有待支付充值单可以取消');

        DB::table('user_recharges')->where('id', $order->id)->update([
            'status' => 2,
            'remark' => trim((string) $order->remark . ' | 会员取消'),
            'updated_at' => now(),
        ]);

        return $this->success(null, '已取消');
    }
}
