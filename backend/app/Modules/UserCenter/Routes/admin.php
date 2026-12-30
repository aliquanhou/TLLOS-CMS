<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('user-center')->middleware(['permission:auto'])->group(function () {
    Route::get('/levels', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'levels']);

    Route::post('/levels', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'levelStore']);

    Route::put('/levels/{id}', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'levelUpdate']);

    Route::delete('/levels/{id}', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'levelDestroy']);

    Route::get('/recharges', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'recharges']);
    Route::post('/recharges/{id}/confirm', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'rechargeConfirm']);

    Route::get('/withdraws', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'withdraws']);

    Route::post('/withdraws/{id}/audit', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'withdrawAudit']);

    Route::post('/withdraws/{id}/pay', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'withdrawPay']);
    Route::post('/withdraws/{id}/retry', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'withdrawRetry']);
    Route::get('/withdraws/settings', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'withdrawSettings']);
    Route::put('/withdraws/settings', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'withdrawSettings']);

    Route::get('/addresses', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'addresses']);

    Route::get('/account-logs/export', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'accountLogsExport']);
    Route::get('/account-logs', [App\Modules\UserCenter\Controllers\UserCenterController::class, 'accountLogs']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('user-points/rules', [\App\Modules\UserCenter\Controllers\PointLogController::class,'rules']);

    Route::get('user-points/config', [App\Modules\UserCenter\Controllers\PointLogController::class, 'config']);

    Route::put('user-points/config', [App\Modules\UserCenter\Controllers\PointLogController::class, 'config']);

    Route::get('user-points', [\App\Modules\UserCenter\Controllers\PointLogController::class,'index']);

    Route::post('user-points', [\App\Modules\UserCenter\Controllers\PointLogController::class,'store']);

    Route::get('user-favorites', [\App\Modules\UserCenter\Controllers\FavoriteController::class,'index']);

    Route::delete('user-favorites/{id}', [\App\Modules\UserCenter\Controllers\FavoriteController::class,'destroy']);

});
