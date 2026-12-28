#!/bin/bash
D=/var/www/tllos/_saas/tenants/shop/public/images/patterns/gallery
if [ ! -d "$D" ]; then
  D=$(find /var/www/tllos -type d -name gallery 2>/dev/null | head -1)
fi
echo "图库目录: $D"
echo "原图 jpg: $(find "$D" -maxdepth 1 -name '*.jpg' ! -name '*-t.jpg' ! -name '*-tile.jpg' | wc -l)"
echo "缩略图 -t.jpg: $(find "$D" -maxdepth 1 -name '*-t.jpg' | wc -l)"
echo "tile: $(find "$D" -maxdepth 1 -name '*-tile.jpg' | wc -l)"
echo "目录大小: $(du -sh "$D" | cut -f1)"
echo "---
PHP 图像能力:"
php -r 'echo "  GD: ", (extension_loaded("gd") ? "yes" : "no"), PHP_EOL;
        echo "  Imagick: ", (extension_loaded("imagick") ? "yes" : "no"), PHP_EOL;
        if (extension_loaded("gd")) { $i=gd_info(); echo "  GD 版本: ", $i["GD Version"], PHP_EOL; echo "  JPEG: ", (!empty($i["JPEG Support"])?"yes":"no"), PHP_EOL; }'
echo "  命令行工具: $(command -v convert || echo none) / $(command -v magick || echo none)"
echo "---"
echo "单张原图体积样本:"
find "$D" -maxdepth 1 -name 'p14*.jpg' ! -name '*-t.jpg' | head -3 | while read f; do echo "  $(basename $f) $(du -h $f | cut -f1)"; done
