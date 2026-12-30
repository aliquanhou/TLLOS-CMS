# 后端代码发布：本地打包 → 上传 → 远端校验+快照+覆盖+抽检（失败自动回滚）
# 默认 dry-run（只比对差异），加 -Apply 才真正发布
param(
    [switch]$Apply,
    [string]$Server = "root@YOUR_SERVER_IP",
    [string]$Key = "C:\Users\Administrator\.ssh\id_rsa"
)

$ErrorActionPreference = "Stop"
$root = "E:\TLLOS-CMS\backend"
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$dirs = @("app", "resources", "routes", "themes", "config", "database", "lang", "modules")

# 1) 本地文件清单与哈希
Write-Host "== 扫描本地 ==" -ForegroundColor Cyan
$local = @{}
foreach ($d in $dirs) {
    $p = Join-Path $root $d
    if (-not (Test-Path $p)) { continue }
    Get-ChildItem -LiteralPath $p -Recurse -File | Where-Object { $_.FullName -notmatch "\\(node_modules|dist|public)\\" } | ForEach-Object {
        $rel = $_.FullName.Substring($root.Length + 1).Replace("\", "/")
        $local[$rel] = (Get-FileHash -LiteralPath $_.FullName -Algorithm MD5).Hash.ToLower()
    }
}
Write-Host ("  本地文件: " + $local.Count)

# 2) 远端文件清单与哈希
Write-Host "== 扫描远端 ==" -ForegroundColor Cyan
$remoteCmd = "cd /var/www/tllos/_saas/core && find " + ($dirs -join " ") + " -type f -not -path '*/node_modules/*' -not -path '*/dist/*' -not -path '*/public/*' 2>/dev/null | xargs -r md5sum 2>/dev/null"
$remoteLines = & ssh -i $Key -o StrictHostKeyChecking=no $Server $remoteCmd
$remote = @{}
foreach ($line in $remoteLines) {
    if ($line -match '^([0-9a-f]{32})\s+(.+)$') {
        $remote[$matches[2].TrimStart("./")] = $matches[1]
    }
}
Write-Host ("  远端文件: " + $remote.Count)

# 3) 差异比对
$onlyRemote = @($remote.Keys | Where-Object { -not $local.ContainsKey($_) })
$onlyLocal  = @($local.Keys  | Where-Object { -not $remote.ContainsKey($_) })
$changed    = @($local.Keys  | Where-Object { $remote.ContainsKey($_) -and $remote[$_] -ne $local[$_] })

Write-Host ""
Write-Host "== 差异 ==" -ForegroundColor Cyan
Write-Host ("  将覆盖（内容不同）: " + $changed.Count)
Write-Host ("  将新建（远端没有）: " + $onlyLocal.Count)
Write-Host ("  远端独有（本次发布不会删除）: " + $onlyRemote.Count)

if ($onlyRemote.Count -gt 0) {
    Write-Host "  远端独有文件（可能是线上热修，发布不会删它们）：" -ForegroundColor Yellow
    $onlyRemote | Select-Object -First 15 | ForEach-Object { Write-Host "    $_" }
}
if ($changed.Count -gt 0) {
    Write-Host "  内容不同的文件（前 15）："
    $changed | Select-Object -First 15 | ForEach-Object { Write-Host "    $_" }
}

# ===== 硬闸门：生产不得超前开发环境 =====
# 构建产物、备份、缓存允许生产独有；其余一律视为「有人在服务器上直接改过代码」。
$allowRemoteOnly = 'LanguagePack/dist/|\.bak|\.phpunit\.cache|^storage/|checksums\.json'
$prodAhead = @($onlyRemote | Where-Object { $_ -notmatch $allowRemoteOnly })
if ($prodAhead.Count -gt 0) {
    Write-Host ""
    Write-Host "!! 拒绝发布：生产环境超前于开发环境（$($prodAhead.Count) 个文件）" -ForegroundColor Red
    Write-Host "   这些文件在生产上有、本地开发仓库没有，说明存在直接改服务器的操作。" -ForegroundColor Red
    Write-Host "   直接覆盖会丢失生产侧改动。请先把它们回填到本地仓库，再发布。" -ForegroundColor Red
    $prodAhead | ForEach-Object { Write-Host "     - $_" -ForegroundColor Red }
    exit 2
}

if (-not $Apply) {
    Write-Host ""
    Write-Host "dry-run 结束。确认无误后执行：" -ForegroundColor Yellow
    Write-Host "  .\scripts\deploy-backend.ps1 -Apply" -ForegroundColor Yellow
    exit 0
}

# 4) 打包上传
Write-Host ""
Write-Host "== 打包 ==" -ForegroundColor Cyan
$pkg = Join-Path $env:TEMP ("backend-" + $stamp + ".tar.gz")
Push-Location $root
try {
    & tar -czf $pkg --exclude=node_modules --exclude=dist --exclude=assets --exclude=public @dirs
} finally {
    Pop-Location
}
$size = [math]::Round((Get-Item $pkg).Length / 1MB, 2)
Write-Host "  包大小: $size MB"

Write-Host "== 上传 ==" -ForegroundColor Cyan
& scp -i $Key -o StrictHostKeyChecking=no -q $pkg "$Server`:/tmp/backend-$stamp.tar.gz"
if ($LASTEXITCODE -ne 0) { throw "上传失败" }

Write-Host "== 远端发布 ==" -ForegroundColor Cyan
& scp -i $Key -o StrictHostKeyChecking=no -q "E:\TLLOS-CMS\scripts\deploy-backend.remote.sh" "$Server`:/tmp/deploy-backend.remote.sh"
& ssh -i $Key -o StrictHostKeyChecking=no $Server "sed -i 's/\r$//' /tmp/deploy-backend.remote.sh; bash /tmp/deploy-backend.remote.sh $stamp /tmp/backend-$stamp.tar.gz"
$code = $LASTEXITCODE

Remove-Item $pkg -ErrorAction SilentlyContinue

if ($code -ne 0) {
    Write-Host "发布失败（退出码 $code），生产已由远端脚本回滚" -ForegroundColor Red
    exit $code
}
Write-Host "发布完成: $stamp" -ForegroundColor Green
