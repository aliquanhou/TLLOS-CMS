# 生成分享卡片图 backend/public/og-default.jpg（1200×630）
# 用途：首页与无单独封面的页面分享到微信/QQ/社交平台时的预览图。
# 之前 og:image 指向 /favicon.png，该文件根本不存在（404），分享出去是一块空白。
Add-Type -AssemblyName System.Drawing

$root    = Split-Path -Parent $PSScriptRoot
$outFile = Join-Path $root "backend\public\og-default.jpg"
$pattern = Join-Path $root "_tmp\p1494.jpg"

$W = 1200; $H = 630
$bmp = New-Object System.Drawing.Bitmap($W, $H)
$g = [System.Drawing.Graphics]::FromImage($bmp)
$g.SmoothingMode     = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
$g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
$g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::ClearTypeGridFit

$bg = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(14, 14, 14))
$g.FillRectangle($bg, 0, 0, $W, $H)

$accent = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(29, 185, 84))
$g.FillRectangle($accent, 72, 150, 6, 330)

$white = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(245, 245, 245))
$grey  = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(180, 180, 180))
$dim   = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(128, 128, 128))

$f1 = New-Object System.Drawing.Font("Microsoft YaHei", 60, [System.Drawing.FontStyle]::Bold)
$f2 = New-Object System.Drawing.Font("Microsoft YaHei", 26, [System.Drawing.FontStyle]::Regular)
$f3 = New-Object System.Drawing.Font("Microsoft YaHei", 19, [System.Drawing.FontStyle]::Regular)

$g.DrawString("TLLOS 花型库", $f1, $white, 100, 152)
$g.DrawString("针织提花 BMP 图案原文件库", $f2, $grey, 106, 268)
$g.DrawString("1 像素 = 1 针 · 付款即下载原文件", $f3, $dim, 108, 336)
$g.DrawString("可直接导入 CAD 分解 · 654 款在售", $f3, $dim, 108, 376)
$g.DrawString("shop.tllos.com", $f3, $accent, 108, 440)

if (Test-Path $pattern) {
    $img = [System.Drawing.Image]::FromFile($pattern)
    $side = 400
    $x = 730; $y = 115

    $border = New-Object System.Drawing.SolidBrush([System.Drawing.Color]::FromArgb(38, 38, 38))
    $g.FillRectangle($border, $x - 6, $y - 6, $side + 12, $side + 12)

    $dest = New-Object System.Drawing.Rectangle($x, $y, $side, $side)
    $g.DrawImage($img, $dest)
    $img.Dispose()
} else {
    Write-Host "提示：$pattern 不存在，仅生成文字版 OG 图"
}

$codec = [System.Drawing.Imaging.ImageCodecInfo]::GetImageEncoders() | Where-Object { $_.MimeType -eq 'image/jpeg' }
$params = New-Object System.Drawing.Imaging.EncoderParameters(1)
$params.Param[0] = New-Object System.Drawing.Imaging.EncoderParameter([System.Drawing.Imaging.Encoder]::Quality, [long]88)
$bmp.Save($outFile, $codec, $params)

$g.Dispose(); $bmp.Dispose()
"已生成 $outFile （$((Get-Item $outFile).Length) 字节）"
