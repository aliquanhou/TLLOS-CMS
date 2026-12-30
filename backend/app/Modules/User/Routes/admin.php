<?php

/**
 * 会员模块 · 后台路由
 *
 * 挂载点：/api/v1/admin/members （中间件 auth:sanctum 由模块内核统一加）
 * 这是模块化路由的示范：新板块写在自己的 Routes/admin.php 里，
 * 不再往 routes/api/v1.php 这个巨型文件里堆。
 */

use App\Modules\User\Controllers\AdminMemberController;
use Illuminate\Support\Facades\Route;

Route::prefix('members')->group(function () {
    Route::get('/', [AdminMemberController::class, 'index']);
    Route::get('stats', [AdminMemberController::class, 'stats']);
    Route::get('trend', [AdminMemberController::class, 'trend']);
    // 全局登录日志 + 风控汇总（必须放在 {id} 之前，否则会被当成会员 ID）
    Route::get('login-logs', [AdminMemberController::class, 'loginLogs']);
    Route::get('export', [AdminMemberController::class, 'export']);
    // 站内通知：群发 / 送达记录（同样放在 {id} 之前）
    Route::post('notify', [AdminMemberController::class, 'notify']);
    Route::get('{id}', [AdminMemberController::class, 'show'])->whereNumber('id');
    Route::put('{id}', [AdminMemberController::class, 'update'])->whereNumber('id');
    Route::post('{id}/status', [AdminMemberController::class, 'status'])->whereNumber('id');
    Route::post('{id}/reset-password', [AdminMemberController::class, 'resetPassword'])->whereNumber('id');
    Route::get('{id}/logins', [AdminMemberController::class, 'logins'])->whereNumber('id');
    Route::get('{id}/notifications', [AdminMemberController::class, 'notifications'])->whereNumber('id');
});

// ---- 以下由 routes/api/v1.php 迁入（P-03）----
Route::prefix('user-auth')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\User\Controllers\UserAuthController::class, 'index']);

    Route::get('/{id}', [App\Modules\User\Controllers\UserAuthController::class, 'show']);

    Route::post('/{id}/audit', [App\Modules\User\Controllers\UserAuthController::class, 'audit']);

});

Route::middleware(['permission:auto'])->prefix('agreements')->group(function () {
    Route::get('/', [\App\Modules\User\Controllers\AgreementController::class, 'index']);
    Route::post('/', [\App\Modules\User\Controllers\AgreementController::class, 'store']);
    Route::put('/{id}', [\App\Modules\User\Controllers\AgreementController::class, 'update']);
});

Route::middleware(['permission:auto'])->prefix('invoices')->group(function () {
    Route::get('/', [\App\Modules\User\Controllers\InvoiceController::class, 'index']);
    Route::post('/{id}/issue', [\App\Modules\User\Controllers\InvoiceController::class, 'issue']);
    Route::post('/{id}/reject', [\App\Modules\User\Controllers\InvoiceController::class, 'reject']);
});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('users', [\App\Modules\User\Controllers\AdminUserController::class, 'index']);

    Route::get('users/{id}', [\App\Modules\User\Controllers\AdminUserController::class, 'show']);

    Route::put('users/{id}', [\App\Modules\User\Controllers\AdminUserController::class, 'update']);

    Route::post('users/{id}/toggle-status', [\App\Modules\User\Controllers\AdminUserController::class, 'toggleStatus']);

});
