<?php

use App\Modules\HmiStation\Controllers\IntakeController;
use Illuminate\Support\Facades\Route;

/**
 * 设备侧通道（无登录态，靠上报 key 认机）。
 *
 * 挂到 api/v1 前缀下 —— 实际对外地址：
 *   POST /api/v1/hmi/push     统一入口，body 里 kind=alarm|beat
 *   POST /api/v1/hmi/alarm    报警专用别名（老固件只认这个路径时用）
 *   GET  /api/v1/hmi/health   站点自检，运维用
 *
 * 设备端 push.url 可配，所以路径本身不构成契约；契约在请求体字段与状态码上。
 */
Route::post('hmi/push', [IntakeController::class, 'push']);
Route::post('hmi/alarm', [IntakeController::class, 'push']);
Route::get('hmi/health', [IntakeController::class, 'health']);
// W5-1：/metrics 的 JSON 版。P6 页面直接吃这个接口，不另算一遍，避免页面和接口对不上。
Route::get('hmi/metrics', [IntakeController::class, 'metrics']);
