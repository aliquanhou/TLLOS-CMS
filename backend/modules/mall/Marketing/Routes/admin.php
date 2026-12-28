<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('coupons')->middleware(['permission:auto'])->group(function () {

    Route::get('/records', [App\Modules\Marketing\Controllers\CouponController::class, 'records']);

    Route::get('/', [App\Modules\Marketing\Controllers\CouponController::class, 'index']);

    Route::get('/{id}', [App\Modules\Marketing\Controllers\CouponController::class, 'show']);

    Route::post('/', [App\Modules\Marketing\Controllers\CouponController::class, 'store']);

    Route::put('/{id}', [App\Modules\Marketing\Controllers\CouponController::class, 'update']);

    Route::post('/{id}/toggle-status', [App\Modules\Marketing\Controllers\CouponController::class, 'toggleStatus']);

    Route::delete('/{id}', [App\Modules\Marketing\Controllers\CouponController::class, 'destroy']);

});

Route::prefix('marketing')->middleware(['permission:auto'])->group(function () {

    Route::get('/seckill', [App\Modules\Marketing\Controllers\MarketingController::class, 'seckillList']);

    Route::post('/seckill', [App\Modules\Marketing\Controllers\MarketingController::class, 'seckillStore']);

    Route::put('/seckill/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'seckillUpdate']);

    Route::delete('/seckill/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'seckillDestroy']);

    Route::get('/seckill/{id}/goods', [App\Modules\Marketing\Controllers\MarketingController::class, 'seckillGoods']);

    Route::get('/group', [App\Modules\Marketing\Controllers\MarketingController::class, 'groupList']);

    Route::post('/group', [App\Modules\Marketing\Controllers\MarketingController::class, 'groupStore']);

    Route::put('/group/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'groupUpdate']);

    Route::delete('/group/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'groupDestroy']);

    Route::get('/discount', [App\Modules\Marketing\Controllers\MarketingController::class, 'discountList']);

    Route::post('/discount', [App\Modules\Marketing\Controllers\MarketingController::class, 'discountStore']);

    Route::put('/discount/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'discountUpdate']);

    Route::delete('/discount/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'discountDestroy']);

    // 会员折扣
    Route::get('/member-discount', [App\Modules\Marketing\Controllers\MarketingController::class, 'memberDiscount']);
    Route::put('/member-discount/{id}', [App\Modules\Marketing\Controllers\MarketingController::class, 'memberDiscountUpdate']);

});

Route::prefix('pt-open')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Marketing\Controllers\PtOpenController::class, 'index']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('bargains', [\App\Modules\Marketing\Controllers\BargainController::class,'index']);

    Route::post('bargains', [\App\Modules\Marketing\Controllers\BargainController::class,'store']);

    Route::put('bargains/{id}', [\App\Modules\Marketing\Controllers\BargainController::class,'update']);

    Route::delete('bargains/{id}', [\App\Modules\Marketing\Controllers\BargainController::class,'destroy']);

    Route::get('bargains/records', [\App\Modules\Marketing\Controllers\BargainController::class,'records']);

});

// ---- 由 routes/api/v1.php 迁入（P-03 二期）：限时秒杀 / 拼团活动 ----
Route::middleware(['permission:auto'])->group(function () {

    Route::prefix('seckills')->group(function () {

        Route::get('/', [\App\Modules\Marketing\Controllers\AdminSeckillController::class, 'index']);

        Route::get('{id}', [\App\Modules\Marketing\Controllers\AdminSeckillController::class, 'show']);

        Route::post('/', [\App\Modules\Marketing\Controllers\AdminSeckillController::class, 'store']);

        Route::put('{id}', [\App\Modules\Marketing\Controllers\AdminSeckillController::class, 'update']);

        Route::delete('{id}', [\App\Modules\Marketing\Controllers\AdminSeckillController::class, 'destroy']);

    });

    Route::prefix('groups')->group(function () {

        Route::get('/', [\App\Modules\Marketing\Controllers\AdminGroupController::class, 'index']);

        Route::get('{id}', [\App\Modules\Marketing\Controllers\AdminGroupController::class, 'show']);

        Route::post('/', [\App\Modules\Marketing\Controllers\AdminGroupController::class, 'store']);

        Route::put('{id}', [\App\Modules\Marketing\Controllers\AdminGroupController::class, 'update']);

        Route::delete('{id}', [\App\Modules\Marketing\Controllers\AdminGroupController::class, 'destroy']);

    });

});
