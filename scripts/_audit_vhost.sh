#!/bin/bash
echo "##### 各站点续期方式 #####"
for f in /etc/letsencrypt/renewal/*.conf; do
  n=$(basename $f .conf)
  auth=$(grep -E "^authenticator" $f | cut -d= -f2 | tr -d ' ')
  wr=$(grep -E "^webroot_path" $f | cut -d= -f2- | tr -d ' ')
  pre=$(grep -E "^pre_hook" $f | cut -d= -f2- | head -c 80)
  echo "$n | auth=$auth | webroot=$wr | pre=$pre"
done

echo
echo "##### 80端口 server 块概览 #####"
cd /etc/nginx/sites-enabled
for f in *; do
  echo "--- $f ---"
  python3 - "$f" <<'PY'
import sys,re
s=open(sys.argv[1],encoding='utf-8',errors='ignore').read()
# 粗略切 server 块
for m in re.finditer(r'server\s*\{', s):
    start=m.end()-1; depth=0; i=start
    while i < len(s):
        if s[i]=='{': depth+=1
        elif s[i]=='}':
            depth-=1
            if depth==0: break
        i+=1
    blk=s[start:i+1]
    if re.search(r'listen\s+[^;]*80[^0-9]', blk) or re.search(r'listen\s+80\s*;', blk):
        sn=re.search(r'server_name\s+([^;]+);', blk)
        has_acme='acme-challenge' in blk
        ret=re.search(r'^\s*return\s+301\s+(\S+);', blk, re.M)
        rootm=re.search(r'^\s*root\s+([^;]+);', blk, re.M)
        print(f"  server_name={sn.group(1).strip() if sn else '?'} | acme_location={'YES' if has_acme else 'NO'} | server级301={'YES' if ret else 'NO'} | root={rootm.group(1).strip() if rootm else '-'}")
PY
done
