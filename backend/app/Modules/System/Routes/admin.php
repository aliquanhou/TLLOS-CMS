<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('system')->middleware(['permission:auto'])->group(function () {

    Route::get('/config', [App\Modules\System\Controllers\SystemController::class, 'getConfig']);

    Route::post('/config', [App\Modules\System\Controllers\SystemController::class, 'saveConfig']);

    Route::get('/express', [App\Modules\System\Controllers\SystemController::class, 'expressList']);

    Route::post('/express', [App\Modules\System\Controllers\SystemController::class, 'expressStore']);

    Route::put('/express/{id}', [App\Modules\System\Controllers\SystemController::class, 'expressUpdate']);

    Route::delete('/express/{id}', [App\Modules\System\Controllers\SystemController::class, 'expressDestroy']);

    Route::get('/logs', [App\Modules\System\Controllers\SystemController::class, 'logList']);
    Route::get('/logs/facets', [App\Modules\System\Controllers\SystemController::class, 'logFacets']);

    // E-05：核心更新检查（只查不装）
    Route::get('/update/check', [App\Modules\System\Controllers\SystemController::class, 'updateCheck']);

});

Route::prefix('modules')->middleware(['permission:auto'])->group(function () {
    Route::get('/', [App\Modules\System\Controllers\ModuleController::class, 'index']);
    Route::get('/bundles', [App\Modules\System\Controllers\ModuleController::class, 'bundles']);
    Route::get('/installs', [App\Modules\System\Controllers\ModuleController::class, 'installs']);
    // E-04：模块市场（清单 + 一键安装，安装走与上传相同的闸门）
    Route::get('/market', [App\Modules\System\Controllers\ModuleController::class, 'market']);
    Route::post('/market/install', [App\Modules\System\Controllers\ModuleController::class, 'marketInstall']);
    Route::post('/preflight', [App\Modules\System\Controllers\ModuleController::class, 'preflight']);
    Route::post('/upload', [App\Modules\System\Controllers\ModuleController::class, 'upload']);

    // 业务包整包装卸：商城这类"一整块业务"一次装/卸，不等同于单个模块
    // 注意顺序：/packages/* 必须排在 /{key} 之前，否则 packages 会被当成模块 key
    Route::get('/packages', [App\Modules\System\Controllers\ModuleController::class, 'packages']);
    Route::post('/packages/preflight', [App\Modules\System\Controllers\ModuleController::class, 'packagePreflight']);
    Route::post('/packages/upload', [App\Modules\System\Controllers\ModuleController::class, 'packageUpload']);
    Route::delete('/packages/{key}', [App\Modules\System\Controllers\ModuleController::class, 'packageUninstall']);

    Route::delete('/{key}', [App\Modules\System\Controllers\ModuleController::class, 'uninstall']);
    Route::put('/bundles/{name}/toggle', [App\Modules\System\Controllers\ModuleController::class, 'toggleBundle']);
    Route::put('/{key}/toggle', [App\Modules\System\Controllers\ModuleController::class, 'toggle']);
});

Route::prefix('docs')->middleware(['permission:auto'])->group(function () {
    Route::get('/{module}', [App\Modules\System\Controllers\DocController::class, 'show']);
    Route::get('/{module}/all-list', [App\Modules\System\Controllers\DocController::class, 'list']);
    Route::get('/{module}/{page}', [App\Modules\System\Controllers\DocController::class, 'show']);
});

Route::prefix('help')->middleware(['permission:auto'])->group(function () {
    Route::get('/{module}', [App\Modules\System\Controllers\HelpController::class, 'show']);
    Route::get('/{module}/all-list', [App\Modules\System\Controllers\HelpController::class, 'list']);
    Route::get('/{module}/{page}', [App\Modules\System\Controllers\HelpController::class, 'show']);
    Route::put('/{module}/{page}', [App\Modules\System\Controllers\HelpController::class, 'update']);
});

Route::middleware(['permission:auto'])->prefix('dashboard')->group(function () {
    Route::get('/overview', [\App\Modules\System\Controllers\DashboardController::class, 'overview']);
    Route::get('/site-overview', [\App\Modules\System\Controllers\DashboardController::class, 'siteOverview']);
    Route::get('/stats', [\App\Modules\System\Controllers\DashboardController::class, 'overview']);
    Route::get('/order-trend', [\App\Modules\System\Controllers\DashboardController::class, 'orderTrend']);
    Route::get('/sales-trend', [\App\Modules\System\Controllers\DashboardController::class, 'orderTrend']);
    Route::get('/recent-orders', [\App\Modules\System\Controllers\DashboardController::class, 'recentOrders']);
    Route::get('/merchant-ranking', [\App\Modules\System\Controllers\DashboardController::class, 'merchantRanking']);
    Route::get('/product-ranking', [\App\Modules\System\Controllers\DashboardController::class, 'productRanking']);
    Route::get('/user-activity', [\App\Modules\System\Controllers\DashboardController::class, 'userActivity']);
    Route::get('/category-stats', [\App\Modules\System\Controllers\DashboardController::class, 'categoryStats']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('operation-logs', [App\Modules\System\Controllers\OperationLogController::class, 'index']);

});


// 钩子诊断（G-03）
Route::get('/hooks', [App\Modules\System\Controllers\HookController::class, 'index']);

// ---- 由 routes/api/v1.php 迁入（P-03 二期）：设置 / 数据字典 / 地区 ----
Route::middleware(['permission:auto'])->group(function () {

    Route::prefix('settings')->group(function () {

        Route::get('/', [\App\Modules\System\Controllers\AdminSettingController::class, 'index']);

        Route::get('{id}', [\App\Modules\System\Controllers\AdminSettingController::class, 'show']);

        Route::post('/', [\App\Modules\System\Controllers\AdminSettingController::class, 'store']);

        Route::put('{id}', [\App\Modules\System\Controllers\AdminSettingController::class, 'update']);

        Route::delete('{id}', [\App\Modules\System\Controllers\AdminSettingController::class, 'destroy']);

    });

    Route::prefix('dicts')->group(function () {

        Route::get('/', [\App\Modules\System\Controllers\AdminDictController::class, 'index']);

        Route::get('{id}', [\App\Modules\System\Controllers\AdminDictController::class, 'show']);

        Route::post('/', [\App\Modules\System\Controllers\AdminDictController::class, 'store']);

        Route::put('{id}', [\App\Modules\System\Controllers\AdminDictController::class, 'update']);

        Route::delete('{id}', [\App\Modules\System\Controllers\AdminDictController::class, 'destroy']);

    });

    Route::prefix('areas')->group(function () {

        Route::get('/', [\App\Modules\System\Controllers\AdminAreaController::class, 'index']);

        Route::get('{id}', [\App\Modules\System\Controllers\AdminAreaController::class, 'show']);

        Route::post('/', [\App\Modules\System\Controllers\AdminAreaController::class, 'store']);

        Route::put('{id}', [\App\Modules\System\Controllers\AdminAreaController::class, 'update']);

        Route::delete('{id}', [\App\Modules\System\Controllers\AdminAreaController::class, 'destroy']);

    });

});
