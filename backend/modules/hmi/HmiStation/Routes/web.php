<?php

use App\Modules\HmiStation\Controllers\AuthController;
use App\Modules\HmiStation\Controllers\DeviceController;
use App\Modules\HmiStation\Controllers\PageController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/**
 * 值守台页面路由。
 *
 * 由 bootstrap 阶段统一挂到 web 组（见 backend/routes/web.php 顶部的模块前台挂载点），
 * 前缀固定 /hmi。视图命名空间 hmi 指向本模块自己的 resources/views ——
 * 卸载模块时页面跟着走，不会在主题里留垃圾。
 */
View::addNamespace('hmi', realpath(__DIR__ . '/../resources/views'));

Route::prefix('hmi')->group(function () {
    // 登录不套守卫，但要限流：值守台面向公网，别给人慢慢撞密码
    Route::get('login', [AuthController::class, 'show'])->name('hmi.login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('logout', [AuthController::class, 'logout']);

    Route::middleware('hmi.auth')->group(function () {
        Route::get('/', [PageController::class, 'overview'])->name('hmi.overview');
        Route::get('alarms', [PageController::class, 'alarms']);
        Route::get('device/{id}', [PageController::class, 'device'])->whereNumber('id');
        Route::get('system', [PageController::class, 'system']);

        Route::get('devices', [DeviceController::class, 'index']);
        Route::post('devices', [DeviceController::class, 'store']);
        Route::post('devices/{id}/rotate', [DeviceController::class, 'rotate'])->whereNumber('id');
        Route::post('devices/{id}/remote', [DeviceController::class, 'remote'])->whereNumber('id');
    });
});
