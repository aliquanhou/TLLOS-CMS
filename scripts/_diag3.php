<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
echo "=== 测试商品 750/751/752 ===\n";
foreach ([750,751,752] as $id) {
    $r = $pdo->query("select id,name,image,download_file,is_virtual from products where id=$id")->fetch(PDO::FETCH_ASSOC);
    echo json_encode($r, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
}
echo "\n=== 一个正常图案商品（J460 对应726）===\n";
echo json_encode($pdo->query("select id,name,image,download_file from products where id=726")->fetch(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";

echo "\n=== 订单明细里的 product_image ===\n";
$q = $pdo->query("select order_id,product_id,product_name,product_image from order_items where order_id=62");
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) echo json_encode($r, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
