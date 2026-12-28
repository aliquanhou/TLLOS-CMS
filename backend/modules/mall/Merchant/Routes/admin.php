<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('merchants')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Merchant\Controllers\MerchantController::class, 'index']);
    Route::post('/', [App\Modules\Merchant\Controllers\MerchantController::class, 'store']);
    Route::post('/draft', [App\Modules\Merchant\Controllers\MerchantController::class, 'draft']);
    Route::get('/reject-templates', [App\Modules\Merchant\Controllers\MerchantController::class, 'rejectTemplates']);
    Route::get('/audit-stats', [App\Modules\Merchant\Controllers\MerchantController::class, 'auditStats']);
    Route::get('/{id}', [App\Modules\Merchant\Controllers\MerchantController::class, 'show']);
    Route::post('/{id}/audit', [App\Modules\Merchant\Controllers\MerchantController::class, 'audit']);
    Route::post('/{id}/resubmit', [App\Modules\Merchant\Controllers\MerchantController::class, 'resubmit']);
    Route::post('/{id}/blacklist', [App\Modules\Merchant\Controllers\MerchantController::class, 'blacklist']);
    Route::post('/{id}/toggle-status', [App\Modules\Merchant\Controllers\MerchantController::class, 'toggleStatus']);
    Route::put('/{id}', [App\Modules\Merchant\Controllers\MerchantController::class, 'update']);
    Route::delete('/{id}', [App\Modules\Merchant\Controllers\MerchantController::class, 'destroy']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get("merchant-levels/{id}", [\App\Modules\Merchant\Controllers\MerchantLevelController::class,"show"]);

    Route::get("merchant-levels", [\App\Modules\Merchant\Controllers\MerchantLevelController::class,"index"]);    Route::post("/merchant-levels", [\App\Modules\Merchant\Controllers\MerchantLevelController::class,"store"]);    Route::put("/merchant-levels/{id}", [\App\Modules\Merchant\Controllers\MerchantLevelController::class,"update"]);    Route::delete("/merchant-levels/{id}", [\App\Modules\Merchant\Controllers\MerchantLevelController::class,"destroy"]);    // 商品采集

    Route::get('merchant-levels', [\App\Modules\Merchant\Controllers\MerchantLevelController::class,'index']);

    Route::post('merchant-levels', [\App\Modules\Merchant\Controllers\MerchantLevelController::class,'store']);

    Route::put('merchant-levels/{id}', [\App\Modules\Merchant\Controllers\MerchantLevelController::class,'update']);

    Route::delete('merchant-levels/{id}', [\App\Modules\Merchant\Controllers\MerchantLevelController::class,'destroy']);

});
