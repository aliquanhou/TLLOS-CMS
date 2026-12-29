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
}
