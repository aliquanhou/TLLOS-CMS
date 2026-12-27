#!/bin/bash
set -e
php -r '
$cfg = file_get_contents("/root/alipay_new_config.json");
if (strlen($cfg) < 100) { echo "配置异常，终止\n"; exit(1); }
$esc = str_replace(["\\\\", "\x27"], ["\\\\\\\\", "\\\\\x27"], $cfg);
$sql = "update pay_configs set config=\x27".$esc."\x27, update_time=NOW() where code=\x27alipay\x27;";
file_put_contents("/tmp/upd.sql", $sql);
echo "SQL 已生成，长度=".strlen($sql)."\n";
'
mysql -uroot tllos_mall < /tmp/upd.sql
echo "--- 写入后校验 ---"
mysql -uroot -N -B -e "select config from tllos_mall.pay_configs where code='alipay';" | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!$j){echo "JSON 解析失败！\n";exit(1);} echo "app_id=".$j["app_id"]."\n"; echo "私钥len=".strlen($j["merchant_private_key"])."\n"; echo "公钥len=".strlen($j["alipay_public_key"])."\n"; echo "notify=".$j["notify_url"]."\n"; echo "证书残留=".(isset($j["alipay_app_cert"])?"有":"无")."\n";'
