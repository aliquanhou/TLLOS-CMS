<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

$pem = file_get_contents('/root/alipay_keys_2016121504283012/app_private_pkcs1.pem');
$pem = str_replace("\r\n", "\n", trim($pem)) . "\n";

// 先验证这份 PEM 能被 openssl 使用
$k = openssl_pkey_get_private($pem);
if (!$k) { echo "PEM 无法加载: " . openssl_error_string() . "\n"; exit(1); }
openssl_sign('test', $sig, $k, OPENSSL_ALGO_SHA256);
echo "签名自检: " . (strlen($sig) > 0 ? "通过 ✓" : "失败") . "\n";

$cfg['merchant_private_key'] = $pem;
$st = $pdo->prepare("update pay_configs set config=? where code='alipay'");
$st->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
echo "已写入，影响 " . $st->rowCount() . " 行\n";

$j = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);
echo "回读私钥前40字: " . substr($j['merchant_private_key'], 0, 40) . "\n";
echo "回读私钥长度: " . strlen($j['merchant_private_key']) . "\n";
$k2 = openssl_pkey_get_private($j['merchant_private_key']);
echo "回读后可加载: " . ($k2 ? "是 ✓" : "否 ✗") . "\n";
