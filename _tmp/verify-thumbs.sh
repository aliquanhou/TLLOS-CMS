#!/bin/bash
PUB=/var/www/tllos/_saas/tenants/shop/public
ok=0; bad=0
: > /tmp/still-missing.txt
while IFS=$'\t' read -r id img; do
  [ -z "$img" ] && continue
  t="$PUB/${img#/}"
  t="${t%.jpg}-t.jpg"
  if [ -f "$t" ]; then ok=$((ok+1)); else bad=$((bad+1)); echo "$id $img" >> /tmp/still-missing.txt; fi
done < /tmp/prod-imgs.txt
echo "缩略图就绪: $ok / 缺失: $bad"
[ "$bad" -gt 0 ] && cat /tmp/still-missing.txt
echo "--- 抽样 HTTP 校验 ---"
for p in p1482 p1428 p1400 p1163; do
  code=$(curl -s -o /dev/null -w "%{http_code}" "https://shop.tllos.com/images/patterns/gallery/$p-t.jpg")
  echo "  $p-t.jpg -> $code"
done
