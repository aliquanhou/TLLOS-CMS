#!/bin/bash
BASE=https://shop.tllos.com/api/v1
MOBILE=13700000022

echo "=== 商品详情页可达性 ==="
for id in 750 751 752; do
  code=$(curl -s -o /dev/null -w "%{http_code}" "https://shop.tllos.com/pattern/$id")
  api=$(curl -s -o /dev/null -w "%{http_code}" "$BASE/products/$id")
  echo "  /pattern/$id -> 页面 $code | 接口 $api"
done

echo
echo "=== 下单 0.01 元商品（id=750）==="
R=$(curl -s -X POST $BASE/guest/orders -H "Content-Type: application/json" \
  -d "{\"mobile\":\"$MOBILE\",\"items\":[{\"product_id\":750,\"quantity\":1}]}")
echo "$R" | head -c 400
echo
TOKEN=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["token"]??"";')
OID=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["order_id"]??"";')
ONO=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["order_no"]??"";')
AMT=$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["pay_amount"]??"";')
echo "订单: id=$OID no=$ONO 金额=$AMT"
[ -z "$OID" ] && { echo "下单失败"; exit 1; }

echo
echo "=== 发起支付 ==="
P=$(curl -s -X POST $BASE/payment/pay -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" -d "{\"order_id\":$OID,\"pay_type\":2}")
echo "$P" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo "code=".($j["code"]??"?")." msg=".($j["message"]??"")."\n"; $u=$j["data"]["pay_params"]["pay_url"]??""; echo "pay_url 长度=".strlen($u)."\n";'
PAYURL=$(echo "$P" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["pay_params"]["pay_url"]??"";')

if [ -n "$PAYURL" ]; then
  echo
  echo "=== 打开支付链接 ==="
  curl -s -o /tmp/p750.html -w "HTTP %{http_code} | 大小 %{size_download}B\n" -L -A "Mozilla/5.0" "$PAYURL"
  grep -oi "收银台\|isv\.[a-z-]*\|错误" /tmp/p750.html 2>/dev/null | head -3 || echo "无异常关键字"
  echo
  echo "订单号 $ONO"
  echo "支付链接（可在手机打开测试付款）:"
  echo "$PAYURL" | head -c 300
  echo "..."
fi
