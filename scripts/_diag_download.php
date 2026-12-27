<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$no = 'TLL202612251608018406';
$o = $pdo->prepare("select * from orders where order_no=?");
$o->execute([$no]);
$order = $o->fetch(PDO::FETCH_ASSOC);
if (!$order) { echo "订单不存在\n"; exit; }
echo "订单 {$order['order_no']}  状态={$order['status']}  金额={$order['pay_amount']}  user_id={$order['user_id']}  手机={$order['mobile']}\n";

$it = $pdo->prepare("select * from order_items where order_id=?");
$it->execute([$order['id']]);
foreach ($it->fetchAll(PDO::FETCH_ASSOC) as $row) {
    echo "  明细: product_id={$row['product_id']} 名称={$row['product_name']} 数量={$row['quantity']}\n";
    $p = $pdo->prepare("select id,name,download_file,is_virtual,price from products where id=?");
    $p->execute([$row['product_id']]);
    $prod = $p->fetch(PDO::FETCH_ASSOC);
    echo "    商品: name={$prod['name']} download_file=" . var_export($prod['download_file'], true) . " is_virtual={$prod['is_virtual']}\n";
    if ($prod['download_file']) {
        $f = '/var/www/mall/backend/storage/app/private/patterns/' . $prod['download_file'];
        echo "    文件: $f  exists=" . (file_exists($f) ? 'YES' : 'NO') . " size=" . (file_exists($f) ? filesize($f) : 0) . "\n";
        if (file_exists($f)) {
            $fh = fopen($f, 'rb'); $head = fread($fh, 16); fclose($fh);
            echo "    头16字节: " . bin2hex($head) . "\n";
        }
    }
}

// payments
$pay = $pdo->prepare("select * from payments where order_id=? order by id desc limit 3");
$pay->execute([$order['id']]);
foreach ($pay->fetchAll(PDO::FETCH_ASSOC) as $p) {
    echo "  支付记录: {$p['payment_no']} 状态={$p['status']} 金额={$p['amount']} 交易号=" . ($p['transaction_id'] ?? '') . "\n";
}
