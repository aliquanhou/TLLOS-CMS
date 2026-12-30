#!/bin/bash
# 后端代码发布执行体（在服务器上跑）
# 用法: bash deploy-backend.remote.sh <时间戳> <包路径>
# 流程: 解包到 release 目录 → 全量 php -l 校验 → 快照现有代码 → 覆盖 → 清缓存 → HTTP 抽检 → 失败自动回滚
set -o pipefail

STAMP="${1:?缺少时间戳}"
PKG="${2:?缺少包路径}"

CORE=/var/www/tllos/_saas/core
REL=/var/www/tllos/_saas/releases
SNAP=/var/www/tllos/_saas/backups/code
TENANTS=/var/www/tllos/_saas/tenants
DIRS="app resources routes themes config database lang modules"

mkdir -p "$REL" "$SNAP"

TMP="$REL/backend-$STAMP"
rm -rf "$TMP"
mkdir -p "$TMP"

echo "== 1/6 解包 =="
tar xzf "$PKG" -C "$TMP" || { echo "ABORT: 解包失败"; exit 2; }

echo "== 2/6 全量语法校验（不通过则生产零改动） =="
bad=0
while IFS= read -r f; do
  if ! php -l "$f" >/dev/null 2>&1; then
    echo "  语法错误: ${f#$TMP/}"
    php -l "$f" 2>&1 | head -2
    bad=$((bad+1))
  fi
done < <(find "$TMP" -name '*.php' -type f)
if [ "$bad" -ne 0 ]; then
  echo "ABORT: $bad 个文件语法不通过，已中止，生产未做任何改动"
  rm -rf "$TMP"
  exit 2
fi
echo "  通过"

echo "== 3/6 快照当前代码 =="
S="$SNAP/code-$STAMP"
mkdir -p "$S"
for d in $DIRS; do
  [ -e "$CORE/$d" ] && cp -a "$CORE/$d" "$S/" 2>/dev/null
done
echo "  快照: $S"

echo "== 4/6 覆盖 =="
for d in $DIRS; do
  [ -d "$TMP/$d" ] || continue
  if command -v rsync >/dev/null 2>&1; then
    rsync -a "$TMP/$d/" "$CORE/$d/" || echo "  rsync 失败: $d"
  else
    rm -rf "$CORE/$d"; cp -a "$TMP/$d" "$CORE/$d"
  fi
done
chown -R www-data:www-data "$CORE/app" "$CORE/resources" "$CORE/routes" "$CORE/themes" "$CORE/config" "$CORE/database" "$CORE/lang" 2>/dev/null

echo "== 5/6 清缓存 =="
for t in shop demo; do
  [ -d "$TENANTS/$t" ] && (cd "$TENANTS/$t" && php artisan view:clear >/dev/null 2>&1)
done

echo "== 6/6 抽检 =="
code=$(curl -s -o /dev/null -w "%{http_code}" https://shop.tllos.com/)
echo "  shop 首页 HTTP $code"
if [ "$code" != "200" ]; then
  echo "PING 失败，自动回滚到 $S"
  for d in $DIRS; do
    [ -d "$S/$d" ] || continue
    if command -v rsync >/dev/null 2>&1; then
      rsync -a "$S/$d/" "$CORE/$d/"
    else
      rm -rf "$CORE/$d"; cp -a "$S/$d" "$CORE/$d"
    fi
  done
  for t in shop demo; do
    [ -d "$TENANTS/$t" ] && (cd "$TENANTS/$t" && php artisan view:clear >/dev/null 2>&1)
  done
  echo "已回滚"
  exit 3
fi

# 保留最近 5 个快照
ls -1dt "$SNAP"/code-* 2>/dev/null | tail -n +6 | xargs -r rm -rf
rm -rf "$TMP"

echo "PUBLISHED $STAMP"
