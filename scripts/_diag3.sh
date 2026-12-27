#!/bin/bash
A=/var/www/mall/backend/public/assets
echo "===== 1. 当前入口 chunk 是否含 mall.tllos.com ====="
for f in index-Oz5tHLF0.js vue-vendor-gibsy5SJ.js utils-EQDmnGtW.js; do
  n=$(grep -c "mall\.tllos\.com" "$A/$f" 2>/dev/null)
  echo "$f -> $n 处"
done
echo
echo "===== 2. 全部 chunk 中 md5/时间最新的 pattern 相关 ====="
ls -lt $A/pattern-*.js 2>/dev/null | head -5
echo
echo "===== 3. pattern chunk 内容摘要 ====="
P=$(ls -t $A/pattern-*.js 2>/dev/null | head -1)
echo "file: $P"
grep -c "mall\.tllos\.com" "$P" 2>/dev/null
grep -o ".\{0,70\}images/patterns.\{0,40\}" "$P" 2>/dev/null | head -3
echo
echo "===== 4. 入口 html 的缓存头 ====="
curl -sI http://127.0.0.1/index.html -H "Host: shop.tllos.com" | grep -iE "cache-control|expires|etag|last-modified"
echo
echo "===== 5. shop vhost 配置 ====="
cat /etc/nginx/sites-enabled/shop.tllos.com
