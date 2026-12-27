#!/bin/bash
set -e
B=/var/www/mall/backend
STAMP=$(date +%Y%m%d%H%M%S)
echo "== 1. 备份 =="
mkdir -p /root/backups
cp -a $B/app/Modules/User/Controllers/AuthController.php /root/backups/AuthController.php.$STAMP
cp -a $B/routes/api/v1.php /root/backups/v1.php.$STAMP
echo "backup: /root/backups/*.$STAMP"

echo "== 2. 语法检查 =="
php -l /root/deploy-staging/AuthController.php
php -l /root/deploy-staging/v1.php

echo "== 3. 替换 =="
cp -f /root/deploy-staging/AuthController.php $B/app/Modules/User/Controllers/AuthController.php
cp -f /root/deploy-staging/v1.php $B/routes/api/v1.php
chown www-data:www-data $B/app/Modules/User/Controllers/AuthController.php $B/routes/api/v1.php

echo "== 4. 清缓存 =="
cd $B && php artisan optimize:clear 2>&1 | tail -5

echo "== 5. 路由确认 =="
cd $B && php artisan route:list --path=auth 2>&1 | grep -i login || echo "no route matched"
