<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Modules\Payment\Services\AlipayService;

$alipay = new AlipayService();
$result = $alipay->refund([
    'out_trade_no' => 'TLL202609112220410174',
    'out_refund_no' => 'RFD'.date('YmdHis').'000001',
    'amount' => 0.02,
    'reason' => '售后退款',
]);

echo json_encode($result, JSON_UNESCAPED_UNICODE)."\n";
