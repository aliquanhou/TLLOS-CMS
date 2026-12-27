<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API 全局路由（P-03 路由内聚收口后）
|--------------------------------------------------------------------------
|
| 这里只剩「不属于任何业务模块」的框架级路由。
| 其余全部已内聚到 app/Modules/{Name}/Routes/{api,admin}.php，
| 由 ModuleServiceProvider 按模块启停自动挂载——模块停用，其接口随之卸载。
|
*/

// 未登录时 auth 中间件的重定向目标（命名路由 login）
// 用控制器而非闭包，否则 route:cache 无法序列化
Route::get('/login', [\App\Http\Controllers\AuthFallbackController::class, 'login'])->name('login');
