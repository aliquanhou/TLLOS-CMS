#!/bin/bash
B=/var/www/mall/backend
echo "=== APP_ENV / APP_URL ==="
grep -E '^APP_ENV|^APP_URL' $B/.env
echo "=== 支付相关配置键（只显示键名，不显示值）==="
grep -oE '^[A-Z_]*(ALIPAY|WECHAT|WXPAY|PAY)[A-Z_]*' $B/.env | sort -u
echo "=== 清空值的支付键 ==="
grep -E '^[A-Z_]*(ALIPAY|WECHAT|WXPAY)[A-Z_]*=' $B/.env | awk -F= '{v=$2; gsub(/^"|"$/,"",v); if (v=="") print $1" = <空>"}'
echo "=== 是否沙箱 ==="
grep -iE 'sandbox' $B/.env | sed 's/=.*/=<hidden>/'
echo "=== payments 表最近记录 ==="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select payment_no,order_no,pay_type,amount,status,provider,created_at from payments order by id desc limit 5;" 2>/dev/null
echo "=== 余额支付可用性（用户余额）==="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select id,mobile,balance from users where balance>0 limit 5;" 2>/dev/null
