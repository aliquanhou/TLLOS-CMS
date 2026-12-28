#!/bin/bash
PUB=/var/www/tllos/_saas/tenants/shop/public
mysql -N -e "select id, main_image from tenant_shop.products where main_image is not null and main_image<>'' order by id" > /tmp/prod-imgs.txt
total=$(wc -l < /tmp/prod-imgs.txt)
miss_t=0; miss_tile=0; miss_src=0
: > /tmp/miss-thumbs.txt
while IFS=$'\t' read -r id img; do
  [ -z "$img" ] && continue
  rel="${img#/}"
  src="$PUB/$rel"
  if [ ! -f "$src" ]; then miss_src=$((miss_src+1)); continue; fi
  t="${src%.jpg}-t.jpg"
  tile="${src%.jpg}-tile.jpg"
  [ -f "$t" ] || { miss_t=$((miss_t+1)); echo "$rel" >> /tmp/miss-thumbs.txt; }
  [ -f "$tile" ] || miss_tile=$((miss_tile+1))
done < /tmp/prod-imgs.txt
echo "商品带图: $total"
echo "原图缺失: $miss_src"
echo "缺缩略图 -t.jpg: $miss_t"
echo "缺平铺图 -tile.jpg: $miss_tile"
echo "--- 缺失样本（前 5）---"
head -5 /tmp/miss-thumbs.txt
echo "--- 目录中未被任何商品引用的图片 ---"
find "$PUB/images/patterns/gallery" -maxdepth 1 -name 'p*.jpg' ! -name '*-t.jpg' ! -name '*-tile.jpg' -printf '%f\n' | sort > /tmp/all-imgs.txt
awk -F/ '{print $NF}' /tmp/prod-imgs.txt | sort > /tmp/used-imgs.txt
comm -23 /tmp/all-imgs.txt /tmp/used-imgs.txt | head -10
echo "未被引用数量: $(comm -23 /tmp/all-imgs.txt /tmp/used-imgs.txt | wc -l)"
