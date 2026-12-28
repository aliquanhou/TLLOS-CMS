<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::prefix('merchant')->middleware(['throttle:120,1'])->group(function() {

    Route::post('/login', [\App\Modules\Merchant\Controllers\MerchantAuthController::class,'login'])->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function() {

        Route::post('/logout', [\App\Modules\Merchant\Controllers\MerchantAuthController::class,'logout']);

        Route::get('/info', [\App\Modules\Merchant\Controllers\MerchantAuthController::class,'info']);

        Route::get('/workbench', [\App\Modules\Merchant\Controllers\MerchantWorkbenchController::class,'index']);

        // 财务管理
        Route::get('/finance', [\App\Modules\Merchant\Controllers\MerchantFinanceController::class,'index']);
        Route::post('/finance/withdraw', [\App\Modules\Merchant\Controllers\MerchantFinanceController::class,'withdraw']);

        // 优惠券
        Route::get('/coupons', [\App\Modules\Merchant\Controllers\MerchantCouponController::class,'index']);
        Route::post('/coupons', [\App\Modules\Merchant\Controllers\MerchantCouponController::class,'store']);

        // 商品管理

        Route::get('/goods', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'lists']);

        Route::post('/goods', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'add']);

        Route::put('/goods/{id}', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'edit']);

        Route::delete('/goods/{id}', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'delete']);
        Route::post('/goods/batch-status', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'batchUpdateStatus']);
        Route::post('/goods/batch-delete', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'batchDelete']);

        Route::get('/goods/{id}', [\App\Modules\Merchant\Controllers\MerchantGoodsController::class,'detail']);

        // 订单管理

        Route::get('/orders', [\App\Modules\Merchant\Controllers\MerchantOrderController::class,'lists']);

        Route::get('/orders/{id}', [\App\Modules\Merchant\Controllers\MerchantOrderController::class,'detail']);

        Route::post('/orders/{id}/ship', [\App\Modules\Merchant\Controllers\MerchantOrderController::class,'ship']);

        // 店铺管理

        Route::get('/shop', [\App\Modules\Merchant\Controllers\MerchantShopController::class,'detail']);

        Route::put('/shop', [\App\Modules\Merchant\Controllers\MerchantShopController::class,'edit']);

    });

});

