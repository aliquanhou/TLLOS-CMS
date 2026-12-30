<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api
Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('upload', [\App\Modules\Core\Controllers\UploadController::class, 'upload']);

    Route::post('upload/image', [\App\Modules\Core\Controllers\UploadController::class, 'uploadImage']);

    Route::post('upload/video', [\App\Modules\Core\Controllers\UploadController::class, 'uploadVideo']);

});
