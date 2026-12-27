<?php
// 支付宝链路健康检查：验证 app_id + 应用私钥签名 + 支付宝公钥验签 是否配套
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$s = new \App\Modules\Payment\Services\AlipayService();
echo "isConfigured: " . ($s->isConfigured() ? 'YES' : 'NO') . PHP_EOL;
echo "isSandbox   : " . ($s->isSandbox() ? 'YES(沙箱)' : 'NO(正式)') . PHP_EOL;

// 查一笔肯定不存在的交易：只要「交易不存在」这种业务错误能正常返回，
// 就证明 RSA2 签名被支付宝接受、且返回报文用配置的公钥验签通过。
try {
    $r = $s->queryOrder('TLL_HEALTHCHECK_000000');
    echo "queryOrder  => " . json_encode($r, JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (\Throwable $e) {
    echo "queryOrder 异常: " . $e->getMessage() . PHP_EOL;
}

// 回调地址自检
$cfg = \Illuminate\Support\Facades\DB::table('pay_configs')->where('code', 'alipay')->value('config');
$j = json_decode($cfg, true);
echo "app_id      : " . ($j['app_id'] ?? '') . PHP_EOL;
echo "notify_url  : " . ($j['notify_url'] ?? '') . PHP_EOL;
echo "return_url  : " . ($j['return_url'] ?? '') . PHP_EOL;
echo "gateway_url : " . ($j['gateway_url'] ?? '') . PHP_EOL;
