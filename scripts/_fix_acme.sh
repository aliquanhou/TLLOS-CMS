#!/bin/bash
set -e
SHOP=/etc/nginx/sites-enabled/shop.tllos.com
TS=$(date +%Y%m%d%H%M%S)
cp -a $SHOP /root/nginx-backups/shop.tllos.com.acme.$TS.bak
echo "备份 -> /root/nginx-backups/shop.tllos.com.acme.$TS.bak"

python3 - "$SHOP" <<'PY'
import sys
p = sys.argv[1]
s = open(p, encoding='utf-8').read()

old = """server {
    listen 80;
    listen [::]:80;
    server_name shop.tllos.com;
    return 301 https://$host$request_uri;
}"""

new = """server {
    listen 80;
    listen [::]:80;
    server_name shop.tllos.com;

    # ACME HTTP-01 校验：必须在 301 之前放行，且 root 与 certbot webroot 一致
    location /.well-known/acme-challenge/ {
        root /var/www/mass/server/public;
        default_type text/plain;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}"""

if 'acme-challenge' in s:
    print('已存在 acme-challenge 配置，跳过')
elif old in s:
    s = s.replace(old, new, 1)
    open(p, 'w', encoding='utf-8').write(s)
    print('已重写 80 端口块，放行 ACME 校验')
else:
    print('未匹配到原始 80 端口块，请人工检查')
PY

nginx -t 2>&1 | tail -2
nginx -s reload
sleep 1
echo "--- 校验路径测试 ---"
mkdir -p /var/www/mass/server/public/.well-known/acme-challenge
echo "acme-ok-$(date +%s)" > /var/www/mass/server/public/.well-known/acme-challenge/probe.txt
curl -s -o /tmp/probe.out -w "http: %{http_code} size=%{size_download}\n" http://shop.tllos.com/.well-known/acme-challenge/probe.txt
cat /tmp/probe.out
rm -f /var/www/mass/server/public/.well-known/acme-challenge/probe.txt
