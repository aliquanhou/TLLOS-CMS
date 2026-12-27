#!/bin/bash
M="mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B"
echo "=== users.status 默认值 ==="
$M -e "select column_name,column_default,is_nullable,column_type from information_schema.columns where table_schema='tllos_mall' and table_name='users' and column_name in ('status','account','username');" 2>/dev/null
echo "=== 各用户 status ==="
$M -e "select id,mobile,status,created_at from users order by id;" 2>/dev/null
