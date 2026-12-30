<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('announcement')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Announcement\Controllers\AnnouncementController::class, 'index']);

    Route::post('/', [App\Modules\Announcement\Controllers\AnnouncementController::class, 'store']);

    Route::put('/{id}', [App\Modules\Announcement\Controllers\AnnouncementController::class, 'update']);

    Route::delete('/{id}', [App\Modules\Announcement\Controllers\AnnouncementController::class, 'destroy']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('announcements', [\App\Modules\Announcement\Controllers\AnnouncementController::class,'index']);

    Route::post('announcements', [\App\Modules\Announcement\Controllers\AnnouncementController::class,'store']);

});
