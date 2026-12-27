<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

function sign(array $p, $priv) {
    ksort($p);
    $msg = urldecode(http_build_query($p));
    $key = openssl_pkey_get_private($priv);
    openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
    return base64_encode($sig);
}
function pem($bare, $type) {
    return "-----BEGIN $type-----\n" . chunk_split(preg_replace('/\s+/', '', $bare), 64, "\n") . "-----END $type-----\n";
}
function callApi($cfg, $method, $biz) {
    $params = [
        'app_id' => $cfg['app_id'], 'method' => $method, 'charset' => 'utf-8',
        'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
        'notify_url' => $cfg['notify_url'],
        'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
    ];
    $params['sign'] = sign($params, pem($cfg['merchant_private_key'], 'PRIVATE KEY'));
    $ch = curl_init($cfg['gateway_url']);
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params), CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25]);
    $body = curl_exec($ch); curl_close($ch);
    $j = json_decode($body, true);
    $k = str_replace('.', '_', $method) . '_response';
    if (!isset($j[$k])) { echo "  [原始回执] " . substr((string)$body, 0, 400) . "\n"; }
    return $j[$k] ?? ['raw' => substr((string)$body, 0, 300)];
}

// 1) 电脑网站支付下单（只生成支付链接，不付款不产生交易）
$r1 = callApi($cfg, 'alipay.trade.page.pay', [
    'out_trade_no' => 'PROBE' . time(),
    'total_amount' => '0.01',
    'subject' => '权限探针',
    'product_code' => 'FAST_INSTANT_TRADE_PAY',
]);
echo "=== alipay.trade.page.pay（电脑网站支付）===\n";
echo "code    : " . ($r1['code'] ?? '?') . "\n";
echo "msg     : " . ($r1['msg'] ?? '?') . "\n";
echo "sub_code: " . ($r1['sub_code'] ?? '-') . "\n";
echo "sub_msg : " . ($r1['sub_msg'] ?? '-') . "\n";
if (!empty($r1['code']) && $r1['code'] === '10000') echo ">>> 有权限！返回支付链接长度=" . strlen($r1['body'] ?? '') . "\n";

// 2) 手机网站支付
$r2 = callApi($cfg, 'alipay.trade.wap.pay', [
    'out_trade_no' => 'PROBEW' . time(),
    'total_amount' => '0.01',
    'subject' => '权限探针',
    'product_code' => 'QUICK_WAP_WAY',
]);
echo "\n=== alipay.trade.wap.pay（手机网站支付）===\n";
echo "code    : " . ($r2['code'] ?? '?') . "\n";
echo "sub_code: " . ($r2['sub_code'] ?? '-') . "\n";
if (!empty($r2['code']) && $r2['code'] === '10000') echo ">>> 有权限！\n";
