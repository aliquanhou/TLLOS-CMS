<?php

namespace App\Http\Middleware;

use App\Core\I18n\LocaleManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * 站点语言解析（多语言地基 G-I18N）
 *
 * 挂在 web 组、PageCache 之前：
 *   - 带语言前缀的请求（/en/articles）按前缀定语言；
 *   - 无前缀请求走本站默认语言；
 *   - 前缀语言必须在本站启用清单里，否则 404（不是静默回落，避免 /fr/ 这种
 *     URL 被搜索引擎当成重复内容收录）。
 *
 * 只作用于前台 web 路由；api 组不带本中间件，接口语言由请求方显式声明。
 */
class SetSiteLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $manager = app(LocaleManager::class);

        $code = $request->route('locale');
        $locale = null;

        if (is_string($code) && $code !== '') {
            $locale = $manager->localeOf($code);

            // 认识这个语言，但本站没启用 → 404
            if ($locale === null || !$manager->isEnabled($locale)) {
                abort(404);
            }

            // 语言前缀是路由脚手架，不是业务参数。
            // 控制器方法的 string 参数是按位置从路由参数里取的，locale 排在最前，
            // 会把 /en/post/{slug} 的 slug 顶成 "en"（实测：/en/post/xxx 全部 404，$slug === 'en'）。
            // 语言已解析进 App::getLocale()，这里把脚手架参数摘掉，控制器看到的就是干净的 {slug}。
            if ($request->route() && method_exists($request->route(), 'forgetParameter')) {
                $request->route()->forgetParameter('locale');
            }
        }

        if ($locale === null) {
            $locale = $manager->defaultLocale();
        }

        app()->setLocale($locale);
        Carbon::setLocale(str_replace('_', '-', $locale));

        // 主题模板直接用：$site_locale / $site_locales / $site_dir
        view()->share('site_locale', $locale);
        view()->share('site_dir', (string) ($manager->registry()->all()[$locale]['direction'] ?? 'ltr'));
        view()->share('site_locales', $manager->switcher());
        view()->share('site_default_locale', $manager->defaultLocale());
        view()->share('site_locale_manager', $manager);

        return $next($request);
    }
}
