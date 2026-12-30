# 后端代码回滚：把指定快照覆盖回生产 core
# 用法:
#   .\scripts\rollback-backend.ps1                 # 列出可用快照
#   .\scripts\rollback-backend.ps1 -To code-20261228-162544
param(
    [string]$To,
    [string]$Server = "root@YOUR_SERVER_IP",
    [string]$Key = "C:\Users\Administrator\.ssh\id_rsa"
)

$snapRoot = "/var/www/tllos/_saas/backups/code"
$core = "/var/www/tllos/_saas/core"
$dirs = "app resources routes themes config database lang"

if (-not $To) {
    Write-Host "可用快照（新→旧）：" -ForegroundColor Cyan
    & ssh -i $Key -o StrictHostKeyChecking=no $Server "ls -1dt $snapRoot/code-* 2>/dev/null | head -10"
    Write-Host ""
    Write-Host "回滚命令示例：.\scripts\rollback-backend.ps1 -To code-20261228-162544" -ForegroundColor Yellow
    exit 0
}

if ($To -notmatch '^code-\d{8}-\d{6}$') { throw "快照名格式应为 code-YYYYMMDD-HHMMSS" }

$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$script = @"
set -o pipefail
S=$snapRoot/$To
[ -d "`$S" ] || { echo "ABORT: 快照不存在 `$S"; exit 2; }
echo "== 回滚前先备份当前状态 =="
B=$snapRoot/code-$stamp
mkdir -p "`$B"
for d in $dirs; do [ -e $core/`$d ] && cp -a $core/`$d "`$B/"; done
echo "  当前状态已存: `$B"
echo "== 覆盖回滚 =="
for d in $dirs; do
  [ -d "`$S/`$d" ] || continue
  if command -v rsync >/dev/null 2>&1; then rsync -a "`$S/`$d/" "$core/`$d/"; else rm -rf "$core/`$d"; cp -a "`$S/`$d" "$core/`$d"; fi
done
chown -R www-data:www-data $core/app $core/resources $core/routes $core/themes $core/config $core/database $core/lang 2>/dev/null
for t in shop demo; do cd /var/www/tllos/_saas/tenants/`$t 2>/dev/null && php artisan view:clear >/dev/null 2>&1; done
code=`$(curl -s -o /dev/null -w "%{http_code}" https://shop.tllos.com/)
echo "  shop 首页 HTTP `$code"
echo "ROLLED_BACK to $To"
"@

$tmp = Join-Path $env:TEMP "rollback-backend.sh"
[System.IO.File]::WriteAllText($tmp, ($script -replace "`r`n", "`n"), (New-Object System.Text.UTF8Encoding($false)))
& scp -i $Key -o StrictHostKeyChecking=no -q $tmp "${Server}:/tmp/rollback-backend.sh"
& ssh -i $Key -o StrictHostKeyChecking=no $Server "bash /tmp/rollback-backend.sh"
Remove-Item $tmp -ErrorAction SilentlyContinue
