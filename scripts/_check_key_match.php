<?php
// 取原始私钥，算出对应公钥，与应用页面上显示的应用公钥比对
$j = json_decode(trim(file_get_contents('/root/backups/paycfg_alipay_20261225132256.json')), true);
$priv = $j['merchant_private_key'];
if (strpos($priv, 'BEGIN') === false) {
    $priv = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $priv), 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
}
$k = openssl_pkey_get_private($priv);
if (!$k) {
    $priv8 = "-----BEGIN PRIVATE KEY-----\n" . chunk_split(preg_replace('/\s+/', '', $j['merchant_private_key']), 64, "\n") . "-----END PRIVATE KEY-----\n";
    $k = openssl_pkey_get_private($priv8);
}
if (!$k) { echo "私钥无法加载\n"; exit(1); }

$d = openssl_pkey_get_details($k);
$pubBare = str_replace(["-----BEGIN PUBLIC KEY-----", "-----END PUBLIC KEY-----", "\n", "\r"], '', $d['key']);
echo "原始私钥对应的应用公钥:\n";
echo chunk_split($pubBare, 76, "\n");

echo "\n=== 与页面显示的应用公钥比对 ===\n";
$pageKey = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAgLcX6I97z520YiIOJ4TkBR39z8fnC7OIRnoClyLiSO4wlm0Xr6u/zdDIT/Uz3A4hnshzQBHWSGzmhDY5xhQHFYXecTbTsBhFMPmIpE0GmE/83xhKPnV7a8JQO2CZeXf1aMjKXMwolpSbNuTq4B99F6WQX9zSRJZhAYHDU3o1M1Sou+Fri4reH0mxCQZ+W13KrnLK5wxLGvXlyOuA7MmtwMA9zuLG05HFRtrbOV6+CfLAYX9A3gHKznJmCWYHwTLi5g/WfttNYHAVb8xtgLmreF9d3BRemNIVuV6d8l/bOD7aaBxXOhsDydolln+FwbJbMeh/KoGO5yefrn9LfkwlDAQAB';
$cmp = substr($pubBare, 0, 80) === substr(preg_replace('/\s+/', '', $pageKey), 0, 80);
echo "前80字符一致: " . ($cmp ? "是 → 私钥就是这个应用的！" : "否 → 私钥不属于这个应用") . "\n";
echo "实际计算公钥前80: " . substr($pubBare, 0, 80) . "\n";
echo "页面显示公钥前80: " . substr(preg_replace('/\s+/', '', $pageKey), 0, 80) . "\n";

echo "\n=== 也检查 mall 库里的私钥 ===\n";
$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$m = json_decode(trim($raw), true);
$mp = $m['alipay_private_key'] ?? '';
foreach (['RSA PRIVATE KEY', 'PRIVATE KEY'] as $t) {
    $pem = "-----BEGIN $t-----\n" . chunk_split(preg_replace('/\s+/', '', $mp), 64, "\n") . "-----END $t-----\n";
    if ($mk = @openssl_pkey_get_private($pem)) {
        $md = openssl_pkey_get_details($mk);
        $mb = str_replace(["-----BEGIN PUBLIC KEY-----","-----END PUBLIC KEY-----","\n","\r"], '', $md['key']);
        echo "  ($t) 公钥前80: " . substr($mb, 0, 80) . "\n";
        echo "  与该应用公钥匹配: " . (substr($mb,0,80) === substr(preg_replace('/\s+/','',$pageKey),0,80) ? "是 ✓" : "否") . "\n";
        break;
    }
}
