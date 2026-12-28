<?php
namespace App\Modules\Merchant\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantCouponController extends BaseController
{
    private function shopId(Request $request)
    {
        return (int) DB::table('shops')->where('user_id', $request->user()->id)->value('id');
    }

    public function index(Request $request)
    {
        $shopId = $this->shopId($request);

        $paginator = DB::table('coupons')
            ->where(function ($q) use ($shopId) {
                $q->where('merchant_id', $shopId)->orWhere('merchant_id', 0);
            })
            ->orderBy('id', 'desc')
            ->paginate((int) $request->get('limit', 20));

        return $this->success([
            'list'  => $paginator->items(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:100',
            'value'       => 'required|numeric|min:0.01',
            'type'        => 'nullable|integer|in:1,2',
            'min_amount'  => 'nullable|numeric|min:0',
            'total_count' => 'nullable|integer|min:1',
            'valid_days'  => 'nullable|integer|min:1|max:365',
        ]);

        $shopId = $this->shopId($request);
        if (!$shopId) {
            return $this->error('店铺不存在或未开通商户');
        }

        $type = (int) ($validated['type'] ?? 1);
        $value = round((float) $validated['value'], 2);
        $validDays = (int) ($validated['valid_days'] ?? 30);

        $id = DB::table('coupons')->insertGetId([
            'merchant_id'     => $shopId,
            'name'            => $validated['name'],
            'type'            => $type,
            'min_amount'      => round((float) ($validated['min_amount'] ?? 0), 2),
            'discount_amount' => $type === 1 ? $value : 0,
            'discount_rate'   => $type === 2 ? $value : 10,
            'total_count'     => (int) ($validated['total_count'] ?? 100),
            'used_count'      => 0,
            'receive_count'   => 0,
            'limit_per_user'  => 1,
            'validity_type'   => 1,
            'start_time'      => now(),
            'end_time'        => now()->addDays($validDays),
            'is_new_user'     => 0,
            'status'          => 1,
            'sort'            => 0,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $this->success(['id' => $id], '优惠券创建成功');
    }
}
