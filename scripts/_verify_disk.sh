#!/bin/bash
echo "===== 1. 点文件防护 ====="
for p in /.env /.git/config /.htaccess /admin/.env; do
  echo -n "  $p => "; curl -s -o /dev/null -w '%{http_code}\n' -m 6 "https://shop.tllos.com$p"
done

echo
echo "===== 2. 站点功能未受影响 ====="
echo -n "  首页     => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 https://shop.tllos.com/
echo -n "  API      => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 "https://shop.tllos.com/api/v1/products?is_virtual=1&limit=1"
echo -n "  图片     => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 https://shop.tllos.com/images/patterns/20261221-wm/j483.jpg
echo -n "  缩略图   => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 https://shop.tllos.com/images/patterns/20261221-wm/j483-t.jpg
echo -n "  8088     => "; curl -s -o /dev/null -w '%{http_code}\n' -m 5 http://127.0.0.1:8088/ 2>/dev/null || echo "已关闭"

echo
echo "===== 3. 磁盘占用 TOP ====="
df -h / | tail -1
echo "--- / 下 TOP 12 目录 ---"
du -xhd1 / 2>/dev/null | sort -rh | head -12
echo "--- /var/log TOP ---"
du -xhd1 /var/log 2>/dev/null | sort -rh | head -8
echo "--- 可回收空间 ---"
echo -n "  apt cache: "; du -sh /var/cache/apt 2>/dev/null | cut -f1
echo -n "  journal:   "; journalctl --disk-usage 2>/dev/null | tail -1
echo -n "  assets目录: "; du -sh /var/www/mall/backend/public/assets 2>/dev/null | cut -f1
echo -n "  assets文件数: "; ls /var/www/mall/backend/public/assets 2>/dev/null | wc -l
echo -n "  patterns图: "; du -sh /var/www/mall/backend/public/images/patterns 2>/dev/null | cut -f1
echo -n "  node_modules总数: "; du -shx /var/www/*/*/node_modules 2>/dev/null | wc -l
