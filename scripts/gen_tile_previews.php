<?php
/**
 * 生成「可无缝平铺」的预览图 jNNN-tile.jpg
 *
 * 与防盗版预览的区别（这是刻意的）：
 *   - 用整幅原图，不裁白边：裁了就不再是一个完整周期，平铺会断
 *   - 等比缩放，不各向异性拉伸：拉伸后每格比例不一致
 *   - 不旋转：转了 1.6° 之后左右边缘像素对不上，平铺必出斜缝
 *   - 水印只打居中主标：斜向平铺水印会跨边界被切断
 *
 * 于是这张图可以 CSS background-repeat 铺满任意容器而不露缝。
 * 仍保留：长边 620 缩放（非原始像素）、居中品牌水印，不能直接还原成可上机 BMP。
 *
 * 用法：
 *   php gen_tile_previews.php J460        只做一款
 *   php gen_tile_previews.php all         全量 483 款
 */
$root     = '/var/www/mall/backend';
$srcDir   = $root . '/storage/app/private/patterns';
$outDir   = $root . '/public/images/patterns/20261221-wm';
$font     = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
$longEdge = 620;

if (!is_dir($outDir)) { fwrite(STDERR, "输出目录不存在: $outDir\n"); exit(1); }

$pdo  = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$rows = $pdo->query("select id, download_file from products where is_virtual=1 order by id")->fetchAll(PDO::FETCH_ASSOC);

$args = array_slice($argv, 1);
$only = null;
if ($args && strtolower($args[0]) !== 'all') {
    $only = array_map(fn($s) => strtoupper(trim($s)), $args);
}

function findSrc(string $dir, string $file): ?string {
    $base = strtoupper(pathinfo($file, PATHINFO_FILENAME));
    foreach (glob($dir . '/*') as $p) {
        if (strtoupper(pathinfo($p, PATHINFO_FILENAME)) === $base) return $p;
    }
    return null;
}

function loadAny(string $path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'bmp' && function_exists('imagecreatefrombmp')) {
        $im = @imagecreatefrombmp($path);
        if ($im) return $im;
    }
    $im = @imagecreatefromstring(file_get_contents($path));
    return $im ?: null;
}

$ok = 0; $fail = [];
foreach ($rows as $r) {
    $no = strtoupper(pathinfo($r['download_file'], PATHINFO_FILENAME));
    if ($only !== null && !in_array($no, $only, true)) continue;

    $src = findSrc($srcDir, $r['download_file']);
    if (!$src) { $fail[] = "缺失源文件 $no"; continue; }

    $im = loadAny($src);
    if (!$im) { $fail[] = "无法解码 $no"; continue; }

    $w = imagesx($im); $h = imagesy($im);
    imagepalettetotruecolor($im);

    // 等比：长边 620，宽高比严格保持 → 周期不变形
    $scale = $longEdge / max($w, $h);
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($h * $scale));

    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($im);

    // 只打居中主标：完整落在一格内，平铺后每格一个，不会跨边界被切
    $text = 'TLLOS · ' . $no;
    $size = max(11, (int)round(min($nw, $nh) * 0.055));
    $bb   = imagettfbbox($size, 0, $font, $text);
    $tw   = abs($bb[2] - $bb[0]);
    $th   = abs($bb[7] - $bb[1]);
    $x    = (int)(($nw - $tw) / 2);
    $y    = (int)(($nh + $th) / 2);

    imagettftext($dst, $size, 0, $x + 1, $y + 1, imagecolorallocatealpha($dst, 0, 0, 0, 104), $font, $text);
    imagettftext($dst, $size, 0, $x, $y, imagecolorallocatealpha($dst, 255, 255, 255, 74), $font, $text);

    $out = $outDir . '/' . strtolower($no) . '-tile.jpg';
    imagejpeg($dst, $out, 88);
    imagedestroy($dst);

    $ok++;
}
echo "生成 $ok 张 tile" . PHP_EOL;
if ($fail) echo "失败 " . count($fail) . "：" . implode(' / ', array_slice($fail, 0, 8)) . PHP_EOL;
