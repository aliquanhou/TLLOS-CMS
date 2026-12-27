<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api
Route::middleware(['throttle:6,1'])->group(function () {
    Route::post('admin/login', [\App\Modules\Admin\Controllers\AuthController::class, 'login']);

});
