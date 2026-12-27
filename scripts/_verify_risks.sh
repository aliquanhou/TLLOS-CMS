#!/bin/bash
echo "===== A. .env 暴露真伪（只看是否真配置，不打印密钥值）====="
for p in /.env /backend/.env /admin/.env /.git/config; do
  body=$(curl -s -m 8 "https://shop.tllos.com$p" | head -c 300)
  if echo "$body" | grep -qiE "APP_KEY|DB_PASSWORD|DOCTYPE html|<title>"; then
    if echo "$body" | grep -qi "DOCTYPE html"; then
      echo "  $p => 返回 HTML（SPA 兜底，非真实文件，安全）"
    else
      echo "  $p => !!! 真实敏感文件泄露 !!!"
      echo "$body" | grep -oE "^[A-Z_]+=" | head -6 | sed 's/^/      键: /'
    fi
  else
    echo "  $p => 未知内容: $(echo $body | head -c 60)"
  fi
done

echo
echo "===== B. Redis 暴露面 ====="
echo -n "  redis bind 配置: "; grep -E "^bind|^protected-mode|^requirepass" /etc/redis/redis.conf 2>/dev/null | tr '\n' ' '; echo
echo -n "  从外网直连测试: "
timeout 5 bash -c 'echo -e "PING\r" | nc -w 3 YOUR_SERVER_IP 6379' 2>/dev/null | head -1 || echo "连接失败/超时"

echo
echo "===== C. 8080 / 8088 是什么 ====="
for port in 8080 8088; do
  echo -n "  $port => "
  curl -s -o /dev/null -w '%{http_code}\n' -m 6 "http://127.0.0.1:$port/" 2>/dev/null
done
grep -rn "listen.*8080\|listen.*8088" /etc/nginx/ 2>/dev/null | head -5

echo
echo "===== D. autoindex 位置 ====="
grep -rn "autoindex\s\+on" /etc/nginx/ 2>/dev/null

echo
echo "===== E. shop 443 块安全头现状 ====="
python3 - <<'PY'
import re
s=open('/etc/nginx/sites-enabled/shop.tllos.com',encoding='utf-8',errors='ignore').read()
for m in re.finditer(r'server\s*\{', s):
    start=m.start(); i=m.end()-1; depth=0
    while i<len(s):
        if s[i]=='{': depth+=1
        elif s[i]=='}':
            depth-=1
            if depth==0: break
        i+=1
    blk=s[start:i+1]
    if '443' in blk[:200]:
        for ln in blk.splitlines():
            if 'add_header' in ln:
                print('  ', ln.strip())
PY
echo "  --- knit ---"
python3 - <<'PY'
import re
s=open('/etc/nginx/sites-enabled/knit.tllos.com',encoding='utf-8',errors='ignore').read()
cnt=0
for ln in s.splitlines():
    if 'add_header' in ln:
        print('  ', ln.strip()); cnt+=1
if cnt==0: print('   (无 add_header)')
PY
