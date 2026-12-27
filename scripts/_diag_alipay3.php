<?php
$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);
$appCert = $mall['alipay_app_cert'];

echo "=== 证书原始前 60 字节（十六进制）===\n";
echo chunk_split(bin2hex(substr($appCert, 0, 60)), 60, "\n");

echo "\n=== 是否含字面量反斜杠 n ===\n";
echo "含字面 \\n : " . (strpos($appCert, '\\n') !== false ? 'YES' : 'NO') . "\n";
echo "含真换行   : " . (strpos($appCert, "\n") !== false ? 'YES' : 'NO') . "\n";

// 规范化成标准 PEM
$b64 = preg_replace('/-----[^-]+-----/', '', $appCert);
$b64 = preg_replace('/\\\\n|\\\\r|\s+/', '', $b64);
$pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split($b64, 64, "\n") . "-----END CERTIFICATE-----\n";

while (openssl_error_string() !== false);

$x = openssl_x509_read($pem);
echo "\n=== 规范化后解析 ===\n";
echo "x509_read: " . ($x ? 'OK' : 'FAIL') . "\n";
if (!$x) { echo "err: " . openssl_error_string() . "\n"; exit; }

$info = openssl_x509_parse($x);
echo "subject CN : " . ($info['subject']['CN'] ?? '?') . "\n";
echo "issuer  CN : " . ($info['issuer']['CN'] ?? '?') . "\n";
echo "serial     : " . ($info['serialNumber'] ?? '?') . "\n";
echo "valid_to   : " . date('Y-m-d', $info['validTo_time_t'] ?? 0) . "\n";

// 从证书取公钥，验 mall 私钥的签名
$pubFromCert = openssl_pkey_get_public($x);
$pkRaw = preg_replace('/\s+/', '', $mall['alipay_private_key']);
$pk = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($pkRaw, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
if (!openssl_pkey_get_private($pk)) {
    $pk = "-----BEGIN PRIVATE KEY-----\n" . chunk_split($pkRaw, 64, "\n") . "-----END PRIVATE KEY-----\n";
}
$key = openssl_pkey_get_private($pk);
echo "\n=== 关键：应用证书公钥 ↔ mall 私钥 是否配对 ===\n";
if ($pubFromCert && $key) {
    $msg = 'tllos-pair-check';
    openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
    $ok = openssl_verify($msg, $sig, $pubFromCert, OPENSSL_ALGO_SHA256);
    echo ($ok === 1 ? "配对（这把私钥是对的，问题是没走证书模式）" : "不配对（私钥本身就不对）") . " ($ok)\n";
} else {
    echo "取密钥失败 pub=" . ($pubFromCert ? 'ok' : 'fail') . " priv=" . ($key ? 'ok' : 'fail') . "\n";
}
