<?php
$j = json_decode(trim(file_get_contents('/root/backups/paycfg_alipay_20261225132256.json')), true);
$priv = $j['merchant_private_key'];
echo "长度: " . strlen($priv) . "\n";
echo "前60字符: [" . substr($priv, 0, 60) . "]\n";
$norm = str_replace(['\\r\\n','\\n','\\r'], "\n", $priv);
echo "归一化后前60: [" . substr($norm, 0, 60) . "]\n";
$k = @openssl_pkey_get_private($norm);
echo "直接加载: " . ($k ? "成功 ✓" : "失败") . "\n";
if (!$k) {
    $bare = preg_replace('/-----[^-]*-----/', '', $norm);
    $bare = preg_replace('/\s+/', '', $bare);
    foreach (['RSA PRIVATE KEY', 'PRIVATE KEY'] as $t) {
        $pem = "-----BEGIN $t-----\n" . chunk_split($bare, 64, "\n") . "-----END $t-----\n";
        $kk = @openssl_pkey_get_private($pem);
        echo "  $t 方式: " . ($kk ? "成功 ✓" : "失败") . "\n";
        if ($kk) { $k = $kk; break; }
    }
}
if (!$k) { echo "全部失败\n"; exit(1); }
$d = openssl_pkey_get_details($k);
$pub = str_replace(["-----BEGIN PUBLIC KEY-----","-----END PUBLIC KEY-----","\n","\r"], '', $d['key']);
echo "\n该私钥对应公钥:\n" . chunk_split($pub, 76, "\n");

$page = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAgLcX6I97z520YiIOJ4TkBR39z8fnC7OIRnoClyLiSO4wlm0Xr6u/zdDIT/Uz3A4hnshzQBHWSGzmhDY5xhQHFYXecTbTsBhFMPmIpE0GmE/83xhKPnV7a8JQO2CZeXf1aMjKXMwolpSbNuTq4B99F6WQX9zSRJZhAYHDU3o1M1Sou+Fri4reH0mxCQZ+W13KrnLK5wxLGvXlyOuA7MmtwMA9zuLG05HFRtrbOV6+CfLAYX9A3gHKznJmCWYHwTLi5g/WfttNYHAVb8xtgLmreF9d3BRemNIVuV6d8l/bOD7aaBxXOhsDydolln+FwbJbMeh/KoGO5yefrn9LfkwlDAQAB';
echo "\n匹配页面应用公钥: " . (substr($pub,0,80) === substr($page,0,80) ? "是 ✓" : "否") . "\n";
