<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$cur = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);
echo "旧 app_id: {$cur['app_id']}\n";
@mkdir('/root/backups', 0755, true);
file_put_contents('/root/backups/paycfg_alipay_'.date('YmdHis').'.json', json_encode($cur, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));

$priv = file_get_contents('/root/alipay_keys_2016121504283012/app_private_pkcs8.pem');
$pub  = trim(file_get_contents('/root/alipay_public_key_2021006199618065.txt'));

$cur['app_id'] = '2021006199618065';
$cur['merchant_private_key'] = $priv;
$cur['alipay_public_key'] = $pub;
$cur['notify_url'] = 'https://shop.tllos.com/api/v1/payment/notify/alipay';
$cur['return_url'] = 'https://shop.tllos.com/api/v1/payment/return/alipay';

$st = $pdo->prepare("update pay_configs set config=? where code='alipay'");
$st->execute([json_encode($cur, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);

// 校验私钥与公钥配对
$k = openssl_pkey_get_private($priv);
$d = openssl_pkey_get_details($k);
$selfPub = preg_replace('/-----[^-]+-----|\s/', '', $d['key']);
$mine = preg_replace('/-----[^-]+-----|\s/', '', file_get_contents('/root/alipay_keys_2016121504283012/app_public.pem'));
echo "私钥可读: " . ($k ? 'OK' : 'FAIL') . "\n";
echo "私钥对应公钥与本地公钥一致: " . ($selfPub === $mine ? 'YES' : 'NO') . "\n";
echo "写入 app_id: {$cur['app_id']}\n";
echo "支付宝公钥长度: " . strlen($pub) . "\n";
echo "done\n";
