<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware([\App\Http\Middleware\ApiCache::class])->prefix('categories')->group(function () {
    Route::get('/', [\App\Modules\Product\Controllers\CategoryController::class, 'index']);
    Route::get('/tree', [\App\Modules\Product\Controllers\CategoryController::class, 'tree']);
});

Route::middleware([\App\Http\Middleware\ApiCache::class])->prefix('brands')->group(function () {
    Route::get('/', [\App\Modules\Product\Controllers\BrandController::class, 'index']);
    Route::get('/all', [\App\Modules\Product\Controllers\BrandController::class, 'all']);
});

Route::middleware([\App\Http\Middleware\ApiCache::class])->prefix('products')->group(function () {


    Route::get('/', [\App\Modules\Product\Controllers\ProductController::class, 'index']);

    Route::get('categories', [\App\Modules\Product\Controllers\ProductController::class, 'categories']);

    // 筛选档位与真实款数（必须在 {id} 之前，否则 facets 会被当成商品 id）
    Route::get('facets', [\App\Modules\Product\Controllers\ProductController::class, 'facets']);

    Route::get('hot', [\App\Modules\Product\Controllers\ProductController::class, 'hot']);

    Route::get('new', [\App\Modules\Product\Controllers\ProductController::class, 'new']);

    Route::get('{id}', [\App\Modules\Product\Controllers\ProductController::class, 'show']);

});

Route::middleware(['auth:sanctum'])->prefix('patterns')->group(function () {

    Route::get('/{productId}/download', [\App\Modules\Product\Controllers\PatternDownloadController::class, 'download']);

});

Route::prefix('ceo')->group(function () {
    // 密码验证是公开接口，必须限流防爆破（5 次/分钟/IP）
    Route::post('/verify-password', [\App\Modules\Product\Controllers\CeoEditController::class, 'verifyPassword'])->middleware('throttle:5,1');
    Route::put('/products/{id}', [\App\Modules\Product\Controllers\CeoEditController::class, 'updateProduct'])->middleware('throttle:30,1');
});

Route::prefix('patterns')->group(function () {
    Route::get('/categories', [\App\Modules\Product\Controllers\PatternController::class, 'categories']);
    Route::get('/stats', [\App\Modules\Product\Controllers\PatternController::class, 'stats']);
});

Route::middleware(['auth:sanctum'])->prefix('patterns')->group(function () {
    Route::get('/mine', [\App\Modules\Product\Controllers\PatternController::class, 'mine']);
});


// CAD 预览与花型元数据（公开只读，限流防刷）
Route::prefix("patterns")->group(function () {
    Route::get("/catalog", [\App\Modules\Product\Controllers\PatternPreviewController::class, "catalog"])
        ->middleware("throttle:120,1");
    Route::get("/{id}/meta", [\App\Modules\Product\Controllers\PatternPreviewController::class, "meta"]);
    Route::get("/{id}/preview.bmp", [\App\Modules\Product\Controllers\PatternPreviewController::class, "previewBmp"])
        ->middleware("throttle:120,1");
});
