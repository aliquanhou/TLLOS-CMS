<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
echo "=== products 列 ===\n";
foreach ($pdo->query("show columns from products")->fetchAll(PDO::FETCH_ASSOC) as $c) echo "  {$c['Field']} {$c['Type']}\n";
echo "\n=== order_items 列 ===\n";
foreach ($pdo->query("show columns from order_items")->fetchAll(PDO::FETCH_ASSOC) as $c) echo "  {$c['Field']} {$c['Type']}\n";
echo "\n=== 750 全字段 ===\n";
echo json_encode($pdo->query("select * from products where id=750")->fetch(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
echo "\n=== 726 全字段 ===\n";
echo json_encode($pdo->query("select * from products where id=726")->fetch(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
echo "\n=== order_items 62 ===\n";
foreach ($pdo->query("select * from order_items where order_id=62")->fetchAll(PDO::FETCH_ASSOC) as $r) echo json_encode($r, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
