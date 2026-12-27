#!/bin/bash
set -e
TS=$(date +%Y%m%d%H%M%S)
BK=/root/nginx-backups/headers2.$TS
mkdir -p $BK
cp -a /etc/nginx/sites-enabled/shop.tllos.com $BK/shop.tllos.com.bak

python3 - <<'PY'
p='/etc/nginx/sites-enabled/shop.tllos.com'
s=open(p,encoding='utf-8').read()

old = '''    location = /index.html {
        add_header Cache-Control "no-store, no-cache, must-revalidate" always;
        add_header Pragma "no-cache" always;
        expires -1;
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
        expires -1;
    }

    # 禁止访问点开头的敏感文件（.env/.git/.htaccess 等），放行 ACME 校验目录
    location ~ /\\.(?!well-known) {
        deny all;
        access_log off;
        log_not_found off;
    }'''

if 'location ~ /\\.(?!well-known)' in s:
    print('  已修复过，跳过')
elif old in s:
    s = s.replace(old, new, 1)
    open(p,'w',encoding='utf-8').write(s)
    print('  已补充安全头 + 点文件防护')
else:
    print('  ! 仍未匹配')
PY

echo "===== 语法检查 ====="
nginx -t 2>&1 | tail -2
nginx -s reload && echo "reload ok"

echo "===== 验证 shop 根路径安全头 ====="
curl -sI -m 8 https://shop.tllos.com/ | grep -iE "strict-transport|x-frame|x-content-type|referrer-policy|permissions-policy"

echo "===== 点文件防护（应 403）====="
for p in /.env /.git/config /.htaccess; do
  echo -n "  $p => "; curl -s -o /dev/null -w '%{http_code}\n' -m 6 "https://shop.tllos.com$p"
done

echo "===== 站点功能未受影响 ====="
echo -n "  首页 => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 https://shop.tllos.com/
echo -n "  API  => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 "https://shop.tllos.com/api/v1/products?is_virtual=1&limit=1"
echo -n "  图片 => "; curl -s -o /dev/null -w '%{http_code}\n' -m 8 https://shop.tllos.com/images/patterns/20261221-wm/j483.jpg
echo "===== 8088 ====="
curl -s -o /dev/null -w '  8088 => %{http_code}\n' -m 5 http://127.0.0.1:8088/ || echo "  8088 已关闭"
