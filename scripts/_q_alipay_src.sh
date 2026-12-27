#!/bin/bash
mask() { # 只显示前6后4，中间打码
  local v="$1"
  local n=${#v}
  if [ "$n" -le 12 ]; then echo "<len=$n>"; else echo "${v:0:6}…${v: -4} (len=$n)"; fi
}

echo "===== /var/www/mass/.env 中支付宝相关键（掩码） ====="
if [ -f /var/www/mass/.env ]; then
  grep -iE 'alipay|ali_pay|ALI_' /var/www/mass/.env | while IFS='=' read -r k v; do
    v=$(echo "$v" | tr -d '"' | tr -d "'")
    printf '%-42s = %s\n' "$k" "$(mask "$v")"
  done
else
  echo "no .env"
fi

echo
echo "===== /var/www/mass 下与 alipay 有关的配置文件 ====="
find /var/www/mass -maxdepth 4 -iname '*alipay*' -not -path '*/vendor/*' 2>/dev/null | head -20

echo
echo "===== likeshop 支付配置表（若在库里） ====="
for DB in mass likeshop mall_likeshop; do
  if mysql -uroot -e "use $DB" 2>/dev/null; then echo "found db: $DB"; fi
done

echo
echo "===== 本机 MySQL 库列表 ====="
mysql -uroot -N -B -e "show databases;" 2>/dev/null | grep -viE '^(information_schema|performance_schema|mysql|sys)$'

echo
echo "===== shop 端 pay_configs 现状 ====="
mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B -e "select id,code,name,status,length(config) cfg_len from pay_configs;" 2>/dev/null
