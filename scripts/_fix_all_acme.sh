#!/bin/bash
set -e
TS=$(date +%Y%m%d%H%M%S)
BK=/root/nginx-backups/full-acme-fix.$TS
mkdir -p $BK

echo "===== 1. 全量备份 ====="
cp -a /etc/nginx/sites-enabled $BK/sites-enabled
cp -a /etc/letsencrypt/renewal $BK/renewal
echo "备份目录: $BK"

echo "===== 2. 建立统一 ACME 目录 ====="
mkdir -p /var/www/acme/.well-known/acme-challenge
chown -R www-data:www-data /var/www/acme
chmod -R 755 /var/www/acme
echo "ok"

echo "===== 3. 重写各站点 80 端口块 ====="
python3 - <<'PY'
import re, os

ACME = '/var/www/acme'
SITES = '/etc/nginx/sites-enabled'
targets = {
 'bmp.tllos.com': 'bmp.tllos.com',
 'claude.conf': 'claude.tllos.com',
 'ds.tllos.com': 'ds.tllos.com',
 'fuduoduo.tllos.com': 'fuduoduo.tllos.com',
 'knit.tllos.com': 'knit.tllos.com',
 'mall.tllos.com': 'mall.tllos.com',
 'openclaw.tllos.com': 'openclaw.tllos.com',
 'shop.tllos.com': 'shop.tllos.com',
 'textile.tllos.com': 'textile.tllos.com',
 'tllos.com': 'tllos.com www.tllos.com',
}

def blocks(s):
    out = []
    for m in re.finditer(r'server\s*\{', s):
        start = m.start()
        i = m.end() - 1
        depth = 0
        while i < len(s):
            if s[i] == '{': depth += 1
            elif s[i] == '}':
                depth -= 1
                if depth == 0: break
            i += 1
        out.append((start, i + 1, s[start:i + 1]))
    return out

def is_port80(blk):
    for m in re.finditer(r'listen\s+([^;]+);', blk):
        v = m.group(1).strip()
        parts = v.split()
        if any(p in ('80', '[::]:80') for p in parts):
            return True
    return False

for fname, sn in targets.items():
    p = os.path.join(SITES, fname)
    if not os.path.exists(p):
        print(f"  跳过 {fname}（不存在）")
        continue
    real = os.path.realpath(p)
    s = open(real, encoding='utf-8', errors='ignore').read()
    bs = blocks(s)
    hits = [b for b in bs if is_port80(b[2])]
    if not hits:
        print(f"  ! {fname} 未找到 80 端口块")
        continue
    new = f"""server {{
    listen 80;
    listen [::]:80;
    server_name {sn};

    # ACME HTTP-01 校验（统一目录，续期不依赖配置文件结构）
    location ^~ /.well-known/acme-challenge/ {{
        root {ACME};
        default_type text/plain;
        try_files $uri =404;
    }}

    location / {{
        return 301 https://$host$request_uri;
    }}
}}"""
    # 从后往前替换，避免偏移错乱
    for start, end, blk in sorted(hits, key=lambda x: -x[0]):
        s = s[:start] + new + s[end:]
    open(real, 'w', encoding='utf-8').write(s)
    print(f"  OK {fname} -> {sn} (替换 {len(hits)} 个 80 块)")
PY

echo "===== 4. 统一 renewal 配置为 webroot ====="
python3 - <<'PY'
import re, glob, os

ACME = '/var/www/acme'
doms = {
 'bmp.tllos.com': ['bmp.tllos.com'],
 'claude.tllos.com': ['claude.tllos.com'],
 'ds.tllos.com': ['ds.tllos.com'],
 'fuduoduo.tllos.com': ['fuduoduo.tllos.com'],
 'knit.tllos.com': ['knit.tllos.com'],
 'mall.tllos.com': ['mall.tllos.com'],
 'openclaw.tllos.com': ['openclaw.tllos.com'],
 'shop.tllos.com': ['shop.tllos.com'],
 'textile.tllos.com': ['textile.tllos.com'],
 'tllos.com': ['tllos.com', 'www.tllos.com'],
}

for name, ds in doms.items():
    p = f'/etc/letsencrypt/renewal/{name}.conf'
    if not os.path.exists(p):
        print(f'  跳过 {name}')
        continue
    s = open(p, encoding='utf-8').read()
    head, sep, params = s.partition('[renewalparams]')
    if not sep:
        print(f'  ! {name} 格式异常')
        continue
    lines = params.splitlines()
    keep = []
    for ln in lines:
        if ln.strip().startswith('[[webroot_map]]'):
            break
        if re.match(r'\s*authenticator\s*=', ln): continue
        if re.match(r'\s*webroot_path\s*=', ln): continue
        if re.match(r'\s*installer\s*=', ln): continue
        keep.append(ln)
    # 去掉尾部空行
    while keep and not keep[-1].strip(): keep.pop()
    keep.append('authenticator = webroot')
    keep.append(f'webroot_path = {ACME},')
    keep.append('[[webroot_map]]')
    for d in ds:
        keep.append(f'{d} = {ACME}')
    out = head + '[renewalparams]\n' + '\n'.join(keep) + '\n'
    open(p, 'w', encoding='utf-8').write(out)
    print(f'  OK {name} -> webroot {ACME} ({", ".join(ds)})')
PY

echo "===== 5. nginx 语法检查 ====="
if nginx -t 2>&1 | tail -3; then
  echo "语法通过"
else
  echo "!!! 语法失败，回滚 !!!"
  cp -a $BK/sites-enabled/. /etc/nginx/sites-enabled/
  nginx -t 2>&1 | tail -2
  exit 1
fi

echo "===== 6. reload ====="
nginx -s reload && echo "reload ok"

echo "===== 7. ACME 路径实测 ====="
for d in bmp.tllos.com claude.tllos.com ds.tllos.com fuduoduo.tllos.com knit.tllos.com mall.tllos.com openclaw.tllos.com shop.tllos.com textile.tllos.com tllos.com; do
  echo "probe-acme-ok" > /var/www/acme/.well-known/acme-challenge/probe.txt
  chown www-data:www-data /var/www/acme/.well-known/acme-challenge/probe.txt
  r=$(curl -s -m 8 -o /tmp/p.out -w '%{http_code}' http://$d/.well-known/acme-challenge/probe.txt)
  body=$(cat /tmp/p.out 2>/dev/null | head -c 20)
  printf "  %-24s %s %s\n" "$d" "$r" "$body"
done
rm -f /var/www/acme/.well-known/acme-challenge/probe.txt
