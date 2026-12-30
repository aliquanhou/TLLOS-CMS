<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('generator')->middleware(['permission:auto'])->group(function () {

    Route::get('/tables', [App\Modules\Tools\Controllers\GeneratorController::class, 'getModels']);

    Route::get('/table', [App\Modules\Tools\Controllers\GeneratorController::class, 'selectTable']);

    Route::get('/data', [App\Modules\Tools\Controllers\GeneratorController::class, 'dataTable']);

    Route::post('/generate', [App\Modules\Tools\Controllers\GeneratorController::class, 'generate']);

    Route::get('/preview', [App\Modules\Tools\Controllers\GeneratorController::class, 'preview']);

    Route::get('/download', [App\Modules\Tools\Controllers\GeneratorController::class, 'download']);

});

Route::prefix('export')->middleware(['permission:auto'])->group(function () {

    Route::post('/', [App\Modules\Tools\Controllers\DownloadController::class, 'export']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('generator/columns/{table}', [\App\Modules\Tools\Controllers\GeneratorController::class,'columns']);

    Route::post('generator/generate', [\App\Modules\Tools\Controllers\GeneratorController::class,'generate']);

});
