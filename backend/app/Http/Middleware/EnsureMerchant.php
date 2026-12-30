<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * 商户路径守卫：/api/v1/merchant/*（除 /merchant/login 外）
 * 必须是已关联店铺的用户（shops.user_id = users.id）才能访问。
 * 防止普通顾客 token 调用商户接口。
 */
class EnsureMerchant
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->path();

        if (!str_starts_with($path, 'api/v1/merchant/')) {
            return $next($request);
        }

        // 登录接口公开
        if ($path === 'api/v1/merchant/login') {
            return $next($request);
        }

        $user = $request->user();
        if (!$user) {
            return $next($request); // 未登录交给 auth:sanctum 拦
        }

        $shop = DB::table('shops')->where('user_id', $user->id)->first();
        if (!$shop) {
            return response()->json([
                'code' => 403,
                'message' => '需要商户账号访问',
            ], 403);
        }

        return $next($request);
    }
}
