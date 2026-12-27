#!/bin/bash
echo "##### DNS 解析 #####"
for d in bmp.tllos.com claude.tllos.com ds.tllos.com knit.tllos.com textile.tllos.com shop.tllos.com; do
  ip=$(getent hosts $d | awk '{print $1}' | head -1)
  printf "%-22s %s\n" "$d" "$ip"
done

echo
echo "##### 响应头实测（IPv4 强制） #####"
echo "probe-acme-ok" > /var/www/acme/.well-known/acme-challenge/probe.txt
chown www-data:www-data /var/www/acme/.well-known/acme-challenge/probe.txt
for d in bmp.tllos.com claude.tllos.com ds.tllos.com; do
  echo "--- $d ---"
  curl -4 -sv -m 10 -o /tmp/b.out http://$d/.well-known/acme-challenge/probe.txt 2>&1 | grep -E "Connected to|^< HTTP|^< Server|^< Location"
  echo "body: $(head -c 60 /tmp/b.out)"
done

echo
echo "##### 直连本机 IP 带 Host 头 #####"
for d in bmp.tllos.com claude.tllos.com ds.tllos.com; do
  echo -n "$d => "
  curl -s -m 8 -o /tmp/c.out -w '%{http_code} ' -H "Host: $d" http://127.0.0.1/.well-known/acme-challenge/probe.txt
  head -c 30 /tmp/c.out; echo
done
rm -f /var/www/acme/.well-known/acme-challenge/probe.txt
