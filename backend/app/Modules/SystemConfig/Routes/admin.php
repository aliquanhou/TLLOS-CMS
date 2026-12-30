<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('system-config')->middleware(['permission:auto'])->group(function () {

    Route::get('/dict-types', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictTypes']);

    Route::post('/dict-types', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictTypeStore']);

    Route::put('/dict-types/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictTypeUpdate']);

    Route::delete('/dict-types/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictTypeDestroy']);

    Route::get('/dict-datas', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictDatas']);

    Route::post('/dict-datas', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictDataStore']);

    Route::put('/dict-datas/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictDataUpdate']);

    Route::delete('/dict-datas/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'dictDataDestroy']);

    Route::get('/hot-searches', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'hotSearches']);

    Route::post('/hot-searches', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'hotSearchStore']);

    Route::put('/hot-searches/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'hotSearchUpdate']);

    Route::delete('/hot-searches/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'hotSearchDestroy']);

    Route::get('/crontabs', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'crontabs']);

    Route::post('/crontabs/{id}/toggle', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'crontabToggle']);

    Route::get('/areas', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'areas']);

    Route::get('/express-templates', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'expressTemplates']);

    Route::post('/express-templates', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'expressTemplateStore']);

    Route::put('/express-templates/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'expressTemplateUpdate']);

    Route::delete('/express-templates/{id}', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'expressTemplateDestroy']);

    Route::get('/files', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'files']);

    Route::get('/file-categories', [App\Modules\SystemConfig\Controllers\SystemConfigController::class, 'fileCategories']);

});

Route::prefix('delivery-type')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\DeliveryTypeController::class, 'index']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\DeliveryTypeController::class, 'store']);

    Route::put('/{id}', [App\Modules\SystemConfig\Controllers\DeliveryTypeController::class, 'update']);

    Route::delete('/{id}', [App\Modules\SystemConfig\Controllers\DeliveryTypeController::class, 'destroy']);

});

Route::prefix('order-setting')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\OrderSettingController::class, 'getConfig']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\OrderSettingController::class, 'saveConfig']);

});

Route::prefix('notice-setting')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\NoticeSettingController::class, 'index']);

    Route::put('/{id}', [App\Modules\SystemConfig\Controllers\NoticeSettingController::class, 'update']);

});

Route::prefix('sms-config')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\SmsConfigController::class, 'getConfig']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\SmsConfigController::class, 'setConfig']);

    // 当前通道是否开通（配置不完整会列出缺什么）
    Route::get('/status', [App\Modules\SystemConfig\Controllers\SmsConfigController::class, 'status']);

    // 发一条测试短信验证配置是否真的通
    Route::post('/test', [App\Modules\SystemConfig\Controllers\SmsConfigController::class, 'test']);

    // 发送记录（含失败原因）
    Route::get('/logs', [App\Modules\SystemConfig\Controllers\SmsConfigController::class, 'logs']);

});

Route::prefix('storage')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\StorageController::class, 'detail']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\StorageController::class, 'setup']);

    Route::post('/change', [App\Modules\SystemConfig\Controllers\StorageController::class, 'change']);

});

Route::prefix('cache')->middleware(['permission:auto'])->group(function () {

    Route::post('/clear', [App\Modules\SystemConfig\Controllers\CacheController::class, 'clear']);

});

Route::prefix('transaction-setting')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\TransactionSettingController::class, 'getConfig']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\TransactionSettingController::class, 'setConfig']);

});

Route::prefix('user-setting')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\UserSettingController::class, 'getConfig']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\UserSettingController::class, 'setConfig']);

    Route::get('/register', [App\Modules\SystemConfig\Controllers\UserSettingController::class, 'getRegisterConfig']);

    Route::post('/register', [App\Modules\SystemConfig\Controllers\UserSettingController::class, 'setRegisterConfig']);

});

Route::prefix('web-setting')->middleware(['permission:auto'])->group(function () {

    Route::get('/website', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'getWebsite']);

    Route::post('/website', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'setWebsite']);

    Route::get('/agreement', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'getAgreement']);

    Route::post('/agreement', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'setAgreement']);

    Route::get('/copyright', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'getCopyright']);

    Route::post('/copyright', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'setCopyright']);

});

Route::prefix('i18n-setting')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\I18nSettingController::class, 'index']);

    Route::post('/', [App\Modules\SystemConfig\Controllers\I18nSettingController::class, 'save']);

});

Route::prefix('system-info')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\SystemInfoController::class, 'info']);

});

Route::prefix('upgrade')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\SystemConfig\Controllers\UpgradeController::class, 'lists']);

    Route::post('/download', [App\Modules\SystemConfig\Controllers\UpgradeController::class, 'downloadPkg']);

    Route::post('/upgrade', [App\Modules\SystemConfig\Controllers\UpgradeController::class, 'upgrade']);

});

Route::middleware(['permission:auto'])->prefix('system/configs')->group(function () {
    Route::get('/device-redirect', [\App\Modules\SystemConfig\Controllers\DeviceRedirectController::class, 'getConfig']);
    Route::post('/device-redirect', [\App\Modules\SystemConfig\Controllers\DeviceRedirectController::class, 'saveConfig']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('map-config', [\App\Modules\SystemConfig\Controllers\MapConfigController::class, 'index']);

    Route::post('map-config', [\App\Modules\SystemConfig\Controllers\MapConfigController::class, 'save']);

    Route::get('hot-searches', [\App\Modules\SystemConfig\Controllers\HotSearchController::class,'index']);

    Route::post('hot-searches', [\App\Modules\SystemConfig\Controllers\HotSearchController::class,'store']);

    Route::put('hot-searches/{id}', [\App\Modules\SystemConfig\Controllers\HotSearchController::class,'update']);

    Route::delete('hot-searches/{id}', [\App\Modules\SystemConfig\Controllers\HotSearchController::class,'destroy']);

    Route::get('sms-configs', [\App\Modules\SystemConfig\Controllers\SmsConfigController::class,'index']);

    Route::post('sms-configs', [\App\Modules\SystemConfig\Controllers\SmsConfigController::class,'store']);

    Route::put('sms-configs/{id}', [\App\Modules\SystemConfig\Controllers\SmsConfigController::class,'update']);

    Route::delete('sms-configs/{id}', [\App\Modules\SystemConfig\Controllers\SmsConfigController::class,'destroy']);

    Route::get('mail-config', [\App\Modules\SystemConfig\Controllers\MailConfigController::class,'show']);

    Route::put('mail-config', [\App\Modules\SystemConfig\Controllers\MailConfigController::class,'save']);

    Route::post('mail-config/test', [\App\Modules\SystemConfig\Controllers\MailConfigController::class,'test']);

    Route::get('mail-config/dns', [\App\Modules\SystemConfig\Controllers\MailConfigController::class,'dnsCheck']);

    Route::get('storage-configs', [\App\Modules\SystemConfig\Controllers\StorageConfigController::class,'index']);

    Route::post('storage-configs', [\App\Modules\SystemConfig\Controllers\StorageConfigController::class,'store']);

    Route::put('storage-configs/{id}', [\App\Modules\SystemConfig\Controllers\StorageConfigController::class,'update']);

    Route::delete('storage-configs/{id}', [\App\Modules\SystemConfig\Controllers\StorageConfigController::class,'destroy']);

    Route::get('crontabs', [\App\Modules\SystemConfig\Controllers\CrontabController::class,'index']);

    Route::post('crontabs', [\App\Modules\SystemConfig\Controllers\CrontabController::class,'store']);

    Route::put('crontabs/{id}', [\App\Modules\SystemConfig\Controllers\CrontabController::class,'update']);

    Route::delete('crontabs/{id}', [\App\Modules\SystemConfig\Controllers\CrontabController::class,'destroy']);

    Route::post('crontabs/{id}/run', [\App\Modules\SystemConfig\Controllers\CrontabController::class,'run']);

    Route::get('file-managers', [\App\Modules\SystemConfig\Controllers\FileManagerController::class,'index']);

    Route::delete('file-managers/{id}', [\App\Modules\SystemConfig\Controllers\FileManagerController::class,'destroy']);

    Route::get('pay-configs', [App\Modules\SystemConfig\Controllers\PayConfigController::class, 'index']);

    Route::post('pay-configs', [App\Modules\SystemConfig\Controllers\PayConfigController::class, 'store']);

    Route::put('pay-configs/{id}', [App\Modules\SystemConfig\Controllers\PayConfigController::class, 'update']);

    Route::delete('pay-configs/{id}', [App\Modules\SystemConfig\Controllers\PayConfigController::class, 'destroy']);

    Route::get('logistics-configs', [App\Modules\SystemConfig\Controllers\LogisticsConfigController::class, 'index']);

    Route::post('logistics-configs', [App\Modules\SystemConfig\Controllers\LogisticsConfigController::class, 'store']);

    Route::get('pay-scenes', [App\Modules\SystemConfig\Controllers\PaySceneController::class, 'index']);

    Route::post('pay-scenes', [App\Modules\SystemConfig\Controllers\PaySceneController::class, 'store']);

    Route::get('web-setting', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'index']);

    Route::post('web-setting', [App\Modules\SystemConfig\Controllers\WebSettingController::class, 'save']);

    Route::get('express-templates', [App\Modules\SystemConfig\Controllers\ExpressTemplateController::class, 'index']);

    Route::post('express-templates', [App\Modules\SystemConfig\Controllers\ExpressTemplateController::class, 'store']);

    Route::put('express-templates/{id}', [App\Modules\SystemConfig\Controllers\ExpressTemplateController::class, 'update']);

    Route::delete('express-templates/{id}', [App\Modules\SystemConfig\Controllers\ExpressTemplateController::class, 'destroy']);

});

// ---- 由 routes/api/v1.php 迁入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {

    Route::get('map-config', [App\Modules\SystemConfig\Controllers\MapConfigController::class, 'index']);

    Route::post('map-config', [App\Modules\SystemConfig\Controllers\MapConfigController::class, 'save']);

});
