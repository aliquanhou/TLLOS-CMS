<#
.SYNOPSIS
  shop.tllos.com 接口台账 · 外部验收脚本（PowerShell 7+，纯 HTTP，不依赖浏览器）

.DESCRIPTION
  一次性完成：
    1) 取四种身份 token（admin / user / merchant / CEO二次密码）
    2) 台账全量同步 + 探活统计
    3) 闭环结果汇总 + 全量明细拉取（分页）
    4) 判定 fail=0 / untested=0，并导出明细 CSV

.EXAMPLE
  pwsh ./api-acceptance.ps1
  pwsh ./api-acceptance.ps1 -Base https://shop.tllos.com -AdminPwd '<你的管理员密码>'
#>
param(
  [string]$Base        = 'https://shop.tllos.com',
  [string]$Admin       = 'admin',
  [string]$AdminPwd    = $(throw '请用 -AdminPwd 传入管理员密码'),
  [string]$UserAccount = $(throw '请用 -UserAccount 传入会员账号'),
  [string]$UserPwd     = $(throw '请用 -UserPwd 传入会员密码'),
  [string]$Merchant    = 'merchant_1',
  [string]$MerchantPwd = $(throw '请用 -MerchantPwd 传入商户密码'),
  [string]$OutDir      = (Get-Location).Path
)

$ErrorActionPreference = 'Stop'
$Api = "$Base/api/v1"

function Get-ErrInfo($err) {
  # PS7 里响应体在 ErrorDetails.Message（HttpResponseMessage 可能在 catch 时已释放，不能读 Content）
  $code = 0
  $txt = $err.ErrorDetails.Message
  if (-not $txt) { $txt = $err.Exception.Message }
  $resp = $err.Exception.Response
  if ($null -eq $resp -and $err.Exception.InnerException) { $resp = $err.Exception.InnerException.Response }
  if ($resp) { try { $code = [int]$resp.StatusCode } catch { $code = 0 } }
  return @{ code = $code; text = $txt }
}

function Post-Json($url, $body, $token) {
  $h = @{ 'Content-Type' = 'application/json' }
  if ($token) { $h['Authorization'] = "Bearer $token" }
  try {
    return Invoke-RestMethod -Method Post -Uri $url -Headers $h -Body ($body | ConvertTo-Json -Depth 6 -Compress) -TimeoutSec 60
  } catch {
    $info = Get-ErrInfo $_
    if ($info.code -eq 429) {
      Write-Host "  [限流 429] 等 62 秒后重试一次：$url" -ForegroundColor Yellow
      Start-Sleep -Seconds 62
      try {
        return Invoke-RestMethod -Method Post -Uri $url -Headers $h -Body ($body | ConvertTo-Json -Depth 6 -Compress) -TimeoutSec 60
      } catch {
        $info = Get-ErrInfo $_
      }
    }
    throw "POST $url -> $($info.code): $($info.text)"
  }
}

function Get-Json($url, $token) {
  $h = @{}
  if ($token) { $h['Authorization'] = "Bearer $token" }
  try {
    return Invoke-RestMethod -Method Get -Uri $url -Headers $h -TimeoutSec 120
  } catch {
    $info = Get-ErrInfo $_
    throw "GET $url -> $($info.code): $($info.text)"
  }
}

Write-Host "`n=== 1/5 取 token ===" -ForegroundColor Cyan

$adminRes = Post-Json "$Api/admin/login" @{ username = $Admin; password = $AdminPwd }
$adminTok = $adminRes.data.token
Write-Host ("  admin      token 长度 {0}" -f $adminTok.Length)

$userRes = Post-Json "$Api/auth/login" @{ account = $UserAccount; password = $UserPwd }
$userTok = $userRes.data.token
Write-Host ("  user       token 长度 {0}" -f $userTok.Length)

$merchantRes = Post-Json "$Api/merchant/login" @{ username = $Merchant; password = $MerchantPwd }
$merchantTok = $merchantRes.data.token
Write-Host ("  merchant   token 长度 {0}" -f $merchantTok.Length)

$ceoRes = Post-Json "$Api/ceo/verify-password" @{ password = $AdminPwd }
$ceoTok = $ceoRes.data.token
Write-Host ("  ceo        token 长度 {0}（公开路由，不需要 Bearer；1 小时有效，仅 PUT /ceo/products/{{id}} 认 X-CEO-Token）" -f $ceoTok.Length)

Write-Host "`n=== 2/5 台账同步 ===" -ForegroundColor Cyan
$sync = Post-Json "$Api/admin/apihub/sync" @{} $adminTok
Write-Host ("  新增 {0} / 更新 {1} / 台账总数 {2}" -f $sync.data.added, $sync.data.updated, $sync.data.total)

Write-Host "`n=== 3/5 探活统计 ===" -ForegroundColor Cyan
$stats = Get-Json "$Api/admin/apihub/stats" $adminTok
$stats.data | Select-Object total, passed, failed, untested, skipped, need_data, blocked, reads, writes, coverage |
  Format-List

Write-Host "=== 4/5 闭环汇总 ===" -ForegroundColor Cyan
$sum = Get-Json "$Api/admin/apihub/loop-summary" $adminTok
$sum.data | Select-Object run_id, total, closed, partial, skipped, fail, closed_rate, ledger_total |
  Format-List
Write-Host "  按模块："
$sum.data.by_module | Format-Table module, total, closed, partial, skipped -AutoSize

Write-Host "=== 5/5 拉全量闭环明细 ===" -ForegroundColor Cyan
$all = @()
$page = 1
do {
  $r = Get-Json "$Api/admin/apihub/loop-results?run_id=$($sum.data.run_id)&limit=500&page=$page" $adminTok
  $list = $r.data.list
  if ($list) { $all += $list }
  $page++
} while ($list -and $list.Count -eq 500)

Write-Host ("  明细条数 {0}" -f $all.Count)
$all | Group-Object result | Select-Object Name, Count | Format-Table -AutoSize

$csv = Join-Path $OutDir ("api-loop-{0}.csv" -f $sum.data.run_id)
$all | Select-Object endpoint_id, module, method, uri, auth, is_write, result, code, note |
  Export-Csv -Path $csv -NoTypeInformation -Encoding UTF8
Write-Host ("  明细已导出：{0}" -f $csv)

Write-Host "`n========== 判定 ==========" -ForegroundColor Yellow
$failCount = [int]$sum.data.fail
$untested  = [int]$stats.data.untested
$failedT   = [int]$stats.data.failed
$total     = [int]$stats.data.total

$checks = @(
  @{ name = '探活失败数 = 0';          ok = ($failedT -eq 0);   val = $failedT },
  @{ name = '台账未测数 = 0';          ok = ($untested -eq 0);  val = $untested },
  @{ name = '闭环失败数 = 0';          ok = ($failCount -eq 0); val = $failCount },
  @{ name = '闭环明细覆盖 = 台账总数'; ok = ($all.Count -eq $total); val = "$($all.Count)/$total" },
  @{ name = '台账总数 >= 641';         ok = ($total -ge 641);   val = $total }
)
foreach ($c in $checks) {
  $mark = if ($c.ok) { 'PASS' } else { 'FAIL' }
  $color = if ($c.ok) { 'Green' } else { 'Red' }
  Write-Host ("  [{0}] {1} -> {2}" -f $mark, $c.name, $c.val) -ForegroundColor $color
}
$verdict = ($checks | Where-Object { -not $_.ok }).Count -eq 0
Write-Host ""
if ($verdict) { Write-Host '  总判定：验收通过' -ForegroundColor Green }
else          { Write-Host '  总判定：存在问题，见上 FAIL 项' -ForegroundColor Red }
exit ([int](-not $verdict))
