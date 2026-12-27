#!/bin/bash
set -e
TS=$(date +%Y%m%d%H%M%S)
BK=/root/nginx-backups
mkdir -p $BK

SHOP=/etc/nginx/sites-enabled/shop.tllos.com
MALL=/etc/nginx/sites-enabled/mall.tllos.com

cp -a $SHOP $BK/shop.tllos.com.$TS.bak
cp -a $MALL $BK/mall.tllos.com.$TS.bak
echo "已备份 -> $BK/*.$TS.bak"

# ---------- 1. shop: index.html 禁止缓存 ----------
python3 - "$SHOP" <<'PY'
import sys, re
p = sys.argv[1]
s = open(p, encoding='utf-8').read()
if 'location = /index.html' in s:
    print('shop: index.html 规则已存在，跳过')
else:
    block = """
    # 入口 HTML 绝不缓存，避免旧版前端 JS 继续被加载（旧版曾把图片域名写死）
    location = /index.html {
        add_header Cache-Control "no-store, no-cache, must-revalidate" always;
        add_header Pragma "no-cache" always;
        expires -1;
    }

"""
    marker = "    # API请求 - 交给PHP-FPM处理（Laravel后端）"
    s = s.replace(marker, block + marker, 1)
    open(p, 'w', encoding='utf-8').write(s)
    print('shop: 已插入 index.html no-store 规则')
PY

# ---------- 2. mall: 图案图片兜底指向 shop 目录 ----------
python3 - "$MALL" <<'PY'
import sys
p = sys.argv[1]
s = open(p, encoding='utf-8').read()
if '/images/patterns/' in s:
    print('mall: 兜底规则已存在，跳过')
else:
    block = """
    # 旧版前端曾把图案图片指向 mall 域名；兜底把图案静态目录映射到 shop 的图片目录
    location ^~ /images/patterns/ {
        alias /var/www/mall/backend/public/images/patterns/;
        expires 7d;
        access_log off;
    }

"""
    marker = "    # ThinkPHP 6 front controller"
    s = s.replace(marker, block + marker, 1)
    open(p, 'w', encoding='utf-8').write(s)
    print('mall: 已插入 /images/patterns/ 兜底 alias')
PY

echo "----- nginx -t -----"
nginx -t 2>&1
