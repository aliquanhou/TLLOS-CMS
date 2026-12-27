#!/bin/bash
set -e
B=/var/www/mall/backend
S=$(date +%Y%m%d%H%M%S)

echo "===== 1. 备份 ====="
cp -a $B/app/Modules/Payment/Controllers/PaymentNotifyController.php /root/backups/PaymentNotifyController.php.$S
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select config from pay_configs where code='alipay';" 2>/dev/null > /root/backups/alipay_config.$S.json
ls -lh /root/backups/alipay_config.$S.json

echo "===== 2. 语法检查 ====="
php -l /root/deploy-staging/PaymentNotifyController.php

echo "===== 3. 替换控制器 ====="
cp -f /root/deploy-staging/PaymentNotifyController.php $B/app/Modules/Payment/Controllers/PaymentNotifyController.php
chown www-data:www-data $B/app/Modules/Payment/Controllers/PaymentNotifyController.php

echo "===== 4. 修正 return_url 指向本站 ====="
php -r '
$pdo = new PDO("mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4","tllos","__DB_PASSWORD__");
$row = $pdo->query("select id,config from pay_configs where code=\"alipay\"")->fetch(PDO::FETCH_ASSOC);
$j = json_decode($row["config"], true);
$old = $j["return_url"] ?? "";
$j["return_url"] = "https://shop.tllos.com/api/v1/payment/return/alipay";
if (!empty($j["notify_url"]) && strpos($j["notify_url"], "shop.tllos.com") === false) {
    $j["notify_url"] = "https://shop.tllos.com/api/v1/payment/notify/alipay";
}
$st = $pdo->prepare("update pay_configs set config=? where id=?");
$st->execute([json_encode($j, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE), $row["id"]]);
echo "return_url: $old -> " . $j["return_url"] . PHP_EOL;
echo "notify_url: " . $j["notify_url"] . PHP_EOL;
'

echo "===== 5. 清缓存 ====="
cd $B && php artisan optimize:clear >/dev/null 2>&1 && echo cleared

echo "===== 6. 链路健康检查（真签名 + 真验签）====="
php /root/check_alipay.php
