<?php
$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);
$content = $mall['alipay_root_cert'];

// 字面量转义序列统一成真换行（先长后短）
$s = str_replace(['\\r\\n', '\\n', '\\r'], "\n", $content);
echo "含 BEGIN 次数: " . substr_count($s, '-----BEGIN CERTIFICATE-----') . "\n\n";

$pos = 0; $idx = 0;
while (($start = strpos($s, '-----BEGIN CERTIFICATE-----', $pos)) !== false) {
    $end = strpos($s, '-----END CERTIFICATE-----', $start);
    if ($end === false) break;
    $pem = substr($s, $start, $end - $start + strlen('-----END CERTIFICATE-----')) . "\n";
    $pos = $end + strlen('-----END CERTIFICATE-----');
    $idx++;
    $x = @openssl_x509_read($pem);
    if (!$x) { echo "第 $idx 张: 解析失败\n"; continue; }
    $i = openssl_x509_parse($x);
    $issuer = '';
    foreach ($i['issuer'] as $k => $v) { $issuer .= "$k=" . (is_array($v) ? implode(',', $v) : $v) . ','; }
    $sn = md5(rtrim($issuer, ',') . $i['serialNumber']);
    echo "第 $idx 张: CN=" . ($i['subject']['CN'] ?? '?')
        . " | 算法=" . ($i['signatureTypeLN'] ?? '?')
        . " | serial=" . ($i['serialNumber'] ?? '?')
        . " | sn=$sn\n";
}
