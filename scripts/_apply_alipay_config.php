<?php
$cfg = file_get_contents('/root/alipay_new_config.json');
if (strlen($cfg) < 100) { echo "配置异常，终止\n"; exit(1); }
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$st = $pdo->prepare("update pay_configs set config=? where code='alipay'");
$st->execute([$cfg]);
echo "影响行数: " . $st->rowCount() . "\n";

// 回读校验
$row = $pdo->query("select config from pay_configs where code='alipay'")->fetchColumn();
$j = json_decode($row, true);
if (!$j) { echo "JSON 解析失败！\n"; exit(1); }
echo "app_id      = " . $j['app_id'] . "\n";
echo "私钥长度    = " . strlen($j['merchant_private_key']) . "\n";
echo "公钥长度    = " . strlen($j['alipay_public_key']) . "\n";
echo "notify_url  = " . $j['notify_url'] . "\n";
echo "return_url  = " . $j['return_url'] . "\n";
echo "证书残留    = " . (isset($j['alipay_app_cert']) ? '有（需清理）' : '无 ✓') . "\n";
