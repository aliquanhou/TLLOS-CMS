<?php

/**
 * API 总成 · 后台路由
 *
 * 挂载点：/api/v1/admin/apihub
 * 这是「整站接口的账本」，不是业务接口，所以单独成模块。
 */

use App\Modules\ApiHub\Controllers\AdminApiHubController;
use Illuminate\Support\Facades\Route;

Route::prefix('apihub')->group(function () {
    Route::post('sync', [AdminApiHubController::class, 'sync']);
    Route::get('/', [AdminApiHubController::class, 'index']);
    Route::get('stats', [AdminApiHubController::class, 'stats']);
    Route::get('modules', [AdminApiHubController::class, 'modules']);
    Route::get('runs', [AdminApiHubController::class, 'runs']);
    // 闭环测试（建-查-改-删）结果，供外部验收方自查
    Route::get('loop-summary', [AdminApiHubController::class, 'loopSummary']);
    Route::get('loop-results', [AdminApiHubController::class, 'loopResults']);
    Route::post('test', [AdminApiHubController::class, 'test']);
    Route::post('batch', [AdminApiHubController::class, 'batch']);
    Route::put('{id}', [AdminApiHubController::class, 'update'])->whereNumber('id');
});
