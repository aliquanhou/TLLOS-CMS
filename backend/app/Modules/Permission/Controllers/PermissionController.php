<?php
namespace App\Modules\Permission\Controllers;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PermissionController extends BaseController {
    // 角色管理
    public function roleList(Request $request) {
        $query = DB::table('admin_roles');
        if ($request->keyword) $query->where('name', 'like', '%'.$request->keyword.'%');
        $total = $query->count();
        $list = $query->orderBy('id', 'desc')->get();
        return $this->success(['list'=>$list,'total'=>$total]);
    }
    public function roleStore(Request $request) {
        $request->validate([
            'name' => 'required|string|max:50',
            'description' => 'nullable|string|max:255',
            'sort' => 'nullable|integer',
            'status' => 'nullable|integer',
        ]);
        $data = $request->only(['name','description','sort','status']);
        if (DB::table('admin_roles')->where('name', $data['name'])->exists()) {
            return $this->error('角色名已存在', 422);
        }
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $id = DB::table('admin_roles')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function roleUpdate(Request $request, $id) {
        $request->validate(['name' => 'sometimes|required|string|max:50']);
        $data = $request->only(['name','description','sort','status']);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }
        $data['updated_at'] = now();
        DB::table('admin_roles')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function roleDestroy($id) {
        DB::table('admin_roles')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }
    // 菜单管理
    public function menuList(Request $request) {
        $list = DB::table('admin_menus')->orderBy('sort', 'asc')->orderBy('id', 'asc')->get();
        return $this->success(['list'=>$list,'total'=>count($list)]);
    }
    public function menuStore(Request $request) {
        $data = $request->only(['parent_id','name','path','icon','component','type','sort','status']);
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $id = DB::table('admin_menus')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function menuUpdate(Request $request, $id) {
        $data = $request->only(['parent_id','name','path','icon','component','type','sort','status']);
        $data['updated_at'] = now();
        DB::table('admin_menus')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function menuDestroy($id) {
        DB::table('admin_menus')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }
    // 部门管理
    public function deptList(Request $request) {
        $list = DB::table('departments')->orderBy('sort', 'asc')->get();
        return $this->success(['list'=>$list,'total'=>count($list)]);
    }
    public function deptStore(Request $request) {
        $data = $request->only(['parent_id','name','leader','phone','sort','status']);
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $id = DB::table('departments')->insertGetId($data);
        return $this->success(['id'=>$id],'创建成功');
    }
    public function deptUpdate(Request $request, $id) {
        $data = $request->only(['parent_id','name','leader','phone','sort','status']);
        $data['updated_at'] = now();
        DB::table('departments')->where('id',$id)->update($data);
        return $this->success(null,'更新成功');
    }
    public function deptDestroy($id) {
        DB::table('departments')->where('id',$id)->delete();
        return $this->success(null,'删除成功');
    }
    // ===== 权限点字典（admin_permissions，一行 = 一个后台入口绑定到一个权限点）=====
    public function permissionList(Request $request) {
        $query = DB::table('admin_permissions');
        if ($request->keyword) {
            $kw = $request->keyword;
            $query->where(function ($q) use ($kw) {
                $q->where('code', 'like', "%{$kw}%")
                  ->orWhere('name', 'like', "%{$kw}%")
                  ->orWhere('module', 'like', "%{$kw}%");
            });
        }
        if ($request->code) $query->where('code', $request->code);
        $total = $query->count();
        $page  = max(1, (int) $request->input('page', 1));
        $size  = min(200, max(1, (int) $request->input('page_size', 100)));
        $list  = $query->orderBy('code')->orderBy('module')
            ->forPage($page, $size)->get();
        return $this->success(['list'=>$list,'total'=>$total,'page'=>$page,'page_size'=>$size]);
    }

    /** 权限点清单（去重，供角色编辑勾选） */
    public function permissionPoints() {
        $rows = DB::table('admin_permissions')
            ->select('code', 'name')
            ->where('status', 1)
            ->distinct()
            ->orderBy('code')
            ->get();
        return $this->success(['list'=>$rows,'total'=>count($rows)]);
    }

    public function permissionStore(Request $request) {
        $request->validate([
            'module' => 'required|string|max:50',
            'code'   => 'required|string|max:100',
            'name'   => 'nullable|string|max:100',
            'status' => 'nullable|integer',
        ]);
        if (DB::table('admin_permissions')->where('module', $request->module)->exists()) {
            return $this->error('该后台路径段已绑定权限点，请直接修改', 422);
        }
        $id = DB::table('admin_permissions')->insertGetId([
            'module'     => $request->module,
            'code'       => $request->code,
            'name'       => $request->input('name', $request->code),
            'type'       => $request->input('type', 'api'),
            'parent_id'  => (int) $request->input('parent_id', 0),
            'sort'       => (int) $request->input('sort', 0),
            'status'     => (int) $request->input('status', 1),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Cache::forget('admin:permission:module_map');
        return $this->success(['id'=>$id], '创建成功');
    }

    public function permissionUpdate(Request $request, $id) {
        $row = DB::table('admin_permissions')->where('id', $id)->first();
        if (!$row) return $this->error('权限点不存在', 404);

        $data = $request->only(['module','code','name','type','parent_id','sort','status']);
        if (empty($data)) return $this->error('没有需要更新的字段', 422);

        if (isset($data['module']) && $data['module'] !== $row->module) {
            if (DB::table('admin_permissions')->where('module', $data['module'])->where('id','<>',$id)->exists()) {
                return $this->error('该后台路径段已被其它权限点占用', 422);
            }
        }

        $data['updated_at'] = now();
        DB::table('admin_permissions')->where('id', $id)->update($data);
        Cache::forget('admin:permission:module_map');
        return $this->success(null, '更新成功');
    }

    public function permissionDestroy($id) {
        $row = DB::table('admin_permissions')->where('id', $id)->first();
        if (!$row) return $this->error('权限点不存在', 404);
        DB::table('admin_permissions')->where('id', $id)->delete();
        Cache::forget('admin:permission:module_map');
        return $this->success(null, '删除成功（该路径段将回退到内置默认映射）');
    }

    // 兼容方法
    /**
     * 后台侧边栏导航树（J-04：admin_menus 成为侧边栏唯一真源）。
     *
     * 只返回 status=1 的记录，按 parent_id 递归组树，前端据此渲染任意层级的菜单。
     * 特意不挂 permission:auto —— 菜单是所有管理员都要看的骨架，按权限裁剪菜单是
     * 另一件事（菜单里带 permission 字段），不要在这里用接口级 403 把整棵侧栏关掉。
     */
    public function navigation()
    {
        $rows = DB::table('admin_menus')
            ->where('status', 1)
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'parent_id', 'name', 'path', 'icon', 'sort', 'module']);

        // 菜单归属模块：模块停用（或被依赖拖停）时，它的菜单连同子项一起不出现，
        // 这样「商城整包停用」不是靠人手工去藏菜单，而是模块状态自己长出来的结果。
        $modules = app(\App\Core\Module\ModuleManager::class);
        $kept = [];
        foreach ($rows as $row) {
            $mod = (string) ($row->module ?? '');
            if ($mod === '' || $modules->isEnabled($mod)) {
                $kept[(int) $row->id] = $row;
            }
        }

        // 父链断裂的行直接丢掉，避免「父菜单没了、子菜单升成一级」的怪菜单。
        // 必须迭代到不动点：父被剔除后，它的孙辈也要跟着掉，只跑一遍会漏。
        do {
            $before = count($kept);
            $kept = array_filter($kept, function ($row) use ($kept) {
                $parentId = (int) $row->parent_id;
                return $parentId === 0 || isset($kept[$parentId]);
            });
        } while (count($kept) < $before);

        $nodes = [];
        foreach ($kept as $row) {
            $row->children = [];
            $nodes[(int) $row->id] = $row;
        }

        $roots = [];
        foreach ($nodes as $id => $node) {
            $parentId = (int) $node->parent_id;
            if ($parentId && isset($nodes[$parentId])) {
                $nodes[$parentId]->children[] = $node;
            } else {
                $roots[] = $node;
            }
        }

        return $this->success($roots);
    }

    public function index(Request $request) { return $this->roleList($request); }
}
