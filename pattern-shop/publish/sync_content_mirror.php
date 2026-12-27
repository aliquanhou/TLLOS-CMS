<?php
/**
 * 把商品侧变更补齐到内容侧（posts / post_meta / terms）。
 *  1) 为 6 个新上架原创花型建立内容镜像
 *  2) 清掉 483 个已删除商品残留的 posts（软删 + 清 meta / 分类关联）
 *  3) 重算 product_cat 分类计数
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

echo 'db=' . DB::connection()->getDatabaseName() . "\n";

$keep = [750, 769, 770, 771, 772, 773, 774];

/* 1. 新商品建镜像 */
$sync = $app->make(\App\Modules\Product\Services\ProductContentSync::class);
foreach ([769, 770, 771, 772, 773, 774] as $id) {
    $p = \App\Modules\Product\Models\Product::find($id);
    if (! $p) { echo "missing {$id}\n"; continue; }
    $sync->sync($p);
    $row = DB::table('posts')->where('id', $id)->first();
    echo "sync {$id} -> post=" . ($row ? $row->title . ' status=' . $row->status : 'NONE') . "\n";
}

/* 2. 清旧 posts */
$ids = DB::table('posts')->where('post_type', 'product')->whereNotIn('id', $keep)->pluck('id')->all();
echo 'purge posts: ' . count($ids) . "\n";
foreach (array_chunk($ids, 400) as $chunk) {
    DB::table('post_meta')->whereIn('post_id', $chunk)->delete();
    DB::table('term_relationships')->whereIn('post_id', $chunk)->delete();
    DB::table('posts')->whereIn('id', $chunk)->update(['deleted_at' => now(), 'status' => 0]);
}

/* 3. 重算分类计数 */
foreach (DB::table('terms')->where('taxonomy', 'product_cat')->pluck('id') as $tid) {
    DB::table('terms')->where('id', $tid)->update([
        'count' => DB::table('term_relationships')->where('term_id', $tid)->count(),
    ]);
}

echo "alive products posts: " . DB::table('posts')->where('post_type', 'product')->whereNull('deleted_at')->count() . "\n";
echo "post_meta rows: " . DB::table('post_meta')->count() . "\n";
echo "terms(product_cat): " . DB::table('terms')->where('taxonomy', 'product_cat')->count() . "\n";
echo "done\n";
