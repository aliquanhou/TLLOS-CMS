<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

echo "=== 最初的支付宝配置（备份）===\n";
$j = json_decode(trim(file_get_contents('/root/backups/paycfg_alipay_20261225132256.json')), true);
echo "app_id = " . ($j['app_id'] ?? '?') . "\n";
echo "私钥长度 = " . strlen($j['merchant_private_key'] ?? '') . "\n";
echo "证书字段 = " . (isset($j['alipay_app_cert']) ? '有' : '无') . "\n";
echo "根证书字段 = " . (isset($j['alipay_root_cert']) ? '有' : '无') . "\n";

echo "\n=== 应用证书 CN ===\n";
$cert = str_replace(['\\r\\n','\\n','\\r'], "\n", $j['alipay_app_cert'] ?? '');
if ($x = @openssl_x509_read($cert)) {
    $i = openssl_x509_parse($x);
    echo "CN = " . ($i['subject']['CN'] ?? '?') . "\n";
}

echo "\n=== mall 用的 app_id ===\n";
$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$m = json_decode(trim($raw), true);
echo "app_id = " . ($m['alipay_app_id'] ?? '?') . "\n";
