#!/bin/bash
echo "===== 1. knit autoindex 上下文 ====="
sed -n '60,90p' /etc/nginx/sites-available/knit.tllos.com

echo
echo "===== 2. shop add_header 所在层级 ====="
grep -n "add_header\|location\|server {" /etc/nginx/sites-enabled/shop.tllos.com | sed -n '1,60p'

echo
echo "===== 3. test_debug.conf 全文 ====="
cat /etc/nginx/conf.d/test_debug.conf 2>/dev/null

echo
echo "===== 4. claude-web.conf 80/8080 部分 ====="
cat /etc/nginx/sites-enabled/claude-web.conf 2>/dev/null | head -40

echo
echo "===== 5. iptables 现状（前 40 条）====="
iptables -S 2>/dev/null | head -40
