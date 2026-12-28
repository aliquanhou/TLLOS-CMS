<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('pay-scene')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Pay\Controllers\PaySceneController::class, 'index']);

    Route::post('/', [App\Modules\Pay\Controllers\PaySceneController::class, 'store']);

    Route::put('/{id}', [App\Modules\Pay\Controllers\PaySceneController::class, 'update']);

    Route::delete('/{id}', [App\Modules\Pay\Controllers\PaySceneController::class, 'destroy']);

});

