<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 后台权限校验
 *
 * 判定顺序（P-01 改造后）：
 *   1. 显式传入权限点（permission:xxx）→ 直接用
 *   2. 字典表 admin_permissions（module 列 = 路径首段），5 分钟缓存，运营可改
 *   3. config/permission_map.php 内置兜底（字典表不可用/未登记时）
 *   4. 都未命中 → 默认拒绝（安全优先）
 *
 * 因此新增后台模块只需登记字典或 config，不需要改本文件。
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next, $permission = null)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['code' => 401, 'message' => '未登录或登录已过期'], 401);
        }

        // 超级管理员（role_id=1）跳过权限检查
        if ($user->role_id == 1) {
            return $next($request);
        }

        $module = null;

        if ($permission && $permission !== 'auto') {
            $requiredPermission = $permission;
        } else {
            $path = $request->path(); // 如 api/v1/admin/products
            $segments = explode('/', $path);

            $adminIndex = array_search('admin', $segments);
            if ($adminIndex !== false && isset($segments[$adminIndex + 1])) {
                $module = $segments[$adminIndex + 1];
            }

            // profile / logout 等公共路径所有登录用户可访问
            if ($module && in_array($module, (array) config('permission_map.public', ['profile', 'logout']), true)) {
                return $next($request);
            }

            $requiredPermission = $module ? $this->resolvePermission($module) : null;
        }

        // 没有映射到权限，默认拒绝（安全优先）
        if (!$requiredPermission) {
            return response()->json([
                'code' => 403,
                'message' => '无权限访问该资源（未定义权限规则）',
            ], 403);
        }

        $role = DB::table('admin_roles')->where('id', $user->role_id)->first();

        if (!$role) {
            return response()->json(['code' => 403, 'message' => '角色不存在，无权限访问'], 403);
        }

        $permissions = json_decode($role->permissions, true);
        if (!is_array($permissions)) {
            $permissions = [];
        }

        if (!in_array($requiredPermission, $permissions)) {
            return response()->json([
                'code' => 403,
                'message' => '无权限访问该资源（需要权限：' . $requiredPermission . '）',
            ], 403);
        }

        return $next($request);
    }

    /**
     * 路径首段 → 权限点
     * 字典表优先，config 兜底，字典故障不影响业务。
     */
    protected function resolvePermission(string $module): ?string
    {
        $map = $this->dictMap();

        if (isset($map[$module])) {
            return $map[$module];
        }

        return config('permission_map.modules.' . $module);
    }

    /** 字典表映射（短时缓存；字典变更接口会主动 forget） */
    protected function dictMap(): array
    {
        return Cache::remember('admin:permission:module_map', 300, function () {
            try {
                if (!Schema::hasTable('admin_permissions')) {
                    return [];
                }

                return DB::table('admin_permissions')
                    ->where('status', 1)
                    ->whereNotNull('module')
                    ->where('module', '<>', '')
                    ->pluck('code', 'module')
                    ->toArray();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }
}
