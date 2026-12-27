<?php
$base = 'https://shop.tllos.com/api/v1';
function post($url, $data, $token = null) {
    $ch = curl_init($url);
    $h = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) $h[] = 'Authorization: Bearer '.$token;
    curl_setopt_array($ch, [
        CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($data),
        CURLOPT_HTTPHEADER=>$h, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30,
    ]);
    $r = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$c, $r];
}

$mobile = '1370000'.rand(1000,9999);
[$c1,$r1] = post("$base/guest/orders", ['mobile'=>$mobile,'items'=>[['product_id'=>750,'quantity'=>1]]]);
echo "下单 HTTP $c1\n";
$j1 = json_decode($r1, true);
if (!isset($j1['data']['order_no'])) { echo substr($r1,0,600)."\n"; exit; }
$orderNo = $j1['data']['order_no'];
$orderId = $j1['data']['order_id'];
$token = $j1['data']['token'];
echo "订单号: $orderNo  id=$orderId  金额={$j1['data']['pay_amount']}\n";

[$c2,$r2] = post("$base/payment/pay", ['order_id'=>$orderId,'pay_type'=>2], $token);
echo "支付 HTTP $c2\n";
$j2 = json_decode($r2, true);
$payUrl = $j2['data']['pay_params']['pay_url'] ?? null;
echo "pay_url: " . ($payUrl ? substr($payUrl,0,160).'...' : 'NONE') . "\n";
if (!$payUrl) { echo substr($r2,0,800)."\n"; exit; }

$ch = curl_init($payUrl);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30, CURLOPT_FOLLOWLOCATION=>true,
  CURLOPT_MAXREDIRS=>5, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_SSL_VERIFYHOST=>0,
  CURLOPT_USERAGENT=>'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36']);
$b = curl_exec($ch); $i = curl_getinfo($ch); curl_close($ch);
echo "\n打开 pay_url → HTTP {$i['http_code']} 长度 ".strlen($b)."\n最终URL: {$i['url']}\n";
if (preg_match('/(收银台|订单金额|立即支付|扫一扫)/u', $b)) echo "✓ 页面含收银台关键词\n";
if (preg_match('/(insufficient|调试错误|ISV)/i', $b)) echo "✗ 仍是错误页\n";
echo "订单号留存: $orderNo\n";
