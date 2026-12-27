#!/bin/bash
H="https://shop.tllos.com/api/v1"
M="13700000001"
echo "=== A. 免注册下单（不登录，只给手机号）==="
R=$(curl -s -X POST "$H/guest/orders" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d "{\"mobile\":\"$M\",\"items\":[{\"product_id\":726,\"quantity\":1}],\"payment_method\":\"alipay\"}")
echo "$R" | head -c 500
NO=$(echo "$R" | grep -o '"order_no":"[^"]*"' | head -1 | cut -d'"' -f4)
echo; echo "order_no = $NO"

echo "=== B. 凭订单号 + 手机号查单 ==="
[ -n "$NO" ] && curl -s "$H/guest/orders/$NO?mobile=$M" -H 'Accept: application/json' | head -c 400
echo
echo "=== C. 用这个订单号登录（验证闭环合拢）==="
[ -n "$NO" ] && curl -s -X POST "$H/auth/login-by-order" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d "{\"mobile\":\"$M\",\"order_no\":\"$NO\"}" | head -c 300
echo
echo "=== D. 错误手机号查同一单（应拒绝）==="
[ -n "$NO" ] && curl -s -o /dev/null -w "  HTTP %{http_code}\n" "$H/guest/orders/$NO?mobile=13900000000"
