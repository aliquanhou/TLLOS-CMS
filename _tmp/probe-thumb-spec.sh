#!/bin/bash
D=/var/www/tllos/_saas/tenants/shop/public/images/patterns/gallery
echo "=== 已有派生图规格样本 ==="
for f in p1400 p1401 p1420; do
  for suf in "" "-t" "-tile"; do
    [ -f "$D/$f$suf.jpg" ] && echo "  $f$suf.jpg  $(stat -c%s "$D/$f$suf.jpg") B  $(php -r "list(\$w,\$h)=getimagesize('$D/$f$suf.jpg'); echo \$w.'x'.\$h;")"
  done
done
echo "=== 缺失文件规格（原图）==="
for f in p1428 p1429 p1482; do
  [ -f "$D/$f.jpg" ] && echo "  $f.jpg  $(stat -c%s "$D/$f.jpg") B  $(php -r "list(\$w,\$h)=getimagesize('$D/$f.jpg'); echo \$w.'x'.\$h;")"
done
