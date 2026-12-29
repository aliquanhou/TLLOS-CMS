<?php

namespace App\Modules\HmiStation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 值守台登录守卫。
 *
 * 为什么不直接用 CMS 后台的 sanctum：后台是 SPA，令牌在 localStorage；
 * 值守台是服务端渲染的页面，用 session 更合适，也不需要把令牌放进浏览器。
 *
 * 登录身份就是 admins 表里的管理员（同一个账号密码），
 * 所以停用某个管理员，值守台同时进不去。
 */
class HmiAuth
{
    public const SESSION_KEY = 'hmi_admin';

    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->session()->get(self::SESSION_KEY);

        if (!is_array($admin) || empty($admin['id'])) {
            if ($request->expectsJson()) {
                return response()->json(['code' => 401, 'message' => '请先登录值守台', 'data' => null], 401);
            }

            return redirect('/hmi/login?next=' . urlencode($request->getRequestUri()));
        }

        // 只读也要有时效：管理员被禁用后，旧 session 不能一直有效
        if (($admin['status'] ?? 1) !== 1) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect('/hmi/login');
        }

        $request->attributes->set('hmi_admin', $admin);

        return $next($request);
    }

    /**
     * W4-3：两级权限（view / operate）。
     *
     * 复用 CMS 自己的角色表 admin_roles.permissions —— 不另造一套用户体系，
     * 否则同一个车间主任要在两个地方各配一次权限，早晚配不一致。
     *
     * 判定口径（宁可放行也不锁死自己人）：
     *   - 没有角色表、角色不存在、角色没配 permissions（空数组）→ 放行（老站点兼容）
     *   - permissions 里有 `*` 或 `hmi.operate` → 放行
     *   - permissions 非空但没这两个 → 只读，处置按钮不给点
     * 想让某个人只看不动，给他一个只含 `hmi.view` 的角色即可。
     */
    public static function canOperate(array $admin): bool
    {
        $roleId = (int) ($admin['role_id'] ?? 0);
        if ($roleId <= 0) {
            return true;
        }

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('admin_roles')) {
                return true;
            }

            $role = \Illuminate\Support\Facades\DB::table('admin_roles')->where('id', $roleId)->first();
            if (!$role) {
                return true;
            }

            $perms = json_decode((string) ($role->permissions ?? ''), true);
            if (!is_array($perms) || $perms === []) {
                return true;
            }

            return in_array('*', $perms, true) || in_array('hmi.operate', $perms, true);
        } catch (\Throwable) {
            return true;
        }
    }
}
