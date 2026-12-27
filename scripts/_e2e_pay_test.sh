#!/bin/bash
BASE=https://shop.tllos.com/api/v1
MOBILE=13700000021

echo "=== 1. 免注册下单 ==="
R=$(curl -s -X POST $BASE/guest/orders -H "Content-Type: application/json" \
  -d "{\"mobile\":\"$MOBILE\",\"items\":[{\"product_id\":726,\"quantity\":1}]}")
echo "$R" | head -c 500
echo

TOKEN=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["token"]??"";')
ORDER_ID=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["order_id"]??"";')
ORDER_NO=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["order_no"]??"";')
echo "token=${TOKEN:0:20}... order_id=$ORDER_ID order_no=$ORDER_NO"

if [ -z "$ORDER_ID" ]; then echo "下单失败，终止"; exit 1; fi

echo
echo "=== 2. 发起支付宝支付（pay_type=2）==="
P=$(curl -s -X POST $BASE/payment/pay -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d "{\"order_id\":$ORDER_ID,\"pay_type\":2}")
echo "$P" | head -c 800
echo

PAYURL=$(echo "$P" | php -r '$j=json_decode(stream_get_contents(STDIN),true); $d=$j["data"]??[]; echo $d["pay_url"]??($d["payUrl"]??"");')
echo "pay_url 长度: ${#PAYURL}"

if [ -n "$PAYURL" ]; then
  echo
  echo "=== 3. 访问支付链接，看是否跳转到支付宝收银台 ==="
  curl -s -o /dev/null -D - -A "Mozilla/5.0" "$PAYURL" | head -8
fi
