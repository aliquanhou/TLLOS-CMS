#!/bin/bash
echo "===== 1. shop vhost 配置 ====="
ls /etc/nginx/sites-enabled/ 2>&1
echo
CONF=$(grep -rl "shop.tllos.com" /etc/nginx/sites-enabled/ 2>/dev/null | head -1)
echo "conf: $CONF"
grep -nE "root|location|try_files|alias|valid_referers|deny|expires" "$CONF" 2>/dev/null | head -40
echo
echo "===== 2. 证书链完整性 ====="
echo | openssl s_client -servername shop.tllos.com -connect 127.0.0.1:443 -showcerts 2>/dev/null | grep -c "BEGIN CERTIFICATE"
echo | openssl s_client -servername shop.tllos.com -connect 127.0.0.1:443 2>/dev/null | grep -E "Verify return code|verify error"
echo
echo "===== 3. assets 目录规模 ====="
ls /var/www/mall/backend/public/assets/*.js 2>/dev/null | wc -l
ls /var/www/mall/backend/public/assets/*.css 2>/dev/null | wc -l
echo
echo "===== 4. 入口 html 引用的文件是否存在 ====="
for f in $(grep -oE '/assets/[A-Za-z0-9_.-]+\.(js|css)' /var/www/mall/backend/public/index.html); do
  if [ -f "/var/www/mall/backend/public$f" ]; then echo "OK   $f"; else echo "MISS $f"; fi
done
echo
echo "===== 5. 前端 chunk 里是否有 thumbUrl 的 -t.jpg 逻辑 ====="
grep -l -- "-t.jpg" /var/www/mall/backend/public/assets/*.js 2>/dev/null | head -5
echo
echo "===== 6. nginx error.log 最近 20 条 ====="
tail -20 /var/log/nginx/error.log 2>/dev/null
echo
echo "===== 7. php-fpm 错误日志最近 10 条 ====="
tail -10 /var/log/php8.1-fpm.log 2>/dev/null || tail -10 /var/log/php*-fpm.log 2>/dev/null
