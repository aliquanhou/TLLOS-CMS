<?php
// 重新生成图案预览图：去掉白边、按整数倍最近邻放大，铺满画面（像素花型保持清晰边缘）
// 输出到 public/images/patterns/20261221-hd/jNNN.jpg
$src = '/var/www/mall/backend/storage/app/private/patterns';
$dst = '/var/www/mall/backend/public/images/patterns/20261221-hd';
if (!is_dir($dst)) { mkdir($dst, 0755, true); }

$files = array_values(array_filter(scandir($src), fn($f) => preg_match('/\.(bmp|jpg|jpeg)$/i', $f)));
sort($files);

$MAX_SIDE  = 800;    // 预览上限：卡片满宽约 400px，800 足够且可放大查看
$MAX_SCALE = 12;     // 最大放大倍数，避免过度糊
$ok = 0; $fail = []; $totalBytes = 0; $dims = [];

foreach ($files as $f) {
    $p = "$src/$f";
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $im = $ext === 'bmp' ? @imagecreatefrombmp($p) : @imagecreatefromjpeg($p);
    if (!$im) { $im = @imagecreatefromjpeg($p); }        // 扩展名骗人（J121 实为 JPEG）
    if (!$im) { $im = @imagecreatefrombmp($p); }
    if (!$im) { $fail[] = $f; continue; }
    $w = imagesx($im); $h = imagesy($im);

    // 内容包围盒（多数原图无白边，这里兜底去边）
    $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($im, $x, $y);
            if (((($c >> 16) & 0xFF) < 245) || ((($c >> 8) & 0xFF) < 245) || (($c & 0xFF) < 245)) {
                if ($x < $minX) $minX = $x;
                if ($x > $maxX) $maxX = $x;
                if ($y < $minY) $minY = $y;
                if ($y > $maxY) $maxY = $y;
            }
        }
    }
    if ($maxX < 0) { $minX = 0; $minY = 0; $maxX = $w - 1; $maxY = $h - 1; }
    $cw = $maxX - $minX + 1; $ch = $maxY - $minY + 1;

    $longSide = max($cw, $ch);
    $scale = intdiv($MAX_SIDE, max(1, $longSide));
    if ($scale < 1) { $scale = 1; }
    if ($scale > $MAX_SCALE) { $scale = $MAX_SCALE; }
    $nw = $cw * $scale; $nh = $ch * $scale;
    // 原图比上限还大时按比例缩小
    if ($nw > $MAX_SIDE || $nh > $MAX_SIDE) {
        $r = min($MAX_SIDE / $nw, $MAX_SIDE / $nh);
        $nw = max(1, (int)round($nw * $r));
        $nh = max(1, (int)round($nh * $r));
    }

    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresized($out, $im, 0, 0, $minX, $minY, $nw, $nh, $cw, $ch);

    $name = strtolower(pathinfo($f, PATHINFO_FILENAME)) . '.png';
    $target = "$dst/$name";
    imagepng($out, $target, 9);      // 花型是平色块，PNG 比 JPEG 更清晰且更小
    imagedestroy($out); imagedestroy($im);
    if (is_file($target)) { $ok++; $totalBytes += filesize($target); $dims[] = "$cw" . "x" . "$ch" . "->" . "$nw" . "x" . "$nh"; }
    else { $fail[] = $f; }
}

echo "生成 $ok 张，失败 " . count($fail) . "，" . round($totalBytes / 1048576, 1) . " MB\n";
echo "样例：" . implode('  ', array_slice($dims, 0, 6)) . "\n";
if ($fail) echo "失败：" . implode(',', array_slice($fail, 0, 10)) . "\n";

// 看现有 main_image 格式
$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
foreach ($pdo->query("select id, main_image from products where source='pattern-fd' order by id limit 3") as $r) {
    echo "id={$r['id']} main_image={$r['main_image']}\n";
}
