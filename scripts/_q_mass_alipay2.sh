#!/bin/bash
echo "=== AliPayService 配置组装部分 ==="
grep -n "cert\|cert_sn\|public_key\|private_key\|yansongda\|Pay::config\|app_id\|notify\|return" /var/www/mass/server/app/common/service/pay/AliPayService.php 2>/dev/null | head -60
echo
echo "=== AliPayBase ==="
grep -n "cert\|public_key\|private_key\|Pay::\|app_id" /var/www/mass/server/app/common/service/pay/AliPayBase.php 2>/dev/null | head -40
echo
echo "=== pay_configs / ls_mall_pay 表结构 ==="
mysql -uroot -e "select id,code,length(config) as cfg_len,update_time from mass.ls_mall_pay;" 2>&1 | head -10
echo
echo "=== config 字段的 key 名（不显示值） ==="
mysql -uroot -N -B -e "select config from mass.ls_mall_pay where id=3;" 2>/dev/null | php -r '$j=json_decode(trim(stream_get_contents(STDIN)),true); if(!$j){echo "解析失败\n";exit;} foreach($j as $k=>$v){echo str_pad($k,28)." len=".strlen((string)$v)."\n";}'
