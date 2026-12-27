<?php
namespace App\Modules\UserCenter\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 会员优惠券：可领列表 / 领取（库存+限领+有效期全校验）/ 我的券
 * 券的生命周期：0=未使用 1=已使用(下单锁定) 2=已过期(按 end_time 派生，不落库)
 */
class UserCouponController extends BaseController
{
    /** 我的券列表：status 0未使用 1已使用 2已过期 */
    public function lists(Request $request)
    {
        $userId = (int) $request->user()->id;
        $status = $request->get('status');
        $query = DB::table('user_coupons')->where('user_id', $userId);

        if ($status !== null && $status !== '') {
            if ((string) $status === '2') {
                $query->where('status', 0)->where('end_time', '<', now());
            } elseif ((string) $status === '0') {
                $query->where('status', 0)->where('end_time', '>=', now());
            } else {
                $query->where('status', (int) $status);
            }
        }

        $list = $query->orderBy('id', 'desc')->get();
        foreach ($list as $row) {
            $row->expired = ((int) $row->status === 0 && $row->end_time && strtotime($row->end_time) < time());
        }
        return $this->success($list);
    }

    /** 可领取的券（前台领券中心） */
    public function available(Request $request)
    {
        $userId = (int) $request->user()->id;
        $now = time();

        $rows = DB::table('coupons')->where('status', 1)
            ->orderBy('sort', 'asc')->orderBy('id', 'desc')->get();

        $out = [];
        foreach ($rows as $c) {
            // 库存：total_count=0 表示不限量
            $stock = ((int) $c->total_count === 0)
                ? -1
                : max(0, (int) $c->total_count - (int) $c->receive_count);
            if ($stock === 0) continue;

            // 领取窗口（仅固定日期券受限）
            if ((int) $c->validity_type === 1) {
                if (!empty($c->start_time) && strtotime($c->start_time) > $now) continue;
                if (!empty($c->end_time) && strtotime($c->end_time) < $now) continue;
            }

            $mine = DB::table('user_coupons')->where('user_id', $userId)->where('coupon_id', $c->id)->count();
            if ($mine >= max(1, (int) $c->limit_per_user)) continue;

            $c->stock = $stock;
            $c->my_received = $mine;
            $out[] = $c;
        }
        return $this->success($out);
    }

    /** 领取优惠券（并发安全） */
    public function receive(Request $request)
    {
        $userId = (int) $request->user()->id;
        $couponId = (int) $request->input('coupon_id');
        if ($couponId <= 0) return $this->error('请选择优惠券', 422);

        DB::beginTransaction();
        try {
            $coupon = DB::table('coupons')->where('id', $couponId)->lockForUpdate()->first();
            if (!$coupon) { DB::rollBack(); return $this->error('优惠券不存在', 404); }
            if ((int) $coupon->status !== 1) { DB::rollBack(); return $this->error('该券已停发', 400); }

            $now = time();
            $vt = (int) $coupon->validity_type;
            if ($vt === 1) {
                if (!empty($coupon->start_time) && strtotime($coupon->start_time) > $now) {
                    DB::rollBack(); return $this->error('该券尚未开始发放', 400);
                }
                if (!empty($coupon->end_time) && strtotime($coupon->end_time) < $now) {
                    DB::rollBack(); return $this->error('该券已过期', 400);
                }
            }

            if ((int) $coupon->total_count > 0 && (int) $coupon->receive_count >= (int) $coupon->total_count) {
                DB::rollBack(); return $this->error('该券已被领完', 400);
            }

            $mine = DB::table('user_coupons')->where('user_id', $userId)->where('coupon_id', $couponId)->count();
            if ($mine >= max(1, (int) $coupon->limit_per_user)) {
                DB::rollBack(); return $this->error('已达每人领取上限', 400);
            }

            if ($vt === 1) {
                $start = $coupon->start_time ?: now();
                $end = $coupon->end_time;
            } else {
                $days = max(1, (int) $coupon->valid_days);
                $start = now();
                $end = date('Y-m-d H:i:s', strtotime('+' . $days . ' days'));
            }

            DB::table('user_coupons')->insert([
                'user_id' => $userId,
                'coupon_id' => $couponId,
                'coupon_name' => $coupon->name,
                'min_amount' => $coupon->min_amount,
                'discount_amount' => $coupon->discount_amount,
                'discount_type' => $coupon->type,
                'discount_rate' => $coupon->discount_rate,
                'start_time' => $start,
                'end_time' => $end,
                'status' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('coupons')->where('id', $couponId)->increment('receive_count');

            DB::commit();
            return $this->success(['coupon_id' => $couponId, 'end_time' => $end], '领取成功');
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->error('领取失败：' . $e->getMessage());
        }
    }
}
