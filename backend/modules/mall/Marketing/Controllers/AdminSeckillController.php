<?php
namespace App\Modules\Marketing\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AdminSeckillController extends BaseController {
    public function index(Request $request) {
        try {
            $query = DB::table('seckills');
            if ($request->keyword) $query->where('name','like','%'.$request->keyword.'%');
            $list = $query->orderBy('id','desc')->paginate($request->get('limit',20));
            return $this->success(['list'=>$list->items(),'total'=>$list->total()]);
        } catch (\Exception $e) {
            return $this->success(['list'=>[],'total'=>0,'error'=>$e->getMessage()]);
        }
    }
    public function show($id) {
        $item = DB::table('seckills')->where('id',$id)->first();
        return $this->success($item);
    }
    public function store(Request $request) {
        $request->validate([
            'name' => 'required|string|max:100',
        ]);
        $data = $request->only(['name','start_time','end_time','status']);
        // seckills 的起止时间是 NOT NULL 且无默认值，不兜底会直接 500
        $data['start_time'] = $data['start_time'] ?? now();
        $data['end_time']   = $data['end_time'] ?? now()->addDay();
        $data['status']     = $data['status'] ?? 1;
        $data['sort']       = $data['sort'] ?? 0;
        $data['created_at'] = now();
        $id = DB::table('seckills')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function update(Request $request, $id) {
        $data = $request->only(['name','start_time','end_time','status']);
        $data = array_filter($data, fn ($v) => $v !== null);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }
        DB::table('seckills')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function destroy($id) {
        DB::table('seckills')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }
    public function goods($id) {
        $list = DB::table('seckill_goods')->where('seckill_id',$id)->get();
        return $this->success($list);
    }
}
