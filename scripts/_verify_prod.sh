#!/bin/bash
H="https://shop.tllos.com"
echo "=== 1. 首页入口 ==="
curl -s "$H/" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1
echo "=== 2. SPA 路由直达（都应 200 + 返回 index.html）==="
for p in / /home /patterns /pattern/726 /checkout /login /downloads; do
  code=$(curl -s -o /dev/null -w "%{http_code}" "$H$p")
  echo "  $p -> $code"
done
echo "=== 3. 新 JS 与平铺图可访问 ==="
js=$(curl -s "$H/" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)
curl -s -o /dev/null -w "  /$js -> %{http_code} %{size_download}B\n" "$H/$js"
curl -s -o /dev/null -w "  j460-tile.jpg -> %{http_code} %{size_download}B\n" "$H/images/patterns/20261221-wm/j460-tile.jpg"
echo "=== 4. 接口连通 ==="
curl -s "$H/api/v1/products?limit=1" | head -c 160
echo
echo "=== 5. 旧页面特征是否已消失（应无输出）==="
curl -s "$H/" | grep -o '其他登录方式' || echo "  ok: 首页无旧内容"
