<?php

// 管理员自身身份接口：profile / logout
// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚）
// 挂载点：/api/v1/admin，由 ModuleServiceProvider 统一加 api + auth:sanctum

Route::middleware(['permission:auto'])->group(function () {

    Route::get('profile', [\App\Modules\Admin\Controllers\AuthController::class, 'profile']);

    Route::post('logout', [\App\Modules\Admin\Controllers\AuthController::class, 'logout']);

});
