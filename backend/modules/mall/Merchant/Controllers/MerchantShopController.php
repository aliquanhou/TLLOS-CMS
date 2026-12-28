<?php
namespace App\Modules\Merchant\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class MerchantShopController extends BaseController {
    public function detail(Request $request) {
        $shop = DB::table('shops')->where('user_id',$request->user()->id)->first();
        if ($shop) {
            unset($shop->password);
        }
        return $this->success($shop);
    }
    public function edit(Request $request) {
        $shop = DB::table('shops')->where('user_id',$request->user()->id)->first();
        if (!$shop) {
            return $this->error('店铺不存在');
        }
        $allow = ['name','logo','banner','description','contact_name','contact_phone','contact_mobile','contact_email','address'];
        $columns = array_flip(Schema::getColumnListing('shops'));
        $data = [];
        foreach ($allow as $field) {
            if ($request->has($field) && isset($columns[$field])) {
                $data[$field] = $request->input($field);
            }
        }
        if (empty($data)) {
            return $this->error('没有可更新的字段');
        }
        $data['updated_at'] = now();
        DB::table('shops')->where('id', $shop->id)->update($data);
        return $this->success(null,'修改成功');
    }
}
