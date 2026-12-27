<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：api 组由 ModuleServiceProvider 加 api

Route::middleware([\App\Http\Middleware\ApiCache::class])->prefix('comments')->group(function () {
    Route::get('/product', [\App\Modules\Content\Controllers\CommentController::class, 'productList']);
    // W-04：文章评论列表（公开）
    Route::get('/post', [\App\Modules\Content\Controllers\CommentController::class, 'postList']);
});

Route::middleware(['auth:sanctum'])->prefix('comments')->group(function () {
    Route::post('/', [\App\Modules\Content\Controllers\CommentController::class, 'store']);
    // W-04：发表文章评论
    Route::post('/post', [\App\Modules\Content\Controllers\CommentController::class, 'storePost']);
    Route::get('/my', [\App\Modules\Content\Controllers\CommentController::class, 'myList']);
});


// 公开只读 API（E-06）：对外契约，只有 GET，只出已发布内容，自带 60s 缓存头
Route::prefix('public')->middleware(['throttle:60,1'])->group(function () {
    Route::get('/', [\App\Modules\Content\Controllers\PublicApiController::class, 'index']);
    Route::get('/posts', [\App\Modules\Content\Controllers\PublicApiController::class, 'posts']);
    Route::get('/posts/{slug}', [\App\Modules\Content\Controllers\PublicApiController::class, 'post']);
    Route::get('/types', [\App\Modules\Content\Controllers\PublicApiController::class, 'types']);
    Route::get('/taxonomies/{taxonomy}/terms', [\App\Modules\Content\Controllers\PublicApiController::class, 'terms']);
    Route::get('/search', [\App\Modules\Content\Controllers\PublicApiController::class, 'search']);
});

// 统一内容体系（地基 G-05）：文章 / 页面 / 模块自定义类型
Route::prefix('posts')->group(function () {
    Route::get('/', [\App\Modules\Content\Controllers\PostController::class, 'index']);
    Route::get('/{slug}', [\App\Modules\Content\Controllers\PostController::class, 'show']);
});
Route::get('terms', [\App\Modules\Content\Controllers\PostController::class, 'terms']);
Route::get('post-types', [\App\Modules\Content\Controllers\PostController::class, 'types']);
// 内容 schema：每种类型对外公开的字段形状，前端据此自动渲染，不用把字段名写死
Route::get('content-schema', [\App\Modules\Content\Controllers\PostController::class, 'schema']);
