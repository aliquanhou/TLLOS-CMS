#!/bin/bash
set -e
B=/var/www/mall/backend
echo "== 语法 =="
php -l /root/deploy-staging/AuthController.php
cp -f /root/deploy-staging/AuthController.php $B/app/Modules/User/Controllers/AuthController.php
chown www-data:www-data $B/app/Modules/User/Controllers/AuthController.php
cd $B && php artisan optimize:clear >/dev/null 2>&1
echo "== 修复上一轮测试留下的 status=0 账户 =="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -e "
update users set status=1, account=mobile, username=mobile,
  nickname=concat('用户', right(mobile,4))
where mobile='15618882888' and status<>1;
select id,mobile,account,username,status from users where mobile='15618882888';
" 2>/dev/null
echo "== 重测 B =="
curl -s -X POST "https://shop.tllos.com/api/v1/auth/login-by-order" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"mobile":"15618882888","order_no":"TLL202609281346113405"}' | head -c 420
echo
echo "== 该账户已归拢订单数 =="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "
select count(*) from orders where user_id=(select id from users where mobile='15618882888');" 2>/dev/null
