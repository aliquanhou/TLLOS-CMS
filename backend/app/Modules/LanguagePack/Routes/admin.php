<?php

// 语言包后台接口：看清单、重编译
// 挂载点：/api/v1/admin，强制 auth:sanctum

Route::prefix('language-pack')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [\App\Modules\LanguagePack\Controllers\LanguagePackController::class, 'index']);

    Route::post('/compile', [\App\Modules\LanguagePack\Controllers\LanguagePackController::class, 'compile']);

});
