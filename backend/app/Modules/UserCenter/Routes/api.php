<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::prefix('location')->group(function () {
    Route::get('get', [\App\Modules\UserCenter\Controllers\LocationController::class, 'getLocation']);
    Route::get('map-config', [\App\Modules\UserCenter\Controllers\LocationController::class, 'getMapConfigStatus']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('user/addresses', [\App\Modules\UserCenter\Controllers\AddressController::class,'lists']);

    Route::post('user/addresses', [\App\Modules\UserCenter\Controllers\AddressController::class,'add']);

    Route::get('user/addresses/default', [\App\Modules\UserCenter\Controllers\AddressController::class,'getDefault']);

    Route::put('user/addresses/{id}', [\App\Modules\UserCenter\Controllers\AddressController::class,'edit']);

    Route::delete('user/addresses/{id}', [\App\Modules\UserCenter\Controllers\AddressController::class,'delete']);

    Route::get('user/addresses/{id}', [\App\Modules\UserCenter\Controllers\AddressController::class,'detail']);

    Route::put('user/addresses/{id}/default', [\App\Modules\UserCenter\Controllers\AddressController::class,'setDefault']);

    Route::post('user/points/sign', [\App\Modules\UserCenter\Controllers\UserPointController::class,'sign']);

    Route::post('user/points/share', [\App\Modules\UserCenter\Controllers\UserPointController::class,'share']);

    Route::get('user/points/my', [\App\Modules\UserCenter\Controllers\UserPointController::class,'myPoints']);

    Route::post('user/points/recharge', [\App\Modules\UserCenter\Controllers\PointRechargeController::class,'recharge']);

    Route::get('user/points/logs', [\App\Modules\UserCenter\Controllers\PointRechargeController::class,'logs']);

    Route::get('user/points/rules', [\App\Modules\UserCenter\Controllers\PointRechargeController::class,'rules']);

    Route::get('user/balance', [\App\Modules\UserCenter\Controllers\BalanceController::class,'overview']);

    Route::get('user/balance/logs', [\App\Modules\UserCenter\Controllers\BalanceController::class,'logs']);

    Route::get('user/recharges', [\App\Modules\UserCenter\Controllers\BalanceController::class,'recharges']);

    Route::post('user/recharges', [\App\Modules\UserCenter\Controllers\BalanceController::class,'create']);

    Route::post('user/recharges/{id}/mock-pay', [\App\Modules\UserCenter\Controllers\BalanceController::class,'mockPay']);

    Route::post('user/recharges/{id}/cancel', [\App\Modules\UserCenter\Controllers\BalanceController::class,'cancel']);

    Route::get('user/collects', [\App\Modules\UserCenter\Controllers\CollectController::class,'lists']);

    Route::post('user/collects', [\App\Modules\UserCenter\Controllers\CollectController::class,'add']);

    Route::post('user/collects/cancel', [\App\Modules\UserCenter\Controllers\CollectController::class,'cancel']);

    Route::delete('user/collects/{id}', [\App\Modules\UserCenter\Controllers\CollectController::class,'delete']);

    Route::get('user/coupons', [\App\Modules\UserCenter\Controllers\UserCouponController::class,'lists']);

    Route::get('user/coupons/available', [\App\Modules\UserCenter\Controllers\UserCouponController::class,'available']);

    Route::post('user/coupons/receive', [\App\Modules\UserCenter\Controllers\UserCouponController::class,'receive']);

    Route::get('user/levels', [\App\Modules\UserCenter\Controllers\LevelController::class,'index']);

    Route::get('user/level-progress', [\App\Modules\UserCenter\Controllers\LevelController::class,'progress']);

    Route::get('user/summary', [\App\Modules\UserCenter\Controllers\SummaryController::class,'index']);

    Route::get('user/notifications', [\App\Modules\UserCenter\Controllers\LevelController::class,'notifications']);

    Route::put('user/notifications/{id}/read', [\App\Modules\UserCenter\Controllers\LevelController::class,'readNotification']);

    Route::post('user/notifications/read-all', [\App\Modules\UserCenter\Controllers\LevelController::class,'readAllNotifications']);

    Route::get('user/center', [\App\Modules\UserCenter\Controllers\UserCenterController::class,'center']);

    Route::get('user/info', [\App\Modules\UserCenter\Controllers\UserCenterController::class,'info']);

    Route::put('user/info', [\App\Modules\UserCenter\Controllers\UserCenterController::class,'updateInfo']);

});
