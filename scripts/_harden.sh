#!/bin/bash
echo "===== 1. 为所有证书加 renew_hook（自动 reload nginx）====="
python3 - <<'PY'
import glob, os, re
for p in glob.glob('/etc/letsencrypt/renewal/*.conf'):
    s = open(p, encoding='utf-8').read()
    if 'renew_hook' in s:
        print(f'  已有 hook: {os.path.basename(p)}')
        continue
    # 插到 [[webroot_map]] 之前，或文件末尾
    hook = 'renew_hook = systemctl reload nginx\n'
    if '[[webroot_map]]' in s:
        s = s.replace('[[webroot_map]]', hook + '[[webroot_map]]', 1)
    else:
        s = s.rstrip('\n') + '\n' + hook
    open(p, 'w', encoding='utf-8').write(s)
    print(f'  已加 hook: {os.path.basename(p)}')
PY

echo
echo "===== 2. 监听端口 ====="
ss -tlnp 2>/dev/null | awk 'NR>1 {print $1, $4, $6}' | sort -u | head -30

echo
echo "===== 3. 防火墙 ====="
ufw status 2>/dev/null | head -12 || echo "ufw 未安装/未启用"
echo "iptables 规则数: $(iptables -S 2>/dev/null | wc -l)"

echo
echo "===== 4. 磁盘 ====="
df -h / | tail -1

echo
echo "===== 5. 危险配置扫描（autoindex / 敏感文件暴露）====="
echo -n "autoindex on 出现次数: "; grep -rn "autoindex\s\+on" /etc/nginx/ 2>/dev/null | wc -l
for p in /.env /backend/.env /admin/.env /.git/config; do
  echo -n "  https://shop.tllos.com$p => "
  curl -s -o /dev/null -w '%{http_code}\n' -m 6 "https://shop.tllos.com$p"
done

echo
echo "===== 6. HTTPS 强制检查（80 端口应 301）====="
for d in bmp.tllos.com claude.tllos.com ds.tllos.com fuduoduo.tllos.com knit.tllos.com mall.tllos.com openclaw.tllos.com shop.tllos.com textile.tllos.com tllos.com; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -m 8 "http://$d/")
  printf "  %-24s %s\n" "$d" "$code"
done

echo
echo "===== 7. 安全响应头抽查 ====="
for d in shop.tllos.com bmp.tllos.com mall.tllos.com knit.tllos.com; do
  echo "--- $d ---"
  curl -sI -m 8 "https://$d/" | grep -iE "strict-transport|x-frame|x-content-type|referrer-policy|content-security" || echo "  （无安全头）"
done
