<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('channel')->middleware(['permission:auto'])->group(function () {

    Route::get('/{channel}/config', [App\Modules\Channel\Controllers\ChannelSettingController::class, 'getConfig']);

    Route::post('/{channel}/config', [App\Modules\Channel\Controllers\ChannelSettingController::class, 'setConfig']);

    Route::get('/oa/menu', [App\Modules\Channel\Controllers\OfficialAccountMenuController::class, 'detail']);

    Route::post('/oa/menu', [App\Modules\Channel\Controllers\OfficialAccountMenuController::class, 'save']);

    Route::post('/oa/menu/publish', [App\Modules\Channel\Controllers\OfficialAccountMenuController::class, 'saveAndPublish']);

    Route::get('/oa/reply', [App\Modules\Channel\Controllers\OfficialAccountReplyController::class, 'lists']);

    Route::post('/oa/reply', [App\Modules\Channel\Controllers\OfficialAccountReplyController::class, 'add']);

    Route::put('/oa/reply/{id}', [App\Modules\Channel\Controllers\OfficialAccountReplyController::class, 'edit']);

    Route::delete('/oa/reply/{id}', [App\Modules\Channel\Controllers\OfficialAccountReplyController::class, 'delete']);

});

