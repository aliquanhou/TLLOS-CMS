<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware(['auth:sanctum'])->prefix('cart')->group(function () {

    Route::get('/', [\App\Modules\Cart\Controllers\CartController::class, 'index']);

    Route::get('/count', [\App\Modules\Cart\Controllers\CartController::class, 'count']);

    Route::post('/', [\App\Modules\Cart\Controllers\CartController::class, 'store']);

    Route::put('/{id}', [\App\Modules\Cart\Controllers\CartController::class, 'update']);

    Route::delete('/{id}', [\App\Modules\Cart\Controllers\CartController::class, 'destroy']);

    Route::post('/clear', [\App\Modules\Cart\Controllers\CartController::class, 'clear']);

    Route::post('/select-all', [\App\Modules\Cart\Controllers\CartController::class, 'selectAll']);

});

