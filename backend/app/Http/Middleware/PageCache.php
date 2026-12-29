<?php

namespace App\Http\Middleware;

use App\Core\Content\ContentVersion;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * 前台整页缓存（O-04）
 *
 * 只缓存「访客能看到的完整 HTML」：
 *   - 只处理 GET；带查询串、带登录态的请求一律跳过
 *   - 只缓存 200、非重定向、非预览页
 *   - 缓存键 = 路径 + 内容/导航/主题三个版本号（版本一变，旧键自然失效）
 *
 * 失效不做「清全站」：内容保存、菜单/小工具变动、主题切换各 bump 一个版本号，
 * 相关页面的键就换了。TTL 兜底，版本号漏 bump 时最多半小时后自愈。
 */
class PageCache
{
    protected const TTL = 1800; // 30 分钟

    /** 这些路径永不缓存：后台、接口、预览、登录、附件下载 */
    protected array $skipPrefixes = [
        'api/', 'admin/', 'preview/', 'search', 'login', 'logout',
        'attachment/', 'storage/', 'sitemap', 'robots', 'healthz', 'embed/',
        'up', 'livewire/',
        // 值守台：页面里全是登录后才该看的机台与报警，绝不能进共享整页缓存
        'hmi',
    ];

    public function handle(Request $request, Closure $next)
    {
        if (!$this->shouldCache($request)) {
            return $next($request);
        }

        $key = $this->key($request);
        $hit = Cache::get($key);

        if (is_string($hit) && $hit !== '') {
            return response($hit, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'X-TLLOS-Cache' => 'HIT',
                'Cache-Control' => 'public, max-age=60',
            ]);
        }

        $response = $next($request);

        // 只缓存「干净的 200 HTML」：预览页、错误页、跳转都不进缓存。
        // 带 `Cache-Control: private/no-store` 的响应也不进——密码保护内容就靠这条：
        // 解锁后的页面只给当前会话看，绝不能落进共享缓存再发给别人。
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));

        if (
            $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && $response->headers->get('X-TLLOS-Cache') === null
            && !str_contains($cacheControl, 'no-store')
            && !str_contains($cacheControl, 'private')
            && !$request->session()->has('flash_notice')
        ) {
            $body = $response->getContent();
            if (is_string($body) && strlen($body) > 512) {
                Cache::put($key, $body, self::TTL);
                $response->headers->set('X-TLLOS-Cache', 'MISS');
            }
        }

        return $response;
    }

    protected function shouldCache(Request $request): bool
    {
        if (!$request->isMethod('GET')) {
            return false;
        }

        // 带登录态 / 预览 / 调试 / 带查询串，一律走实时渲染
        if ($request->query->count() > 0) {
            return false;
        }

        if (auth()->guard('web')->check() || auth()->guard('sanctum')->check()) {
            return false;
        }

        if ($request->hasHeader('Authorization') || $request->cookie('tllos_preview')) {
            return false;
        }

        $path = ltrim($request->path(), '/');

        foreach ($this->skipPrefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix)) {
                return false;
            }
        }

        return true;
    }

    protected function key(Request $request): string
    {
        $path = ltrim($request->path(), '/');
        $host = $request->getHost();

        return 'tllos:page:' . md5($host . '|' . $path) . ':' . ContentVersion::stamp();
    }
}
