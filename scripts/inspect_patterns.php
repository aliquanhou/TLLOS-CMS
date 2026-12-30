<?php
// 探查：图案 BMP 的尺寸、内容包围盒（去掉四周白边后的有效区域）
$dir = '/var/www/mall/backend/storage/app/private/patterns';
$files = array_values(array_filter(scandir($dir), fn($f) => preg_match('/\.(bmp|jpg|jpeg)$/i', $f)));
sort($files);
$sample = array_slice($files, 0, 8);
foreach ($sample as $f) {
    $p = "$dir/$f";
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $im = $ext === 'bmp' ? @imagecreatefrombmp($p) : @imagecreatefromjpeg($p);
    if (!$im) { echo "$f 读取失败\n"; continue; }
    $w = imagesx($im); $h = imagesy($im);
    $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    $step = 1;
    for ($y = 0; $y < $h; $y += $step) {
        for ($x = 0; $x < $w; $x += $step) {
            $c = imagecolorat($im, $x, $y);
            $r = ($c >> 16) & 0xFF; $g = ($c >> 8) & 0xFF; $b = $c & 0xFF;
            if ($r < 245 || $g < 245 || $b < 245) {
                if ($x < $minX) $minX = $x;
                if ($x > $maxX) $maxX = $x;
                if ($y < $minY) $minY = $y;
                if ($y > $maxY) $maxY = $y;
            }
        }
    }
    if ($maxX < 0) { echo "$f {$w}x{$h} 全白\n"; continue; }
    $bw = $maxX - $minX + 1; $bh = $maxY - $minY + 1;
    printf("%-12s %4dx%-4d 内容 %4dx%-4d 占比 %2d%% x %2d%%\n", $f, $w, $h, $bw, $bh, round($bw / $w * 100), round($bh / $h * 100));
    imagedestroy($im);
}
// 顺便看现已上架的预览图尺寸
echo "--- 现有预览图 ---\n";
$pd = '/var/www/mall/backend/public/images/patterns/20261221';
$pfs = array_values(array_filter(scandir($pd), fn($f) => preg_match('/\.jpg$/i', $f)));
sort($pfs);
foreach (array_slice($pfs, 0, 5) as $f) {
    $s = getimagesize("$pd/$f");
    printf("%-12s %4dx%-4d %.1f KB\n", $f, $s[0], $s[1], filesize("$pd/$f") / 1024);
}
echo "总数: " . count($files) . " 原图 / " . count($pfs) . " 预览\n";
