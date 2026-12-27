<?php
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function fp($s) { return substr(hash('sha256', preg_replace('/\s+/', '', (string)$s)), 0, 12); }

// shop 侧
$shop = json_decode(\Illuminate\Support\Facades\DB::table('pay_configs')->where('code', 'alipay')->value('config'), true);
echo "=== shop 侧（tllos_mall.pay_configs.alipay）===\n";
echo "app_id  : " . ($shop['app_id'] ?? '') . "\n";
echo "私钥指纹: " . fp($shop['merchant_private_key'] ?? '') . "  len=" . strlen($shop['merchant_private_key'] ?? '') . "\n";
echo "公钥指纹: " . fp($shop['alipay_public_key'] ?? '') . "  len=" . strlen($shop['alipay_public_key'] ?? '') . "\n";

// mall 侧（mass.ls_mall_pay）
$rows = \Illuminate\Support\Facades\DB::connection('mysql')->select("select id,name,pay_type,config from mass.ls_mall_pay");
echo "\n=== mall 侧（mass.ls_mall_pay）===\n";
foreach ($rows as $r) {
    echo "--- id={$r->id} name={$r->name} pay_type={$r->pay_type} ---\n";
    $c = $r->config;
    $j = json_decode($c, true);
    if (!is_array($j)) {
        echo "  config 非 JSON，长度=" . strlen($c) . "，前 120 字符：" . substr($c, 0, 120) . "\n";
        continue;
    }
    foreach ($j as $k => $v) {
        if (is_array($v)) { echo "  $k = <array>" . json_encode(array_keys($v)) . "\n"; continue; }
        $s = (string)$v;
        $isKey = (stripos($k, 'key') !== false || stripos($k, 'private') !== false || stripos($k, 'public') !== false || stripos($k, 'cert') !== false);
        if ($isKey) {
            echo "  $k = len=" . strlen($s) . " fp=" . fp($s) . "\n";
        } else {
            echo "  $k = " . (strlen($s) > 60 ? substr($s, 0, 60) . '…' : $s) . "\n";
        }
    }
}
