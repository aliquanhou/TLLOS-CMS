<?php

// 前台公开配置：设备跳转（无需登录）
// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚）
// 挂载点：/api/v1，由 ModuleServiceProvider 统一加 api 中间件

Route::get('device-redirect/config', [\App\Modules\SystemConfig\Controllers\DeviceRedirectController::class, 'getPublicConfig']);

// 前台公开：站点语言（默认语言 / 启用语言），供 SPA 决定初始语言
Route::get('site/i18n', [\App\Modules\SystemConfig\Controllers\I18nSettingController::class, 'publicConfig']);
