<?php

/**
 * SEO 模块 · 后台路由
 *
 * 挂载点：/api/v1/admin（ModuleServiceProvider 统一加 api + auth:sanctum 前缀），
 * 这里只补业务权限中间件 permission:auto。模块停用即整组接口卸载。
 */

use App\Modules\Seo\Controllers\AdminSeoController;
use Illuminate\Support\Facades\Route;

Route::prefix('seo')->middleware('permission:auto')->group(function () {
    // 全局默认
    Route::get('settings', [AdminSeoController::class, 'settings']);
    Route::post('settings', [AdminSeoController::class, 'saveSettings']);

    // 页面级配置
    Route::get('pages', [AdminSeoController::class, 'pages']);
    Route::post('pages', [AdminSeoController::class, 'savePage']);
    Route::delete('pages/{id}', [AdminSeoController::class, 'deletePage'])->where('id', '[0-9]+');
    Route::get('resolve', [AdminSeoController::class, 'resolve']);
    Route::post('import', [AdminSeoController::class, 'import']);

    // 体检
    Route::get('audit', [AdminSeoController::class, 'audit']);

    // 跳转
    Route::get('redirects', [AdminSeoController::class, 'redirects']);
    Route::post('redirects', [AdminSeoController::class, 'saveRedirect']);
    Route::delete('redirects/{id}', [AdminSeoController::class, 'deleteRedirect'])->where('id', '[0-9]+');
});
