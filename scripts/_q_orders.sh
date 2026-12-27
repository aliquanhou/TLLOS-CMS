#!/bin/bash
M="mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B"
echo "=== 订单手机号分布(receiver_mobile) ==="
$M -e "select receiver_mobile,count(*) c,max(created_at) from orders group by receiver_mobile order by c desc limit 15;" 2>&1
echo "=== 最近订单 ==="
$M -e "select id,order_no,receiver_mobile,pay_amount,status,user_id,created_at from orders order by id desc limit 8;" 2>&1
