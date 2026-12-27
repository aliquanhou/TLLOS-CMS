<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('application')->middleware(['permission:auto'])->group(function () {

    Route::get('/deposit', [App\Modules\Application\Controllers\ApplicationController::class, 'depositList']);

    Route::get('/material', [App\Modules\Application\Controllers\ApplicationController::class, 'materialList']);

    Route::get('/article', [App\Modules\Application\Controllers\ApplicationController::class, 'articleList']);

    Route::post('/article', [App\Modules\Application\Controllers\ApplicationController::class, 'articleStore']);

    Route::put('/article/{id}', [App\Modules\Application\Controllers\ApplicationController::class, 'articleUpdate']);

    Route::delete('/article/{id}', [App\Modules\Application\Controllers\ApplicationController::class, 'articleDestroy']);

    Route::get('/article-categories', [App\Modules\Application\Controllers\ApplicationController::class, 'articleCategories']);

    Route::get('/notice', [App\Modules\Application\Controllers\ApplicationController::class, 'noticeList']);

    Route::post('/notice', [App\Modules\Application\Controllers\ApplicationController::class, 'noticeStore']);

    Route::put('/notice/{id}', [App\Modules\Application\Controllers\ApplicationController::class, 'noticeUpdate']);

    Route::delete('/notice/{id}', [App\Modules\Application\Controllers\ApplicationController::class, 'noticeDestroy']);

    Route::get('/kefu', [App\Modules\Application\Controllers\ApplicationController::class, 'kefuSetting']);

    Route::post('/kefu', [App\Modules\Application\Controllers\ApplicationController::class, 'kefuSave']);

    Route::get('/collect', [App\Modules\Application\Controllers\ApplicationController::class, 'collectList']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('gathers', [\App\Modules\Application\Controllers\GatherController::class,'index']);

    Route::post('gathers', [\App\Modules\Application\Controllers\GatherController::class,'store']);

    Route::put('gathers/{id}', [\App\Modules\Application\Controllers\GatherController::class,'update']);

    Route::delete('gathers/{id}', [\App\Modules\Application\Controllers\GatherController::class,'destroy']);

    Route::post('gathers/{id}/run', [\App\Modules\Application\Controllers\GatherController::class,'run']);

});

// ---- 由 routes/api/v1.php 迁入（P-03 二期）：文章资讯 / 消息管理 ----
Route::middleware(['permission:auto'])->group(function () {

    Route::middleware(\App\Http\Middleware\ApiCache::class)->prefix('articles')->group(function () {

        Route::get('/', [\App\Modules\Application\Controllers\AdminArticleController::class, 'index']);

        Route::get('{id}', [\App\Modules\Application\Controllers\AdminArticleController::class, 'show']);

        Route::post('/', [\App\Modules\Application\Controllers\AdminArticleController::class, 'store']);

        Route::put('{id}', [\App\Modules\Application\Controllers\AdminArticleController::class, 'update']);

        Route::delete('{id}', [\App\Modules\Application\Controllers\AdminArticleController::class, 'destroy']);

    });

    Route::middleware(\App\Http\Middleware\ApiCache::class)->prefix('notices')->group(function () {

        Route::get('/', [\App\Modules\Application\Controllers\AdminNoticeController::class, 'index']);

        Route::get('{id}', [\App\Modules\Application\Controllers\AdminNoticeController::class, 'show']);

        Route::post('/', [\App\Modules\Application\Controllers\AdminNoticeController::class, 'store']);

        Route::put('{id}', [\App\Modules\Application\Controllers\AdminNoticeController::class, 'update']);

        Route::delete('{id}', [\App\Modules\Application\Controllers\AdminNoticeController::class, 'destroy']);

    });

});
