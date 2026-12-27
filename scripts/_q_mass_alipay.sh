#!/bin/bash
echo "=== 找 likeshop 支付宝相关类 ==="
grep -rl "alipay_root_cert_sn" /var/www/mass/server --include=*.php 2>/dev/null | head -10
echo
echo "=== 找 AlipayService ==="
find /var/www/mass/server -iname "*alipay*" -name "*.php" 2>/dev/null | head -20
echo
echo "=== runtime 证书来源：DB 配置里的根证书长度 ==="
mysql -uroot -N -B -e "select id, code, length(config) from mass.ls_mall_pay;" 2>/dev/null
