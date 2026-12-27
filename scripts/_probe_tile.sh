set -e
echo "=== PHP ==="
php -v | head -2
echo "=== GD BMP 支持 ==="
php -r 'echo "imagecreatefrombmp: ", (function_exists("imagecreatefrombmp")?"yes":"no"), "\n"; echo "imagettftext: ", (function_exists("imagettftext")?"yes":"no"), "\n";'
echo "=== 现有脚本 ==="
ls -la /root/gen_protected_previews.php 2>/dev/null || echo "无"
echo "=== 源文件 ==="
ls /var/www/mall/backend/storage/app/private/patterns | head -5
echo "源文件总数: $(ls /var/www/mall/backend/storage/app/private/patterns | wc -l)"
echo "=== 预览目录 ==="
ls /var/www/mall/backend/public/images/patterns/20261221-wm | head -5
echo "预览总数: $(ls /var/www/mall/backend/public/images/patterns/20261221-wm | wc -l)"
echo "=== J460 ==="
ls -la /var/www/mall/backend/public/images/patterns/20261221-wm/j460*.jpg
echo "=== 磁盘 ==="
df -h / | tail -1
echo "=== nginx alias 配置 ==="
grep -n "images/patterns" /etc/nginx/sites-enabled/shop.tllos.com || true
