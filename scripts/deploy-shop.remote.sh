#!/usr/bin/env bash
# 由 deploy-shop.ps1 上传后在服务器执行；__STAMP__ / __KEEP__ 会被替换
# 职责：解包到版本目录 -> 软链原子切换 -> 验证 -> 清理旧版本
set -euo pipefail

STAMP="__STAMP__"
KEEP="__KEEP__"
BASE=/var/www/tllos/_saas/core/public
ZIP=/tmp/shop-dist-$STAMP.zip
NEW=$BASE/shop-$STAMP

[ -f "$ZIP" ] || { echo "缺少 $ZIP"; exit 1; }

# 1. 解包到全新版本目录（不影响线上）
mkdir -p "$NEW"
unzip -o -q "$ZIP" -d "$NEW"
chown -R www-data:www-data "$NEW"
[ -f "$NEW/index.html" ] || { echo "解包后没有 index.html，中止"; exit 1; }

# 2. 原子切换：临时软链 + mv -T 一步替换，线上瞬间从旧版本跳到新版本
ln -sfn "$NEW" "$BASE/.shop.tmp"
mv -T "$BASE/.shop.tmp" "$BASE/shop"
chown -h www-data:www-data "$BASE/shop"

# 3. 验证；失败则回退到上一版
CODE=$(curl -s -o /dev/null -w '%{http_code}' https://shop.tllos.com/shop/index.html)
echo "线上 /shop/index.html -> $CODE"
if [ "$CODE" != "200" ]; then
  PREV=$(ls -1dt $BASE/shop-* | sed -n 2p)
  if [ -n "$PREV" ]; then
    ln -sfn "$PREV" "$BASE/.shop.tmp"
    mv -T "$BASE/.shop.tmp" "$BASE/shop"
    echo "验证失败，已回退到 $PREV"
  fi
  exit 1
fi

IDX=$(curl -s https://shop.tllos.com/shop/index.html | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)
echo "入口 bundle: $IDX"
curl -s -o /dev/null -w "  入口可达 -> %{http_code}\n" "https://shop.tllos.com/shop/$IDX"

# 4. 只保留最近 KEEP 个版本目录
ls -1dt $BASE/shop-* 2>/dev/null | tail -n +$((KEEP + 1)) | xargs -r rm -rf

rm -f "$ZIP"
echo "部署完成: $NEW"
echo "保留版本："
ls -1dt $BASE/shop-* | head -"$KEEP"
