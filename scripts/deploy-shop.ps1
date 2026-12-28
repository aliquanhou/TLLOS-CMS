#requires -Version 7.0
<#
  商城前端一键发布：本地构建 -> 校验 -> 打包 -> 上传 -> 版本目录 + 软链原子切换 -> 抽样验证

  为什么这么发：
    core/public/{shop,pc,admin,merchant} 是构建产物，且所有租户的 public/shop 都软链指向
    core/public/shop。所以发布必须落在"版本目录 + 软链"，一次切换全租户同时生效，
    回滚也只是把软链指回上一版；覆盖式解包会有 index.html 已换、assets 还是旧的中间态。

  用法：
    .\scripts\deploy-shop.ps1                 # 全流程
    .\scripts\deploy-shop.ps1 -SkipBuild      # 复用上次 dist
    .\scripts\deploy-shop.ps1 -Keep 3         # 只保留最近 3 个版本

  回滚：.\scripts\rollback-shop.ps1
#>
param(
    [switch]$SkipBuild,
    [int]$Keep = 5,
    [string]$Server = 'root@1.117.221.61',
    [string]$Key = 'C:\Users\Administrator\.ssh\id_rsa'
)

$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
$pc = Join-Path $repo 'pc'
$dist = Join-Path $pc 'dist'
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$zip = Join-Path $env:TEMP "shop-dist-$stamp.zip"

function Step($n, $msg) { Write-Host "[$n] $msg" -ForegroundColor Cyan }

if (-not $SkipBuild) {
    Step '1/6' "本地构建  $pc"
    Push-Location $pc
    try {
        npm run build
        if ($LASTEXITCODE -ne 0) { throw '构建失败，已中止发布' }
    } finally { Pop-Location }
} else {
    Step '1/6' '跳过构建（复用现有 dist）'
}

Step '2/6' '校验产物'
if (-not (Test-Path (Join-Path $dist 'index.html'))) { throw 'dist\index.html 不存在' }
$js = @(Get-ChildItem (Join-Path $dist 'assets') -Filter *.js)
$cad = @($js | Where-Object { Select-String -Path $_.FullName -Pattern 'bmp\.tllos\.com/\?shop=' -Quiet })
if ($cad.Count -gt 0) { Write-Host "      CAD 入口在 $($cad[0].Name)" -ForegroundColor DarkGray }
else { Write-Warning '产物里没找到 CAD 跳转串（本次若不涉及 CAD 入口可忽略）' }
Write-Host "      assets $($js.Count) 个" -ForegroundColor DarkGray

Step '3/6' '打包'
if (Test-Path $zip) { Remove-Item $zip -Force }
Compress-Archive -Path (Join-Path $dist '*') -DestinationPath $zip -CompressionLevel Optimal
Write-Host "      $([math]::Round((Get-Item $zip).Length / 1KB, 1)) KB -> $zip" -ForegroundColor DarkGray

Step '4/6' '上传'
$remoteSh = Join-Path $env:TEMP "shop-deploy-$stamp.sh"
$tpl = Get-Content (Join-Path $PSScriptRoot 'deploy-shop.remote.sh') -Raw
$tpl = $tpl -replace '__STAMP__', $stamp -replace '__KEEP__', "$Keep"
$tpl = $tpl -replace "`r`n", "`n"
[System.IO.File]::WriteAllText($remoteSh, $tpl, (New-Object System.Text.UTF8Encoding($false)))

& scp -i $Key -o BatchMode=yes -o StrictHostKeyChecking=no -q $zip "${Server}:/tmp/shop-dist-$stamp.zip"
if ($LASTEXITCODE -ne 0) { throw '上传产物失败' }
& scp -i $Key -o BatchMode=yes -o StrictHostKeyChecking=no -q $remoteSh "${Server}:/tmp/shop-deploy-$stamp.sh"
if ($LASTEXITCODE -ne 0) { throw '上传脚本失败' }

Step '5/6' '远端切换（版本目录 + 软链原子切换）'
& ssh -i $Key -o BatchMode=yes -o StrictHostKeyChecking=no $Server "bash /tmp/shop-deploy-$stamp.sh; rc=`$?; rm -f /tmp/shop-deploy-$stamp.sh; exit `$rc"
if ($LASTEXITCODE -ne 0) { throw '远端部署失败（软链未切换或验证不通过，线上仍是上一版）' }

Step '6/6' '完成'
Remove-Item $zip, $remoteSh -Force -ErrorAction SilentlyContinue
Write-Host ''
Write-Host '下一步：' -ForegroundColor Yellow
Write-Host '  git add -A; git commit -m "..."' -ForegroundColor Yellow
Write-Host '  回滚：.\scripts\rollback-shop.ps1' -ForegroundColor Yellow
