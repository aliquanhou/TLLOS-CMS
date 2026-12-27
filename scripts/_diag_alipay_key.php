<?php
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$cfg = json_decode(\Illuminate\Support\Facades\DB::table('pay_configs')->where('code', 'alipay')->value('config'), true);
$pk = $cfg['merchant_private_key'] ?? '';
$pub = $cfg['alipay_public_key'] ?? '';

echo "=== 应用私钥 ===\n";
echo "长度: " . strlen($pk) . "\n";
echo "含换行: " . (strpos($pk, "\n") !== false ? 'YES(' . substr_count($pk, "\n") . '个)' : 'NO(单行)') . "\n";
echo "头尾自动补全: " . (strpos($pk, 'BEGIN') !== false ? '已有 PEM 头' : '无 PEM 头') . "\n";
echo "首40字符: " . substr($pk, 0, 40) . "\n";
echo "尾40字符: " . substr($pk, -40) . "\n";

$pem = $pk;
if (strpos($pem, '-----BEGIN') === false) {
    $body = preg_replace('/\s+/', '', $pem);
    $pem = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
    echo ">> 已补 PEM(PRIVATE KEY) 头尾，尝试解析\n";
}
$key = openssl_pkey_get_private($pem);
if ($key === false) {
    echo "PRIVATE KEY 解析失败，改试 PKCS8\n";
    $body = preg_replace('/\s+/', '', $pk);
    $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PRIVATE KEY-----\n";
    $key = openssl_pkey_get_private($pem);
}
echo "私钥解析: " . ($key ? 'OK' : 'FAIL') . "\n";
if ($key) {
    $d = openssl_pkey_get_details($key);
    echo "密钥位数: " . ($d['bits'] ?? '?') . "\n";
    // 用这把私钥签一段固定文本然后自验（只验证密钥本身可用，不代表支付宝认）
    $ok = openssl_sign('tllos-healthcheck', $sig, $key, OPENSSL_ALGO_SHA256);
    echo "openssl_sign: " . ($ok ? 'OK' : 'FAIL') . "\n";
    echo "签名长度: " . strlen(base64_encode($sig)) . "\n";
}

echo "\n=== 支付宝公钥 ===\n";
echo "长度: " . strlen($pub) . "\n";
echo "含换行: " . (strpos($pub, "\n") !== false ? 'YES' : 'NO(单行)') . "\n";
echo "首40字符: " . substr($pub, 0, 40) . "\n";
$pubPem = $pub;
if (strpos($pubPem, '-----BEGIN') === false) {
    $b = preg_replace('/\s+/', '', $pub);
    $pubPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($b, 64, "\n") . "-----END PUBLIC KEY-----\n";
}
$k2 = openssl_pkey_get_public($pubPem);
echo "公钥解析: " . ($k2 ? 'OK' : 'FAIL') . "\n";
if ($k2) { $d2 = openssl_pkey_get_details($k2); echo "公钥位数: " . ($d2['bits'] ?? '?') . "\n"; }
