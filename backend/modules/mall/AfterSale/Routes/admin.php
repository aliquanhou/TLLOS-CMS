<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('after-sale')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\AfterSale\Controllers\AfterSaleController::class, 'index']);

    Route::get('/{id}', [App\Modules\AfterSale\Controllers\AfterSaleController::class, 'show']);

    Route::post('/{id}/audit', [App\Modules\AfterSale\Controllers\AfterSaleController::class, 'audit']);

    Route::post('/{id}/complete', [App\Modules\AfterSale\Controllers\AfterSaleController::class, 'complete']);
    Route::post('/{id}/receive', [App\Modules\AfterSale\Controllers\AfterSaleController::class, 'receive']);

});

