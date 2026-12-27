#!/bin/bash
DOMAINS="shop.tllos.com bmp.tllos.com mall.tllos.com knit.tllos.com textile.tllos.com ds.tllos.com claude.tllos.com claude-web.tllos.com fuduoduo.tllos.com openclaw.tllos.com tllos.com"

echo "##### A. certbot 证书清单 #####"
certbot certificates 2>/dev/null | grep -E "Certificate Name:|Domains:|Expiry Date:"

echo
echo "##### B. 实时 TLS 到期 #####"
for d in $DOMAINS; do
  out=$(echo | timeout 8 openssl s_client -connect $d:443 -servername $d 2>/dev/null | openssl x509 -noout -enddate 2>/dev/null)
  if [ -n "$out" ]; then
    exp=${out#notAfter=}
    sec=$(date -d "$exp" +%s 2>/dev/null)
    now=$(date +%s)
    days=$(( (sec-now)/86400 ))
    printf "%-26s 到期 %-30s 剩余 %s 天\n" "$d" "$exp" "$days"
  else
    printf "%-26s TLS 不可达 / 无证书\n" "$d"
  fi
done

echo
echo "##### C. 80端口 ACME 校验路径（301=被挡, 404/200=通畅） #####"
for d in $DOMAINS; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -m 8 http://$d/.well-known/acme-challenge/probe-not-exist 2>/dev/null)
  loc=$(curl -s -o /dev/null -w '%{redirect_url}' -m 8 http://$d/.well-known/acme-challenge/probe-not-exist 2>/dev/null)
  printf "%-26s %s %s\n" "$d" "$code" "$loc"
done

echo
echo "##### D. certbot timer #####"
systemctl is-active certbot.timer
systemctl list-timers certbot.timer --no-pager 2>/dev/null | head -3
echo "续期日志最近结局:"
grep -cE "Congratulations, all renewals succeeded|No renewals were attempted" /var/log/letsencrypt/letsencrypt.log 2>/dev/null || echo "0"
