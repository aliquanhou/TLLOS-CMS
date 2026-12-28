<?php
namespace App\Modules\Merchant\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantFinanceController extends BaseController
{
    private function currentShop(Request $request)
    {
        return DB::table('shops')->where('user_id', $request->user()->id)->first();
    }

    public function index(Request $request)
    {
        $shop = $this->currentShop($request);
        $shopId = (int) ($shop->id ?? 0);

        $totalIncome = (float) DB::table('orders')
            ->where('merchant_id', $shopId)
            ->where('status', '>=', 3)
            ->sum('total_amount');

        $stats = [
            'total_income'     => round($totalIncome, 2),
            'available_income' => round((float) ($shop->balance ?? 0), 2),
            'frozen_income'    => round((float) ($shop->frozen ?? 0), 2),
            'withdraw_count'   => DB::table('merchant_withdraws')->where('merchant_id', $shopId)->count(),
            'withdraw_amount'  => round((float) DB::table('merchant_withdraws')->where('merchant_id', $shopId)->sum('amount'), 2),
        ];

        $paginator = DB::table('merchant_withdraws')
            ->where('merchant_id', $shopId)
            ->orderBy('id', 'desc')
            ->paginate((int) $request->get('limit', 20));

        return $this->success([
            'stats' => $stats,
            'list'  => $paginator->items(),
            'total' => $paginator->total(),
        ]);
    }

    public function withdraw(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $shop = $this->currentShop($request);
        if (!$shop) {
            return $this->error('店铺不存在或未开通商户');
        }

        $amount = round((float) $request->input('amount'), 2);
        if ($amount > (float) $shop->balance) {
            return $this->error('可提现余额不足，当前可提现 ¥' . number_format((float) $shop->balance, 2, '.', ''));
        }

        try {
            $withdrawId = DB::transaction(function () use ($shop, $amount) {
                $current = DB::table('shops')->where('id', $shop->id)->lockForUpdate()->first();
                if ((float) $current->balance < $amount) {
                    throw new \RuntimeException('可提现余额不足');
                }
                $before = round((float) $current->balance, 2);
                $after = round($before - $amount, 2);

                DB::table('shops')->where('id', $shop->id)->update([
                    'balance'    => $after,
                    'frozen'     => round((float) $current->frozen + $amount, 2),
                    'updated_at' => now(),
                ]);

                DB::table('merchant_account_logs')->insert([
                    'merchant_id'    => $shop->id,
                    'type'           => 3,
                    'amount'         => -$amount,
                    'before_balance' => $before,
                    'after_balance'  => $after,
                    'remark'         => '提现申请冻结',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);

                return DB::table('merchant_withdraws')->insertGetId([
                    'merchant_id' => $shop->id,
                    'amount'      => $amount,
                    'status'      => 0,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
            });
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage());
        }

        return $this->success(['id' => $withdrawId], '提现申请已提交，等待平台审核打款');
    }
}
