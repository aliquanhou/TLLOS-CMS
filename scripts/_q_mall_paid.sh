#!/bin/bash
echo "=== mass 库里的订单/支付相关表 ==="
mysql -uroot -N -B -e "select table_name from information_schema.tables where table_schema='mass' and (table_name like '%order%' or table_name like '%pay%');" 2>/dev/null

for t in $(mysql -uroot -N -B -e "select table_name from information_schema.tables where table_schema='mass' and (table_name like '%order%' or table_name like '%pay%');" 2>/dev/null); do
  n=$(mysql -uroot -N -B -e "select count(*) from mass.$t;" 2>/dev/null)
  echo "  $t rows=$n"
done

echo
echo "=== ls_order 里支付成功的记录（若有该表）==="
mysql -uroot -N -B -e "select id,order_sn,order_amount,pay_status,pay_way,transaction_id,create_time from mass.ls_order where pay_status=1 order by id desc limit 8;" 2>/dev/null || echo "  无 ls_order 或无数据"

echo
echo "=== 任何非空 transaction_id 的订单 ==="
mysql -uroot -N -B -e "select count(*) from mass.ls_order where transaction_id is not null and transaction_id<>'';" 2>/dev/null || echo "  n/a"
