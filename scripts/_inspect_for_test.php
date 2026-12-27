<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$p = $pdo->query("select id,name,main_image,images,category_id,price,original_price,stock,unit,weight,is_virtual,download_file,specs,status,on_sale_at,description,detail from products where id=726")->fetch(PDO::FETCH_ASSOC);
echo "=== 样板商品 726 ===\n";
foreach ($p as $k => $v) {
    $s = (string)$v;
    echo str_pad($k, 16) . " = " . (strlen($s) > 120 ? substr($s, 0, 120) . '...(' . strlen($s) . '字)' : $s) . "\n";
}

echo "\n=== BMP 文件是否存在 ===\n";
$dir = '/var/www/mall/backend/storage/app/private/patterns/';
foreach (['J460.bmp', 'J482.bmp', 'J001.bmp'] as $f) {
    echo "$f : " . (is_file($dir . $f) ? "存在 " . filesize($dir . $f) . "B" : "不存在") . "\n";
}

echo "\n=== 预览图是否存在 ===\n";
$wm = '/var/www/mall/backend/public/images/patterns/20261221-wm/';
foreach (['j460.jpg', 'j482.jpg', 'j460-tile.jpg'] as $f) {
    echo "$f : " . (is_file($wm . $f) ? "存在 " . filesize($wm . $f) . "B" : "不存在") . "\n";
}

echo "\n=== 现有分类总数 ===\n";
echo $pdo->query("select count(*) from categories")->fetchColumn() . "\n";
echo "最大 category_id: " . $pdo->query("select max(id) from categories")->fetchColumn() . "\n";
echo "products 最大 id: " . $pdo->query("select max(id) from products")->fetchColumn() . "\n";
