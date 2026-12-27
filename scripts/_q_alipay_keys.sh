#!/bin/bash
echo "===== shop: pay_configs.alipay 的键与值长度（不打印值） ====="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select config from pay_configs where code='alipay';" 2>/dev/null > /tmp/ali_shop.json
php -r '
$j=json_decode(file_get_contents("/tmp/ali_shop.json"),true);
if(!is_array($j)){echo "解析失败\n";exit;}
foreach($j as $k=>$v){
  if(is_array($v)){echo str_pad($k,28)." = <array>".json_encode(array_keys($v))."\n";continue;}
  $s=trim((string)$v);
  echo str_pad($k,28)." = len=".strlen($s).($s===""?"  <空>":"")."\n";
}'

echo
echo "===== mass: 含 pay/payment/config 的表 ====="
mysql -uroot -N -B -e "select table_name from information_schema.tables where table_schema='mass' and (table_name like '%pay%' or table_name like '%config%');" 2>/dev/null

echo
echo "===== mass: 各候选表的行数与关键列 ====="
for t in $(mysql -uroot -N -B -e "select table_name from information_schema.tables where table_schema='mass' and (table_name like '%pay%' or table_name like '%config%');" 2>/dev/null); do
  c=$(mysql -uroot -N -B -e "select count(*) from mass.$t;" 2>/dev/null)
  echo "  $t rows=$c cols=$(mysql -uroot -N -B -e "select group_concat(column_name) from information_schema.columns where table_schema='mass' and table_name='$t';" 2>/dev/null | head -c 300)"
done
