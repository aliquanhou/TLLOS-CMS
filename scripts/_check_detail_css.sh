#!/bin/bash
cd /var/www/mall/backend/public/assets || exit 1
echo "=== index.html 引用的入口 ==="
grep -o 'assets/index-[A-Za-z0-9_-]*\.js' /var/www/mall/backend/public/index.html

echo
echo "=== 各 detail-*.css 的购买条规则 ==="
for f in detail-*.css; do
  echo "--- $f  ($(date -r "$f" '+%m-%d %H:%M')) ---"
  grep -o 'pd__mobilebar[^}]*}' "$f" | head -3
  echo "    含 50px 规则: $(grep -c 'bottom:calc(50px' "$f" 2>/dev/null)"
done

echo
echo "=== 最新构建的 index js 引用了哪个 detail css ==="
JS=$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' /var/www/mall/backend/public/index.html | head -1 | sed 's|assets/||')
echo "入口 js: $JS"
grep -o 'detail-[A-Za-z0-9_-]*\.css' "$JS" | sort -u | head
