<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

$pem = str_replace("\r\n", "\n", trim(file_get_contents('/root/alipay_keys_2016121504283012/app_private_pkcs1.pem'))) . "\n";
$pub = trim(file_get_contents('/root/alipay_public_key_2021006197648568.txt'));

$cfg['app_id'] = '2021006197648568';
$cfg['merchant_private_key'] = $pem;
$cfg['alipay_public_key'] = $pub;
$cfg['gateway_url'] = 'https://openapi.alipay.com/gateway.do';
$cfg['notify_url'] = 'https://shop.tllos.com/api/v1/payment/notify/alipay';
$cfg['return_url'] = 'https://shop.tllos.com/api/v1/payment/return/alipay';

$pdo->prepare("update pay_configs set config=? where code='alipay'")->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
echo "配置已更新: app_id={$cfg['app_id']} 私钥=" . strlen($pem) . " 支付宝公钥=" . strlen($pub) . "\n";

// 立即开口测试
$params = [
    'app_id' => $cfg['app_id'],
    'method' => 'alipay.trade.page.pay',
    'format' => 'JSON', 'charset' => 'utf-8', 'sign_type' => 'RSA2',
    'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
    'notify_url' => $cfg['notify_url'], 'return_url' => $cfg['return_url'],
    'biz_content' => json_encode([
        'out_trade_no' => 'PROBE' . time(),
        'total_amount' => '0.01',
        'subject' => '权限探针',
        'product_code' => 'FAST_INSTANT_TRADE_PAY',
    ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
];
ksort($params);
$msg = urldecode(http_build_query($params));
$key = openssl_pkey_get_private($pem);
openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($sig);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params), CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25, CURLOPT_FOLLOWLOCATION=>true]);
$body = curl_exec($ch);
$finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
curl_close($ch);

echo "\n=== page.pay 结果 ===\n";
echo "响应长度: " . strlen($body) . "\n";
echo "最终 URL: " . substr($finalUrl, 0, 120) . "\n";

$isErr = preg_match('/调试错误|Insufficient|insufficient|isv\.[a-z-]+/i', $body);
$isCashier = preg_match('/收银台|cashier|扫码支付|请使用支付宝扫码|付款金额/i', $body);
echo "含错误特征: " . ($isErr ? "是 ✗" : "否") . "\n";
echo "含收银台特征: " . ($isCashier ? "是 ✓" : "否") . "\n";
if ($isErr) {
    if (preg_match('/([A-Za-z.]*[Ii]nsufficient[A-Za-z-]*|isv\.[a-z-]+)/', $body, $m)) echo "错误码: {$m[1]}\n";
    if (preg_match('/错误原因[：:]([^<\n]{0,60})/u', $body, $m2)) echo "错误原因: {$m2[1]}\n";
}
echo "\n--- 页面正文片段 ---\n";
echo mb_substr(strip_tags($body), 0, 300) . "\n";
