<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// 1) 建测试分类
$exist = $pdo->query("select id from categories where name='支付测试'" )->fetchColumn();
if ($exist) {
    $catId = (int)$exist;
    echo "分类已存在，id=$catId\n";
} else {
    $st = $pdo->prepare("insert into categories (parent_id,name,icon,sort,status,created_at,updated_at) values (0,'支付测试','',999,1,NOW(),NOW())");
    $st->execute();
    $catId = (int)$pdo->lastInsertId();
    echo "已建分类「支付测试」id=$catId\n";
}

// 2) 建测试商品
$items = [
    ['测试图案 · 一分钱',  '0.01', 'J460.bmp', 180, 360, 4, 16, 33238, '/images/patterns/20261221-wm/j460.jpg'],
    ['测试图案 · 两分钱',  '0.02', 'J001.bmp',  0,   0, 4, 16, 0,     '/images/patterns/20261221-wm/j001.jpg'],
    ['测试图案 · 五分钱',  '0.05', 'J460.bmp', 180, 360, 4, 16, 33238, '/images/patterns/20261221-wm/j460.jpg'],
];
$dir = '/var/www/mall/backend/storage/app/private/patterns/';
$out = [];
foreach ($items as $it) {
    [$name, $price, $file, $w, $h, $bits, $colors, $bytes, $img] = $it;
    if (!is_file($dir . $file)) { echo "跳过 $name：文件 $file 不存在\n"; continue; }

    // 已存在同名就不重复建
    $q = $pdo->prepare("select id from products where name=? and category_id=?");
    $q->execute([$name, $catId]);
    if ($rid = $q->fetchColumn()) { echo "已存在：$name (id=$rid)\n"; $out[] = [$rid, $name, $price]; continue; }

    $specs = json_encode([
        'format' => 'BMP', 'width' => $w, 'height' => $h,
        'bits' => $bits, 'colors' => $colors,
        'bytes' => $bytes ?: filesize($dir . $file),
    ], JSON_UNESCAPED_UNICODE);

    $sql = "insert into products
        (source, merchant_id, category_id, brand_id, name, subtitle, main_image, images,
         description, detail, price, original_price, market_price, cost_price,
         stock, sales, views, favorites, is_sku, unit, weight, is_free_shipping,
         is_virtual, download_file, specs, shipping_fee, is_new, is_hot, is_recommend,
         status, on_sale_at, created_at, updated_at)
        values
        ('manual', 0, ?, 0, ?, ?, ?, ?,
         ?, ?, ?, ?, ?, ?,
         999, 0, 0, 0, 0, '份', 0.00, 0,
         1, ?, ?, 0.00, 0, 0, 0,
         1, NOW(), NOW(), NOW())";
    $pdo->prepare($sql)->execute([
        $catId, $name, '支付联调用，付款后立即可下载 BMP 原文件',
        $img, json_encode([$img], JSON_UNESCAPED_UNICODE),
        $name . '，用于支付链路联调测试，内容与正式图案一致。',
        '<p><strong>' . $name . '</strong></p><p>本商品仅用于支付测试，付款后可在订单详情页下载 BMP 原文件。</p>',
        $price, $price, $price, 0,
        $file, $specs,
    ]);
    $id = (int)$pdo->lastInsertId();
    $out[] = [$id, $name, $price];
    echo "已建商品：$name  id=$id  价格=$price  文件=$file\n";
}

echo "\n=== 前台链接 ===\n";
foreach ($out as [$id, $name, $price]) {
    echo "¥$price  $name\n  https://shop.tllos.com/pattern/$id\n";
}
echo "\n分类页：https://shop.tllos.com/patterns?category_id=$catId\n";
