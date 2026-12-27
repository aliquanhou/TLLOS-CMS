<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== orders 列 ===\n";
foreach ($pdo->query("show columns from orders")->fetchAll(PDO::FETCH_ASSOC) as $c) echo "  {$c['Field']} {$c['Type']}\n";

echo "\n=== 订单 60 全字段 ===\n";
$o = $pdo->prepare("select * from orders where order_no=?");
$o->execute(['TLL202612251608018406']);
foreach ($o->fetch(PDO::FETCH_ASSOC) as $k => $v) echo "  $k = " . var_export($v, true) . "\n";

echo "\n=== user 27 ===\n";
$u = $pdo->prepare("select id,mobile,nickname,account,username from users where id=27");
$u->execute();
var_export($u->fetch(PDO::FETCH_ASSOC));
echo "\n\n=== payments 列 ===\n";
foreach ($pdo->query("show columns from payments")->fetchAll(PDO::FETCH_ASSOC) as $c) echo "  {$c['Field']} {$c['Type']}\n";
echo "\n=== 该单的支付记录 ===\n";
$p = $pdo->prepare("select * from payments where order_no=? order by id desc limit 3");
try { $p->execute(['TLL202612251608018406']);
  foreach ($p->fetchAll(PDO::FETCH_ASSOC) as $r) echo "  " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
} catch (Exception $e) { echo "  查询失败: " . $e->getMessage() . "\n"; }
