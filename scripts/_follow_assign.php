<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

$params = [
    'app_id' => $cfg['app_id'], 'method' => 'alipay.trade.page.pay', 'format' => 'JSON',
    'charset' => 'utf-8', 'sign_type' => 'RSA2',
    'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
    'notify_url' => $cfg['notify_url'], 'return_url' => $cfg['return_url'],
    'biz_content' => json_encode(['out_trade_no'=>'H'.time(),'total_amount'=>'0.01','subject'=>'测试商品','product_code'=>'FAST_INSTANT_TRADE_PAY'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
];
ksort($params);
$msg = urldecode(http_build_query($params));
$k = openssl_pkey_get_private($cfg['merchant_private_key']);
openssl_sign($msg, $sig, $k, OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($sig);

$jar = '/tmp/alipay_cookie.txt'; @unlink($jar);
$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [
    CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params),
    CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30,
    CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>5,
    CURLOPT_COOKIEJAR=>$jar, CURLOPT_COOKIEFILE=>$jar,
    CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_SSL_VERIFYHOST=>0,
    CURLOPT_USERAGENT=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36',
]);
$body = curl_exec($ch);
$info = curl_getinfo($ch);
curl_close($ch);

echo "最终URL: {$info['url']}\nHTTP: {$info['http_code']}\n长度: ".strlen($body)."\n\n";
// 抽正文文字
$txt = preg_replace('/<script[\s\S]*?<\/script>/i','',$body);
$txt = preg_replace('/<style[\s\S]*?<\/style>/i','',$txt);
$txt = strip_tags($txt);
$txt = html_entity_decode($txt, ENT_QUOTES, 'UTF-8');
$txt = preg_replace('/\s+/u',' ',$txt);
echo trim(mb_substr($txt,0,1500))."\n";
