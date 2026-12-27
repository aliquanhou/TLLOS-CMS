<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "=== product_categories 表结构 ===\n";
foreach ($pdo->query("desc product_categories")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    echo "  {$r['Field']}  {$r['Type']}  null={$r['Null']}  key={$r['Key']}\n";
}

echo "\n=== 现有商品分类（有商品挂载的）===\n";
$rows = $pdo->query("select c.id, c.name, c.parent_id, c.status, count(p.id) as cnt
                     from product_categories c left join products p on p.category_id=c.id and p.status=1
                     group by c.id, c.name, c.parent_id, c.status order by cnt desc limit 20")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) echo "  id={$r['id']}  名称={$r['name']}  父={$r['parent_id']}  状态={$r['status']}  在售商品={$r['cnt']}\n";

echo "\n=== 98 号分类 ===";
$c = $pdo->query("select * from product_categories where id=98")->fetch(PDO::FETCH_ASSOC);
echo $c ? "  存在：" . json_encode($c, JSON_UNESCAPED_UNICODE) . "\n" : "  不存在（图案商品挂空分类）\n";

echo "\n=== 97 号分类 ===";
$c = $pdo->query("select id,name,parent_id,status from product_categories where id=97")->fetch(PDO::FETCH_ASSOC);
echo $c ? "  " . json_encode($c, JSON_UNESCAPED_UNICODE) . "\n" : "  不存在\n";

echo "\n=== 最大 id ===\n";
echo "  " . $pdo->query("select max(id) from product_categories")->fetchColumn() . "\n";
