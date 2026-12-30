#requires -Version 7.0
<#
  把商城 URL 主动推给 Bing / Yandex / Naver（IndexNow 协议）

  为什么需要这个：
    sitemap 是"贴张告示等蜘蛛自己找"，IndexNow 是"直接敲门告诉它哪几页变了"。
    上新花型后跑一次，Bing 几分钟内就知道有新页面，不用等 1~3 天自然发现。

  为什么请求要绕到服务器发：
    本机到 api.indexnow.org 的 TLS 被当前网络环境拦掉（curl 退出码 35），
    服务器到 www.bing.com 正常。所以请求体在本地生成，scp 上去，由服务器 curl 发。

  为什么用 www.bing.com/indexnow 而不是 api.indexnow.org：
    api.indexnow.org 对新建 key 有"验证未完成"的异步缓存，首次会回 403；
    Bing 自己的端点直接校验 key 文件，立即返回 200。Bing 覆盖足够，其余引擎走 sitemap。

  key 文件（别删）：
    https://shop.tllos.com/f5a406325b9146e4b6e9244da7c74ae2.txt
    删掉它 Bing 会拒收，以后换 key 要同时换这个文件和本脚本默认值。

  用法：
    .\scripts\push-indexnow.ps1                 # 全量：sitemap 里所有 URL 全推（约 1165 条）
    .\scripts\push-indexnow.ps1 -Ids 1545,1544  # 只推指定商品，中英各一条
    .\scripts\push-indexnow.ps1 -Urls 'https://shop.tllos.com/'   # 推任意 URL
    .\scripts\push-indexnow.ps1 -Ids 1545 -DryRun                 # 只看要推什么，不发
#>
param(
    [int[]]$Ids,
    [string[]]$Urls,
    [switch]$DryRun,
    [int]$Batch = 1000,
    [string]$Server = 'root@YOUR_SERVER_IP',
    [string]$SshKey = 'C:\Users\Administrator\.ssh\id_rsa',
    [string]$Site = 'https://shop.tllos.com',
    [string]$IndexNowKey = 'f5a406325b9146e4b6e9244da7c74ae2'
)

$ErrorActionPreference = 'Stop'
$hostName = ([uri]$Site).Host
$keyLocation = "$Site/$IndexNowKey.txt"
$stamp = Get-Date -Format 'HHmmss'

function Step($n, $msg) { Write-Host "[$n] $msg" -ForegroundColor Cyan }

# ---------- 1. 收集要推的 URL ----------
if ($Urls) {
    $list = @($Urls)
    Step '1/4' "使用命令行指定的 URL"
}
elseif ($Ids) {
    $list = foreach ($id in $Ids) {
        "$Site/shop/pattern/$id"
        "$Site/en/shop/pattern/$id"
    }
    Step '1/4' "按商品 ID 生成中英双链"
}
else {
    Step '1/4' '从 sitemap 拉全量 URL'
    $xmlText = & curl.exe -sk --resolve "$($hostName):443:YOUR_SERVER_IP" "$Site/sitemap.xml"
    if ($LASTEXITCODE -ne 0) { throw '拉取 sitemap 失败，检查网络代理是否劫持了域名解析' }
    $doc = [xml]$xmlText
    $list = @($doc.urlset.url | ForEach-Object { $_.loc })
}

$list = @($list | Where-Object { $_ } | Select-Object -Unique)
if ($list.Count -eq 0) { throw '没有可推送的 URL' }
Write-Host "待推送: $($list.Count) 条" -ForegroundColor Yellow

if ($DryRun) {
    $list | ForEach-Object { Write-Host "  $_" }
    Write-Host '（DryRun，未发送）' -ForegroundColor Yellow
    return
}

# ---------- 2. key 文件自检 ----------
Step '2/4' '校验 key 文件可访问'
$probe = & curl.exe -sk -o NUL -w '%{http_code}' --resolve "$($hostName):443:YOUR_SERVER_IP" "$keyLocation"
if ($probe -ne '200') { throw "key 文件不可访问（HTTP $probe）：$keyLocation" }
Write-Host "  $keyLocation -> 200" -ForegroundColor Green

# ---------- 3. 分批生成并上传请求体 ----------
$batches = [Math]::Ceiling($list.Count / $Batch)
$remoteFiles = @()
for ($i = 0; $i -lt $batches; $i++) {
    $chunk = $list[($i * $Batch)..([Math]::Min(($i + 1) * $Batch - 1, $list.Count - 1))]
    $payload = [ordered]@{
        host        = $hostName
        key         = $IndexNowKey
        keyLocation = $keyLocation
        urlList     = @($chunk)
    } | ConvertTo-Json -Depth 3 -Compress

    $local = Join-Path $env:TEMP "indexnow-$stamp-$i.json"
    [System.IO.File]::WriteAllText($local, $payload, (New-Object System.Text.UTF8Encoding($false)))
    $remote = "/tmp/indexnow-$stamp-$i.json"
    & scp -q -i $SshKey $local "${Server}:$remote"
    if ($LASTEXITCODE -ne 0) { throw "上传第 $($i+1) 批失败" }
    $remoteFiles += $remote
    Write-Host "  第 $($i+1)/$($batches) 批：$($chunk.Count) 条 -> $remote" -ForegroundColor DarkGray
}

# ---------- 4. 逐批提交 ----------
Step '3/4' '提交到 Bing'
$ok = 0; $fail = 0
foreach ($rf in $remoteFiles) {
    $cmd = "curl -s -X POST https://www.bing.com/indexnow -H 'Content-Type: application/json; charset=utf-8' -A 'TLLOS-IndexNow/1.0' --data-binary @$rf -o /dev/null -w '%{http_code}' --max-time 90; rm -f $rf"
    $code = (& ssh -i $SshKey $Server $cmd).Trim()
    if ($code -eq '200' -or $code -eq '202') { $ok++; Write-Host "  $(Split-Path $rf -Leaf) -> HTTP $code OK" -ForegroundColor Green }
    else { $fail++; Write-Host "  $(Split-Path $rf -Leaf) -> HTTP $code 失败" -ForegroundColor Red }
}

# ---------- 汇总 ----------
Step '4/4' '完成'
Write-Host "成功 $ok 批 / 失败 $fail 批，共 $($list.Count) 条 URL" -ForegroundColor $(if ($fail -eq 0) { 'Green' } else { 'Red' })
Write-Host 'Bing 通常 6~48 小时内在「搜索性能」里体现，不必重复推同一条。'
if ($fail -gt 0) { exit 1 }
