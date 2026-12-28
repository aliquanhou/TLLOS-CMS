<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('order-log')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Order\Controllers\OrderLogController::class, 'index']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('orders', [\App\Modules\Order\Controllers\AdminOrderController::class, 'index']);

    Route::get('orders/{id}', [\App\Modules\Order\Controllers\AdminOrderController::class, 'show']);

    Route::post('orders/{id}/ship', [\App\Modules\Order\Controllers\AdminOrderController::class, 'ship']);

    Route::post('orders/{id}/remark', [\App\Modules\Order\Controllers\AdminOrderController::class, 'remark']);

    Route::post('refunds/{id}/audit', [\App\Modules\Order\Controllers\AdminOrderController::class, 'refundAudit']);

});
