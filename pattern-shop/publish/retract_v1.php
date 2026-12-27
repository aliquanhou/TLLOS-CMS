<?php
/**
 * 撤回 S001–S006 这批原创花型：
 *   - 备份在 DB 全库 dump 之外，这里只做定向硬删并打印明细
 *   - 删除商品、内容镜像(posts/post_meta/term_relationships)、译文、分类、分类词条
 *   - 文件不在此脚本处理，另行移动到备份目录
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

$ids = [769, 770, 771, 772, 773, 774];
$cats = [100, 101, 102, 103];

echo "=== 删除前核对 ===\n";
foreach ($ids as $id) {
    $p = DB::table('products')->where('id', $id)->first();
    echo $p ? "  {$id} {$p->name} ¥{$p->price} status={$p->status}\n" : "  {$id} 不存在\n";
}

DB::beginTransaction();
try {
    DB::table('product_comments')->whereIn('product_id', $ids)->delete();
    DB::table('user_favorites')->whereIn('goods_id', $ids)->delete();
    DB::table('content_translations')->where('entity_type', 'product')->whereIn('entity_id', $ids)->delete();
    DB::table('post_meta')->whereIn('post_id', $ids)->delete();
    DB::table('term_relationships')->whereIn('post_id', $ids)->delete();
    DB::table('posts')->whereIn('id', $ids)->where('post_type', 'product')->delete();
    $nProd = DB::table('products')->whereIn('id', $ids)->delete();

    /* 分类与词条 */
    DB::table('content_translations')->where('entity_type', 'category')->whereIn('entity_id', $cats)->delete();
    $nCat = DB::table('product_categories')->whereIn('id', $cats)->delete();
    $termIds = DB::table('terms')->where('taxonomy', 'product_cat')->whereIn('slug', array_map(fn($c) => 'cat-' . $c, $cats))->pluck('id')->all();
    if ($termIds) {
        DB::table('term_relationships')->whereIn('term_id', $termIds)->delete();
        DB::table('terms')->whereIn('id', $termIds)->delete();
    }
    DB::commit();
    echo "=== 已删除 ===\n";
    echo "  products: {$nProd}\n";
    echo "  product_categories: {$nCat}\n";
    echo "  terms(product_cat): " . count($termIds) . "\n";
} catch (\Throwable $e) {
    DB::rollBack();
    echo "失败回滚: " . $e->getMessage() . "\n";
    exit(1);
}

echo "=== 现状 ===\n";
echo 'products 全部: ' . DB::table('products')->count() . '（在售 ' . DB::table('products')->where('status', 1)->whereNull('deleted_at')->count() . "）\n";
echo 'posts product: ' . DB::table('posts')->where('post_type', 'product')->count() . "\n";
echo 'post_meta: ' . DB::table('post_meta')->count() . "\n";
echo 'product_categories: ' . DB::table('product_categories')->count() . "\n";
echo 'content_translations(product): ' . DB::table('content_translations')->where('entity_type', 'product')->count() . "\n";
