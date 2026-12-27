#!/bin/bash
echo "##### mall dry-run 完整报错 #####"
timeout 150 certbot renew --dry-run --cert-name mall.tllos.com 2>&1 | grep -vE "^\s*$" | tail -25

echo
echo "##### letsencrypt.log 最近错误 #####"
tail -60 /var/log/letsencrypt/letsencrypt.log | grep -iE "error|detail|type|too many|rate|challenge" | tail -15
