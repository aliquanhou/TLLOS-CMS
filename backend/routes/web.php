<?php

use App\Core\I18n\LocaleManager;
use Illuminate\Support\Facades\Route;

/*
| 站点前台路由
|
| 分两类：
|   A. 系统级（与语言无关）—— healthz / install / sitemap / robots / download
|   B. 内容页（随语言变化）—— 见 routes/site.php
|
| 内容页注册两遍：
|   带前缀：/{locale}/…（en、zh），先注册，且 where 限定只认 supported 的短码，
|           所以 /post/abc 不会被当成 locale=post 吃掉；
|   无前缀：/…（本站默认语言）。
|
| 语言是否「本站启用」由中间件 site.locale 判断，未启用直接 404，
| 不会静默回落到默认语言（避免 /fr/… 被搜索引擎当重复内容收录）。
*/

// ---------------------------------------------------------------- A. 系统级

// 健康检查（V-04）：放在 /{type} 通配之前，避免被当成内容类型
Route::get('/healthz', [\App\Modules\System\Controllers\HealthController::class, 'index']);

// Web 安装向导（V-01）：只有 TLLOS_ALLOW_INSTALL=1 且没有 install.lock 时才存在，否则 404
Route::get('/install', [\App\Http\Controllers\InstallController::class, 'index']);
Route::post('/install', [\App\Http\Controllers\InstallController::class, 'store']);

Route::get('/download', [\App\Http\Controllers\DownloadController::class, 'page']);
Route::get('/download/apk', [\App\Http\Controllers\DownloadController::class, 'apk']);

// W-07：站点地图与 robots（按默认语言输出，多语言 hreflang 在 sitemap 内标注）
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index']);
Route::get('/robots.txt', [\App\Http\Controllers\SitemapController::class, 'robots']);

// 分享短链：/s/pnw → /shop/pattern/1484，发微信、QQ 时链接短、不被截断。
// 必须放在 /{locale}/ 和站点通配之前，否则会被当成内容类型。
// 抓取器（WhatsApp / Facebook / X…）访问时，ShortLinkController 直接返回 og 卡片。
Route::get('/s/{code}/card', [\App\Http\Controllers\ShareCardController::class, 'image'])
    ->where('code', '[A-Za-z0-9]{1,12}');

Route::get('/s/{code}', [\App\Http\Controllers\ShortLinkController::class, 'go'])
    ->where('code', '[A-Za-z0-9]{1,12}');

// ------------------------------------------------- A2. 模块自带前台页面（模块包 Routes/web.php）
// 必须挂在 site.php 之前：下面内容页里的 /{type} 通配会把 /hmi 当成内容类型吃掉。
// 模块停用后 routeFiles() 不再返回它，页面随之消失，不在主题里留残迹。
foreach (app(\App\Core\Module\ModuleManager::class)->routeFiles('web') as $mf) {
    Route::middleware('web')->group($mf['file']);
}

// ---------------------------------------------------------------- B. 内容页（多语言）

$site = require __DIR__ . '/site.php';

$codes = array_values(array_filter(app(LocaleManager::class)->allCodes()));

if ($codes !== []) {
    // 带语言前缀的先注册：/en/articles、/zh/post/foo
    Route::group([
        'prefix'     => '{locale}',
        'where'      => ['locale' => implode('|', $codes)],
        'middleware' => 'site.locale',
    ], $site);
}

// 默认语言：无前缀 /articles、/post/foo
Route::middleware('site.locale')->group($site);
