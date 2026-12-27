<?php
// 严格照官方 alipay-sdk-php AopCertClient 的算法实现
function array2string($arr) {
    $str = '';
    foreach ($arr as $k => $v) { $str .= $k . '=' . $v . ','; }
    return $str;
}
function certSN($pem) {
    $ssl = openssl_x509_parse($pem);
    if ($ssl === false) return null;
    if (isset($ssl['serialNumber']) && strpos($ssl['serialNumber'], '0x') === 0) {
        $ssl['serialNumber'] = hexdec($ssl['serialNumberHex']);
    }
    return md5(array2string(array_reverse($ssl['issuer'])) . $ssl['serialNumber']);
}
function rootCertSN($content) {
    $array = explode('-----END CERTIFICATE-----', $content);
    $SN = null;
    for ($i = 0; $i < count($array) - 1; $i++) {
        $pem = $array[$i] . '-----END CERTIFICATE-----';
        $ssl = openssl_x509_parse($pem);
        if ($ssl === false) continue;
        if (isset($ssl['serialNumber']) && strpos($ssl['serialNumber'], '0x') === 0) {
            $ssl['serialNumber'] = hexdec($ssl['serialNumberHex']);
        }
        $alg = $ssl['signatureTypeLN'] ?? '';
        if ($alg == 'sha1WithRSAEncryption' || $alg == 'sha256WithRSAEncryption') {
            $one = md5(array2string(array_reverse($ssl['issuer'])) . $ssl['serialNumber']);
            $SN = $SN === null ? $one : $SN . '_' . $one;
            echo "  参与根证书 sn: $alg -> $one\n";
        } else {
            echo "  跳过根证书: $alg\n";
        }
    }
    return $SN;
}

$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);
$norm = function($s){ return str_replace(['\\r\\n','\\n','\\r'], "\n", (string)$s); };

$appCertSn = certSN($norm($mall['alipay_app_cert']));
$rootCertSn = rootCertSN($norm($mall['alipay_root_cert']));
echo "\n新算法 app_cert_sn = " . $appCertSn . " (旧算法算出: 1ef9a83d5ac58d66523f83b5a603ed88)\n";
echo "新算法 root_cert_sn = $rootCertSn\n\n";

$params = [
    'app_id' => $mall['alipay_app_id'], 'method' => 'alipay.trade.query', 'charset' => 'utf-8',
    'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
    'app_cert_sn' => $appCertSn, 'alipay_root_cert_sn' => $rootCertSn,
    'biz_content' => json_encode(['out_trade_no' => 'TLL_HEALTHCHECK_000000']),
];
ksort($params);
$msg = urldecode(http_build_query($params));
$rawKey = preg_replace('/\s+/', '', preg_replace('/-----[^-]*-----/', '', $mall['alipay_private_key']));
$key = openssl_pkey_get_private("-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($rawKey, 64, "\n") . "-----END RSA PRIVATE KEY-----\n");
if (!$key) $key = openssl_pkey_get_private("-----BEGIN PRIVATE KEY-----\n" . chunk_split($rawKey, 64, "\n") . "-----END PRIVATE KEY-----\n");
if (!$key) { echo "私钥加载失败: " . openssl_error_string() . "\n"; exit(1); }
openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
if (empty($sig)) { echo "签名失败\n"; exit(1); }
$params['sign'] = base64_encode($sig);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params), CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25]);
$body = curl_exec($ch);
$cerr = curl_error($ch); $chttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
echo "=== HTTP $chttp | curl_err: " . ($cerr ?: 'none') . " | body_len=" . strlen((string)$body) . " ===\n";
$r = json_decode($body, true)['alipay_trade_query_response'] ?? null;
echo "=== 网关回执 ===\n";
if (!$r) { echo "原始内容前600字:\n" . substr((string)$body, 0, 600) . "\n"; exit; }
echo "code    : " . ($r['code'] ?? '?') . "\n";
echo "msg     : " . ($r['msg'] ?? '?') . "\n";
echo "sub_code: " . ($r['sub_code'] ?? '-') . "\n";
echo "sub_msg : " . ($r['sub_msg'] ?? '-') . "\n";
