#!/bin/bash
rm -f /tmp/mall.log
nohup certbot renew --dry-run --cert-name mall.tllos.com -vv > /tmp/mall.log 2>&1 &
PID=$!
echo "启动 pid=$PID，等待 40 秒..."
sleep 40
echo "----- 前 60 行 -----"
head -60 /tmp/mall.log
echo "----- 尾 30 行 -----"
tail -30 /tmp/mall.log
echo "----- 进程状态 -----"
if kill -0 $PID 2>/dev/null; then echo "仍在运行"; else echo "已结束"; fi
