<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware([\App\Http\Middleware\ApiCache::class])->prefix('articles')->group(function () {
    Route::get('/', [\App\Modules\Application\Controllers\ApplicationController::class, 'userArticles']);
    Route::get('/categories', [\App\Modules\Application\Controllers\ApplicationController::class, 'userArticleCategories']);
    Route::get('/{id}', [\App\Modules\Application\Controllers\ApplicationController::class, 'userArticleDetail']);
});

Route::middleware([\App\Http\Middleware\ApiCache::class])->prefix('notices')->group(function () {
    Route::get('/', [\App\Modules\Application\Controllers\ApplicationController::class, 'userNotices']);
    Route::get('/{id}', [\App\Modules\Application\Controllers\ApplicationController::class, 'userNoticeDetail']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(\App\Http\Middleware\ApiCache::class)->get('hot-search', [\App\Modules\Application\Controllers\ApplicationController::class, 'hotSearchKeywords']);

