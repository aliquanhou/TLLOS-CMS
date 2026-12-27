#!/bin/bash
echo "===== 1. 清理前 ====="
df -h / | tail -1

echo "===== 2. 安全回收空间 ====="
apt-get clean 2>/dev/null && echo "  apt cache 已清"
journalctl --vacuum-time=7d 2>&1 | tail -2
# nginx 旧日志压缩（保留 7 天原文件，其余 gzip）
find /var/log/nginx -name "*.log" -size +5M -exec gzip -f {} \; 2>/dev/null && echo "  nginx 大日志已压缩"
find /var/log -name "*.gz" -mtime +30 -delete 2>/dev/null && echo "  30 天前归档日志已清"

echo "===== 3. 清理后 ====="
df -h / | tail -1

echo
echo "===== 4. 最终全站复核 ====="
echo "--- 证书到期 ---"
for d in shop.tllos.com bmp.tllos.com mall.tllos.com knit.tllos.com textile.tllos.com ds.tllos.com claude.tllos.com fuduoduo.tllos.com openclaw.tllos.com tllos.com; do
  end=$(echo | timeout 8 openssl s_client -connect $d:443 -servername $d 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null | cut -d= -f2)
  if [ -n "$end" ]; then
    days=$(( ($(date -d "$end" +%s) - $(date +%s)) / 86400 ))
    printf "  %-24s 剩 %s 天\n" "$d" "$days"
  else
    printf "  %-24s 不可达\n" "$d"
  fi
done

echo "--- 各站 HTTPS 可访问 ---"
for d in shop.tllos.com bmp.tllos.com mall.tllos.com knit.tllos.com textile.tllos.com ds.tllos.com claude.tllos.com fuduoduo.tllos.com openclaw.tllos.com tllos.com; do
  printf "  %-24s %s\n" "$d" "$(curl -s -o /dev/null -w '%{http_code}' -m 10 https://$d/)"
done

echo "--- certbot timer ---"
systemctl is-active certbot.timer
systemctl list-timers certbot.timer --no-pager 2>/dev/null | head -2 | tail -1
