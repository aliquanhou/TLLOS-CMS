<?php

use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    require base_path('routes/api/v1.php');
});

// 旧售后路由（无 v1 前缀，读的是空壳表 after_sales）已下线，
// 统一走 /api/v1/user/after-sale 与 /api/v1/admin/after-sale。
