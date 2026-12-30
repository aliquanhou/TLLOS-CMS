<?php

use App\Modules\HmiStation\Controllers\ActionController;
use App\Modules\HmiStation\Controllers\AlarmController;
use App\Modules\HmiStation\Controllers\AuthController;
use App\Modules\HmiStation\Controllers\DeviceController;
use App\Modules\HmiStation\Controllers\IntakeController;
use App\Modules\HmiStation\Controllers\PageController;
use App\Modules\HmiStation\Controllers\SnapshotController;
use App\Modules\HmiStation\Controllers\SetupController;
use App\Modules\HmiStation\Http\Middleware\HmiAuth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

/**
 * 值守台页面路由。
 *
 * 由 backend/routes/web.php 顶部的模块前台挂载点统一挂到 web 组，前缀固定 /hmi。
 * 视图命名空间 hmi 指向本模块自己的 resources/views —— 卸载模块时页面跟着走。
 */
View::addNamespace('hmi', realpath(__DIR__ . '/../resources/views'));

Route::prefix('hmi')->group(function () {
    // 登录不套守卫，但要限流：值守台面向公网，别给人慢慢撞密码
    Route::get('login', [AuthController::class, 'show'])->name('hmi.login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('logout', [AuthController::class, 'logout']);

    /**
     * 现场固件的默认填法（2026-12-30 实测 405）。
     *
     * ui_push.c 在 push.url 只填 host:port 时会自动补 /hmi/alarm，现场按默认填
     * 就一定打到这个路径；而这里原来只匹配到 CMS 的 GET 页面，POST 直接 405，
     * 于是每台机器一条也发不进来。给一条与 /api/v1/hmi/alarm 同处理器的 POST 别名，
     * 并摘掉 CSRF（设备不可能带 token）——现场少填一个路径就少一个坑。
     */
    Route::post('alarm', [IntakeController::class, 'push'])
        ->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
        ])
        ->middleware('throttle:120,1');

    // 直接用类名，不依赖宿主注册 'hmi.auth' 别名：模块装到任何租户都不用改内核
    Route::middleware(HmiAuth::class)->group(function () {
        // 看
        Route::get('/', [PageController::class, 'overview'])->name('hmi.overview');
        Route::get('alarms', [PageController::class, 'alarms']);
        Route::get('device/{id}', [PageController::class, 'device'])->whereNumber('id');
        Route::get('system', [PageController::class, 'system']);

        // 处置（通道 B）：白名单命令，前端只出按钮
        Route::post('device/{id}/exec', [ActionController::class, 'exec'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('actions', [ActionController::class, 'index']);

        // 快照（通道 C）
        Route::get('device/{id}/snapshots', [SnapshotController::class, 'index'])->whereNumber('id');
        Route::post('device/{id}/snapshot', [SnapshotController::class, 'pull'])->whereNumber('id');

        // 报警人工处置
        Route::post('alarms/{id}/handle', [AlarmController::class, 'handle'])->whereNumber('id');

        // 设备与凭据
        Route::get('devices', [DeviceController::class, 'index']);
        Route::post('devices', [DeviceController::class, 'store']);
        Route::post('devices/{id}/rotate', [DeviceController::class, 'rotate'])->whereNumber('id');
        Route::post('devices/{id}/remote', [DeviceController::class, 'remote'])->whereNumber('id');

        // 通信配置（W6）：客户自己把一条机台配通 —— 三步填报 + 双向自检
        Route::get('setup/{id}', [SetupController::class, 'show'])->whereNumber('id');
        Route::post('setup/{id}', [SetupController::class, 'save'])->whereNumber('id');
        Route::post('setup/{id}/key', [SetupController::class, 'rotateKey'])->whereNumber('id');
        Route::post('setup/{id}/probe', [SetupController::class, 'probe'])->whereNumber('id')->middleware('throttle:30,1');
    });
});
