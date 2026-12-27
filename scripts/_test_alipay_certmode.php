<?php
$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);

function pemOf($s, $type = 'CERTIFICATE') {
    $b = preg_replace('/-----[^-]*-----/', '', (string)$s);
    $b = str_replace(['\\r\\n', '\\n', '\\r'], '', $b);
    $b = preg_replace('/\s+/', '', $b);
    return "-----BEGIN $type-----\n" . chunk_split($b, 64, "\n") . "-----END $type-----\n";
}
function certSn($pem) {
    $x = @openssl_x509_read($pem);
    if (!$x) return null;
    $i = openssl_x509_parse($x);
    $str = '';
    foreach ($i['issuer'] as $k => $v) { $str .= $k . '=' . (is_array($v) ? implode(',', $v) : $v) . ','; }
    return md5(rtrim($str, ',') . $i['serialNumber']);
}
function rootSn($content) {
    $s = str_replace(['\\r\\n', '\\n', '\\r'], "\n", (string)$content);
    $out = []; $pos = 0;
    while (($st = strpos($s, '-----BEGIN CERTIFICATE-----', $pos)) !== false) {
        $en = strpos($s, '-----END CERTIFICATE-----', $st);
        if ($en === false) break;
        $pem = substr($s, $st, $en - $st + strlen('-----END CERTIFICATE-----')) . "\n";
        $pos = $en + strlen('-----END CERTIFICATE-----');
        $x = @openssl_x509_read($pem);
        if (!$x) continue;
        $i = openssl_x509_parse($x);
        if (($i['signatureTypeLN'] ?? '') === 'sha256WithRSAEncryption') $out[] = certSn($pem);
    }
    return implode('_', $out);
}

$appCertSn  = certSn(pemOf($mall['alipay_app_cert']));
$rootCertSn = rootSn($mall['alipay_root_cert']);
echo "app_cert_sn=$appCertSn\nalipay_root_cert_sn=$rootCertSn\n\n";

$params = [
    'app_id' => $mall['alipay_app_id'], 'method' => 'alipay.trade.query', 'charset' => 'utf-8',
    'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
    'app_cert_sn' => $appCertSn, 'alipay_root_cert_sn' => $rootCertSn,
    'biz_content' => json_encode(['out_trade_no' => 'TLL_HEALTHCHECK_000000']),
];
ksort($params);
$msg = urldecode(http_build_query($params));
$key = openssl_pkey_get_private(pemOf($mall['alipay_private_key'], 'RSA PRIVATE KEY'))
    ?: openssl_pkey_get_private(pemOf($mall['alipay_private_key'], 'PRIVATE KEY'));
openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($sig);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($params), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
$body = curl_exec($ch);
curl_close($ch);
$j = json_decode($body, true);
$r = $j['alipay_trade_query_response'] ?? [];
echo "code=" . ($r['code'] ?? '?') . " sub_code=" . ($r['sub_code'] ?? '-') . "\n";
echo "msg=" . ($r['msg'] ?? '-') . "\n";
echo $body . "\n";
