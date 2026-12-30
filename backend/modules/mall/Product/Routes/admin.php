<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('categories')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Product\Controllers\CategoryController::class, 'index']);

    Route::get('/tree', [App\Modules\Product\Controllers\CategoryController::class, 'tree']);

    Route::post('/', [App\Modules\Product\Controllers\CategoryController::class, 'store']);

    Route::put('/{id}', [App\Modules\Product\Controllers\CategoryController::class, 'update']);

    Route::delete('/{id}', [App\Modules\Product\Controllers\CategoryController::class, 'destroy']);

});

Route::prefix('download-logs')->middleware(['permission:auto'])->group(function () {
    Route::get('/', [App\Modules\Product\Controllers\DownloadLedgerController::class, 'index']);
    Route::get('/export', [App\Modules\Product\Controllers\DownloadLedgerController::class, 'export']);
});

// 定价与折扣：针数档 × 色数系数 × 折扣，试算后才落价
Route::prefix('pricing')->middleware(['permission:auto'])->group(function () {
    Route::get('/', [App\Modules\Product\Controllers\PricingController::class, 'show']);
    Route::post('/preview', [App\Modules\Product\Controllers\PricingController::class, 'preview']);
    Route::post('/apply', [App\Modules\Product\Controllers\PricingController::class, 'apply']);
});

Route::prefix('goods-sku')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Product\Controllers\GoodsSkuController::class, 'index']);

    Route::post('/', [App\Modules\Product\Controllers\GoodsSkuController::class, 'store']);

    Route::put('/{id}', [App\Modules\Product\Controllers\GoodsSkuController::class, 'update']);

    Route::delete('/{id}', [App\Modules\Product\Controllers\GoodsSkuController::class, 'destroy']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('brands', [\App\Modules\Product\Controllers\BrandController::class,'index']);

    Route::get('brands/all', [\App\Modules\Product\Controllers\BrandController::class,'all']);

    Route::post('brands', [\App\Modules\Product\Controllers\BrandController::class,'store']);

    Route::put('brands/{id}', [\App\Modules\Product\Controllers\BrandController::class,'update']);

    Route::delete('brands/{id}', [\App\Modules\Product\Controllers\BrandController::class,'destroy']);

    Route::get('product-types', [\App\Modules\Product\Controllers\ProductTypeController::class,'index']);

    Route::post('product-types', [\App\Modules\Product\Controllers\ProductTypeController::class,'store']);

    Route::put('product-types/{id}', [\App\Modules\Product\Controllers\ProductTypeController::class,'update']);

    Route::delete('product-types/{id}', [\App\Modules\Product\Controllers\ProductTypeController::class,'destroy']);

    Route::get('stock-warnings', [\App\Modules\Product\Controllers\StockWarningController::class,'index']);

    Route::post('stock-warnings/setting', [\App\Modules\Product\Controllers\StockWarningController::class,'setting']);

});

// ---- 由 routes/api/v1.php 迁入（P-03 二期）：商品管理 ----
Route::middleware(['permission:auto'])->group(function () {

    // 图案投放：创作端一次调用上架一件可售 BMP 数字商品（解析 BMP + 渲三图 + 建商品 + 写英文翻译）
    Route::prefix('patterns')->group(function () {

        Route::post('publish', [\App\Modules\Product\Controllers\PatternPublishController::class, 'publish']);

        Route::post('check', [\App\Modules\Product\Controllers\PatternPublishController::class, 'check']);

    });
    Route::middleware(\App\Http\Middleware\ApiCache::class)->prefix('products')->group(function () {

        // 批量操作必须注册在 {id} 之前，否则 batch 会被当成 id
        Route::put('/batch', [\App\Modules\Product\Controllers\AdminProductController::class, 'batchUpdate']);

        Route::delete('/batch', [\App\Modules\Product\Controllers\AdminProductController::class, 'batchDelete']);

        Route::get('/', [\App\Modules\Product\Controllers\AdminProductController::class, 'index']);

        Route::get('{id}', [\App\Modules\Product\Controllers\AdminProductController::class, 'show']);

        Route::post('/', [\App\Modules\Product\Controllers\AdminProductController::class, 'store']);

        Route::put('{id}', [\App\Modules\Product\Controllers\AdminProductController::class, 'update']);

        Route::delete('{id}', [\App\Modules\Product\Controllers\AdminProductController::class, 'destroy']);

        Route::post('{id}/toggle-status', [\App\Modules\Product\Controllers\AdminProductController::class, 'toggleStatus']);

    });

});
