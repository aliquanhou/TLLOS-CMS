<?php
// 直连支付宝网关，看原始回执：验证「app_id + 应用私钥」是否被支付宝接受
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$cfg = json_decode(\Illuminate\Support\Facades\DB::table('pay_configs')->where('code', 'alipay')->value('config'), true);

$params = [
    'app_id'      => $cfg['app_id'],
    'method'      => 'alipay.trade.query',
    'charset'     => 'utf-8',
    'sign_type'   => 'RSA2',
    'timestamp'   => date('Y-m-d H:i:s'),
    'version'     => '1.0',
    'biz_content' => json_encode(['out_trade_no' => 'TLL_HEALTHCHECK_000000']),
];
ksort($params);
$message = urldecode(http_build_query($params));
openssl_sign($message, $signature, $cfg['merchant_private_key'], OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($signature);

$ch = curl_init($cfg['gateway_url'] ?? 'https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query($params),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
]);
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP $code\n";
echo "=== 原始回执 ===\n";
echo $body . "\n";
