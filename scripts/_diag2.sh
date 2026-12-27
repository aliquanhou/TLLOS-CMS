#!/bin/bash
echo "===== A. 线上构建产物里的 mall.tllos.com ====="
grep -l "mall\.tllos\.com" /var/www/mall/backend/public/assets/*.js 2>/dev/null | head -20
echo "--- 命中数量 ---"
grep -l "mall\.tllos\.com" /var/www/mall/backend/public/assets/*.js 2>/dev/null | wc -l
echo
echo "===== B. 命中的具体上下文 ====="
for f in $(grep -l "mall\.tllos\.com" /var/www/mall/backend/public/assets/*.js 2>/dev/null | head -6); do
  echo "### $(basename $f)"
  grep -o ".\{60\}mall\.tllos\.com.\{80\}" "$f" | head -3
  echo
done
echo "===== C. 数据库里是否存了绝对地址 ====="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -e "select count(*) from products where main_image like '%mall.tllos.com%';"
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -e "select count(*) from products where main_image like 'http%';"
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -e "select distinct substring_index(main_image,'/',4) from products limit 10;"
echo
echo "===== D. 本地源码里还有没有 mall.tllos.com ====="
grep -rn "mall\.tllos\.com" /var/www/mall/pc/src 2>/dev/null | head -20
echo "--- 计数 ---"
grep -rn "mall\.tllos\.com" /var/www/mall/pc/src 2>/dev/null | wc -l
