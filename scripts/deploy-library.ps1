# 发布花型库预览页（/library/）
# 源文件：仓库根 /library/index.html —— 这是唯一真源，禁止直接改生产。
# 用法：
#   .\scripts\deploy-library.ps1            # 预演，只比对哈希
#   .\scripts\deploy-library.ps1 -Apply     # 实际发布（自动备份旧版）
param(
  [switch]$Apply
)

$ErrorActionPreference = 'Stop'

$key     = 'C:\Users\Administrator\.ssh\id_rsa'
$host_   = 'root@1.117.221.61'
$remote  = '/var/www/tllos/_saas/tenants/shop/public/library'
$src     = Join-Path $PSScriptRoot '..\library\index.html'
$src     = [System.IO.Path]::GetFullPath($src)

if (-not (Test-Path -LiteralPath $src)) { throw "源文件不存在：$src" }

$localHash = (Get-FileHash -LiteralPath $src -Algorithm SHA256).Hash.ToLower()
$localSize = (Get-Item -LiteralPath $src).Length

Write-Host "== 源文件 ==" -ForegroundColor Cyan
Write-Host ("  {0}" -f $src)
Write-Host ("  {0:N0} 字节  sha256 {1}" -f $localSize, $localHash.Substring(0, 16))

$remoteHash = (ssh -i $key -o StrictHostKeyChecking=no $host_ "sha256sum $remote/index.html 2>/dev/null | cut -d' ' -f1").Trim()
Write-Host "== 远端 ==" -ForegroundColor Cyan
Write-Host ("  sha256 {0}" -f ($(if ($remoteHash) { $remoteHash.Substring(0, [Math]::Min(16, $remoteHash.Length)) } else { '(无)' })))

if ($remoteHash -eq $localHash) {
  Write-Host "`n远端已是最新，无需发布。" -ForegroundColor Green
  exit 0
}

if (-not $Apply) {
  Write-Host "`n有差异。确认无误后执行： .\scripts\deploy-library.ps1 -Apply" -ForegroundColor Yellow
  exit 0
}

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
Write-Host "`n== 上传 ==" -ForegroundColor Cyan
scp -i $key -o StrictHostKeyChecking=no $src "${host_}:/tmp/library-index-$stamp.html"

Write-Host "== 备份 + 覆盖 ==" -ForegroundColor Cyan
$cmd = @"
set -e
cd $remote
if [ -f index.html ]; then cp -p index.html index.html.bak.$stamp; fi
cp /tmp/library-index-$stamp.html index.html
chown www-data:www-data index.html
chmod 644 index.html
rm -f /tmp/library-index-$stamp.html
echo "  已写入 index.html"
ls -la index.html
"@
ssh -i $key -o StrictHostKeyChecking=no $host_ $cmd

Write-Host "== 校验 ==" -ForegroundColor Cyan
$code = (ssh -i $key -o StrictHostKeyChecking=no $host_ "curl -s -o /dev/null -w '%{http_code}' https://shop.tllos.com/library/?id=930").Trim()
$after = (ssh -i $key -o StrictHostKeyChecking=no $host_ "sha256sum $remote/index.html | cut -d' ' -f1").Trim()
Write-Host ("  HTTP {0}" -f $code)
Write-Host ("  远端 sha256 {0}" -f $after.Substring(0, [Math]::Min(16, $after.Length)))

if ($code -ne '200') { Write-Host "`n校验未通过！可用 index.html.bak.$stamp 回滚。" -ForegroundColor Red; exit 1 }
if ($after -ne $localHash) { Write-Host "`n哈希不一致，发布可能被截断！" -ForegroundColor Red; exit 1 }

Write-Host "`n发布完成。回滚： cp index.html.bak.$stamp index.html" -ForegroundColor Green
