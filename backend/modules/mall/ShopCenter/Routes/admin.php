<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('shop-center')->middleware(['permission:auto'])->group(function () {

    Route::get('/categories', [App\Modules\ShopCenter\Controllers\ShopCenterController::class, 'categories']);

    Route::post('/categories', [App\Modules\ShopCenter\Controllers\ShopCenterController::class, 'categoryStore']);

    Route::put('/categories/{id}', [App\Modules\ShopCenter\Controllers\ShopCenterController::class, 'categoryUpdate']);

    Route::delete('/categories/{id}', [App\Modules\ShopCenter\Controllers\ShopCenterController::class, 'categoryDestroy']);

    Route::get('/banks/{shop_id}', [App\Modules\ShopCenter\Controllers\ShopCenterController::class, 'banks']);

    Route::get('/account-logs', [App\Modules\ShopCenter\Controllers\ShopCenterController::class, 'accountLogs']);

});

Route::prefix('shop-menu')->middleware(['permission:auto'])->group(function () {

    Route::get('/tree', [App\Modules\ShopCenter\Controllers\ShopMenuController::class, 'tree']);
    Route::get('/', [App\Modules\ShopCenter\Controllers\ShopMenuController::class, 'index']);

    Route::post('/', [App\Modules\ShopCenter\Controllers\ShopMenuController::class, 'store']);

    Route::put('/{id}', [App\Modules\ShopCenter\Controllers\ShopMenuController::class, 'update']);

    Route::delete('/{id}', [App\Modules\ShopCenter\Controllers\ShopMenuController::class, 'destroy']);

});

Route::prefix('shop-permission')->middleware(['permission:auto'])->group(function () {
    Route::get('/admins', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'adminList']);
    Route::post('/admins', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'adminStore']);
    Route::put('/admins/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'adminUpdate']);
    Route::delete('/admins/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'adminDestroy']);
    Route::get('/roles', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'roleList']);
    Route::post('/roles', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'roleStore']);
    Route::put('/roles/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'roleUpdate']);
    Route::delete('/roles/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'roleDestroy']);
    Route::get('/depts', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'deptList']);
    Route::post('/depts', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'deptStore']);
    Route::put('/depts/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'deptUpdate']);
    Route::delete('/depts/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'deptDestroy']);
    Route::get('/jobs', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'jobList']);
    Route::post('/jobs', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'jobStore']);
    Route::put('/jobs/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'jobUpdate']);
    Route::delete('/jobs/{id}', [App\Modules\ShopCenter\Controllers\ShopPermissionController::class, 'jobDestroy']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get("merchant-categories/tree", [App\Modules\ShopCenter\Controllers\CategoryController::class, "tree"]);

    Route::get("merchant-categories", [App\Modules\ShopCenter\Controllers\CategoryController::class, "index"]);

    Route::post("merchant-categories", [App\Modules\ShopCenter\Controllers\CategoryController::class, "store"]);

    Route::put("merchant-categories/{id}", [App\Modules\ShopCenter\Controllers\CategoryController::class, "update"]);

    Route::delete("merchant-categories/{id}", [App\Modules\ShopCenter\Controllers\CategoryController::class, "destroy"]);

});
