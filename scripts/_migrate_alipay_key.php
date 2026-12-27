<?php
// 把 mall 站(mass.ls_mall_pay)真实的支付宝应用私钥，迁移到 shop 的 pay_configs
require '/var/www/mall/backend/vendor/autoload.php';
$app = require '/var/www/mall/backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function fp($s) { return substr(hash('sha256', preg_replace('/\s+/', '', (string)$s)), 0, 12); }

// 1. 从 mass 取原始配置（root 权限，走命令行导出，避免权限问题）
$raw = shell_exec('mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;"');
$mall = json_decode(trim($raw), true);
if (!is_array($mall)) { fwrite(STDERR, "读取 mass 配置失败\n"); exit(1); }

$mallPrivRaw = preg_replace('/\s+/', '', $mall['alipay_private_key'] ?? '');
$mallAppId   = $mall['alipay_app_id'] ?? '';
echo "mall app_id      : $mallAppId\n";
echo "mall 私钥 len/fp : " . strlen($mallPrivRaw) . " / " . fp($mallPrivRaw) . "\n";

// 2. 包成 PEM（原始是 PKCS1 裸 base64，无头尾）
$pem = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($mallPrivRaw, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
$key = openssl_pkey_get_private($pem);
if (!$key) {
    $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split($mallPrivRaw, 64, "\n") . "-----END PRIVATE KEY-----\n";
    $key = openssl_pkey_get_private($pem);
}
if (!$key) { fwrite(STDERR, "私钥无法解析，中止\n"); exit(1); }
echo "PEM 解析        : OK (" . (openssl_pkey_get_details($key)['bits'] ?? '?') . " bit)\n";

// 3. 读取 shop 现有配置
$row = \Illuminate\Support\Facades\DB::table('pay_configs')->where('code', 'alipay')->first();
$cfg = json_decode($row->config, true);
$oldPriv = $cfg['merchant_private_key'] ?? '';
echo "shop 原私钥 fp  : " . fp($oldPriv) . "  len=" . strlen($oldPriv) . "\n";

// 4. 用「mall 私钥 + shop 支付宝公钥」做一次本地配对自检
$pubRaw = preg_replace('/\s+/', '', $cfg['alipay_public_key'] ?? '');
$pubPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($pubRaw, 64, "\n") . "-----END PUBLIC KEY-----\n";
$pub = openssl_pkey_get_public($pubPem);
$msg = 'tllos-pair-check';
openssl_sign($msg, $sig, $key, OPENSSL_ALGO_SHA256);
$ok = $pub ? openssl_verify($msg, $sig, $pub, OPENSSL_ALGO_SHA256) : -1;
echo "新私钥配旧公钥  : " . ($ok === 1 ? '配对成功' : "不配对($ok)") . "\n";

// 5. 写入
$cfg['merchant_private_key'] = $pem;
$cfg['app_id'] = $mallAppId ?: ($cfg['app_id'] ?? '');
\Illuminate\Support\Facades\DB::table('pay_configs')->where('id', $row->id)->update([
    'config' => json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
]);
echo "已写入 shop pay_configs.alipay\n";
echo "写入后私钥 fp   : " . fp($pem) . "  len=" . strlen($pem) . "\n";
