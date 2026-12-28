#requires -Version 7.0
<#
  商城前端回滚：把 core/public/shop 软链指回某个历史版本目录

  用法：
    .\scripts\rollback-shop.ps1                          # 列出可用版本与当前指向
    .\scripts\rollback-shop.ps1 -To shop-20261228-154618 # 切回该版本
#>
param(
    [string]$To,
    [string]$Server = 'root@1.117.221.61',
    [string]$Key = 'C:\Users\Administrator\.ssh\id_rsa'
)

$ErrorActionPreference = 'Stop'

if (-not $To) {
    $list = @'
BASE=/var/www/tllos/_saas/core/public
echo "可用版本（新→旧）："
ls -1dt $BASE/shop-* 2>/dev/null | head -10
echo ""
echo "当前指向：$(readlink $BASE/shop)"
'@
    & ssh -i $Key -o BatchMode=yes -o StrictHostKeyChecking=no $Server $list
    Write-Host ''
    Write-Host '用法：.\scripts\rollback-shop.ps1 -To shop-20261228-154618' -ForegroundColor Yellow
    return
}

$cmd = @'
set -e
BASE=/var/www/tllos/_saas/core/public
TARGET=$BASE/__TO__
[ -d "$TARGET" ] || { echo "版本不存在: $TARGET"; ls -1dt $BASE/shop-* | head -10; exit 1; }
ln -sfn "$TARGET" $BASE/.shop.tmp
mv -T $BASE/.shop.tmp $BASE/shop
chown -h www-data:www-data $BASE/shop
echo "当前指向：$(readlink $BASE/shop)"
curl -s -o /dev/null -w 'index.html -> %{http_code}\n' https://shop.tllos.com/shop/index.html
'@
$cmd = $cmd -replace '__TO__', $To

Write-Host "回滚到 $To ..." -ForegroundColor Cyan
& ssh -i $Key -o BatchMode=yes -o StrictHostKeyChecking=no $Server $cmd
if ($LASTEXITCODE -ne 0) { throw '回滚失败' }
Write-Host '回滚完成' -ForegroundColor Green
