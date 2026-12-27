<?php
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);

function certSn($pem) {
    $ssl = openssl_x509_parse($pem);
    if (!$ssl) return null;
    $arr = $ssl['issuer'];
    $str = '';
    foreach ($arr as $k => $v) {
        if (is_array($v)) $v = implode(',', $v);
        $str .= $k . '=' . $v . ',';
    }
    $str = rtrim($str, ',');
    return md5($str . $ssl['serialNumber']);
}

$appCert  = $mall['alipay_app_cert'] ?? '';
$rootCert = $mall['alipay_root_cert'] ?? '';
$pubCert  = $mall['alipay_public_cert'] ?? '';

echo "=== 证书解析 ===\n";
foreach (['app_cert' => $appCert, 'root_cert' => $rootCert, 'public_cert' => $pubCert] as $n => $c) {
    $ssl = @openssl_x509_parse($c);
    if (!$ssl) { echo "$n : 解析失败\n"; continue; }
    echo "$n : subject=" . ($ssl['subject']['CN'] ?? '?') . "  valid_to=" . date('Y-m-d', $ssl['validTo_time_t'] ?? 0) . "  sn=" . certSn($c) . "\n";
}

echo "\n=== 公钥一致性（证书里 vs 裸公钥）===\n";
$shop = json_decode(\Illuminate\Support\Facades\DB::table('pay_configs')->where('code','alipay')->value('config'), true);
$pubFromCert = @openssl_pkey_get_public($pubCert);
$pubCerts = $pubFromCert ? openssl_pkey_get_details($pubFromCert)['key'] : '';
$legacy = $shop['alipay_public_key'] ?? '';
$norm = fn($s) => preg_replace('/\s+|-----[^-]+-----/', '', (string)$s);
echo "证书公钥 == 裸公钥 : " . ($norm($pubCerts) === $norm($legacy) ? 'YES 同一把' : 'NO 不同') . "\n";

echo "\n=== 带证书序列号重新请求（判断是否证书模式）===\n";
$params = [
    'app_id'        => $mall['alipay_app_id'],
    'method'        => 'alipay.trade.query',
    'charset'       => 'utf-8',
    'sign_type'     => 'RSA2',
    'timestamp'     => date('Y-m-d H:i:s'),
    'version'       => '1.0',
    'app_cert_sn'   => certSn($appCert),
    'alipay_root_cert_sn' => certSn($rootCert),
    'biz_content'   => json_encode(['out_trade_no' => 'TLL_HEALTHCHECK_000000']),
];
ksort($params);
$msg = urldecode(http_build_query($params));
$pk = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $mall['alipay_private_key']), 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
if (!openssl_pkey_get_private($pk)) {
    $pk = "-----BEGIN PRIVATE KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $mall['alipay_private_key']), 64, "\n") . "-----END PRIVATE KEY-----\n";
}
openssl_sign($msg, $sig, $pk, OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($sig);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query($params),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
]);
$body = curl_exec($ch);
echo "HTTP " . curl_getinfo($ch, CURLINFO_HTTP_CODE) . "\n";
echo "回执: " . substr($body, 0, 600) . "\n";
