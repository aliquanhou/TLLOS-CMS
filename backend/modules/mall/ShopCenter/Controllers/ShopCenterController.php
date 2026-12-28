<?php
namespace App\Modules\ShopCenter\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ShopCenterController extends BaseController {
    public function categories() {
        try {
            $list = DB::table('shop_categories')->orderBy('sort','asc')->get();
            return $this->success(['list'=>$list,'total'=>count($list)]);
        } catch (\Exception $e) {
            return $this->success(['list'=>[],'total'=>0,'error'=>$e->getMessage()]);
        }
    }
    public function categoryStore(Request $request) {
        $data = $request->only(['name','sort','status']);
        $data['created_at'] = now();
        $id = DB::table('shop_categories')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function categoryUpdate(Request $request, $id) {
        $data = $request->only(['name','sort','status']);
        DB::table('shop_categories')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function categoryDestroy($id) {
        DB::table('shop_categories')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }

    /**
     * 商户结算银行信息
     * 卡号只回脱敏后的，后台核对用；完整卡号不通过接口回显
     */
    public function banks($shop_id) {
        $m = DB::table('merchants')->find($shop_id);
        if (!$m) {
            return $this->error('商户不存在', 404);
        }
        return $this->success([
            'shop_id'           => $m->id,
            'name'              => $m->name,
            'bank_name'         => $m->bank_name,
            'bank_account'      => $this->maskBankAccount($m->bank_account),
            'bank_account_name' => $m->bank_account_name,
            'deposit'           => $m->deposit,
            'deposit_status'    => $m->deposit_status,
            'balance'           => $m->balance,
            'frozen'            => $m->frozen,
            'total_income'      => $m->total_income,
            'total_settlement'  => $m->total_settlement,
        ]);
    }

    protected function maskBankAccount(?string $no): ?string {
        if (!$no) return null;
        $len = strlen($no);
        if ($len <= 8) return str_repeat('*', $len);
        return substr($no, 0, 4) . str_repeat('*', $len - 8) . substr($no, -4);
    }

    public function accountLogs(Request $request) {        try {
            $query = DB::table('merchant_account_logs');
            if ($request->filled('shop_id')) $query->where('merchant_id', $request->shop_id);
            if ($request->filled('type')) $query->where('type', $request->type);
            $total = $query->count();
            $page = $request->get('page', 1);
            $limit = $request->get('limit', 20);
            $list = $query->orderBy('id', 'desc')->offset(($page-1)*$limit)->limit($limit)->get();
            return $this->success(['list'=>$list,'total'=>$total,'page'=>$page,'limit'=>$limit]);
        } catch (\Exception $e) {
            return $this->success(['list'=>[],'total'=>0,'error'=>$e->getMessage()]);
        }
    }
}
