<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

function probe($cfg, $method, $biz, $label) {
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
    $ch = curl_init('https://openapi.alipay.com/gateway.do');
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params), CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>20]);
    $body = curl_exec($ch); curl_close($ch);

    $err = preg_match('/insufficient|isv\.[a-z-]+/i', $body);
    $ok  = preg_match('/收银台|cashier|扫码|付款金额|立即支付/i', $body);
    echo sprintf("%-22s 长度=%-6d %s\n", $label, strlen($body),
        $err ? "权限不足 ✗" : ($ok ? "正常 ✓" : "未知（见下）"));
    if (!$err && !$ok) echo "   片段: " . mb_substr(strip_tags($body), 0, 120) . "\n";
    if ($err && preg_match('/(isv\.[a-z-]+)/i', $body, $m)) echo "   错误: {$m[1]}\n";
}

probe($cfg, 'alipay.trade.wap.pay', [
    'out_trade_no' => 'WAP' . time(), 'total_amount' => '0.01',
    'subject' => '探针', 'product_code' => 'QUICK_WAP_WAY',
    'quit_url' => 'https://shop.tllos.com/orders',
], 'wap.pay 手机网站支付');

probe($cfg, 'alipay.trade.precreate', [
    'out_trade_no' => 'QR' . time(), 'total_amount' => '0.01', 'subject' => '探针',
], 'precreate 当面付');

probe($cfg, 'alipay.trade.query', ['out_trade_no' => 'X1'], 'trade.query 查询');
