<?php

// 语言包公开接口（无需登录）：各端启动时按需拉取词条
// 挂载点：/api/v1，由 ModuleServiceProvider 统一加 api 中间件

Route::get('i18n/catalog', [\App\Modules\LanguagePack\Controllers\LanguagePackController::class, 'catalog'])
    ->name('i18n.catalog');

Route::get('i18n/{locale}/{domain}', [\App\Modules\LanguagePack\Controllers\LanguagePackController::class, 'dictionary'])
    ->where('locale', '[A-Za-z_\-]{2,12}')
    ->where('domain', '[a-z]{3,12}')
    ->name('i18n.dictionary');
