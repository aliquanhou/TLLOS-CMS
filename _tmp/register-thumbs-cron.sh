#!/bin/bash
set -e

# 1) 注册每日派生图补齐任务（幂等：已存在则跳过）
CRON_LINE='30 3 * * * /usr/local/bin/tllos-fix-thumbs.sh >> /var/log/tllos-thumbs.log 2>&1'
crontab -l > /tmp/cron.bak.$(date +%s) 2>/dev/null || true
if crontab -l 2>/dev/null | grep -qF 'tllos-fix-thumbs.sh'; then
  echo "cron: 已存在，跳过"
else
  (crontab -l 2>/dev/null; echo "$CRON_LINE") | crontab -
  echo "cron: 已添加"
fi
echo "--- 当前 tllos 相关任务 ---"
crontab -l | grep -E 'thumbs|backup|schedule' || true

# 2) 清理生产上遗留的 .bak（移到备份区，不删）
STAMP=$(date +%Y%m%d-%H%M%S)
DEST=/var/backups/tllos-saas/server-edits-$STAMP
mkdir -p "$DEST"
n=0
for f in \
  /var/www/tllos/_saas/core/modules/mall/frontend/pc/src/components/PatternDetail.vue.bak.1228-152620 \
  /var/www/tllos/_saas/core/modules/mall/frontend/pc/src/components/PatternDetail.vue.bak.cadfix-1228-153050 \
  /var/www/tllos/_saas/core/modules/mall/Product/Controllers/PatternPreviewController.php.bak.1228-151201 \
  /var/www/tllos/_saas/core/modules/mall/Product/Controllers/PatternPreviewController.php.bak.141408 ; do
  if [ -f "$f" ]; then mv "$f" "$DEST/"; n=$((n+1)); fi
done
echo "清理 .bak: $n 个 -> $DEST"

# 3) 把生产独有的 postcss 配置留档，供回填本地核对
if [ -f /var/www/tllos/_saas/core/modules/mall/frontend/pc/postcss.config.js ]; then
  cp /var/www/tllos/_saas/core/modules/mall/frontend/pc/postcss.config.js "$DEST/postcss.config.js"
  echo "已留档 postcss.config.js"
fi
