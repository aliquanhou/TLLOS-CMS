<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('user/after-sale', [\App\Modules\AfterSale\Controllers\UserAfterSaleController::class,'lists']);

    Route::post('user/after-sale', [\App\Modules\AfterSale\Controllers\UserAfterSaleController::class,'add']);

    Route::get('user/after-sale/{id}', [\App\Modules\AfterSale\Controllers\UserAfterSaleController::class,'detail']);

    Route::post('user/after-sale/{id}/cancel', [\App\Modules\AfterSale\Controllers\UserAfterSaleController::class,'cancel']);

    Route::post('user/after-sale/{id}/return-ship', [App\Modules\AfterSale\Controllers\UserAfterSaleController::class,'returnShip']);

});

// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::get('user/after-sale/reasons/list', [App\Modules\AfterSale\Controllers\UserAfterSaleController::class,'reasons']);

