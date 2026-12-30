<?php

// 语言包后台接口：看清单、重编译、语言 CRUD、缺词导出
// 挂载点：/api/v1/admin，强制 auth:sanctum

use App\Modules\LanguagePack\Controllers\LanguageController;
use App\Modules\LanguagePack\Controllers\LanguagePackController;
use App\Modules\LanguagePack\Controllers\TranslationsController;

Route::prefix('language-pack')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [LanguagePackController::class, 'index']);

    Route::post('/compile', [LanguagePackController::class, 'compile']);

});

// 内容译文：商品/分类/文章/会员等级共用，按 (type,id,locale,field) 定位
Route::prefix('translations')->middleware(['permission:auto'])->group(function () {

    Route::get('/fields', [TranslationsController::class, 'fields']);

    Route::post('/bulk', [TranslationsController::class, 'bulkSave']);

    Route::get('/{type}/pending', [TranslationsController::class, 'pending'])
        ->where('type', '[a-z_]+');

    Route::get('/{type}/{id}', [TranslationsController::class, 'show'])
        ->where('type', '[a-z_]+')
        ->where('id', '[0-9]+');

    Route::post('/{type}/{id}', [TranslationsController::class, 'save'])
        ->where('type', '[a-z_]+')
        ->where('id', '[0-9]+');

});

// 语言注册表：加语言 / 启停 / 设默认 / 导出缺词
Route::prefix('languages')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [LanguageController::class, 'index']);

    Route::post('/', [LanguageController::class, 'store']);

    Route::get('/{locale}/missing/{domain}', [LanguageController::class, 'missing'])
        ->where('locale', '[A-Za-z_\-]+')
        ->where('domain', '[a-z]+');

    Route::put('/{locale}', [LanguageController::class, 'update'])
        ->where('locale', '[A-Za-z_\-]+');

    Route::delete('/{locale}', [LanguageController::class, 'destroy'])
        ->where('locale', '[A-Za-z_\-]+');

});
