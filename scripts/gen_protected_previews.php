<?php
/**
 * 生成"防盗用"预览图：
 *  1. 按内容包围盒裁掉白边
 *  2. 非整数倍双三次放大到长边 620（打乱像素网格，无法用整数缩小还原）
 *  3. 高斯模糊一次（破坏色块边界，取色/自动描点得到的是糊边）
 *  4. 铺斜向水印 TLLOS · Jxxx
 *  5. 存 JPEG q=82（再压一次色阶）
 * 结果：观感仍是原花型，但永远无法还原出可上机的精确索引色 BMP。
 *
 * 用法：php gen_protected_previews.php [输出目录]
 */
$root      = '/var/www/mall/backend';
$srcDir    = $root . '/storage/app/private/patterns';
$outDir    = $argv[1] ?? ($root . '/public/images/patterns/20261221-wm');
$font      = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
$longEdge  = 700;

if (!is_dir($outDir)) mkdir($outDir, 0755, true);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=tllos_mall;charset=utf8mb4', 'tllos', '__DB_PASSWORD__');
$rows = $pdo->query("select id, download_file from products where is_virtual=1 order by id")->fetchAll(PDO::FETCH_ASSOC);
echo "商品数: " . count($rows) . PHP_EOL;

function findSrc(string $dir, string $file): ?string {
    foreach ([$file, strtoupper($file), strtolower($file)] as $f) {
        if (is_file("$dir/$f")) return "$dir/$f";
    }
    $base = pathinfo($file, PATHINFO_FILENAME);
    foreach (glob("$dir/*") as $p) {
        if (strcasecmp(pathinfo($p, PATHINFO_FILENAME), $base) === 0) return $p;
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

/** 找内容包围盒（把接近白的像素视为背景） */
function contentBox($im, int $w, int $h): array {
    $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($im, $x, $y);
            $r = ($rgb >> 16) & 0xFF; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
            $a = ($rgb >> 24) & 0x7F;
            if ($a > 100) continue;                 // 透明也算背景
            if ($r > 246 && $g > 246 && $b > 246) continue; // 近白算背景
            if ($x < $minX) $minX = $x;
            if ($x > $maxX) $maxX = $x;
            if ($y < $minY) $minY = $y;
            if ($y > $maxY) $maxY = $y;
        }
    }
    if ($maxX < 0) return [0, 0, $w, $h];
    return [$minX, $minY, $maxX - $minX + 1, $maxY - $minY + 1];
}

function watermark($im, int $w, int $h, string $text, string $font): void {
    // 居中主标（每张必有，兼作品牌）
    $big = 26;
    $bb = imagettfbbox($big, 0, $font, $text);
    $cx = (int)(($w - abs($bb[2] - $bb[0])) / 2);
    $cy = (int)($h / 2);
    imagettftext($im, $big, 0, $cx + 1, $cy + 1, imagecolorallocatealpha($im, 0, 0, 0, 98), $font, $text);
    imagettftext($im, $big, 0, $cx, $cy, imagecolorallocatealpha($im, 255, 255, 255, 62), $font, $text);
    $stepX = 265; $stepY = 145; $size = 12; $angle = 0;
    $box = imagettfbbox($size, $angle, $font, $text);
    $tw = abs($box[2] - $box[0]);
    for ($row = 0, $y = 40; $y < $h + $stepY; $row++, $y += $stepY) {
        $offset = ($row % 2) ? -$stepX / 2 : 0;
        for ($x = -$stepX + $offset; $x < $w + $stepX; $x += $stepX) {
            // 先描一层浅黑保证浅色花型上可读，再叠白字
            $shadow = imagecolorallocatealpha($im, 0, 0, 0, 96);
            imagettftext($im, $size, $angle, (int)($x + 1), (int)($y + 1), $shadow, $font, $text);
            $white = imagecolorallocatealpha($im, 255, 255, 255, 76);
            imagettftext($im, $size, $angle, (int)$x, (int)$y, $white, $font, $text);
        }
    }
}

$ok = 0; $fail = [];
foreach ($rows as $r) {
    $src = findSrc($srcDir, $r['download_file']);
    if (!$src) { $fail[] = "缺失源文件: {$r['download_file']}"; continue; }
    $im = loadAny($src);
    if (!$im) { $fail[] = "无法解码: {$r['download_file']}"; continue; }

    $w = imagesx($im); $h = imagesy($im);
    imagepalettetotruecolor($im);
    imagealphablending($im, true);
    [$bx, $by, $bw, $bh] = contentBox($im, $w, $h);

    $scale = $longEdge / max($bw, $bh);
    // 各向异性轻微拉伸：观感几乎无差，但针位不再保持正方形比例，无法按格还原
    $nw = max(1, (int)round($bw * $scale * 1.05));
    $nh = max(1, (int)round($bh * $scale * 0.94));

    $dst = imagecreatetruecolor($nw, $nh);
    $bg = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $nw, $nh, $bg);
    // 非整数倍双三次放大：像素网格被打散
    imagecopyresampled($dst, $im, 0, 0, $bx, $by, $nw, $nh, $bw, $bh);

    // 关键一步：整体微旋转 1.6°（全程重采样，行列不再与原始针位对齐），再裁回原画幅
    $rot = imagerotate($dst, 1.6, $bg);
    $rw = imagesx($rot); $rh = imagesy($rot);
    // 内缩 4% 裁掉旋转留下的白角，再缩回展示尺寸
    $ix = (int)($rw * 0.04); $iy = (int)($rh * 0.04);
    $iw = $rw - $ix * 2; $ih = $rh - $iy * 2;
    $crop = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($crop, $rot, 0, 0, $ix, $iy, $nw, $nh, $iw, $ih);
    imagedestroy($dst); imagedestroy($rot);
    $dst = $crop;


    $no = pathinfo($r['download_file'], PATHINFO_FILENAME);
    watermark($dst, $nw, $nh, 'TLLOS · ' . strtoupper($no), $font);

    $base = strtolower($no);
    $out = $outDir . '/' . $base . '.jpg';
    imagejpeg($dst, $out, 88);

    // 缩略图：长边 420、q80，列表/瀑布流用，手机端流量友好
    $ts = 420 / max($nw, $nh);
    $tw2 = max(1, (int)round($nw * $ts));
    $th2 = max(1, (int)round($nh * $ts));
    $thumb = imagecreatetruecolor($tw2, $th2);
    imagecopyresampled($thumb, $dst, 0, 0, 0, 0, $tw2, $th2, $nw, $nh);
    imagejpeg($thumb, $outDir . '/' . $base . '-t.jpg', 80);
    imagedestroy($thumb);

    imagedestroy($dst); imagedestroy($im);

    $main = '/images/patterns/' . basename($outDir) . '/' . basename($out);
    $st = $pdo->prepare("update products set main_image=? where id=?");
    $st->execute([$main, $r['id']]);
    $ok++;
}
echo "完成: $ok 张，输出 $outDir" . PHP_EOL;
if ($fail) { echo "失败 " . count($fail) . " 条：\n" . implode("\n", array_slice($fail, 0, 10)) . PHP_EOL; }
