<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AfterSaleController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'order_id' => 'required|integer',
            'type' => 'required|integer|in:1,2',
            'reason' => 'required|string|max:200',
            'description' => 'nullable|string',
            'amount' => 'required|numeric|min:0',
        ]);

        // 检查订单是否属于当前用户
        $order = DB::table('orders')->where('id', $validated['order_id'])->where('user_id', $user->id)->first();
        if (!$order) return response()->json(['code' => 404, 'message' => '订单不存在'], 404);

        // 检查是否已申请过
        $existing = DB::table('after_sales')->where('order_id', $order->id)->where('status', '<', 3)->first();
        if ($existing) return response()->json(['code' => 400, 'message' => '该订单已有售后申请处理中'], 400);

        $id = DB::table('after_sales')->insertGetId([
            'order_id' => $order->id,
            'user_id' => $user->id,
            'type' => $validated['type'],
            'reason' => $validated['reason'],
            'description' => $validated['description'] ?? '',
            'amount' => $validated['amount'],
            'status' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['code' => 200, 'message' => '售后申请已提交', 'data' => ['id' => $id]]);
    }

    public function list(Request $request)
    {
        $user = $request->user();
        $list = DB::table('after_sales')->where('user_id', $user->id)
            ->orderBy('id', 'desc')
            ->paginate(10);
        return response()->json(['code' => 200, 'data' => [
            'list' => $list->items(), 'total' => $list->total(),
            'page' => $list->currentPage(), 'limit' => $list->perPage(), 'last_page' => $list->lastPage(),
        ]]);
    }
}
