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

// 收集所有根证书 sn 及算法
$s = str_replace(['\\r\\n', '\\n', '\\r'], "\n", (string)$mall['alipay_root_cert']);
$list = []; $pos = 0;
while (($st = strpos($s, '-----BEGIN CERTIFICATE-----', $pos)) !== false) {
    $en = strpos($s, '-----END CERTIFICATE-----', $st);
    if ($en === false) break;
    $pem = substr($s, $st, $en - $st + strlen('-----END CERTIFICATE-----')) . "\n";
    $pos = $en + strlen('-----END CERTIFICATE-----');
    $x = @openssl_x509_read($pem);
    if (!$x) continue;
    $i = openssl_x509_parse($x);
    $list[] = ['alg' => $i['signatureTypeLN'] ?? '?', 'sn' => certSn($pem)];
}
$by = [];
foreach ($list as $c) $by[$c['alg']] = $c['sn'];
echo "算法→sn: " . json_encode($by) . "\n\n";

$sha256 = $by['sha256WithRSAEncryption'] ?? '';
$sha1   = $by['sha1WithRSAEncryption'] ?? '';
$ecdsa  = $by['ecdsa-with-SHA384'] ?? '';
$sm2    = $by['SM2-with-SM3'] ?? '';

$appCertSn = certSn(pemOf($mall['alipay_app_cert']));

$combos = [
    'sha256'                  => [$sha256],
    'sha256+sha1'             => [$sha256, $sha1],
    'sha256+ecdsa'            => [$sha256, $ecdsa],
    'sha256+ecdsa+sha1'       => [$sha256, $ecdsa, $sha1],
    'sha256+sm2'              => [$sha256, $sm2],
    'sha256+sm2+ecdsa+sha1'   => [$sha256, $sm2, $ecdsa, $sha1],
    'sha1'                    => [$sha1],
];

foreach ($combos as $name => $arr) {
    $arr = array_values(array_filter($arr));
    $rootSn = implode('_', $arr);
    $params = [
        'app_id' => $mall['alipay_app_id'], 'method' => 'alipay.trade.query', 'charset' => 'utf-8',
        'sign_type' => 'RSA2', 'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
        'app_cert_sn' => $appCertSn, 'alipay_root_cert_sn' => $rootSn,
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
    $body = curl_exec($ch); curl_close($ch);
    $r = json_decode($body, true)['alipay_trade_query_response'] ?? [];
    printf("%-24s -> code=%-6s sub_code=%s\n", $name, $r['code'] ?? '?', $r['sub_code'] ?? '-');
    if (($r['sub_code'] ?? '') !== 'isv.invalid-alipay-root-cert-sn') {
        echo "  ★ 突破！完整回执：" . substr($body, 0, 400) . "\n";
    }
}
