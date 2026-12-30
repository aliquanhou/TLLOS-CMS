<?php

namespace App\Modules\Seo\Http\Middleware;

use App\Modules\Seo\Support\SeoPublic;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 后台「301/302 跳转」的执行者。
 *
 * 为什么做成全局中间件而不是塞进某个控制器：
 *   跳转表是站级配置，可能落在任何路径上（/old-url、/shop/xxx、迁移遗留的 tag 页）。
 *   放进某一个控制器的分支里，就只能管那一条路由，等于残废。
 *
 * 安全边界：
 *   - 只处理 GET/HEAD，POST 一律放行（不能让表单提交被 301 掉）。
 *   - 带扩展名的静态资源、/api/、/admin、/assets/、/storage/ 直接跳过，省一次查询。
 *   - SeoPublic 内部已 try/catch，表不存在或 DB 异常时静默放行。
 */
class SeoRedirect
{
    private const SKIP_PREFIXES = ['/api/', '/admin', '/build/', '/assets/', '/storage/', '/vendor/', '/livewire/'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $next($request);
        }

        $path = $request->getPathInfo();

        if ($path !== '/' && preg_match('~\.[a-z0-9]{2,5}$~i', $path)) {
            return $next($request);
        }

        foreach (self::SKIP_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return $next($request);
            }
        }

        $hit = SeoPublic::redirectFor($path);

        if ($hit !== null) {
            return redirect($hit['to'], $hit['code']);
        }

        return $next($request);
    }
}
