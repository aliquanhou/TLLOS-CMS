#!/bin/bash
pkill -f "certbot renew" 2>/dev/null
sleep 2

echo "===== 逐站续期演练（关闭随机延时）====="
for c in bmp.tllos.com claude.tllos.com ds.tllos.com fuduoduo.tllos.com knit.tllos.com mall.tllos.com openclaw.tllos.com shop.tllos.com textile.tllos.com tllos.com; do
  out=$(timeout 180 certbot renew --dry-run --cert-name $c --no-random-sleep-on-renew 2>&1)
  if echo "$out" | grep -q "Congratulations, all simulated renewals succeeded"; then
    echo "OK    $c"
  else
    echo "FAIL  $c"
    echo "$out" | grep -E "Detail:|Type:|Failed|failed|error" | head -3 | sed 's/^/        /'
  fi
done
