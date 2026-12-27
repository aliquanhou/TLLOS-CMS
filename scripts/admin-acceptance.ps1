<#
后台（/api/v1/admin）闭环验收脚本
- 用真实管理员 token 走「建-查-改-删」闭环
- 只对自己新建的测试商品做写操作；真实订单/用户只读
- 每一步记录 HTTP 码、业务码、判定
用法：pwsh -File scripts\admin-acceptance.ps1 [-Base https://shop.tllos.com]
#>
param(
  [string]$Base = 'https://shop.tllos.com',
  [string]$AdminUser = 'admin',
  [string]$AdminPass = $(throw '请用 -AdminPass 传入管理员密码')
)

$ErrorActionPreference = 'Stop'
$api = "$Base/api/v1"
$results = New-Object System.Collections.ArrayList

function Invoke-Api {
  param([string]$Method, [string]$Path, $Body, [string]$Token)
  $uri = if ($Path -like 'http*') { $Path } else { "$api$Path" }
  $headers = @{ 'Accept' = 'application/json' }
  if ($Token) { $headers['Authorization'] = "Bearer $Token" }
  $p = @{ Method = $Method; Uri = $uri; Headers = $headers; TimeoutSec = 40; SkipHttpErrorCheck = $true }
  if ($null -ne $Body) {
    $json = if ($Body -is [string]) { $Body } else { $Body | ConvertTo-Json -Depth 8 -Compress }
    $p['Body'] = [System.Text.Encoding]::UTF8.GetBytes($json)
    $p['ContentType'] = 'application/json; charset=utf-8'
  }
  $resp = Invoke-WebRequest @p
  $http = [int]$resp.StatusCode
  $obj = $null
  try { $obj = $resp.Content | ConvertFrom-Json } catch { }
  return [pscustomobject]@{
    http = $http
    code = if ($obj) { $obj.code } else { $null }
    data = if ($obj) { $obj.data } else { $resp.Content }
    msg  = if ($obj) { $obj.message } else { '' }
    raw  = $resp.Content
  }
}

function Add-Step {
  param([string]$Step, [string]$Expect, $R, [bool]$Ok, [string]$Note = '')
  [void]$results.Add([pscustomobject]@{
    Step = $Step; Expect = $Expect; Http = $R.http; Code = $R.code
    Result = if ($Ok) { 'PASS' } else { 'FAIL' }; Note = $Note
  })
  Write-Host ("[{0}] {1} -> http={2} code={3} {4}" -f ($(if ($Ok) { 'PASS' } else { 'FAIL' })), $Step, $R.http, $R.code, $Note)
}

Write-Host "=== 1. 管理员登录 ==="
$login = Invoke-Api POST '/admin/login' @{ username = $AdminUser; password = $AdminPass } $null
$token = $login.data.token
Add-Step 'POST /admin/login' '200 + token' $login ([bool]$token) ("token 长度 " + ($token -replace '.*\|', '').Length)

Write-Host "`n=== 2. 无 token 必须被拒 ==="
$noauth = Invoke-Api GET '/admin/products?limit=1' $null $null
Add-Step 'GET /admin/products 无 token' '401' $noauth ($noauth.http -eq 401)

Write-Host "`n=== 3. 商品闭环：建 ==="
$skuName = "验收测试_请删除_" + (Get-Date -Format 'HHmmss')
$createBody = @{
  name        = $skuName
  category_id = 99
  price       = 0.02
  main_image  = '/images/placeholder.png'
  stock       = 5
  status      = 1
  description = 'API 闭环验收临时数据'
}
$created = Invoke-Api POST '/admin/products' $createBody $token
$pid2 = $created.data.id
Add-Step 'POST /admin/products' '200 + id' $created ([bool]$pid2) ("新商品 id=" + $pid2)

Write-Host "`n=== 4. 查：详情 / 列表命中 ==="
$detail = Invoke-Api GET "/admin/products/$pid2" $null $token
Add-Step "GET /admin/products/$pid2" '200 + 同名' $detail ($detail.data.name -eq $skuName) ("name=" + $detail.data.name)
$search = Invoke-Api GET ("/admin/products?keyword=" + [uri]::EscapeDataString($skuName)) $null $token
Add-Step 'GET /admin/products?keyword=' '命中 1 条' $search ($search.data.total -eq 1) ("total=" + $search.data.total)

Write-Host "`n=== 5. 改：改价+改状态 ==="
$upd = Invoke-Api PUT "/admin/products/$pid2" @{ price = 0.07; stock = 9; status = 0 } $token
Add-Step "PUT /admin/products/$pid2" '200' $upd ($upd.data.price -eq 0.07 -and [int]$upd.data.status -eq 0) ("price=" + $upd.data.price + " status=" + $upd.data.status)

Write-Host "`n=== 6. 改：toggle-status 翻转 ==="
$tg = Invoke-Api POST "/admin/products/$pid2/toggle-status" @{} $token
Add-Step "POST /admin/products/$pid2/toggle-status" 'status 翻回 1' $tg ([int]$tg.data.status -eq 1) ("status=" + $tg.data.status)

Write-Host "`n=== 7. 删：删除后详情应 404 ==="
$del = Invoke-Api DELETE "/admin/products/$pid2" $null $token
Add-Step "DELETE /admin/products/$pid2" '200' $del ($del.code -eq 200)
$after = Invoke-Api GET "/admin/products/$pid2" $null $token
Add-Step "GET 已删商品" '404' $after ($after.http -eq 404 -or $after.code -eq 404) ("code=" + $after.code)

Write-Host "`n=== 8. 订单：列表与详情（只读）==="
$orders = Invoke-Api GET '/admin/orders?limit=5' $null $token
Add-Step 'GET /admin/orders' '200 + 有 total' $orders ($null -ne $orders.data.total) ("total=" + $orders.data.total)
$firstId = $orders.data.list[0].id
$od = Invoke-Api GET "/admin/orders/$firstId" $null $token
Add-Step "GET /admin/orders/$firstId" '200' $od ([bool]$od.data.order_no) ("order_no=" + $od.data.order_no)
$od404 = Invoke-Api GET '/admin/orders/99999999' $null $token
Add-Step 'GET /admin/orders/99999999' '404' $od404 ($od404.http -eq 404 -or $od404.code -eq 404)

Write-Host "`n=== 9. 仪表盘四接口 ==="
foreach ($ep in @('order-trend', 'product-ranking', 'recent-orders', 'user-activity')) {
  $r = Invoke-Api GET "/admin/dashboard/$ep" $null $token
  Add-Step "GET /admin/dashboard/$ep" '200' $r ($r.http -eq 200 -and $r.code -eq 200)
}

Write-Host "`n=== 10. 用户/权限/配置（只读）==="
$ua = Invoke-Api GET '/admin/user-auth?limit=3' $null $token
Add-Step 'GET /admin/user-auth' '200' $ua ($ua.http -eq 200 -and $ua.code -eq 200) ("total=" + $ua.data.total)
$roles = Invoke-Api GET '/admin/roles' $null $token
Add-Step 'GET /admin/roles' '200' $roles ($roles.http -eq 200 -and $roles.code -eq 200)
$os = Invoke-Api GET '/admin/order-setting' $null $token
Add-Step 'GET /admin/order-setting' '200' $os ($os.http -eq 200 -and $os.code -eq 200)
$mc = Invoke-Api GET '/admin/mail-config' $null $token
Add-Step 'GET /admin/mail-config' '200' $mc ($mc.http -eq 200 -and $mc.code -eq 200)

Write-Host "`n=== 11. 在架商品计数（应等于前台 483）==="
$onsale = Invoke-Api GET '/admin/products?status=1&limit=1' $null $token
Add-Step 'GET /admin/products?status=1' 'total=483' $onsale ($onsale.data.total -eq 483) ("total=" + $onsale.data.total)

Write-Host "`n=== 汇总 ==="
$results | Format-Table -AutoSize | Out-String -Width 200 | Write-Host
$pass = ($results | Where-Object Result -eq 'PASS').Count
$fail = ($results | Where-Object Result -eq 'FAIL').Count
Write-Host ("总计 {0} 步：PASS {1} / FAIL {2}" -f $results.Count, $pass, $fail)
if ($fail -gt 0) { exit 1 } else { exit 0 }
