#!/bin/bash
set -e
BK=/root/backups
mkdir -p $BK
STAMP=$(date +%Y%m%d%H%M%S)

# 1) 备份现有 alipay 配置
mysql -uroot -N -B -e "select config from tllos_mall.pay_configs where code='alipay';" > $BK/paycfg_alipay_$STAMP.json
echo "已备份: $BK/paycfg_alipay_$STAMP.json ($(wc -c < $BK/paycfg_alipay_$STAMP.json) 字节)"

# 2) 读出当前配置的键，确认结构
echo "--- 现有键 ---"
php -r '$j=json_decode(trim(file_get_contents($argv[1])),true); foreach($j as $k=>$v){echo str_pad($k,28)." len=".strlen((string)$v)."\n";}' $BK/paycfg_alipay_$STAMP.json

# 3) 写新配置：换成自己的应用 + 公钥模式
php -r '
$file = $argv[1];
$cfg = json_decode(trim(file_get_contents($file)), true) ?: [];

$privPem = file_get_contents("/root/alipay_keys_2016121504283012/app_private_pkcs8.pem");
$privBare = preg_replace("/-----[^-]*-----/", "", $privPem);
$privBare = preg_replace("/\s+/", "", $privBare);

$pubBare = trim(file_get_contents("/root/alipay_public_key_new.txt"));

$cfg["app_id"] = "2016121504283012";
$cfg["merchant_private_key"] = $privBare;
$cfg["alipay_public_key"] = $pubBare;
$cfg["gateway_url"] = "https://openapi.alipay.com/gateway.do";
$cfg["notify_url"] = "https://shop.tllos.com/api/v1/payment/notify/alipay";
$cfg["return_url"] = "https://shop.tllos.com/api/v1/payment/return/alipay";
$cfg["sign_type"] = "RSA2";
// 清掉证书模式残留，避免代码误走证书逻辑
foreach (["alipay_app_cert","alipay_root_cert","alipay_public_cert","alipay_app_cert_sn","alipay_root_cert_sn"] as $k) {
    unset($cfg[$k]);
}
file_put_contents("/root/alipay_new_config.json", json_encode($cfg, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
echo "新配置已生成，app_id=".$cfg["app_id"]." 私钥长度=".strlen($cfg["merchant_private_key"])." 支付宝公钥长度=".strlen($cfg["alipay_public_key"])."\n";
' $BK/paycfg_alipay_$STAMP.json
