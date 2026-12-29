# TLLOS-CMS 本地构建脚本
# 用途：在本机构建 admin / pc / shop 三端静态资源，输出到 dist/，可选打包上传用的 tar.gz
# 规则：只读源码、只写本地 dist/，不接触生产服务器
#
# 用法：
#   pwsh -File scripts\build-all.ps1                 # 构建 admin + pc
#   pwsh -File scripts\build-all.ps1 -Only admin     # 只构建 admin
#   pwsh -File scripts\build-all.ps1 -Pack           # 构建后打包成 dist\release-<时间戳>.tar.gz

[CmdletBinding()]
param(
    [ValidateSet('all','admin','pc','shop')]
    [string]$Only = 'all',
    [switch]$Pack
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$distRoot = Join-Path $root 'dist'
New-Item -ItemType Directory -Force -Path $distRoot | Out-Null

function Resolve-Node {
    $node = Get-Command node -ErrorAction SilentlyContinue
    if (-not $node) { throw '未找到 node，请先安装 Node.js 18+ 或把 node 加入 PATH' }
    $npm = Get-Command npm -ErrorAction SilentlyContinue
    if (-not $npm) { throw '未找到 npm' }
    Write-Host "  node $(& node -v)  npm $(& npm -v)"
}

function Build-One {
    param([string]$Name, [string]$Dir)

    if (-not (Test-Path $Dir)) { Write-Warning "$Name 目录不存在，跳过"; return }
    $pkg = Join-Path $Dir 'package.json'
    if (-not (Test-Path $pkg)) { Write-Warning "$Name 无 package.json，跳过"; return }
    if (-not (Test-Path (Join-Path $Dir 'node_modules'))) {
        Write-Warning "$Name 缺少 node_modules，先执行：npm --prefix `"$Dir`" install"
        return
    }

    Write-Host "`n== 构建 $Name =="
    Push-Location $Dir
    try {
        & npm run build
        if ($LASTEXITCODE -ne 0) { throw "$Name 构建失败（退出码 $LASTEXITCODE）" }
    } finally {
        Pop-Location
    }

    $out = Join-Path $Dir 'dist'
    if (-not (Test-Path $out)) { throw "$Name 构建后没有 dist 目录" }

    $files = @(Get-ChildItem $out -Recurse -File)
    $size = [Math]::Round((($files | Measure-Object -Property Length -Sum).Sum) / 1MB, 2)
    Write-Host ("  {0} 产物 {1} 个文件，{2} MB" -f $Name, $files.Count, $size)

    return [pscustomobject]@{ Name = $Name; Path = $out; Files = $files.Count; MB = $size }
}

Resolve-Node
$targets = switch ($Only) {
    'all'   { @(@{n='admin'; d="$root\admin"}, @{n='pc'; d="$root\pc"}) }
    'admin' { @(@{n='admin'; d="$root\admin"}) }
    'pc'    { @(@{n='pc'; d="$root\pc"}) }
    'shop'  { @(@{n='shop'; d="$root\shop"}) }
}

$results = @()
foreach ($t in $targets) { $results += Build-One -Name $t.n -Dir $t.d }

Write-Host "`n== 汇总 =="
$results | Format-Table Name, Files, MB -AutoSize | Out-String | Write-Host

if ($Pack) {
    $stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
    $stage = Join-Path $env:TEMP "tllos-release-$stamp"
    New-Item -ItemType Directory -Force -Path $stage | Out-Null
    foreach ($r in $results) {
        $dest = Join-Path $stage $r.Name
        Copy-Item $r.Path $dest -Recurse -Force
    }
    $tar = Join-Path $distRoot "release-$stamp.tar.gz"
    & tar -czf $tar -C $stage .
    Remove-Item $stage -Recurse -Force
    Write-Host "  已打包: $tar  ($([Math]::Round((Get-Item $tar).Length/1MB,2)) MB)"
}
