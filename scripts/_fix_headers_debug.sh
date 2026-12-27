#!/bin/bash
set -e
TS=$(date +%Y%m%d%H%M%S)
BK=/root/nginx-backups/headers-debug.$TS
mkdir -p $BK

echo "===== 1. 移除 8088 调试残留配置 ====="
if [ -f /etc/nginx/conf.d/test_debug.conf ]; then
  mv /etc/nginx/conf.d/test_debug.conf $BK/test_debug.conf
  echo "  已移除 test_debug.conf -> $BK"
else
  echo "  已不存在"
fi

echo "===== 2. 修复 shop 安全头 + 加点文件防护 ====="
cp -a /etc/nginx/sites-enabled/shop.tllos.com $BK/shop.tllos.com.bak
python3 - <<'PY'
p='/etc/nginx/sites-enabled/shop.tllos.com'
s=open(p,encoding='utf-8').read()

old = '''    location = /index.html {
        add_header Cache-Control "no-store, no-cache, must-revalidate" always;
        add_header Pragma "no-cache" always;
    }'''

new = '''    location = /index.html {
        add_header Cache-Control "no-store, no-cache, must-revalidate" always;
        add_header Pragma "no-cache" always;
        add_header X-Frame-Options "SAMEORIGIN" always;
        add_header X-XSS-Protection "1; mode=block" always;
        add_header X-Content-Type-Options "nosniff" always;
        add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
        add_header Referrer-Policy "strict-origin-when-cross-origin" always;
        add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;
    }

    # 禁止访问点开头的敏感文件（.env/.git/.htaccess 等），放行 ACME 校验目录
    location ~ /\\.(?!well-known) {
        deny all;
        access_log off;
        log_not_found off;
    }'''

if 'X-Frame-Options' in s and 'location ~ /\\.(?!well-known)' in s:
    print('  已修复过，跳过')
elif old in s:
    s = s.replace(old, new, 1)
    open(p,'w',encoding='utf-8').write(s)
    print('  已补充安全头 + 点文件防护')
else:
    print('  ! 未匹配到 index.html 块，需人工检查')
PY

echo "===== 3. 语法检查与 reload ====="
nginx -t 2>&1 | tail -2
nginx -s reload && echo "reload ok"

echo "===== 4. 验证 ====="
echo "--- shop 根路径安全头 ---"
curl -sI -m 8 https://shop.tllos.com/ | grep -iE "strict-transport|x-frame|x-content-type|referrer-policy|permissions-policy"
echo "--- 点文件防护（应 403） ---"
for p in /.env /.git/config /.htaccess; do
  echo -n "  $p => "; curl -s -o /dev/null -w '%{http_code}\n' -m 6 "https://shop.tllos.com$p"
done
echo "--- 8088 应已关闭 ---"
curl -s -o /dev/null -w '  8088 => %{http_code}\n' -m 5 http://127.0.0.1:8088/ || echo "  8088 已关闭"
echo "--- ACME 路径仍通 ---"
echo probe > /var/www/acme/.well-known/acme-challenge/probe.txt
chown www-data:www-data /var/www/acme/.well-known/acme-challenge/probe.txt
echo -n "  http shop acme => "; curl -s -o /dev/null -w '%{http_code}\n' -m 6 http://shop.tllos.com/.well-known/acme-challenge/probe.txt
rm -f /var/www/acme/.well-known/acme-challenge/probe.txt
