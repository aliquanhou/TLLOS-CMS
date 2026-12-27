#!/bin/bash
echo "##### knit dry-run 详细报错 #####"
timeout 150 certbot renew --dry-run --cert-name knit.tllos.com 2>&1 | grep -vE "^\s*$" | tail -30

echo
echo "##### knit 80端口块原文 #####"
python3 - <<'PY'
import re
s=open('/etc/nginx/sites-enabled/knit.tllos.com',encoding='utf-8',errors='ignore').read()
for m in re.finditer(r'server\s*\{', s):
    start=m.end()-1; depth=0; i=start
    while i < len(s):
        if s[i]=='{': depth+=1
        elif s[i]=='}':
            depth-=1
            if depth==0: break
        i+=1
    blk=s[start:i+1]
    if re.search(r'listen\s+[^;]*:?80[^0-9]|listen\s+80\s*;', blk):
        print(blk)
        print('~~~~~~~~~~')
PY

echo
echo "##### mall 80端口块（成功样本） #####"
python3 - <<'PY'
import re
s=open('/etc/nginx/sites-enabled/mall.tllos.com',encoding='utf-8',errors='ignore').read()
for m in re.finditer(r'server\s*\{', s):
    start=m.end()-1; depth=0; i=start
    while i < len(s):
        if s[i]=='{': depth+=1
        elif s[i]=='}':
            depth-=1
            if depth==0: break
        i+=1
    blk=s[start:i+1]
    if re.search(r'listen\s+[^;]*:?80[^0-9]|listen\s+80\s*;', blk):
        print(blk)
        print('~~~~~~~~~~')
PY
