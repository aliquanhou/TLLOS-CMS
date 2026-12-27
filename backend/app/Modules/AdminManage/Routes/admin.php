<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('admin-manage')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\AdminManage\Controllers\AdminManageController::class, 'index']);

    Route::post('/', [App\Modules\AdminManage\Controllers\AdminManageController::class, 'store']);

    Route::put('/{id}', [App\Modules\AdminManage\Controllers\AdminManageController::class, 'update']);

    Route::delete('/{id}', [App\Modules\AdminManage\Controllers\AdminManageController::class, 'destroy']);

});

Route::prefix('jobs')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\AdminManage\Controllers\JobController::class, 'index']);

    Route::get('/all', [App\Modules\AdminManage\Controllers\JobController::class, 'all']);

    Route::post('/', [App\Modules\AdminManage\Controllers\JobController::class, 'store']);

    Route::put('/{id}', [App\Modules\AdminManage\Controllers\JobController::class, 'update']);

    Route::delete('/{id}', [App\Modules\AdminManage\Controllers\JobController::class, 'destroy']);

});

// 管理员部门（P-03 二期：原 v1.php 内联闭包改为 DeptController，闭包阻断 route:cache）
Route::prefix('admin-dept')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\AdminManage\Controllers\DeptController::class, 'index']);

});

