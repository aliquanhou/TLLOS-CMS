<?php
/**
 * 下架测试商品（保留数据，随时可在后台重新上架做支付回归）。
 * 目的：前台在售商品统一价 9.90，不出现「统一价 ¥0.01」和黑底测试图。
 */
define('LARAVEL_START', microtime(true));
$core = '/var/www/tllos/_saas/core';
$tenant = '/var/www/tllos/_saas/tenants/shop';
require $core . '/vendor/autoload.php';
$app = require_once $core . '/bootstrap/app.php';
$app->useEnvironmentPath($tenant);
$app->useStoragePath($tenant . '/storage');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

foreach ([750, 751, 752, 768] as $id) {
    $p = DB::table('products')->where('id', $id)->first();
    if (! $p) { echo "{$id} 不存在\n"; continue; }
    DB::table('products')->where('id', $id)->update(['status' => 0, 'updated_at' => now()]);
    DB::table('posts')->where('id', $id)->update(['status' => 0, 'updated_at' => now()]);
    echo "下架 {$id} {$p->name}\n";
}

echo "在售: " . DB::table('products')->where('status', 1)->whereNull('deleted_at')->count() . "\n";
$st = DB::table('products')->where('status', 1)->whereNull('deleted_at')
    ->selectRaw('MIN(price) mn, MAX(price) mx, COUNT(DISTINCT price) dc')->first();
echo "价格 min={$st->mn} max={$st->mx} 不同价位数={$st->dc}\n";
