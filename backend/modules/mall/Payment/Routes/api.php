<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware(['auth:sanctum'])->prefix('payment')->group(function () {

    Route::post('/pay', [\App\Modules\Payment\Controllers\PaymentController::class, 'pay']);

    Route::get('/status/{orderId}', [\App\Modules\Payment\Controllers\PaymentController::class, 'status']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::post('payment/notify/wechat', [\App\Modules\Payment\Controllers\PaymentNotifyController::class, 'wechat']);

Route::post('payment/notify/alipay', [\App\Modules\Payment\Controllers\PaymentNotifyController::class, 'alipay']);

Route::get('payment/return/alipay', [\App\Modules\Payment\Controllers\PaymentNotifyController::class, 'alipayReturn']);

Route::post('payment/refund-notify/wechat', [\App\Modules\Payment\Controllers\PaymentNotifyController::class, 'wechatRefund']);

Route::post('payment/refund-notify/alipay', [\App\Modules\Payment\Controllers\PaymentNotifyController::class, 'alipayRefund']);

Route::get('payment/methods', [\App\Modules\Payment\Controllers\PaymentController::class, 'methods']);

// 由 routes/api/v1.php 迁入（P-03 二期）：APP 端支付宝支付
Route::middleware('auth:sanctum')->post('/payment/app-pay/alipay', [\App\Modules\Payment\Controllers\PaymentAppController::class, 'alipay']);

