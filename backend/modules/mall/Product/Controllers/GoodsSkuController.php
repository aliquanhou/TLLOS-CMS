<?php
namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 商品规格（SKU）
 * 表 goods_sku 的实际字段是 product_id / sku_name / price / stock / sales / image
 * 对外兼容 product_id 与 goods_id 两种入参写法。
 */
class GoodsSkuController extends BaseController
{
    private function resolveProductId(Request $request): int
    {
        return (int) ($request->input('product_id') ?: $request->input('goods_id') ?: 0);
    }

    public function index(Request $request)
    {
        $query = DB::table('goods_sku');
        $pid = $this->resolveProductId($request);
        if ($pid > 0) $query->where('product_id', $pid);
        $total = $query->count();
        $page = (int) $request->get('page', 1);
        $limit = (int) $request->get('limit', 20);
        $list = $query->orderBy('id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();
        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'product_id' => 'nullable|integer',
            'goods_id'   => 'nullable|integer',
            'sku_name'   => 'nullable|string|max:100',
            'price'      => 'nullable|numeric|min:0',
            'stock'      => 'nullable|integer|min:0',
            'image'      => 'nullable|string|max:255',
        ]);
        $pid = (int) (($v['product_id'] ?? 0) ?: ($v['goods_id'] ?? 0));
        if ($pid <= 0) {
            return $this->error('缺少 product_id / goods_id');
        }
        if (!DB::table('products')->where('id', $pid)->exists()) {
            return $this->error('商品不存在');
        }
        $data = [
            'product_id' => $pid,
            'sku_name'   => $v['sku_name'] ?? '',
            'price'      => $v['price'] ?? 0,
            'stock'      => $v['stock'] ?? 0,
            'image'      => $v['image'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $id = DB::table('goods_sku')->insertGetId($data);
        return $this->success(['id' => $id], '创建成功');
    }

    public function update(Request $request, $id)
    {
        if (!DB::table('goods_sku')->where('id', $id)->exists()) {
            return $this->error('规格不存在');
        }
        $v = $request->validate([
            'sku_name' => 'sometimes|nullable|string|max:100',
            'price'    => 'sometimes|nullable|numeric|min:0',
            'stock'    => 'sometimes|nullable|integer|min:0',
            'image'    => 'sometimes|nullable|string|max:255',
        ]);
        if (empty($v)) {
            return $this->error('没有需要更新的字段');
        }
        $v['updated_at'] = now();
        DB::table('goods_sku')->where('id', $id)->update($v);
        return $this->success(null, '更新成功');
    }

    public function destroy($id)
    {
        DB::table('goods_sku')->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }
}
