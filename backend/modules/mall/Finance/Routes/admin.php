<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('finance')->middleware(['permission:auto'])->group(function () {

    Route::get('/income', [App\Modules\Finance\Controllers\FinanceController::class, 'income']);

    Route::get('/refund', [App\Modules\Finance\Controllers\FinanceController::class, 'refund']);

    Route::get('/withdraw', [App\Modules\Finance\Controllers\FinanceController::class, 'withdraw']);

    Route::post('/withdraw/{id}/audit', [App\Modules\Finance\Controllers\FinanceController::class, 'withdrawAudit']);

    Route::post('/withdraw/{id}/pay', [App\Modules\Finance\Controllers\FinanceController::class, 'withdrawPay']);

    Route::get('/settlement', [App\Modules\Finance\Controllers\FinanceController::class, 'settlement']);

    Route::post('/settlement/{id}/confirm', [App\Modules\Finance\Controllers\FinanceController::class, 'settlementConfirm']);

});

Route::prefix('settlement-record')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Finance\Controllers\SettlementRecordController::class, 'index']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get("merchant-account-logs/stats", [App\Modules\Finance\Controllers\MerchantAccountLogController::class, "stats"]);

    Route::get("merchant-account-logs/{id}", [App\Modules\Finance\Controllers\MerchantAccountLogController::class, "show"]);

    Route::get("merchant-account-logs", [App\Modules\Finance\Controllers\MerchantAccountLogController::class, "index"]);

});
