<?php

/**
 * 内容模块 · 后台路由
 *
 * 挂载点：/api/v1/admin（ModuleServiceProvider 已统一加 api + auth:sanctum）
 * 这里只需补业务权限中间件 permission:auto。
 *
 * 这是 P-03「路由内聚」的样板：模块自己的路由写在自己的 Routes 目录里，
 * routes/api/v1.php 不再重复声明，模块停用即整组接口卸载。
 */

use App\Modules\Content\Controllers\SensitiveWordController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:auto')->prefix('sensitive-words')->group(function () {
    Route::get('/', [SensitiveWordController::class, 'index']);
    Route::post('/', [SensitiveWordController::class, 'store']);
    Route::put('/{id}', [SensitiveWordController::class, 'update']);
    Route::delete('/{id}', [SensitiveWordController::class, 'destroy']);
    Route::post('/check', [SensitiveWordController::class, 'check']);
});

// ---- 以下由 routes/api/v1.php 迁入（P-03）----
Route::prefix('comments')->middleware(['permission:auto'])->group(function () {

    Route::get('/', [App\Modules\Content\Controllers\CommentController::class, 'index']);

    Route::get('/{id}', [App\Modules\Content\Controllers\CommentController::class, 'show']);

    Route::post('/{id}/reply', [App\Modules\Content\Controllers\CommentController::class, 'reply']);

    Route::post('/{id}/toggle-show', [App\Modules\Content\Controllers\CommentController::class, 'toggleShow']);

    Route::delete('/{id}', [App\Modules\Content\Controllers\CommentController::class, 'destroy']);

});


// 内容管理（地基 G-05 + W 组）
Route::middleware('permission:auto')->prefix('posts')->group(function () {
    Route::get('/', [App\Modules\Content\Controllers\AdminPostController::class, 'index']);
    // W-11：导出必须在 /{id} 之前声明，否则 export 会被当成 id
    Route::get('/export', [App\Modules\Content\Controllers\AdminPostController::class, 'export']);
    Route::post('/', [App\Modules\Content\Controllers\AdminPostController::class, 'store']);
    Route::get('/{id}', [App\Modules\Content\Controllers\AdminPostController::class, 'show']);
    Route::put('/{id}', [App\Modules\Content\Controllers\AdminPostController::class, 'update']);
    Route::delete('/{id}', [App\Modules\Content\Controllers\AdminPostController::class, 'destroy']);

    // W-05：回收站
    Route::post('/{id}/restore', [App\Modules\Content\Controllers\AdminPostController::class, 'restore']);
    Route::delete('/{id}/force', [App\Modules\Content\Controllers\AdminPostController::class, 'forceDelete']);

    // W-01：修订版本
    Route::get('/{id}/revisions', [App\Modules\Content\Controllers\AdminPostController::class, 'revisions']);
    Route::get('/{id}/revisions/{rev}', [App\Modules\Content\Controllers\AdminPostController::class, 'revisionShow']);
    Route::get('/{id}/revisions/{rev}/diff', [App\Modules\Content\Controllers\AdminPostController::class, 'revisionDiff']);
    Route::post('/{id}/revisions/{rev}/restore', [App\Modules\Content\Controllers\AdminPostController::class, 'revisionRestore']);

    // W-02：元数据
    Route::get('/{id}/meta', [App\Modules\Content\Controllers\AdminPostController::class, 'meta']);
    Route::put('/{id}/meta', [App\Modules\Content\Controllers\AdminPostController::class, 'metaUpdate']);
    Route::delete('/{id}/meta/{key}', [App\Modules\Content\Controllers\AdminPostController::class, 'metaDelete']);

    // 结构化正文：PDF 导出（打样单/报价单）
    Route::get('/{id}/pdf', [App\Modules\Content\Controllers\AdminPostController::class, 'pdf']);
});

// 块注册表：后台插入器按注册表渲染表单，避免前端硬编码块类型
Route::get('blocks', [App\Modules\Content\Controllers\AdminPostController::class, 'blocks'])
    ->middleware('permission:auto');

// W-09：能力（caps）矩阵
Route::middleware('permission:auto')->prefix('capabilities')->group(function () {
    Route::get('/', [App\Modules\Content\Controllers\CapabilityController::class, 'index']);
    Route::put('/{roleId}', [App\Modules\Content\Controllers\CapabilityController::class, 'update']);
});

Route::get('post-types', [App\Modules\Content\Controllers\AdminPostController::class, 'types'])
    ->middleware('permission:auto');

Route::middleware('permission:auto')->prefix('terms')->group(function () {
    Route::get('/', [App\Modules\Content\Controllers\AdminPostController::class, 'terms']);
    Route::post('/', [App\Modules\Content\Controllers\AdminPostController::class, 'termStore']);
    Route::put('/{id}', [App\Modules\Content\Controllers\AdminPostController::class, 'termUpdate']);
    Route::delete('/{id}', [App\Modules\Content\Controllers\AdminPostController::class, 'termDestroy']);
    // 分类 ↔ 标签 互转（taxonomy 迁移，同 slug 自动合并）
    Route::post('/{id}/convert', [App\Modules\Content\Controllers\AdminPostController::class, 'termConvert']);
});

// 小工具（页面组件块）：侧栏 / 正文后 / 页脚三栏
Route::middleware('permission:auto')->prefix('widgets')->group(function () {
    Route::get('/', [App\Modules\Content\Controllers\WidgetController::class, 'index']);
    Route::post('/', [App\Modules\Content\Controllers\WidgetController::class, 'store']);
    Route::post('/reorder', [App\Modules\Content\Controllers\WidgetController::class, 'reorder']);
    Route::put('/{id}', [App\Modules\Content\Controllers\WidgetController::class, 'update']);
    Route::post('/{id}/toggle', [App\Modules\Content\Controllers\WidgetController::class, 'toggle']);
    Route::delete('/{id}', [App\Modules\Content\Controllers\WidgetController::class, 'destroy']);
});

// 字段与内容类型：字段定义是数据不是代码，装好就能在后台加字段/加类型
Route::middleware('permission:auto')->prefix('fields')->group(function () {
    Route::get('/', [App\Modules\Content\Controllers\FieldController::class, 'index']);
    Route::get('/defs/{postType}', [App\Modules\Content\Controllers\FieldController::class, 'defs']);
    Route::post('/', [App\Modules\Content\Controllers\FieldController::class, 'store']);
    Route::post('/reorder', [App\Modules\Content\Controllers\FieldController::class, 'reorder']);
    Route::put('/{id}', [App\Modules\Content\Controllers\FieldController::class, 'update']);
    Route::delete('/{id}', [App\Modules\Content\Controllers\FieldController::class, 'destroy']);
});

Route::middleware('permission:auto')->prefix('content-types')->group(function () {
    Route::post('/', [App\Modules\Content\Controllers\FieldController::class, 'storeType']);
    Route::put('/{key}', [App\Modules\Content\Controllers\FieldController::class, 'updateType']);
    Route::delete('/{key}', [App\Modules\Content\Controllers\FieldController::class, 'destroyType']);
});

// 单条内容的字段值（编辑页读写）
Route::middleware('permission:auto')->prefix('posts/{id}/field-values')->group(function () {
    Route::get('/', [App\Modules\Content\Controllers\FieldController::class, 'values']);
    Route::put('/', [App\Modules\Content\Controllers\FieldController::class, 'saveValues']);
});
