<?php

use Illuminate\Support\Facades\Route;

/*
| 站点前台「内容页」路由（可多语言）
|
| 这里只放会随语言变化的页面：首页、文章、页面、归档、搜索、商城入口。
| 系统级路由（healthz / install / sitemap / robots / download）留在 web.php，
| 它们与语言无关，不能套语言前缀。
|
| 本文件被 web.php 注册两遍：
|   1) /{locale}/…   带语言前缀（en / zh）
|   2) /…            默认语言，无前缀
| 因此这里不能写死任何与语言有关的东西，一律走 App::getLocale()。
*/
return function (): void {

    // 首页
    Route::get('/', [\App\Modules\Content\Controllers\SiteHomeController::class, 'index']);

    // 旧首页地址兜底（/home /index /index.html → 首页，301，保留语种前缀）
    foreach (['/home', '/index', '/index.html'] as $legacyHome) {
        Route::get($legacyHome, [\App\Modules\Content\Controllers\SitePageController::class, 'homeAlias']);
    }

    // 服务端渲染的内容页：URL 规则与后台「访问地址」、sitemap 保持一致
    Route::get('/post/{slug}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'single'])
        ->where('slug', '[^/]+');
    Route::get('/page/{slug}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'single'])
        ->where('slug', '[^/]+');

    // C-09：内容访问密码（表单提交后进入 session，再重定向回原文）
    Route::post('/post/{slug}/unlock', [\App\Modules\Content\Controllers\ArticlePageController::class, 'unlock'])
        ->where('slug', '[^/]+');
    Route::post('/page/{slug}/unlock', [\App\Modules\Content\Controllers\ArticlePageController::class, 'unlock'])
        ->where('slug', '[^/]+');

    Route::get('/articles', [\App\Modules\Content\Controllers\ArticlePageController::class, 'archive']);

    // 归档的第 2 页起：/articles/page/2（WP 的 paged 语义）
    Route::get('/articles/page/{page}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'archive'])
        ->where('page', '[0-9]+');

    // 通用列表页：分类法归档、作者归档、日期归档、站内搜索
    Route::get('/taxonomy/{taxonomy}/{term}', [\App\Modules\Content\Controllers\SitePageController::class, 'taxonomy'])
        ->where('taxonomy', '[A-Za-z0-9_\-]+')->where('term', '[A-Za-z0-9_\-]+');
    Route::get('/author/{id}', [\App\Modules\Content\Controllers\SitePageController::class, 'author'])
        ->where('id', '[0-9]+');
    Route::get('/date/{year}/{month?}', [\App\Modules\Content\Controllers\SitePageController::class, 'date'])
        ->where('year', '[0-9]{4}')->where('month', '[0-9]{2}');
    Route::get('/search', [\App\Modules\Content\Controllers\SitePageController::class, 'search']);

    // 归档矩阵（S-04）
    Route::get('/archive', [\App\Modules\Content\Controllers\SitePageController::class, 'archiveMatrix']);

    // 内容预览：签名 URL（tllos:preview-link 生成），草稿/待审/定时/私有内容都靠它看效果
    Route::get('/preview/{id}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'preview'])
        ->where('id', '[0-9]+')
        ->middleware('signed')
        ->name('content.preview');

    // 免费花型库：同行免登录直接拿源文件（限流 + 下载记账）
    // 必须排在 /shop/{any} 之前，否则会被商城 SPA 的壳吃掉
    Route::get('/shop/free', [\App\Modules\Content\Controllers\FreePatternController::class, 'index']);
    Route::get('/shop/free/{id}/download', [\App\Modules\Content\Controllers\FreePatternController::class, 'download'])
        ->where('id', '[0-9]+')
        ->middleware('throttle:30,1');

    // 商城入口门：/shop 下的页面请求由平台决定吐不吐 SPA（静态资源由 nginx 直接出）
    Route::get('/shop', [\App\Modules\Content\Controllers\ShopEntryController::class, 'entry']);
    Route::get('/shop/{any}', [\App\Modules\Content\Controllers\ShopEntryController::class, 'entry'])
        ->where('any', '.*');

    // T-01 剩余几类页面：附件页、隐私政策、嵌入页
    Route::get('/attachment/{id}', [\App\Modules\Content\Controllers\SitePageController::class, 'attachment'])
        ->where('id', '[0-9]+');
    Route::get('/privacy', [\App\Modules\Content\Controllers\SitePageController::class, 'privacy']);
    Route::get('/embed/{id}', [\App\Modules\Content\Controllers\SitePageController::class, 'embed'])
        ->where('id', '[0-9]+');

    /*
    | 自定义内容类型的通配路由（C-01）
    |
    | 后台新建一个内容类型，前台立刻就有 /{type}/{slug} 详情和 /{type} 归档，
    | 不用改代码。放进控制器里再做类型校验：类型表里没有、停用了、或属于内置
    | post/page/product（它们有专用路由），一律 404。
    |
    | 必须放在最后：两段在前、一段在后，避免吃掉已有路由。
    */
    Route::get('/{type}/{slug}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'typedSingle'])
        ->where('type', '[a-z][a-z0-9_-]*')
        ->where('slug', '[^/]+');

    Route::get('/{type}', [\App\Modules\Content\Controllers\SitePageController::class, 'typeArchive'])
        ->where('type', '[a-z][a-z0-9_-]*');
};
