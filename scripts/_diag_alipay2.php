<?php
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);

echo "=== 三个证书字段开头 80 字符 ===\n";
foreach (['alipay_app_cert', 'alipay_root_cert', 'alipay_public_cert'] as $k) {
    $v = (string)($mall[$k] ?? '');
    echo "$k (len=" . strlen($v) . "):\n  " . str_replace("\n", "\\n", substr($v, 0, 80)) . "\n";
}

echo "\n=== 用支付宝公钥验证「错误回执」的 sign（验证公钥是否正确）===\n";
$params = [
    'app_id' => $mall['alipay_app_id'], 'method' => 'alipay.trade.query', 'charset' => 'utf-8',
    'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
    'biz_content' => json_encode(['out_trade_no' => 'TLL_HEALTHCHECK_000000']),
];
ksort($params);
$msg = urldecode(http_build_query($params));
$pkRaw = preg_replace('/\s+/', '', $mall['alipay_private_key']);
$pk = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($pkRaw, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
if (!openssl_pkey_get_private($pk)) {
    $pk = "-----BEGIN PRIVATE KEY-----\n" . chunk_split($pkRaw, 64, "\n") . "-----END PRIVATE KEY-----\n";
}
openssl_sign($msg, $sig, $pk, OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($sig);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($params), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
$body = curl_exec($ch);
curl_close($ch);

// 提取 alipay_trade_query_response 的原始 JSON 串
$key = '"alipay_trade_query_response":';
$pos = strpos($body, $key);
if ($pos === false) { echo "回执里没有该节点\n"; exit; }
$start = strpos($body, '{', $pos);
$depth = 0; $end = $start;
for ($i = $start; $i < strlen($body); $i++) {
    if ($body[$i] === '{') $depth++;
    if ($body[$i] === '}') { $depth--; if ($depth === 0) { $end = $i; break; } }
}
$signContent = substr($body, $start, $end - $start + 1);
preg_match('/"sign":"([^"]+)"/', $body, $m);
$sign = $m[1] ?? '';

$shop = json_decode(\Illuminate\Support\Facades\DB::table('pay_configs')->where('code', 'alipay')->value('config'), true);
$pubPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $shop['alipay_public_key']), 64, "\n") . "-----END PUBLIC KEY-----\n";
$pub = openssl_pkey_get_public($pubPem);
$v = $pub ? openssl_verify($signContent, base64_decode($sign), $pub, OPENSSL_ALGO_SHA256) : -1;
echo "支付宝公钥验回执签名: " . ($v === 1 ? 'OK（公钥是对的）' : "失败($v)（公钥可能不对）") . "\n";
echo "服务器时区: " . date_default_timezone_get() . "  now=" . date('Y-m-d H:i:s') . "  UTC=" . gmdate('Y-m-d H:i:s') . "\n";
