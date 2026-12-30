<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：admin 组由 ModuleServiceProvider 加 api + auth:sanctum

Route::prefix('permission')->middleware(['permission:auto'])->group(function () {

    Route::get('/role', [App\Modules\Permission\Controllers\PermissionController::class, 'roleList']);

    Route::post('/role', [App\Modules\Permission\Controllers\PermissionController::class, 'roleStore']);

    Route::put('/role/{id}', [App\Modules\Permission\Controllers\PermissionController::class, 'roleUpdate']);

    Route::delete('/role/{id}', [App\Modules\Permission\Controllers\PermissionController::class, 'roleDestroy']);

    Route::get('/menu', [App\Modules\Permission\Controllers\PermissionController::class, 'menuList']);

    Route::get('/dept', [App\Modules\Permission\Controllers\PermissionController::class, 'deptList']);

    Route::post('/dept', [App\Modules\Permission\Controllers\PermissionController::class, 'deptStore']);

    Route::put('/dept/{id}', [App\Modules\Permission\Controllers\PermissionController::class, 'deptUpdate']);

    Route::delete('/dept/{id}', [App\Modules\Permission\Controllers\PermissionController::class, 'deptDestroy']);

    // 权限点字典（P-01）：后台入口 → 权限点 绑定
    Route::get('/points', [App\Modules\Permission\Controllers\PermissionController::class, 'permissionPoints']);

    Route::get('/permissions', [App\Modules\Permission\Controllers\PermissionController::class, 'permissionList']);

    Route::post('/permissions', [App\Modules\Permission\Controllers\PermissionController::class, 'permissionStore']);

    Route::put('/permissions/{id}', [App\Modules\Permission\Controllers\PermissionController::class, 'permissionUpdate']);

    Route::delete('/permissions/{id}', [App\Modules\Permission\Controllers\PermissionController::class, 'permissionDestroy']);

});


// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----
Route::middleware(['permission:auto'])->group(function () {
    Route::get('roles', [\App\Modules\Permission\Controllers\AdminRoleController::class,'index']);

    Route::post('roles', [\App\Modules\Permission\Controllers\AdminRoleController::class,'store']);

    Route::get('organization', [App\Modules\Permission\Controllers\OrganizationController::class, 'index']);

    Route::post('organization', [App\Modules\Permission\Controllers\OrganizationController::class, 'store']);

});

// ---- 由 routes/api/v1.php 迁入（P-03 二期）----
// 后台菜单树与角色资源式接口，路径与 v1.php 时期完全一致，前端无需改动
Route::middleware(['permission:auto'])->group(function () {

    Route::get('menus', [\App\Modules\Permission\Controllers\PermissionController::class, 'index']);

    Route::prefix('roles')->group(function () {

        Route::get('/', [\App\Modules\Permission\Controllers\AdminRoleController::class, 'index']);

        Route::get('{id}', [\App\Modules\Permission\Controllers\AdminRoleController::class, 'show']);

        Route::post('/', [\App\Modules\Permission\Controllers\AdminRoleController::class, 'store']);

        Route::put('{id}', [\App\Modules\Permission\Controllers\AdminRoleController::class, 'update']);

        Route::delete('{id}', [\App\Modules\Permission\Controllers\AdminRoleController::class, 'destroy']);

    });

});

// ---- 后台侧边栏导航树（J-04）----
// 不挂 permission:auto：菜单是全体管理员的骨架，按权限裁剪菜单另行处理。
Route::get('navigation', [\App\Modules\Permission\Controllers\PermissionController::class, 'navigation']);
