<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('distribute')->middleware(['permission:auto'])->group(function () {

    Route::get('/overview', [App\Modules\Distribute\Controllers\DistributeController::class, 'overview']);

    Route::get('/agents', [App\Modules\Distribute\Controllers\DistributeController::class, 'agents']);

    Route::post('/agents/{id}/audit', [App\Modules\Distribute\Controllers\DistributeController::class, 'agentAudit']);

    Route::get('/levels', [App\Modules\Distribute\Controllers\DistributeController::class, 'levels']);

    Route::post('/levels', [App\Modules\Distribute\Controllers\DistributeController::class, 'levelStore']);

    Route::put('/levels/{id}', [App\Modules\Distribute\Controllers\DistributeController::class, 'levelUpdate']);

    Route::get('/orders', [App\Modules\Distribute\Controllers\DistributeController::class, 'orders']);

    Route::get('/goods', [App\Modules\Distribute\Controllers\DistributeController::class, 'goods']);

    Route::post('/goods/batch-toggle', [App\Modules\Distribute\Controllers\DistributeController::class, 'goodsBatchToggle']);
    Route::post('/goods/batch-commission', [App\Modules\Distribute\Controllers\DistributeController::class, 'goodsBatchCommission']);
    Route::post('/goods/{id}/toggle', [App\Modules\Distribute\Controllers\DistributeController::class, 'goodsToggle']);

    Route::get('/settings', [App\Modules\Distribute\Controllers\DistributeController::class, 'getSettings']);

    Route::post('/settings', [App\Modules\Distribute\Controllers\DistributeController::class, 'saveSettings']);

});

Route::prefix('distribute/apply')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Distribute\Controllers\DistributionApplyController::class, 'index']);

    Route::post('/{id}/audit', [App\Modules\Distribute\Controllers\DistributionApplyController::class, 'audit']);

});

