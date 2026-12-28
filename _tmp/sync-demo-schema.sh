#!/bin/bash
# 把 tenant_shop 的表结构与列结构补齐到 tenant_demo（只增不删）
set -o pipefail

echo "=== 1) 补齐缺失的表 ==="
mysql -N -e "SELECT s.table_name FROM information_schema.tables s LEFT JOIN information_schema.tables d ON d.table_schema='tenant_demo' AND d.table_name=s.table_name WHERE s.table_schema='tenant_shop' AND d.table_name IS NULL" > /tmp/missing_tables.txt
echo "缺失表数: $(wc -l < /tmp/missing_tables.txt)"

ok=0; fail=0
while read -r t; do
  [ -z "$t" ] && continue
  ddl=$(mysql -N -e "SHOW CREATE TABLE tenant_shop.\`$t\`" | cut -f2-)
  ddl=$(echo "$ddl" | sed 's/^CREATE TABLE `/CREATE TABLE IF NOT EXISTS `/')
  if echo "SET FOREIGN_KEY_CHECKS=0; $ddl;" | mysql tenant_demo 2>/tmp/err_$t.txt; then
    ok=$((ok+1))
  else
    fail=$((fail+1)); echo "  失败: $t -> $(head -1 /tmp/err_$t.txt)"
  fi
done < /tmp/missing_tables.txt
echo "建表: 成功 $ok / 失败 $fail"

echo ""
echo "=== 2) 补齐缺失的列 ==="
mysql -N -e "
SELECT CONCAT(
  'ALTER TABLE \`', s.table_name, '\` ADD COLUMN \`', s.column_name, '\` ', s.column_type,
  IF(s.is_nullable='NO', IF(s.column_default IS NULL, ' NULL', ' NOT NULL'), ' NULL'),
  IF(s.column_default IS NULL, '', CONCAT(' DEFAULT ', QUOTE(s.column_default))),
  IF(s.extra='' OR s.extra LIKE '%auto_increment%', '', CONCAT(' ', REPLACE(s.extra,'DEFAULT_GENERATED',''))),
  ';')
FROM information_schema.columns s
LEFT JOIN information_schema.columns d
  ON d.table_schema='tenant_demo' AND d.table_name=s.table_name AND d.column_name=s.column_name
WHERE s.table_schema='tenant_shop' AND d.column_name IS NULL
" > /tmp/alter_cols.sql
echo "待补列语句: $(wc -l < /tmp/alter_cols.sql)"

if [ -s /tmp/alter_cols.sql ]; then
  while read -r stmt; do
    [ -z "$stmt" ] && continue
    echo "SET FOREIGN_KEY_CHECKS=0; $stmt" | mysql tenant_demo 2>>/tmp/alter_err.txt || true
  done < /tmp/alter_cols.sql
fi

echo ""
echo "=== 3) 剩余差异 ==="
echo -n "  仍缺表: "
mysql -N -e "SELECT COUNT(*) FROM information_schema.tables s LEFT JOIN information_schema.tables d ON d.table_schema='tenant_demo' AND d.table_name=s.table_name WHERE s.table_schema='tenant_shop' AND d.table_name IS NULL"
echo -n "  仍缺列: "
mysql -N -e "SELECT COUNT(*) FROM information_schema.columns s LEFT JOIN information_schema.columns d ON d.table_schema='tenant_demo' AND d.table_name=s.table_name AND d.column_name=s.column_name WHERE s.table_schema='tenant_shop' AND d.column_name IS NULL"
echo "  ALTER 报错数: $(wc -l < /tmp/alter_err.txt 2>/dev/null || echo 0)"
