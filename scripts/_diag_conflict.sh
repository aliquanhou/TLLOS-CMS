#!/bin/bash
echo "##### sites-enabled 里声明这些域名的文件 #####"
for d in bmp.tllos.com claude.tllos.com ds.tllos.com; do
  echo "--- $d ---"
  grep -rln "server_name.*$d" /etc/nginx/sites-enabled/ 2>/dev/null
  grep -rn "server_name.*$d" /etc/nginx/ 2>/dev/null | grep -v "sites-enabled"
done

echo
echo "##### nginx 实际生效的 80 端口 server 块（按域名） #####"
nginx -T 2>/dev/null | python3 -c "
import sys,re
s=sys.stdin.read()
for m in re.finditer(r'server\s*\{', s):
    start=m.start(); i=m.end()-1; depth=0
    while i<len(s):
        if s[i]=='{': depth+=1
        elif s[i]=='}':
            depth-=1
            if depth==0: break
        i+=1
    blk=s[start:i+1]
    if re.search(r'listen\s+[^;]*80[^0-9]', blk) or re.search(r'listen\s+80\s*;', blk):
        sn=re.search(r'server_name\s+([^;]+);', blk)
        name=sn.group(1).strip() if sn else '?'
        if any(x in name for x in ['bmp','claude','ds.tllos']):
            print('=====', name, '=====')
            print(blk[:900])
            print()
"
