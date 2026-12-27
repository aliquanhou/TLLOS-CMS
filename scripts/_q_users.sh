#!/bin/bash
M="mysql -utllos -p__DB_PASSWORD__ tllos_mall -N -B"
echo "=== users ==="
$M -e "select id,mobile,account,username,status,left(password,12),created_at from users order by id limit 15;" 2>/dev/null
echo "=== total ==="
$M -e "select count(*) from users;" 2>/dev/null
echo "=== guest orders ==="
$M -e "select count(*) from orders;" 2>/dev/null
