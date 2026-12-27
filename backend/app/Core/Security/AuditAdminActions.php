<?php

namespace App\Core\Security;

use Closure;
use Illuminate\Http\Request;

/**
 * 后台写操作自动审计（P-03）
 *
 * 只拦「改了东西」的请求（POST / PUT / PATCH / DELETE），GET 一律不记。
 * 这样不用每个控制器记得写一行，新加的模块、新加的功能自动被覆盖。
 * 记完就放行，不改变响应。
 */
class AuditAdminActions
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        // 登录本身在 AuthController 里单独记（那时还没有身份，且要区分成功失败）
        if (str_ends_with(trim($request->path(), '/'), 'admin/login')) {
            return $response;
        }

        // 模块安装/卸载/预检由 ModuleController 自己写（能记清模块名与文件数），
        // 中间件若也记就会一条动作两条日志。
        if (preg_match('#^api/v1/admin/modules/(upload|preflight|[^/]+)$#', trim($request->path(), '/'))) {
            return $response;
        }

        // 只记成功的写操作；422 / 403 / 500 不记，避免把失败尝试混进「谁改了什么」
        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        try {
            AuditLog::fromRequest($request, $request->user());
        } catch (\Throwable $e) {
            logger()->error('audit middleware failed: ' . $e->getMessage());
        }

        return $response;
    }
}
