<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;

/**
 * 公开读接口缓存
 *
 * 安全原则（2026-12-25 重写）：
 * 1) 只缓存「公开白名单」路径，后台/会员/商户/订单/支付等一律不缓存；
 * 2) 带 Authorization / Cookie 的请求直接放行，既不命中也不写入缓存；
 * 3) 命中缓存只可能发生在无凭证的公开请求上，不会跨身份串数据；
 *
 * 旧实现用 fullUrl 做键且不区分身份，会把后台接口响应缓存后绕过鉴权中间件返回，
 * 属越权风险，已废弃。
 */
class ApiCache
{
    /** 缓存时长（秒） */
    protected int $cacheTime = 120;

    /**
     * 只缓存这些公开前缀（path 以 api/v1/ 开头）
     */
    protected array $allowPrefixes = [
        'api/v1/products',
        'api/v1/categories',
        'api/v1/patterns',
        'api/v1/banners',
        'api/v1/home',
        'api/v1/hot-searches',
        'api/v1/articles',
        'api/v1/notices',
        'api/v1/brands',
        'api/v1/search',
    ];

    public function handle(Request $request, Closure $next, $cacheTime = null)
    {
        // 只缓存 GET
        if (!$request->isMethod('GET')) {
            return $next($request);
        }

        // 带任何凭证的请求一律不缓存，杜绝越权与串号
        if ($request->headers->has('Authorization')
            || $request->headers->has('X-CEO-Token')
            || $request->cookies->count() > 0) {
            return $next($request);
        }

        $path = $request->path();

        $allowed = false;
        foreach ($this->allowPrefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                $allowed = true;
                break;
            }
        }

        // 非白名单（后台、会员中心、商户、订单、支付等）直接放行，不进缓存
        if (!$allowed) {
            return $next($request);
        }

        // 键必须带上语言：同一 URL 用 Accept-Language 切换语言时不能串缓存
        // 同时带商品数据代际：商品上下架/改价/改名后 product_list_version 递增，
        // 公开接口缓存立即整体换键，避免下架商品在 TTL 内仍可读。
        $version = (int) \Illuminate\Support\Facades\Cache::get('product_list_version', 1);
        $cacheKey = 'api_cache:pub:v' . $version . ':' . md5($request->fullUrl() . '|' . (string) $request->header('Accept-Language', ''));

        if (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            return response()->json($cached)
                ->header('X-Cache', 'HIT')
                ->header('X-Cache-TTL', $this->cacheTime)
                ->header('X-Cache-Version', (string) $version);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type', ''), 'application/json')) {
            $data = json_decode($response->getContent(), true);
            if (is_array($data) && ($data['code'] ?? null) === 200) {
                $ttl = $cacheTime ? (int) $cacheTime : $this->cacheTime;
                Cache::put($cacheKey, $data, $ttl);
                $response->header('X-Cache', 'MISS')->header('X-Cache-TTL', $ttl);
            }
        }

        return $response;
    }
}
