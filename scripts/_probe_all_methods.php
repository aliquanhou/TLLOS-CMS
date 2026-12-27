<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$cfg = json_decode($pdo->query("select config from pay_configs where code='alipay'")->fetchColumn(), true);

function call($cfg, $method, $biz, $extra = [], $useNotify = true) {
    $params = [
        'app_id' => $cfg['app_id'], 'method' => $method, 'format' => 'JSON',
        'charset' => 'utf-8', 'sign_type' => 'RSA2',
        'timestamp' => date('Y-m-d H:i:s'), 'version' => '1.0',
        'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
    ];
    if ($useNotify) {
        $params['notify_url'] = $cfg['notify_url'];
        $params['return_url'] = $cfg['return_url'];
    }
    $params = array_merge($params, $extra);
    ksort($params);
    $msg = urldecode(http_build_query($params));
    $k = openssl_pkey_get_private($cfg['merchant_private_key']);
    openssl_sign($msg, $sig, $k, OPENSSL_ALGO_SHA256);
    $params['sign'] = base64_encode($sig);
    $ch = curl_init('https://openapi.alipay.com/gateway.do');
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params), CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>20]);
    $body = curl_exec($ch); curl_close($ch);
    return $body;
}

function judge($label, $body) {
    if (preg_match('/(isv\.[a-z-]+)/i', $body, $m)) {
        $code = $m[1];
        echo sprintf("%-34s ✗ %s\n", $label, $code);
    } elseif (preg_match('/"code"\s*:\s*"(\d+)"/', $body, $m)) {
        echo sprintf("%-34s code=%s (非权限类错误)\n", $label, $m[1]);
        if (preg_match('/"sub_code"\s*:\s*"([^"]+)"/', $body, $m2)) echo "      sub_code={$m2[1]}\n";
    } elseif (preg_match('/收银台|cashier|扫码/i', $body)) {
        echo sprintf("%-34s ✓ 疑似收银台\n", $label);
    } else {
        echo sprintf("%-34s ? 长度%d\n", $label, strlen($body));
    }
}

$amt = '0.01';
// 1. 电脑网站支付（带 product_code）
judge('page.pay + FAST_INSTANT_TRADE_PAY', call($cfg, 'alipay.trade.page.pay', [
    'out_trade_no'=>'A'.time(), 'total_amount'=>$amt, 'subject'=>'测试', 'product_code'=>'FAST_INSTANT_TRADE_PAY']));

// 2. 电脑网站支付（不带 product_code）
judge('page.pay 不带 product_code', call($cfg, 'alipay.trade.page.pay', [
    'out_trade_no'=>'B'.time(), 'total_amount'=>$amt, 'subject'=>'测试']));

// 3. 手机网站支付
judge('wap.pay', call($cfg, 'alipay.trade.wap.pay', [
    'out_trade_no'=>'C'.time(), 'total_amount'=>$amt, 'subject'=>'测试', 'product_code'=>'QUICK_WAP_WAY', 'quit_url'=>'https://shop.tllos.com']));

// 4. 统一收单交易创建
judge('trade.create', call($cfg, 'alipay.trade.create', [
    'out_trade_no'=>'D'.time(), 'total_amount'=>$amt, 'subject'=>'测试']));

// 5. 当面付
judge('precreate', call($cfg, 'alipay.trade.precreate', [
    'out_trade_no'=>'E'.time(), 'total_amount'=>$amt, 'subject'=>'测试']));

// 6. APP支付
judge('app.pay', call($cfg, 'alipay.trade.app.pay', [
    'out_trade_no'=>'F'.time(), 'total_amount'=>$amt, 'subject'=>'测试', 'product_code'=>'QUICK_MSECURITY_PAY']));

// 7. 用户信息（不需要支付产品，验证应用本身是否可用）
judge('user.info.share', call($cfg, 'alipay.user.info.share', [], ['auth_token'=>'dummy'], false));
