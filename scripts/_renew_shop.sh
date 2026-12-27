#!/bin/bash
echo "===== 1. 正式续期 shop.tllos.com ====="
certbot renew --cert-name shop.tllos.com --force-renewal 2>&1 | tail -8
echo
echo "===== 2. reload nginx ====="
nginx -t 2>&1 | tail -1 && nginx -s reload && echo "reload ok"
echo
echo "===== 3. 复核 shop 证书 ====="
certbot certificates 2>/dev/null | grep -A5 'Certificate Name: shop.tllos.com'
echo
echo "===== 4. 线上 TLS 实测 ====="
echo | openssl s_client -connect shop.tllos.com:443 -servername shop.tllos.com 2>/dev/null | openssl x509 -noout -subject -dates 2>/dev/null
