<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

function build($cfg, $method, $biz) {
    $params = [
        'app_id' => $cfg['app_id'], 'method' => $method, 'format' => 'JSON',
        'charset' => 'utf-8', 'sign_type' => 'RSA2',
        'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
        'notify_url' => $cfg['notify_url'], 'return_url' => $cfg['return_url'],
        'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
    ];
    ksort($params);
    $msg = urldecode(http_build_query($params));
    $k = openssl_pkey_get_private($cfg['merchant_private_key']);
    openssl_sign($msg, $sig, $k, OPENSSL_ALGO_SHA256);
    $params['sign'] = base64_encode($sig);
    return $params;
}

$params = build($cfg, 'alipay.trade.page.pay', [
    'out_trade_no' => 'G'.time(), 'total_amount' => '0.01', 'subject' => '测试商品',
    'product_code' => 'FAST_INSTANT_TRADE_PAY',
]);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query($params),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_HEADER => true,
]);
$resp = curl_exec($ch);
$err  = curl_error($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$headSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
curl_close($ch);

echo "HTTP: $code\n";
echo "curl_error: " . ($err ?: '(none)') . "\n";
echo "总长度: " . strlen((string)$resp) . "\n";
echo "--- headers ---\n";
echo substr((string)$resp, 0, $headSize);
echo "--- body 前1200 ---\n";
echo substr((string)$resp, $headSize, 1200);
echo "\n";
