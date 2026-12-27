<?php
$base = 'https://shop.tllos.com/api/v1';
function post($url, $data, $token = null) {
    $ch = curl_init($url);
    $h = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) $h[] = 'Authorization: Bearer '.$token;
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($data),
        CURLOPT_HTTPHEADER=>$h, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30]);
    $r = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$c, $r];
}
$mobile = '1370000'.rand(1000,9999);
[$c1,$r1] = post("$base/guest/orders", ['mobile'=>$mobile,'items'=>[['product_id'=>750,'quantity'=>1]]]);
$j1 = json_decode($r1, true);
$orderId = $j1['data']['order_id']; $token = $j1['data']['token'];
echo "订单 {$j1['data']['order_no']}\n";
[$c2,$r2] = post("$base/payment/pay", ['order_id'=>$orderId,'pay_type'=>2], $token);
$j2 = json_decode($r2, true);
$pp = $j2['data']['pay_params'] ?? [];
echo "有 gateway: " . (isset($pp['gateway']) ? $pp['gateway'] : 'NO') . "\n";
echo "有 post_params: " . (isset($pp['post_params']) ? 'YES('.count($pp['post_params']).'项)' : 'NO') . "\n";
if (isset($pp['post_params'])) {
    foreach ($pp['post_params'] as $k => $v) echo "  $k = " . substr((string)$v, 0, 60) . "\n";
}
