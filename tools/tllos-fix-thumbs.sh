#!/bin/bash
# 补齐花型派生图（缩略图 -t.jpg / 平铺图 -tile.jpg）
# 每日由 cron 调用；新上架花型若缺派生图，最迟一天内自动补上
set -o pipefail
PHP=/usr/bin/php
SCRIPT=/var/www/tllos/_saas/tools/gen-missing-thumbs.php

[ -f "$SCRIPT" ] || { echo "[$(date '+%F %T')] 脚本缺失: $SCRIPT"; exit 1; }

out=$("$PHP" "$SCRIPT" 2>&1)
echo "[$(date '+%F %T')] $out"

# 只有真的生成了才记一次明细，避免日志每天刷无用行
if echo "$out" | grep -qE '新建缩略图: [1-9]'; then
  echo "[$(date '+%F %T')] 已补齐派生图"
fi
exit 0
