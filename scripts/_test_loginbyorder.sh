#!/bin/bash
U="https://shop.tllos.com/api/v1/auth/login-by-order"
echo "== A. 已有账号 13800138000 + 自己的订单 =="
curl -s -X POST "$U" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"mobile":"13800138000","order_no":"TESTPAID1797838807"}' | head -c 400
echo; echo

echo "== B. 新手机号 15618882888 + 自己的订单（应自动开户）=="
curl -s -X POST "$U" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"mobile":"15618882888","order_no":"TLL202609281346113405"}' | head -c 400
echo; echo

echo "== C. 手机号与订单不匹配（应 401）=="
curl -s -o /dev/null -w "HTTP %{http_code}\n" -X POST "$U" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"mobile":"13911112222","order_no":"TLL202609281346113405"}'

echo "== D. 不存在的订单号（应 401）=="
curl -s -X POST "$U" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"mobile":"15618882888","order_no":"NOPE123456"}' | head -c 200
echo
