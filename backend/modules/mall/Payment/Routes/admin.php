<?php

/**
 * 收银台模块 · 后台路由
 *
 * 挂载点：/api/v1/admin/cashier
 */

use App\Modules\Payment\Controllers\AdminCashierController;
use App\Modules\Payment\Controllers\PaymentController;
use App\Modules\Payment\Controllers\SmokeController;
use Illuminate\Support\Facades\Route;

Route::prefix('cashier')->group(function () {
    Route::get('overview', [AdminCashierController::class, 'overview']);
    Route::get('payments', [AdminCashierController::class, 'payments']);
    Route::get('payments/export', [AdminCashierController::class, 'exportPayments']);
    Route::get('daily', [AdminCashierController::class, 'daily']);
    Route::get('by-channel', [AdminCashierController::class, 'byChannel']);
    Route::get('channels', [AdminCashierController::class, 'channels']);
    Route::put('channels/{code}', [AdminCashierController::class, 'updateChannel']);
});

/**
 * 烟雾弹测试台
 *
 * 给「必须外部触发才能闭环」的链路一个受控点火口（支付回调 / 超时关单 / 到期收货）。
 * 全部要求后台登录 + confirm=SMOKE，并写 smoke_runs 留痕。
 */
Route::prefix('smoke')->group(function () {
    Route::post('pay', [PaymentController::class, 'smokePay']);
    Route::post('tick', [SmokeController::class, 'tick']);
    Route::get('runs', [SmokeController::class, 'runs']);
});

// ---- 以下由 routes/api/v1.php 迁入（P-03）----
Route::middleware(['permission:auto'])->prefix('refunds')->group(function () {
    Route::get('/', [\App\Modules\Payment\Controllers\RefundController::class, 'index']);
    Route::post('/', [\App\Modules\Payment\Controllers\RefundController::class, 'refund']);
});

