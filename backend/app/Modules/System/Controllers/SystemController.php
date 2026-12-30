<?php
namespace App\Modules\System\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SystemController extends BaseController
{
    public function getConfig() {
        $configs = \App\Core\Setting\Setting::allBare();
        // 敏感字段脱敏：密码/密钥类不回显原值，只保留前 4 位提示
        $sensitiveKeys = [
            'ceo_edit_password',
            'amap_key', 'amap_security_code', 'amap_web_js_key',
            'tencent_map_key', 'baidu_map_key',
        ];
        foreach ($configs as $key => $value) {
            $isSensitive = in_array($key, $sensitiveKeys)
                || preg_match('/(password|secret|private|apikey|api_key)/i', $key);
            if ($isSensitive && is_string($value) && $value !== '') {
                $configs[$key] = '***masked***';
            }
        }
        return $this->success($configs);
    }

    public function saveConfig(Request $request) {
        $data = $request->all();
        foreach ($data as $key => $value) {
            if (is_string($key) && !empty($key)) {
                \App\Core\Setting\Setting::setByKey($key, is_array($value) ? json_encode($value) : $value);
            }
        }
        return $this->success(null, '配置保存成功');
    }

    public function expressList(Request $request) {
        $query = DB::table('express_companies');
        if ($request->filled('keyword')) $query->where('name', 'like', '%'.$request->keyword.'%');
        if ($request->filled('status') && $request->status !== '') $query->where('status', $request->status);
        $total = $query->count();
        $list = $query->orderBy('sort', 'asc')->orderBy('id', 'asc')->get();
        return $this->success(['list' => $list, 'total' => $total]);
    }

    public function expressStore(Request $request) {
        $validated = $request->validate(['name' => 'required|string|max:50', 'code' => 'required|string|max:50', 'sort' => 'nullable|integer|default:0', 'status' => 'nullable|integer|default:1']);
        $validated['created_at'] = now(); $validated['updated_at'] = now();
        $id = DB::table('express_companies')->insertGetId($validated);
        return $this->success(['id' => $id], '添加成功');
    }

    public function expressUpdate(Request $request, $id) {
        $validated = $request->validate(['name' => 'sometimes|required|string|max:50', 'code' => 'sometimes|required|string|max:50', 'sort' => 'sometimes|nullable|integer', 'status' => 'sometimes|nullable|integer']);
        $validated['updated_at'] = now();
        DB::table('express_companies')->where('id', $id)->update($validated);
        return $this->success(null, '更新成功');
    }

    public function expressDestroy($id) {
        DB::table('express_companies')->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }

    public function logList(Request $request) {
        $query = DB::table('admin_logs');
        if ($request->filled('keyword')) $query->where(function($q) use ($request) { $q->where('admin_name', 'like', '%'.$request->keyword.'%')->orWhere('module', 'like', '%'.$request->keyword.'%')->orWhere('content', 'like', '%'.$request->keyword.'%'); });
        if ($request->filled('module')) $query->where('module', $request->module);
        if ($request->filled('admin_id')) $query->where('admin_id', $request->admin_id);
        if ($request->filled('action')) $query->where('action', 'like', $request->action.'%');
        if ($request->filled('date_from')) $query->where('created_at', '>=', $request->date_from.' 00:00:00');
        if ($request->filled('date_to')) $query->where('created_at', '<=', $request->date_to.' 23:59:59');
        $total = $query->count();
        $page = $request->get('page', 1); $limit = $request->get('limit', 20);
        $list = $query->orderBy('id', 'desc')->offset(($page-1)*$limit)->limit($limit)->get();
        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    /** 筛选项：真实出现过的模块与动作，避免前端写死一份跟实际对不上 */
    public function logFacets() {
        $modules = DB::table('admin_logs')->select('module')->whereNotNull('module')->where('module', '<>', '')
            ->distinct()->orderBy('module')->pluck('module')->all();
        $actions = DB::table('admin_logs')->select('action')->whereNotNull('action')->where('action', '<>', '')
            ->distinct()->orderBy('action')->pluck('action')->all();
        return $this->success(['modules' => $modules, 'actions' => $actions]);
    }

    /** GET /admin/system/update/check —— 检查核心更新（E-05），只查不装 */
    public function updateCheck()
    {
        return $this->success(app(\App\Core\Ops\UpdateChecker::class)->check());
    }
}
