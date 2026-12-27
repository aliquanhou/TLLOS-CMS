<?php

use Illuminate\Support\Facades\Route;

/*
| 站点前台（内容系统为主，商城为可停用模块）
|
| 这里的路由次序就是站点的信息架构：
|   /              站点首页（内容内核渲染，主题接管版式）
|   /articles       内容归档
|   /post/{slug}    文章
|   /page/{slug}    页面
|   /shop/*         商城（业务包启用时才真的出 SPA，停用则出说明页）
|
| 商城不再是站点根路径的主人：它退到 /shop 下面，由平台的入口门判断开没开。
*/

Route::get('/', [\App\Modules\Content\Controllers\SiteHomeController::class, 'index']);

// 健康检查（V-04）：在 /{type} 通配之前注册，否则会被当成内容类型；PageCache 自身也跳过它
Route::get('/healthz', [\App\Modules\System\Controllers\HealthController::class, 'index']);

// Web 安装向导（V-01）：只有 TLLOS_ALLOW_INSTALL=1 且没有 install.lock 时才存在，否则 404
Route::get('/install', [\App\Http\Controllers\InstallController::class, 'index']);
Route::post('/install', [\App\Http\Controllers\InstallController::class, 'store']);

// 服务端渲染的内容页（2026-12-26）：URL 规则与后台「访问地址」、sitemap 保持一致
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

// 通用列表页（2026-12-27）：分类法归档、作者归档、日期归档、站内搜索
// 它们各有一套模板候选链，主题可以只改其中一类
Route::get('/taxonomy/{taxonomy}/{term}', [\App\Modules\Content\Controllers\SitePageController::class, 'taxonomy'])
    ->where('taxonomy', '[A-Za-z0-9_\-]+')->where('term', '[A-Za-z0-9_\-]+');
Route::get('/author/{id}', [\App\Modules\Content\Controllers\SitePageController::class, 'author'])
    ->where('id', '[0-9]+');
Route::get('/date/{year}/{month?}', [\App\Modules\Content\Controllers\SitePageController::class, 'date'])
    ->where('year', '[0-9]{4}')->where('month', '[0-9]{2}');
Route::get('/search', [\App\Modules\Content\Controllers\SitePageController::class, 'search']);

// 归档矩阵（S-04）：类型 / 分类 / 标签 / 作者 / 年月 五维可组合，任意维度都能叠加分页
Route::get('/archive', [\App\Modules\Content\Controllers\SitePageController::class, 'archiveMatrix']);

// 内容预览：签名 URL（tllos:preview-link 生成），草稿/待审/定时/私有内容都靠它看效果
Route::get('/preview/{id}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'preview'])
    ->where('id', '[0-9]+')
    ->middleware('signed')
    ->name('content.preview');

// 商城入口门：/shop 下的页面请求由平台决定吐不吐 SPA（静态资源由 nginx 直接出，不经过这里）
Route::get('/shop', [\App\Modules\Content\Controllers\ShopEntryController::class, 'entry']);
Route::get('/shop/{any}', [\App\Modules\Content\Controllers\ShopEntryController::class, 'entry'])
    ->where('any', '.*');

Route::get('/download', [\App\Http\Controllers\DownloadController::class, 'page']);
Route::get('/download/apk', [\App\Http\Controllers\DownloadController::class, 'apk']);

// W-07：站点地图与 robots
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index']);
Route::get('/robots.txt', [\App\Http\Controllers\SitemapController::class, 'robots']);

// T-01 剩余几类页面（2026-12-27）：附件页、隐私政策、嵌入页
Route::get('/attachment/{id}', [\App\Modules\Content\Controllers\SitePageController::class, 'attachment'])
    ->where('id', '[0-9]+');
Route::get('/privacy', [\App\Modules\Content\Controllers\SitePageController::class, 'privacy']);
Route::get('/embed/{id}', [\App\Modules\Content\Controllers\SitePageController::class, 'embed'])
    ->where('id', '[0-9]+');

// 归档的第 2 页起：/articles/page/2
Route::get('/articles/page/{page}', [\App\Modules\Content\Controllers\ArticlePageController::class, 'archive'])
    ->where('page', '[0-9]+');

/*
| 自定义内容类型的通配路由（2026-12-27，C-01）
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
