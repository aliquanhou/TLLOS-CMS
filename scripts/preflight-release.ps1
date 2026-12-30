#requires -Version 7.0
<#
.SYNOPSIS
    TLLOS CMS 发布前自检。

.DESCRIPTION
    只查即将进入公开仓库的内容（git 已跟踪的文件），做六类检查：

      A 对外表述        不该出现的外部产品名
      B 凭据            明文口令、密钥、访问令牌
      C 主机信息        公网 IP、本机绝对路径、不该露出的内部子域
      D 不该提交的文件  私钥、数据库转储、安装包、真实环境配置
      E 体积            单文件过大
      F 许可证          根 LICENSE 与各包声明是否一致

    B 还支持一份本地清单（不提交）：.preflight-sensitive.txt
    格式见 .preflight-sensitive.example。

    A/B/D/F 命中即为阻断；C/E 为提示，加 -Strict 时也阻断。

.EXAMPLE
    pwsh -File scripts/preflight-release.ps1
    pwsh -File scripts/preflight-release.ps1 -Strict
#>
[CmdletBinding()]
param(
    [switch]$Strict
)

$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location $repoRoot

$selfRel = 'scripts/preflight-release.ps1'
$findings = [System.Collections.Generic.List[object]]::new()

function Add-Finding {
    param([string]$Level, [string]$Group, [string]$File, [int]$Line, [string]$Detail)
    $findings.Add([pscustomobject]@{
        Level  = $Level
        Group  = $Group
        File   = $File
        Line   = $Line
        Detail = $Detail
    })
}

function Write-Head {
    param([string]$Text, [string]$Note)
    Write-Host ''
    Write-Host $Text -ForegroundColor Cyan
    Write-Host ('-' * 64) -ForegroundColor DarkGray
    if ($Note) { Write-Host "  $Note" -ForegroundColor DarkGray }
}

# ---------- 文件清单 ----------
$tracked = @(git -c core.quotepath=false ls-files) | Where-Object { $_ -ne $selfRel }
if ($tracked.Count -eq 0) {
    Write-Host '不在 git 仓库内，或仓库为空。' -ForegroundColor Red
    exit 1
}

$textExt = @('.php','.js','.mjs','.cjs','.ts','.vue','.md','.json','.sh','.ps1',
             '.txt','.yml','.yaml','.css','.html','.xml','.sql','.ini','.cfg','.conf','.blade')
$textNameHint = @('.env.example','.env.sample','.gitignore','.gitattributes',
                  'LICENSE','Dockerfile','Makefile','.editorconfig')

function Test-TextFile {
    param([string]$rel)
    if ($textNameHint -contains [IO.Path]::GetFileName($rel)) { return $true }
    if ($rel -match '\.blade\.php$' -or $rel -match '\.env\.[a-z]+\.example$') { return $true }
    return ($textExt -contains [IO.Path]::GetExtension($rel).ToLowerInvariant())
}

# 框架脚手架默认页：内容与本产品无关，另行提示删除，不参与内容扫描
$scaffoldSkip = @('backend/resources/views/welcome.blade.php')

$scanFiles = @($tracked | Where-Object {
    (Test-Path -LiteralPath $_) -and
    (Test-TextFile $_) -and
    ($scaffoldSkip -notcontains $_) -and
    ((Get-Item -LiteralPath $_).Length -le 3MB)
})

function Get-Rel { param($p) $p.Replace($repoRoot + '\', '') }

# ---------- 本地敏感清单 ----------
$sensFile = Join-Path $repoRoot '.preflight-sensitive.txt'
$sensValues = @()
if (Test-Path -LiteralPath $sensFile) {
    $sensValues = @(Get-Content -LiteralPath $sensFile |
        ForEach-Object { $_.Trim() } |
        Where-Object { $_ -and -not $_.StartsWith('#') -and $_.Length -ge 6 })
}

# ================= A 对外表述 =================
Write-Head 'A 对外表述'

$hitA = Select-String -Path $scanFiles -Pattern 'wordpress|(?i)(^|[^A-Za-z0-9_])WP([^A-Za-z0-9_]|$)' -AllMatches -ErrorAction SilentlyContinue
foreach ($h in $hitA) {
    Add-Finding 'BLOCK' 'A 对外表述' (Get-Rel $h.Path) $h.LineNumber $h.Line.Trim()
}
if (-not $hitA) { Write-Host '  通过' -ForegroundColor Green }

# ================= B 凭据 =================
Write-Head 'B 凭据'

$credPattern = "(?i)(password|passwd|pwd|secret|token|api[_-]?key|app[_-]?secret|db[_-]?pass(?:word)?)\s*[=:]\s*['`"]([^'`"\r\n]{4,})['`"]"
# 值看起来不是真凭据的情形
$valueIsNoise = @(
    '^(_+|\*+|x+|-+|\.{3,}|<.*>|\{.*\}|\$\(.*\)|\$\{.*\})$',   # 占位符、插值
    '^(changeme|change_me|your|example|placeholder|null|none|false|true|todo)$',
    '^(password|passwd|pwd|secret|token|username|email|string)$', # 字段名当默认值
    '^(env|config|getenv|process\.env|os\.environ)\b',
    '^%[A-Z_]+%$',
    '^[A-Za-z_\\][A-Za-z0-9_\\]*(\[\d+\])?$',                    # 纯变量名/类名引用
    '[-_.]$'                                                     # 前缀常量，如 'apihub-' . bin2hex()
)
$hitB = Select-String -Path $scanFiles -Pattern $credPattern -AllMatches -ErrorAction SilentlyContinue
$credCount = 0
foreach ($h in $hitB) {
    foreach ($m in $h.Matches) {
        $val = $m.Groups[2].Value.Trim()
        if ($val.Length -lt 6) { continue }
        $noise = $false
        foreach ($rx in $valueIsNoise) { if ($val -match $rx) { $noise = $true; break } }
        if ($noise) { continue }
        # 值里含代码符号（括号、点号追加、箭头）视为表达式
        if ($val -match '[\(\)\[\]+\-]\.|\.\s*\(|->|=>') { continue }
        # 全小写英文单词或驼峰标识符，多半是字段名
        if ($val -match '^[A-Za-z][A-Za-z0-9_]{0,30}$' -and $val -cnotmatch '^[A-Za-z0-9]{32,}$') { continue }
        $credCount++
        Add-Finding 'BLOCK' 'B 凭据' (Get-Rel $h.Path) $h.LineNumber "疑似明文 $($m.Groups[1].Value)"
    }
}
foreach ($sv in $sensValues) {
    $hitS = Select-String -Path $scanFiles -Pattern $sv -SimpleMatch -ErrorAction SilentlyContinue
    foreach ($h in $hitS) {
        Add-Finding 'BLOCK' 'B 凭据' (Get-Rel $h.Path) $h.LineNumber '命中本地敏感清单条目'
    }
}
if ($credCount -eq 0 -and -not ($findings | Where-Object { $_.Group -eq 'B 凭据' })) {
    Write-Host '  通过' -ForegroundColor Green
}
if ($sensValues.Count -eq 0) {
    Write-Host '  提示：无 .preflight-sensitive.txt，精确比对未启用' -ForegroundColor DarkGray
}

# ================= C 主机信息 =================
Write-Head 'C 主机信息'

# --- 公网 IP ---
$ipPattern = '\b(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\b'
$privatePrefix = '^(127\.|0\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|169\.254\.|192\.0\.2\.|198\.51\.100\.|203\.0\.113\.|100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|22[4-9]\.|2[3-9]\d\.|255\.)'
$publicDns = @('8.8.8.8','8.8.4.4','1.1.1.1','1.0.0.1','114.114.114.114','114.114.115.115','223.5.5.5','223.6.6.6','119.29.29.29','180.76.76.76')

$hitC = Select-String -Path $scanFiles -Pattern $ipPattern -AllMatches -ErrorAction SilentlyContinue
$ipCount = 0
foreach ($h in $hitC) {
    foreach ($m in $h.Matches) {
        $ip = $m.Value
        if ($ip -match $privatePrefix) { continue }
        if ($publicDns -contains $ip) { continue }
        $ipCount++
        Add-Finding 'WARN' 'C 主机信息' (Get-Rel $h.Path) $h.LineNumber "公网 IP 形态：$ip"
    }
}
if ($ipCount -eq 0) { Write-Host '  公网 IP：通过' -ForegroundColor Green }

# --- 本机绝对路径 ---
$hitP = Select-String -Path $scanFiles -Pattern '(?i)\b[A-Z]:\\(?:Users|TLLOS)[^\\\s"'']*' -AllMatches -ErrorAction SilentlyContinue
$pCount = 0
foreach ($h in $hitP) { foreach ($m in $h.Matches) { $pCount++; Add-Finding 'WARN' 'C 主机信息' (Get-Rel $h.Path) $h.LineNumber "本机路径：$($m.Value)" } }
if ($pCount -eq 0) { Write-Host '  本机路径：通过' -ForegroundColor Green }

# --- 内部子域：只关心自有域名下不该公开的站点 ---
$publicHosts = @('tllos.com','www.tllos.com','shop.tllos.com')
$hitD = Select-String -Path $scanFiles -Pattern '(?i)\b([a-z0-9-]{2,30})\.tllos\.com\b' -AllMatches -ErrorAction SilentlyContinue
$dCount = 0
$devScriptFiles = [System.Collections.Generic.HashSet[string]]::new()
$devScriptHits = 0
foreach ($h in $hitD) {
    $rel = Get-Rel $h.Path
    foreach ($m in $h.Matches) {
        $host_ = $m.Value.ToLowerInvariant()
        if ($publicHosts -contains $host_) { continue }
        # 开发期一次性脚本单独归并统计，不逐条刷屏
        if ($rel -match '^scripts[\\/]_') {
            [void]$devScriptFiles.Add($rel)
            $devScriptHits++
            continue
        }
        $dCount++
        Add-Finding 'WARN' 'C 主机信息' $rel $h.LineNumber "内部子域：$host_"
    }
}
if ($devScriptHits -gt 0) {
    Add-Finding 'WARN' 'C 主机信息' 'scripts/_*' 0 ("开发期临时脚本 {0} 个、内部子域 {1} 处，建议移出仓库" -f $devScriptFiles.Count, $devScriptHits)
}
if ($dCount -eq 0 -and $devScriptHits -eq 0) { Write-Host '  内部子域：通过' -ForegroundColor Green }

# ================= D 不该提交的文件 =================
Write-Head 'D 不该提交的文件'

$badFileRules = @(
    @{ Pattern = '\.(pem|key|p12|pfx|crt|cer)$';                        Why = '私钥或证书' },
    @{ Pattern = '\.(apk|tgz|tar\.gz|zip|7z|rar)$';                     Why = '安装包/压缩包' },
    @{ Pattern = '(?<!base)\.sql$';                                      Why = '数据库转储' },
    @{ Pattern = '\.(bak|backup|orig|rej|log)$';                        Why = '备份或日志' },
    @{ Pattern = '服务器安全台账|credential[^.]|\.htpasswd';             Why = '内部安全资料' }
)
foreach ($rel in $tracked) {
    if ($rel -match 'database/schema/base\.sql$') { continue }
    # 环境配置：示例文件放行，其余一律阻断
    if ($rel -match '(^|/)\.env' -and $rel -notmatch '\.(example|sample|template)$') {
        Add-Finding 'BLOCK' 'D 不该提交的文件' $rel 0 '真实环境配置'
        continue
    }
    foreach ($rule in $badFileRules) {
        if ($rel -match $rule.Pattern) {
            Add-Finding 'BLOCK' 'D 不该提交的文件' $rel 0 $rule.Why
            break
        }
    }
}
if (-not ($findings | Where-Object { $_.Group -eq 'D 不该提交的文件' })) {
    Write-Host '  通过' -ForegroundColor Green
}

# ================= E 体积 =================
Write-Head 'E 体积'

$bigCount = 0
foreach ($rel in $tracked) {
    if (-not (Test-Path -LiteralPath $rel)) { continue }
    $len = (Get-Item -LiteralPath $rel).Length
    if ($len -gt 2MB) {
        $bigCount++
        Add-Finding 'WARN' 'E 体积' $rel 0 ("{0:N1} MB" -f ($len / 1MB))
    }
}
if ($bigCount -eq 0) { Write-Host '  通过' -ForegroundColor Green }

# ================= F 许可证 =================
Write-Head 'F 许可证'

$licenseOk = $true
if (Test-Path -LiteralPath 'LICENSE') {
    if ((Get-Content -LiteralPath 'LICENSE' -Raw) -notmatch '(?i)GNU AFFERO GENERAL PUBLIC LICENSE') {
        Add-Finding 'BLOCK' 'F 许可证' 'LICENSE' 0 '不是 AGPL 全文'
        $licenseOk = $false
    }
} else {
    Add-Finding 'BLOCK' 'F 许可证' 'LICENSE' 0 '缺少 LICENSE'
    $licenseOk = $false
}
foreach ($pkg in @('backend/composer.json','admin/package.json')) {
    if (-not (Test-Path -LiteralPath $pkg)) { continue }
    try {
        $j = Get-Content -LiteralPath $pkg -Raw | ConvertFrom-Json
        if ($j.license -and $j.license -notmatch '(?i)AGPL-3\.0') {
            Add-Finding 'BLOCK' 'F 许可证' $pkg 0 "声明为 $($j.license)"
            $licenseOk = $false
        }
    } catch { Add-Finding 'WARN' 'F 许可证' $pkg 0 '无法解析' }
}
if ($licenseOk) { Write-Host '  AGPL-3.0 一致' -ForegroundColor Green }

# ================= 汇总 =================
Write-Host ''
Write-Host ('=' * 64) -ForegroundColor DarkGray

$blocks = @($findings | Where-Object { $_.Level -eq 'BLOCK' })
$warns  = @($findings | Where-Object { $_.Level -eq 'WARN' })

foreach ($level in @('BLOCK','WARN')) {
    $set = @($findings | Where-Object { $_.Level -eq $level })
    if ($set.Count -eq 0) { continue }
    $color = if ($level -eq 'BLOCK') { 'Red' } else { 'Yellow' }
    $groups = @($set | Group-Object Group, File)
    Write-Host ''
    Write-Host ("[{0}] {1} 处，{2} 行" -f $level, $set.Count, $groups.Count) -ForegroundColor $color
    # 按文件聚合，同文件同类合并成一行
    foreach ($grp in $groups) {
        $items = $grp.Group
        $first = $items[0]
        $loc = if ($first.Line -gt 0) { "$($first.File):$($first.Line)" } else { $first.File }
        if ($items.Count -eq 1) {
            Write-Host ("  {0}  {1}" -f $loc, $first.Detail) -ForegroundColor Gray
        } else {
            Write-Host ("  {0}  {1}（共 {2} 处）" -f $loc, $first.Detail, $items.Count) -ForegroundColor Gray
        }
    }
}

Write-Host ''
Write-Host ('=' * 64) -ForegroundColor DarkGray

$fail = $blocks.Count -gt 0 -or ($Strict -and $warns.Count -gt 0)
if ($fail) {
    Write-Host ("未通过：阻断 {0} 项，提示 {1} 项" -f $blocks.Count, $warns.Count) -ForegroundColor Red
    exit 1
}
Write-Host ("通过：阻断 0 项，提示 {0} 项" -f $warns.Count) -ForegroundColor Green
exit 0
