<?php

// 前台主题配置（P-06）：只读当前主题的公开字段，用于前端取品牌色/标识
Route::prefix('theme')->group(function () {
    Route::get('/', [App\Modules\Decorate\Controllers\ThemeController::class, 'current']);
});

// 页面模板渲染（P-03 二期由 routes/api/v1.php 迁入）
Route::get('/page-templates/{slug}/render', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'render']);

// 前台导航（地基 G-06）
Route::get('nav', [\App\Modules\Decorate\Controllers\NavController::class, 'all']);
Route::get('nav/{key}', [\App\Modules\Decorate\Controllers\NavController::class, 'show']);
