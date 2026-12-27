<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Modules\Admin\Models\Admin;
use Symfony\Component\HttpFoundation\Response;

/**
 * 路径守卫：所有 /api/v1/admin/* 接口（除 /admin/login 外）
 * 必须是 Admin 模型（即通过 /admin/login 签发的 token）才能访问。
 *
 * 这是一道兜底防线，防止只挂了 auth:sanctum 而漏挂 permission:auto 的路由
 * 被普通顾客 token 横向越权调用。
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path(); // e.g. api/v1/admin/finance/withdraw

        // 只守卫 admin 命名空间
        if (!str_starts_with($path, 'api/v1/admin/') && $path !== 'api/v1/admin') {
            return $next($request);
        }

        // 登录接口本身公开（已在路由组外）
        if ($path === 'api/v1/admin/login') {
            return $next($request);
        }

        $user = $request->user();

        // 未登录由 auth:sanctum 负责拦；这里只拦"登录了但不是 Admin"的情况
        if ($user && !$user instanceof Admin) {
            return response()->json([
                'code' => 403,
                'message' => '需要管理员账号访问',
            ], 403);
        }

        return $next($request);
    }
}
