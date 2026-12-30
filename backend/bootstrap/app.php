<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // 中间件别名
        $middleware->alias([
            'api.cache'  => \App\Http\Middleware\ApiCache::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'capability' => \App\Http\Middleware\CheckCapability::class,
            'page.cache' => \App\Http\Middleware\PageCache::class,
            'site.locale' => \App\Http\Middleware\SetSiteLocale::class,
            // 值守台（hmi 模块）的登录守卫：session 里存管理员，与 SPA 的 sanctum 两套并存
            'hmi.auth'   => \App\Modules\HmiStation\Http\Middleware\HmiAuth::class,
        ]);

        // 多语言：先定语言（含 URL 前缀校验），再交给整页缓存。
        // 顺序不能反——缓存键按 URL 区分，但模板渲染依赖已设好的 locale。
        $middleware->appendToGroup('web', \App\Http\Middleware\SetSiteLocale::class);

        // SEO 模块的 301/302 跳转表（模块停用后本行仍存在，但 SeoPublic 检测不到表就静默放行，
        // 不会把站点打坏）
        $middleware->appendToGroup('web', \App\Modules\Seo\Http\Middleware\SeoRedirect::class);

        // O-04：前台整页缓存。挂在 web 组末尾（前面各层都跑完再决定要不要吐缓存），
        // 只对 GET、无查询串、无登录态的请求生效，后台与接口不受影响。
        $middleware->appendToGroup('web', \App\Http\Middleware\PageCache::class);

        // 全局挂到 api 组：
        // 1) API 响应缓存
        // 2) 管理员路径守卫：/api/v1/admin/* 必须是 Admin 模型
        // 3) 商户路径守卫：/api/v1/merchant/* 必须有绑定店铺
        $middleware->appendToGroup('api', \App\Http\Middleware\ApiCache::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\EnsureAdmin::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\EnsureMerchant::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        /**
         * 404 也走模板层级（T-01）
         *
         * WordPress 的 404 是 get_404_template()，主题能接管；Laravel 默认直接吐
         * errors/404。这里把 404 交回 TemplateResolver：主题放 404.blade.php 就接管，
         * 没放就落内核的 errors/404；响应头带 X-TLLOS-Template，能查到底谁在管。
         */
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                // 未匹配的接口必须给 JSON：默认的 HTML 404 会让 SDK / 调用方解析失败
                return response()->json(['code' => 404, 'message' => '接口不存在', 'data' => null], 404);
            }

            $resolver = app(\App\Core\Theme\TemplateResolver::class);
            $template = $resolver->resolveOr(['404'], 'errors/404');
            if (!$resolver->exists($template) && $template === '404') {
                $template = 'errors/404';
            }

            return response()
                ->view($template, [], 404)
                ->header('X-TLLOS-Template', $template . '@' . (string) $resolver->owner($template));
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['code' => 401, 'message' => '未登录或登录已过期'], 401);
            }
        });

        // 校验失败统一成 {code,message,data,errors}：默认只有 {message,errors}，调用方拿不到 code
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'code' => 422,
                    'message' => $e->getMessage(),
                    'data' => null,
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        // 限流必须是 JSON：默认返回的 HTML 429 页面前端解析不了，只会显示“发送失败”
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $retry = (int) ($e->getHeaders()['Retry-After'] ?? 60);
                return response()->json([
                    'code' => 429,
                    'message' => '操作太频繁了，请 ' . max(1, $retry) . ' 秒后再试',
                    'data' => null,
                ], 429);
            }
        });
    })->create();
