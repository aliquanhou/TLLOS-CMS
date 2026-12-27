#!/bin/bash
set -e
D=/root/alipay_keys_2016121504283012
mkdir -p $D
cd $D
openssl genrsa -out app_private_pkcs1.pem 2048 2>/dev/null
openssl pkcs8 -topk8 -inform PEM -in app_private_pkcs1.pem -outform PEM -nocrypt -out app_private_pkcs8.pem
openssl rsa -in app_private_pkcs1.pem -pubout -out app_public.pem 2>/dev/null

echo "===== 应用公钥（复制这一整行，填到开放平台）====="
grep -v "PUBLIC KEY" app_public.pem | tr -d '\n'
echo
echo
echo "===== 校验 ====="
openssl rsa -in app_private_pkcs1.pem -pubout 2>/dev/null | md5sum
openssl rsa -pubin -in app_public.pem -noout -text 2>/dev/null | head -2
echo "密钥目录: $D"
ls -l $D
