#!/bin/bash
BASE=https://shop.tllos.com/api/v1
TOKEN="${TLLOS_TOKEN:?请先 export TLLOS_TOKEN=登录令牌}"
OID=57

echo "=== 重新发起支付，取 pay_url ==="
P=$(curl -s -X POST $BASE/payment/pay -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" -d "{\"order_id\":$OID,\"pay_type\":2}")
echo "$P" | head -c 200
echo
PAYURL=$(echo "$P" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["data"]["pay_params"]["pay_url"] ?? "";')
echo "pay_url 长度: ${#PAYURL}"
echo "app_id 检查: $(echo "$PAYURL" | grep -o 'app_id=[0-9]*')"

if [ -z "$PAYURL" ]; then echo "未取到 pay_url"; exit 1; fi

echo
echo "=== 访问支付链接（模拟浏览器跳转）==="
curl -s -o /tmp/alipay_page.html -w "HTTP %{http_code} | 最终URL: %{url_effective} | 大小: %{size_download}B\n" \
  -L -A "Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120" "$PAYURL"

echo
echo "=== 页面特征检查 ==="
if grep -qi "收银台\|收银\|alipay" /tmp/alipay_page.html 2>/dev/null; then
  echo "页面含支付宝收银台特征 ✓"
else
  echo "未检出收银台特征"
fi
grep -o "<title>[^<]*</title>" /tmp/alipay_page.html 2>/dev/null | head -2
echo "--- 是否含错误关键字 ---"
grep -oi "isv\.[a-z-]*\|错误代码\|系统繁忙" /tmp/alipay_page.html 2>/dev/null | head -5 || echo "无错误关键字 ✓"
