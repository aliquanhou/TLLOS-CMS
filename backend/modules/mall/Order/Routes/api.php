<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware(['auth:sanctum'])->prefix('orders')->group(function () {

    Route::get('/', [\App\Modules\Order\Controllers\OrderController::class, 'index']);

    Route::get('/{id}', [\App\Modules\Order\Controllers\OrderController::class, 'show']);

    Route::post('/', [\App\Modules\Order\Controllers\OrderController::class, 'store']);

    Route::post('/preview', [\App\Modules\Order\Controllers\OrderController::class, 'preview']);

    Route::post('/{id}/cancel', [\App\Modules\Order\Controllers\OrderController::class, 'cancel']);

    Route::post('/{id}/confirm', [\App\Modules\Order\Controllers\OrderController::class, 'confirm']);

});

Route::prefix('guest')->middleware(['throttle:30,1'])->group(function () {
    Route::post('/orders', [\App\Modules\Order\Controllers\GuestOrderController::class, 'store']);
    Route::get('/orders/{orderNo}', [\App\Modules\Order\Controllers\GuestOrderController::class, 'show']);
    Route::get('/patterns/{productId}/download', [\App\Modules\Order\Controllers\GuestOrderController::class, 'download']);
});

