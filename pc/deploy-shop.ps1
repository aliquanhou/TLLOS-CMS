# 商城前端发版脚本：构建 -> 给 index.html 的资源引用加版本串 -> 上传 -> 修权限
# 用法：在 E:\TLLOS-CMS\pc 下执行  powershell -File deploy-shop.ps1
$ErrorActionPreference = 'Stop'

$Key   = 'C:\Users\Administrator\.ssh\id_rsa'
$Host_ = 'root@1.117.221.61'
$Dest  = '/var/www/tllos/_saas/core/public/shop'   # public/shop 是软链，真实产物目录在 core
$SshOpts = @('-i', $Key, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=no')

Write-Host '[1/4] 构建...'
Set-Location 'E:\TLLOS-CMS\pc'
npm run build 2>&1 | Select-Object -Last 3

Write-Host '[2/4] 给 index.html 资源引用加版本串（避开同名产物被浏览器强缓存）'
$ver = Get-Date -Format 'yyyyMMddHHmmss'
$idx = Join-Path 'E:\TLLOS-CMS\pc\dist' 'index.html'
$html = Get-Content $idx -Raw
$html = [regex]::Replace($html, '(/shop/assets/[A-Za-z0-9_.\-]+\.(?:js|css))(")', ('$1?v=' + $ver + '$2'))
Set-Content -Path $idx -Value $html -Encoding UTF8 -NoNewline

Write-Host '[3/4] 上传到服务器...'
& ssh @SshOpts $Host_ "rm -rf $Dest/assets"
& scp @SshOpts -r 'dist\assets' 'dist\index.html' 'dist\placeholder.svg' "${Host_}:$Dest/"

Write-Host '[4/4] 修权限'
& ssh @SshOpts $Host_ "chown -R www-data:www-data $Dest && chmod 755 $Dest/assets && ls -la $Dest"

Write-Host "发布完成，版本串 v=$ver"
