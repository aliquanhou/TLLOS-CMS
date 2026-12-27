#!/bin/bash
echo "certbot 版本与插件:"
certbot --version 2>&1
python3 -c "import certbot_nginx; print('nginx 插件: 已安装')" 2>/dev/null || echo "nginx 插件: 未安装(警告)"

echo
echo "===== 逐站续期演练 ====="
for c in bmp.tllos.com claude.tllos.com ds.tllos.com fuduoduo.tllos.com knit.tllos.com mall.tllos.com openclaw.tllos.com textile.tllos.com tllos.com; do
  out=$(timeout 150 certbot renew --dry-run --cert-name $c 2>&1)
  if echo "$out" | grep -q "Congratulations, all simulated renewals succeeded"; then
    echo "OK    $c"
  else
    echo "FAIL  $c"
    echo "$out" | grep -E "Detail:|Type:|failed|error|Error" | head -3 | sed 's/^/        /'
  fi
done
