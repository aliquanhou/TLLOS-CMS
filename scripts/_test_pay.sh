#!/bin/bash
H="https://shop.tllos.com/api/v1"
M="13700000001"
NO="TLL202612251248351299"

echo "=== 订单当前状态 ==="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select id,order_no,status,pay_amount,user_id from orders where order_no='$NO';" 2>/dev/null

echo "=== 登录取 token ==="
TOK=$(curl -s -X POST "$H/auth/login-by-order" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d "{\"mobile\":\"$M\",\"order_no\":\"$NO\"}" | grep -o '"token":"[^"]*"' | cut -d'"' -f4)
echo "token: ${TOK:0:8}...(len=${#TOK})"

OID=$(mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select id from orders where order_no='$NO';" 2>/dev/null)
echo "order_id=$OID"

echo "=== 发起支付宝支付 ==="
curl -s -X POST "$H/payment/pay" -H "Authorization: Bearer $TOK" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d "{\"order_id\":$OID,\"pay_type\":2}" | head -c 700
echo
