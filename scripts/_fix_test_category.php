<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// 1) 在正确表 product_categories 里建「支付测试」
$exist = $pdo->query("select id from product_categories where name='支付测试'")->fetchColumn();
if ($exist) {
    $catId = (int)$exist;
    echo "分类已存在 id=$catId\n";
} else {
    $pdo->prepare("insert into product_categories (parent_id,name,icon,image,description,level,sort,status,created_at,updated_at)
                   values (0,'支付测试','','','支付联调临时分类，测完即删',1,1,1,NOW(),NOW())")->execute();
    $catId = (int)$pdo->lastInsertId();
    echo "已在 product_categories 建「支付测试」id=$catId\n";
}

// 2) 把三个测试商品改挂到新分类
$ids = [750, 751, 752];
$x = $pdo->prepare("update products set category_id=?, updated_at=NOW() where id=?");
foreach ($ids as $id) { $x->execute([$catId, $id]); }
echo "已把商品 " . implode(',', $ids) . " 改挂到分类 $catId\n";

// 3) 清理误插到 categories 表的那条
$del = $pdo->prepare("delete from categories where name='支付测试'");
$del->execute();
echo "已清理 categories 表误建记录 " . $del->rowCount() . " 条\n";

// 4) 复核
echo "\n=== 复核 ===\n";
$rows = $pdo->query("select p.id,p.name,p.price,p.category_id,c.name as cat
                     from products p left join product_categories c on c.id=p.category_id
                     where p.id in (750,751,752)")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    echo "  id={$r['id']}  {$r['name']}  ¥{$r['price']}  分类={$r['cat']}({$r['category_id']})\n";
}
