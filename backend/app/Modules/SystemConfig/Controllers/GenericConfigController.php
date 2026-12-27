<?php
namespace App\Modules\SystemConfig\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 通用配置表控制器：给结构一致（业务字段 + sort/status + 时间戳）的配置类表提供增删改查。
 * 约定：
 *  - 数组/对象字段自动转 JSON 文本落库（config、options 这类字段），避免 Array to string 报错；
 *  - 下划线开头的内部键（_path/_note 等）不落库；
 *  - 空提交直接 422，避免拼出 `update set where id=?` 这种语法错误。
 */
class GenericConfigController extends BaseController {
    protected $table = '';

    protected function hasColumn(string $column): bool
    {
        static $cache = [];
        $key = $this->table . '.' . $column;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = Schema::hasColumn($this->table, $column);
        }
        return $cache[$key];
    }

    protected function fillableData(Request $request): array
    {
        $data = [];
        foreach ($request->all() as $key => $value) {
            if (str_starts_with((string) $key, '_')) {
                continue;
            }
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
            $data[$key] = $value;
        }
        return $data;
    }

    public function index(Request $request) {
        $query = DB::table($this->table);
        if ($request->filled('keyword') && $this->hasColumn('name')) {
            $query->where('name', 'like', '%' . $request->input('keyword') . '%');
        }
        if ($this->hasColumn('sort')) {
            $query->orderBy('sort', 'asc');
        }
        $list = $query->orderBy('id', 'asc')->get();
        return $this->success(['list' => $list, 'total' => count($list)]);
    }

    public function store(Request $request) {
        $data = $this->fillableData($request);
        if (empty($data)) {
            return $this->error('没有可写入的字段', 422);
        }
        if ($this->hasColumn('created_at')) {
            $data['created_at'] = now();
        }
        if ($this->hasColumn('updated_at')) {
            $data['updated_at'] = now();
        }
        $id = DB::table($this->table)->insertGetId($data);
        return $this->success(['id' => $id], '创建成功');
    }

    public function update(Request $request, $id) {
        $data = $this->fillableData($request);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }
        if ($this->hasColumn('updated_at')) {
            $data['updated_at'] = now();
        }
        DB::table($this->table)->where('id', $id)->update($data);
        return $this->success(null, '更新成功');
    }

    public function destroy($id) {
        DB::table($this->table)->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }
}
