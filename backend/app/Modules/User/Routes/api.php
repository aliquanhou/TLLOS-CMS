<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::prefix('auth')->middleware(['throttle:30,1'])->group(function () {

    Route::post('register', [\App\Modules\User\Controllers\AuthController::class, 'register']);

    Route::post('login', [\App\Modules\User\Controllers\AuthController::class, 'login'])->middleware('throttle:10,1');

    // 免注册商城的登录方式：凭手机号 + 任意一笔自己的订单号登录
    Route::post('login-by-order', [\App\Modules\User\Controllers\AuthController::class, 'loginByOrder']);

    Route::post('sms-code', [\App\Modules\User\Controllers\AuthController::class, 'sendSmsCode'])->middleware('throttle:5,1');

    // 短信通道开通状态：前台据此决定「手机验证码」方式是否可点
    Route::get('sms-status', [\App\Modules\User\Controllers\AuthController::class, 'smsStatus']);

    // 忘记密码（短信验证码通道，需后台「短信通道」已开通）
    Route::post('reset-password-by-sms', [\App\Modules\User\Controllers\AuthController::class, 'resetPasswordBySms'])->middleware('throttle:10,1');

    // 忘记密码自助重置：账号 + 本人订单号 + 新密码（无需短信/邮件通道）
    Route::post('reset-password-by-order', [\App\Modules\User\Controllers\AuthController::class, 'resetPasswordByOrder'])->middleware('throttle:10,1');

    // 忘记密码（邮箱验证码通道，需后台「邮件配置」已开通）
    Route::post('email-code', [\App\Modules\User\Controllers\AuthController::class, 'sendEmailCode'])->middleware('throttle:5,1');
    Route::post('reset-password-by-email', [\App\Modules\User\Controllers\AuthController::class, 'resetPasswordByEmail'])->middleware('throttle:10,1');

});

Route::middleware(['auth:sanctum'])->prefix('invoices')->group(function () {
    Route::get('/my', [\App\Modules\User\Controllers\InvoiceController::class, 'userIndex']);
    Route::post('/apply', [\App\Modules\User\Controllers\InvoiceController::class, 'apply']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::get('agreements/{type}', [\App\Modules\User\Controllers\AgreementController::class, 'show']);

Route::middleware('auth:sanctum')->post('agreements/sign', [\App\Modules\User\Controllers\AgreementController::class, 'sign']);

// ---- 由 routes/api/v1.php 迁入（P-03 二期）：登录态下的账号资料接口 ----
Route::middleware('auth:sanctum')->prefix('auth')->group(function () {

    Route::get('info', [\App\Modules\User\Controllers\AuthController::class, 'info']);

    Route::get('profile', [\App\Modules\User\Controllers\AuthController::class, 'profile']);

    Route::put('profile', [\App\Modules\User\Controllers\AuthController::class, 'updateProfile']);

    Route::post('change-password', [\App\Modules\User\Controllers\AuthController::class, 'changePassword']);

    Route::post('bind-mobile', [\App\Modules\User\Controllers\AuthController::class, 'bindMobile']);

    Route::post('bind-email', [\App\Modules\User\Controllers\AuthController::class, 'bindEmail']);

    Route::post('logout', [\App\Modules\User\Controllers\AuthController::class, 'logout']);

});


