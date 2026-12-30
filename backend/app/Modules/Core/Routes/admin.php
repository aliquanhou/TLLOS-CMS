<?php

/**
 * 核心模块 · 后台路由
 *
 * 挂载点：/api/v1/admin（ModuleServiceProvider 已统一加 api + auth:sanctum）
 */

use App\Modules\Core\Controllers\MediaController;
use Illuminate\Support\Facades\Route;

// 媒体库（地基 G-04）
Route::middleware('permission:auto')->prefix('media')->group(function () {
    Route::get('/', [MediaController::class, 'index']);
    Route::get('/stats', [MediaController::class, 'stats']);
    Route::delete('/{id}', [MediaController::class, 'destroy']);
    Route::post('/{id}/attach', [MediaController::class, 'attach']);
    Route::post('/{id}/detach', [MediaController::class, 'detach']);
});
