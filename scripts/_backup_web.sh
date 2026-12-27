#!/bin/bash
set -e
P=/var/www/mall/backend/public
S=$(date +%Y%m%d%H%M%S)
mkdir -p /root/backups/web
cd $P
# 只备份入口与被引用的 assets，不复制 122M 预览图
tar -czf /root/backups/web/pc-before-$S.tar.gz index.html pc/index.html assets 2>/dev/null || \
  tar -czf /root/backups/web/pc-before-$S.tar.gz index.html assets
ls -lh /root/backups/web/pc-before-$S.tar.gz
echo "BACKUP=$S"
echo "--- 当前 index.html 引用的入口 ---"
grep -o 'assets/index-[A-Za-z0-9_-]*\.js' $P/index.html | head -1
echo "--- 当前 assets 文件数 ---"
ls $P/assets | wc -l
echo "--- 磁盘 ---"
df -h / | tail -1
