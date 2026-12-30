<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('decorate')->middleware(['permission:auto'])->group(function () {

    Route::get('/pages', [App\Modules\Decorate\Controllers\DecorateController::class, 'pages']);

    Route::put('/pages/{id}', [App\Modules\Decorate\Controllers\DecorateController::class, 'pageSave']);

    Route::get('/tabbars', [App\Modules\Decorate\Controllers\DecorateController::class, 'tabbars']);

    Route::post('/tabbars', [App\Modules\Decorate\Controllers\DecorateController::class, 'tabbarStore']);

    Route::put('/tabbars/{id}', [App\Modules\Decorate\Controllers\DecorateController::class, 'tabbarUpdate']);

    Route::delete('/tabbars/{id}', [App\Modules\Decorate\Controllers\DecorateController::class, 'tabbarDestroy']);

    // 装修页面
    Route::get('/pages', [App\Modules\Decorate\Controllers\PageController::class, 'index']);
    Route::get('/pages/{id}', [App\Modules\Decorate\Controllers\PageController::class, 'show']);
    Route::post('/pages', [App\Modules\Decorate\Controllers\PageController::class, 'store']);
    Route::put('/pages/{id}', [App\Modules\Decorate\Controllers\PageController::class, 'update']);
    Route::delete('/pages/{id}', [App\Modules\Decorate\Controllers\PageController::class, 'destroy']);
    Route::post('/pages/{id}/components', [App\Modules\Decorate\Controllers\PageController::class, 'saveComponents']);
    Route::post('/pages/{id}/apply-template', [App\Modules\Decorate\Controllers\PageController::class, 'applyTemplate']);

    // 装修模板
    Route::get('/templates', [App\Modules\Decorate\Controllers\TemplateController::class, 'index']);
    Route::get('/templates/{id}', [App\Modules\Decorate\Controllers\TemplateController::class, 'show']);
    Route::post('/templates', [App\Modules\Decorate\Controllers\TemplateController::class, 'store']);
    Route::put('/templates/{id}', [App\Modules\Decorate\Controllers\TemplateController::class, 'update']);
    Route::delete('/templates/{id}', [App\Modules\Decorate\Controllers\TemplateController::class, 'destroy']);

    // 轮播图
    Route::get('/banners', [App\Modules\Decorate\Controllers\BannerController::class, 'index']);
    Route::post('/banners', [App\Modules\Decorate\Controllers\BannerController::class, 'store']);
    Route::put('/banners/{id}', [App\Modules\Decorate\Controllers\BannerController::class, 'update']);
    Route::delete('/banners/{id}', [App\Modules\Decorate\Controllers\BannerController::class, 'destroy']);

    // 导航
    Route::get('/navigations', [App\Modules\Decorate\Controllers\NavigationController::class, 'index']);
    Route::post('/navigations', [App\Modules\Decorate\Controllers\NavigationController::class, 'store']);
    Route::put('/navigations/{id}', [App\Modules\Decorate\Controllers\NavigationController::class, 'update']);
    Route::delete('/navigations/{id}', [App\Modules\Decorate\Controllers\NavigationController::class, 'destroy']);

        Route::get('/category-ads', [App\Modules\Decorate\Controllers\DecorateController::class, 'categoryAds']);

    // 装修页面模板（全局配置管理）
    Route::get('/page-templates', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'index']);
    Route::post('/page-templates', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'store']);
    Route::get('/page-templates/{id}', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'show']);
    Route::put('/page-templates/{id}/draft', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'saveDraft']);
    Route::post('/page-templates/{id}/publish', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'publish']);
    Route::get('/page-templates/{id}/versions', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'versions']);
    Route::post('/page-templates/{id}/rollback', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'rollback']);
    Route::get('/page-templates/{id}/export', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'export']);
    Route::post('/page-templates/import', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'import']);
    Route::delete('/page-templates/{id}', [App\Modules\Decorate\Controllers\PageTemplateController::class, 'destroy']);

});


// 主题管理（P-06）
Route::prefix('theme')->middleware(['permission:auto'])->group(function () {
    Route::get('/', [App\Modules\Decorate\Controllers\ThemeController::class, 'index']);
    // T-06 主题定制器
    Route::get('/options', [App\Modules\Decorate\Controllers\ThemeController::class, 'options']);
    Route::put('/options', [App\Modules\Decorate\Controllers\ThemeController::class, 'optionsSave']);
    Route::post('/install', [App\Modules\Decorate\Controllers\ThemeController::class, 'install']);
    Route::put('/active', [App\Modules\Decorate\Controllers\ThemeController::class, 'setActive']);
    Route::post('/rollback', [App\Modules\Decorate\Controllers\ThemeController::class, 'rollback']);
    Route::delete('/{key}', [App\Modules\Decorate\Controllers\ThemeController::class, 'destroy']);
});

// 前台导航管理（地基 G-06 / S-01 菜单目标扩展）
Route::middleware('permission:auto')->get('nav-options', [App\Modules\Decorate\Controllers\NavController::class, 'options']);

Route::middleware('permission:auto')->prefix('nav-menus')->group(function () {
    Route::get('/', [App\Modules\Decorate\Controllers\NavController::class, 'menuIndex']);
    Route::post('/', [App\Modules\Decorate\Controllers\NavController::class, 'menuStore']);
    Route::delete('/{id}', [App\Modules\Decorate\Controllers\NavController::class, 'menuDestroy']);
});

Route::middleware('permission:auto')->prefix('nav-items')->group(function () {
    Route::get('/', [App\Modules\Decorate\Controllers\NavController::class, 'itemIndex']);
    Route::post('/', [App\Modules\Decorate\Controllers\NavController::class, 'itemStore']);
    Route::put('/{id}', [App\Modules\Decorate\Controllers\NavController::class, 'itemUpdate']);
    Route::delete('/{id}', [App\Modules\Decorate\Controllers\NavController::class, 'itemDestroy']);
});
