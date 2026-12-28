#!/usr/bin/env bash
# 发版前置检查：契约必须与代码一致，否则阻断发版。
#
# 用法：
#   bash backend/tools/predeploy-check.sh [core 目录] [租户站点目录]
#   PHP_BIN=php8.2 bash backend/tools/predeploy-check.sh
#
# 退出码：
#   0 = 通过；1 = 契约过期或生成失败；2 = 用法/环境问题
#
# 四道关：
#   1) 从控制器 validate() 重新抽取请求字段（schema-map）
#   2) 从控制器 success([...]) 重新抽取响应字段（response-schema-map）
#   3) 用同一批入参重算契约，与线上文件逐字节比对（--check）
#   4) 工具脚本自身语法自检
set -euo pipefail

ROOT="${1:-/var/www/tllos/_saas/core}"
TENANT="${2:-$(dirname "$ROOT")/tenants/shop}"
TOOLS="$(cd "$(dirname "$0")" && pwd)"
PHP_BIN="${PHP_BIN:-php8.2}"
SCHEMA="${SCHEMA_MAP:-${TMPDIR:-/tmp}/tllos-schema-map.json}"
RESP="${RESPONSE_MAP:-${TMPDIR:-/tmp}/tllos-response-schema-map.json}"

if [ ! -d "$ROOT" ]; then
  echo "✗ 找不到站点根目录：$ROOT" >&2
  exit 2
fi

echo "[1/4] 扫描控制器校验规则（请求字段） → $SCHEMA"
"$PHP_BIN" "$TOOLS/scan_rules.php" --root="$ROOT" --out="$SCHEMA"

echo "[2/4] 扫描控制器返回字段（响应字段） → $RESP"
"$PHP_BIN" "$TOOLS/scan_response_schema.php" --root="$ROOT" --out="$RESP"

echo "[3/4] 重算契约并与线上文件比对"
if ! "$PHP_BIN" "$TOOLS/build_openapi.php" --root="$ROOT" --tenant="$TENANT" --schemas="$SCHEMA" --responses="$RESP" --check; then
  echo "✗ 契约过期：路由、校验规则或返回字段改过，但 openapi.json 没重新生成。" >&2
  echo "  修复：$PHP_BIN $TOOLS/build_openapi.php --root=$ROOT --tenant=$TENANT --schemas=$SCHEMA --responses=$RESP" >&2
  echo "        然后 $PHP_BIN $TOOLS/gen_sdk.php $TENANT/public/api/openapi.json $TENANT/public/api/sdk" >&2
  echo "        最后 chown -R www-data:www-data $TENANT/public/api" >&2
  exit 1
fi

echo "[4/4] 工具脚本语法自检"
for f in scan_rules.php scan_response_schema.php build_openapi.php gen_sdk.php scan_responses.php \
         patch_api_errors.php patch_pagination.php patch_nginx_sdk.php; do
  [ -f "$TOOLS/$f" ] || { echo "✗ 缺工具：$TOOLS/$f" >&2; exit 2; }
  "$PHP_BIN" -l "$TOOLS/$f" >/dev/null
done

echo "✓ 发版前检查通过：契约与代码一致"
