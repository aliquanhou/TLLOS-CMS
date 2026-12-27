<?php
namespace App\Modules\Decorate\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 首页导航
 * 真实表 navigations 的字段是 position/name/icon/link_type/link_value/sort/status，
 * 早期控制器写的是 link_id/link_url，跟表对不上，这里改正并补参数校验。
 */
class NavigationController extends BaseController
{
    public function index()
    {
        $list = DB::table('navigations')->orderBy('sort', 'asc')->get();
        return $this->success(['list' => $list, 'total' => count($list)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'       => 'required|string|max:50',
            'icon'       => 'sometimes|nullable|string|max:255',
            'position'   => 'sometimes|nullable|string|max:50',
            'link_type'  => 'sometimes|nullable|string|max:20',
            'link_value' => 'sometimes|nullable|string|max:255',
            'sort'       => 'sometimes|integer',
            'status'     => 'sometimes|integer|in:0,1',
        ]);

        $row = [
            'position'   => $data['position'] ?? 'home',
            'name'       => $data['name'],
            'icon'       => $data['icon'] ?? null,
            'link_type'  => $data['link_type'] ?? 'none',
            'link_value' => $data['link_value'] ?? null,
            'sort'       => $data['sort'] ?? 0,
            'status'     => $data['status'] ?? 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $id = DB::table('navigations')->insertGetId($row);
        return $this->success(['id' => $id], '创建成功');
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'name'       => 'sometimes|string|max:50',
            'icon'       => 'sometimes|nullable|string|max:255',
            'position'   => 'sometimes|nullable|string|max:50',
            'link_type'  => 'sometimes|nullable|string|max:20',
            'link_value' => 'sometimes|nullable|string|max:255',
            'sort'       => 'sometimes|integer',
            'status'     => 'sometimes|integer|in:0,1',
        ]);

        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }

        $data['updated_at'] = now();
        DB::table('navigations')->where('id', $id)->update($data);
        return $this->success(null, '更新成功');
    }

    public function destroy($id)
    {
        DB::table('navigations')->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }
}
