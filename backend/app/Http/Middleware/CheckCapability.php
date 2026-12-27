<?php

namespace App\Http\Middleware;

use App\Core\Permission\CapabilityService;
use Closure;
use Illuminate\Http\Request;

/**
 * 动作级能力校验（W-09）
 *
 * 用法：Route::post(...)->middleware('capability:edit_posts')
 * 规则：
 *   - 未登录 → 401
 *   - 超级管理员（role_id=1）→ 放行
 *   - 角色没有该 cap → 403
 */
class CheckCapability
{
    public function handle(Request $request, Closure $next, $cap = null)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['code' => 401, 'message' => '未登录或登录已过期'], 401);
        }

        if ((int) $user->role_id === 1) {
            return $next($request);
        }

        if (!$cap || !app(CapabilityService::class)->has((int) $user->role_id, $cap)) {
            return response()->json([
                'code'    => 403,
                'message' => '没有该操作权限（' . ($cap ?: 'unknown') . '）',
                'data'    => null,
            ], 403);
        }

        return $next($request);
    }
}
