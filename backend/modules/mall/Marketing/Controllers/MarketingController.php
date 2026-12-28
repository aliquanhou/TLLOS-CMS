<?php
namespace App\Modules\Marketing\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class MarketingController extends BaseController {
    // 优惠券
    public function couponList(Request $request) {
        $list = DB::table('coupons')->orderBy('id','desc')->paginate($request->get('limit',20));
        return $this->success(['list'=>$list->items(),'total'=>$list->total()]);
    }
    public function couponStore(Request $request) {
        $data = $request->only(['name','type','discount_amount','min_amount','start_time','end_time','total_count','status']);
        $data['created_at'] = now();
        $id = DB::table('coupons')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function couponUpdate(Request $request, $id) {
        $data = $request->only(['name','type','discount_amount','min_amount','start_time','end_time','total_count','status']);
        DB::table('coupons')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function couponDestroy($id) {
        DB::table('coupons')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }

    // 秒杀
    public function seckillList(Request $request) {
        try {
            $query = DB::table('seckills');
            if ($request->keyword) $query->where('name','like','%'.$request->keyword.'%');
            $list = $query->orderBy('id','desc')->paginate($request->get('limit',20));
            return $this->success(['list'=>$list->items(),'total'=>$list->total()]);
        } catch (\Exception $e) {
            return $this->success(['list'=>[],'total'=>0,'error'=>$e->getMessage()]);
        }
    }
    public function seckillStore(Request $request) {
        $request->validate([
            'name' => 'required|string|max:100',
            'start_time' => 'nullable|date',
            'end_time' => 'nullable|date|after_or_equal:start_time',
            'status' => 'nullable|integer|in:0,1',
        ]);
        $data = $request->only(['name','start_time','end_time','status']);
        // seckills.start_time / end_time 是 NOT NULL 且无默认值，这里必须兜底
        $data['start_time'] = $data['start_time'] ?? now();
        $data['end_time']   = $data['end_time'] ?? now()->addDay();
        $data['status']     = $data['status'] ?? 1;
        $data['sort']       = $data['sort'] ?? 0;
        $data['created_at'] = now();
        $id = DB::table('seckills')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function seckillUpdate(Request $request, $id) {
        $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'start_time' => 'nullable|date',
            'end_time' => 'nullable|date',
            'status' => 'nullable|integer|in:0,1',
        ]);
        $data = $request->only(['name','start_time','end_time','status']);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }
        DB::table('seckills')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function seckillDestroy($id) {
        DB::table('seckills')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }
    public function seckillGoods($id) {
        try {
            $list = DB::table('seckill_goods')->where('seckill_id',$id)->get();
            return $this->success($list);
        } catch (\Exception $e) {
            return $this->success([], $e->getMessage());
        }
    }

    // 拼团
    public function groupList(Request $request) {
        try {
            $query = DB::table('groups');
            if ($request->keyword) $query->where('name','like','%'.$request->keyword.'%');
            $list = $query->orderBy('id','desc')->paginate($request->get('limit',20));
            return $this->success(['list'=>$list->items(),'total'=>$list->total()]);
        } catch (\Exception $e) {
            return $this->success(['list'=>[],'total'=>0,'error'=>$e->getMessage()]);
        }
    }
    public function groupStore(Request $request) {
        $request->validate([
            'name' => 'required|string|max:100',
            'goods_id' => 'nullable|integer',
            'group_price' => 'nullable|numeric|min:0',
            'group_num' => 'nullable|integer|min:2',
            'status' => 'nullable|integer|in:0,1',
        ]);
        $data = $request->only(['name','goods_id','group_price','group_num','start_time','end_time','status']);
        $data['created_at'] = now();
        $id = DB::table('groups')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function groupUpdate(Request $request, $id) {
        $request->validate(['name' => 'sometimes|required|string|max:100']);
        $data = $request->only(['name','goods_id','group_price','group_num','start_time','end_time','status']);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }
        DB::table('groups')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function groupDestroy($id) {
        DB::table('groups')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }

    // 折扣列表（兼容旧路由）
    public function discountList(Request $request) {
        return $this->memberDiscount($request);
    }

    // 会员折扣
    public function memberDiscount(Request $request) {
        try {
            $list = DB::table('user_levels')->orderBy('id','asc')->get();
            return $this->success(['list'=>$list,'total'=>count($list)]);
        } catch (\Exception $e) {
            return $this->success(['list'=>[],'total'=>0,'error'=>$e->getMessage()]);
        }
    }

    // 更新会员折扣
    public function memberDiscountUpdate(Request $request, $id) {
        $v = $request->validate([
            'discount' => 'required|numeric|min:0|max:100',
            'name' => 'sometimes|required|string|max:100',
            'status' => 'sometimes|integer|in:0,1'
        ]);
        $v['updated_at'] = now();
        DB::table('user_levels')->where('id', $id)->update($v);
        return $this->success(null, '更新成功');
    }

    /**
     * 折扣档位（= 会员等级折扣档）新增：列表接口 discountList 读的就是等级表，
     * 所以这里的新增/修改/删除都落在 user_levels 上，保证读写同一来源。
     */
    public function discountStore(Request $request) {
        $v = $request->validate([
            'name' => 'required|string|max:100',
            'discount' => 'required|numeric|min:0|max:100',
            'min_points' => 'nullable|integer|min:0',
            'status' => 'nullable|integer|in:0,1',
        ]);
        if (DB::table('user_levels')->where('name', $v['name'])->exists()) {
            return $this->error('同名折扣档位已存在', 422);
        }
        $nextLevel = (int) DB::table('user_levels')->max('level') + 1;
        $id = DB::table('user_levels')->insertGetId([
            'name' => $v['name'],
            'level' => $nextLevel,
            'discount' => $v['discount'],
            'min_points' => $v['min_points'] ?? 0,
            'status' => $v['status'] ?? 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $this->success(['id' => $id], '创建成功');
    }

    public function discountUpdate(Request $request, $id) {
        $v = $request->validate([
            'name' => 'sometimes|required|string|max:100',
            'discount' => 'sometimes|required|numeric|min:0|max:100',
            'min_points' => 'sometimes|integer|min:0',
            'status' => 'sometimes|integer|in:0,1',
        ]);
        if (empty($v)) {
            return $this->error('没有需要更新的字段', 422);
        }
        if (!DB::table('user_levels')->where('id', $id)->exists()) {
            return $this->error('折扣档位不存在', 404);
        }
        $v['updated_at'] = now();
        DB::table('user_levels')->where('id', $id)->update($v);
        return $this->success(null, '更新成功');
    }

    public function discountDestroy($id) {
        $level = DB::table('user_levels')->where('id', $id)->first();
        if (!$level) {
            return $this->error('折扣档位不存在', 404);
        }
        $inUse = DB::table('users')->where('level_id', $level->level)->exists();
        if ($inUse) {
            return $this->error('该档位下还有会员，不能删除；可改为停用', 422);
        }
        DB::table('user_levels')->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }
}
