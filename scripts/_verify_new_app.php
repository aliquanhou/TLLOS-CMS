<?php
// 用新应用（公钥模式）直连网关验证
$appId   = '2016121504283012';
$privPem = file_get_contents('/root/alipay_keys_2016121504283012/app_private_pkcs8.pem');
$alipayPubKey = 'MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAwVva7+Xb9kKkQfuccBnPrGG0/9uCtSwwvQOqfIYEsy8y3nheYiXe+JYAGke4Y3s8aN7iRYhbYEV9sWFeuWOKxHp9AA5+VVmqRQXHw0DdGEcaRpXPVUceIXDDEXUrCkChG0Owy9spnibb+P8jcYK50EJd9cs8zoBTz7TmLWleYm+dNwYCo80sWdzobXLPbnq6LLmD5Yp65bvK39dA2zT4QujHvvll5dAsqXeGgkwQLAaHkjtWpSXOOuXuBO2+RdEP02dSW+Ey5QVuT/QKtex2XS2XFZs1pbK+UCeom+7dytpplRFZ4n53KdJx5oYAWwEwPP1Tx0ZrNai9tLrT3QHbVQIDAQAB';

$params = [
    'app_id'      => $appId,
    'method'      => 'alipay.trade.query',
    'charset'     => 'utf-8',
    'sign_type'   => 'RSA2',
    'timestamp'   => date('Y-m-d H:i:s'),
    'version'     => '1.0',
    'biz_content' => json_encode(['out_trade_no' => 'TLL_HEALTHCHECK_000001']),
];
ksort($params);
$msg = urldecode(http_build_query($params));

$key = openssl_pkey_get_private($privPem);
if (!$key) { echo "私钥加载失败\n"; exit(1); }
openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
$params['sign'] = base64_encode($sig);

$ch = curl_init('https://openapi.alipay.com/gateway.do');
curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($params), CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25]);
$body = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

echo "HTTP $http | curl_err: " . ($err ?: 'none') . " | len=" . strlen((string)$body) . "\n";
$json = json_decode($body, true);
$r = $json['alipay_trade_query_response'] ?? null;
if (!$r) { echo "原始: " . substr((string)$body, 0, 500) . "\n"; exit; }
echo "code    : " . ($r['code'] ?? '?') . "\n";
echo "msg     : " . ($r['msg'] ?? '?') . "\n";
echo "sub_code: " . ($r['sub_code'] ?? '-') . "\n";
echo "sub_msg : " . ($r['sub_msg'] ?? '-') . "\n";

// 验签：确认返回报文确实来自支付宝（用刚填的支付宝公钥）
if (!empty($json['sign'])) {
    $pemPub = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($alipayPubKey, 64, "\n") . "-----END PUBLIC KEY-----\n";
    $pub = openssl_pkey_get_public($pemPub);
    $respKey = isset($json['alipay_trade_query_response']) ? 'alipay_trade_query_response' : null;
    // 官方验签：取响应体 JSON 片段原文
    if (preg_match('/"alipay_trade_query_response":(\{.*?\}),"sign"/s', (string)$body, $m)) {
        $ok = openssl_verify($m[1], base64_decode($json['sign']), $pub, OPENSSL_ALGO_SHA256);
        echo "响应验签: " . ($ok === 1 ? "通过 ✓（支付宝公钥正确）" : "失败（" . $ok . "）") . "\n";
    }
}
