#!/bin/bash
echo "===== 1. /admin/.env 真伪 ====="
body=$(curl -s -m 8 "https://shop.tllos.com/admin/.env" | head -c 200)
if echo "$body" | grep -qi "DOCTYPE html"; then
  echo "  => 返回 HTML（SPA 兜底，安全）"
else
  echo "  => !!! 真实文件 !!! $(echo $body | head -c 80)"
fi

echo
echo "===== 2. /var 细分 ====="
du -xhd1 /var 2>/dev/null | sort -rh | head -10
echo "--- /var/www ---"
du -xhd1 /var/www 2>/dev/null | sort -rh | head -12

echo
echo "===== 3. /root 细分（备份）====="
du -xhd1 /root 2>/dev/null | sort -rh | head -8
ls -lt /root/*.tar.gz /root/*.gz 2>/dev/null | head -8 | awk '{print "  ", $5, $9}'

echo
echo "===== 4. assets 当前入口引用的 chunk ====="
grep -o 'assets/[A-Za-z0-9_.-]*\.js' /var/www/mall/backend/public/index.html 2>/dev/null | head -5
echo "  入口文件大小: $(ls -la /var/www/mall/backend/public/index.html 2>/dev/null | awk '{print $5}')"
