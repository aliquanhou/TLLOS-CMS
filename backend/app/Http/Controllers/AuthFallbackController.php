<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * 未登录兜底接口。
 *
 * auth 中间件在未认证时会把请求重定向到名为 login 的路由；API 场景下直接返回 401 JSON。
 * 原先这是 routes/api/v1.php 里的闭包，闭包无法被 route:cache 序列化，
 * 会让 `php artisan route:cache` 报 "Unable to prepare route [api/v1/login] for serialization"，
 * 故改为控制器（P-03）。
 *
 * 故意不继承任何基类：这条路由必须在模块全部停用、配置全部异常时依然可用。
 */
class AuthFallbackController
{
    public function login(): JsonResponse
    {
        return response()->json(['code' => 401, 'message' => '未登录或登录已过期'], 401);
    }
}
