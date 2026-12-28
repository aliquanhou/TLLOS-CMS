<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware(['auth:sanctum'])->prefix('refunds')->group(function () {

    Route::get('/', [\App\Modules\Refund\Controllers\RefundController::class, 'index']);

    Route::get('/{id}', [\App\Modules\Refund\Controllers\RefundController::class, 'show']);

    Route::post('/', [\App\Modules\Refund\Controllers\RefundController::class, 'store']);

    Route::post('/{id}/cancel', [\App\Modules\Refund\Controllers\RefundController::class, 'cancel']);

});

