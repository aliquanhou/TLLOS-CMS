<?php
$f = '/var/www/tllos/_saas/core/modules/mall/Product/Routes/admin.php';
$s = file_get_contents($f);
if (str_contains($s, 'PatternPublishController')) { echo "路由已存在，跳过\n"; exit(0); }
$old = "    Route::middleware(\\App\\Http\\Middleware\\ApiCache::class)->prefix('products')->group(function () {";
$new = <<<'CODE'
    // 图案投放：创作端一次调用上架一件可售 BMP 数字商品（解析 BMP + 渲三图 + 建商品 + 写英文翻译）
    Route::prefix('patterns')->group(function () {

        Route::post('publish', [\App\Modules\Product\Controllers\PatternPublishController::class, 'publish']);

        Route::post('check', [\App\Modules\Product\Controllers\PatternPublishController::class, 'check']);

    });

CODE;
$new .= $old;
if (substr_count($s, $old) !== 1) { fwrite(STDERR, "锚点命中 " . substr_count($s, $old) . " 次\n"); exit(1); }
file_put_contents($f, str_replace($old, $new, $s));
echo "路由已插入\n";
