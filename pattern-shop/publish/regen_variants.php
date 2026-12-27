<?php
/**
 * 补齐前端约定的两种派生图：
 *   {slug}-t.jpg    列表缩略（长边 360，带角标）
 *   {slug}-tile.jpg 严格周期图（整数倍，无任何文字，可 CSS repeat 无缝）
 */
$TENANT = '/var/www/tllos/_saas/tenants/shop';
$PRIV   = $TENANT . '/storage/app/private/patterns';
$PUB    = $TENANT . '/public/images/patterns/tllos-v1';
$FONTB  = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

$MAP = [
  'S001_octagram-field.bmp'  => ['s001-octagram-field', 'S001'],
  'S002_diamond-lattice.bmp' => ['s002-diamond-lattice', 'S002'],
  'S003_dot-wave.bmp'        => ['s003-dot-wave', 'S003'],
  'S004_fine-twill.bmp'      => ['s004-fine-twill', 'S004'],
  'S005_houndstooth.bmp'     => ['s005-houndstooth', 'S005'],
  'S006_violet-lattice.bmp'  => ['s006-violet-lattice', 'S006'],
];

foreach ($MAP as $file => [$slug, $code]) {
  $src = @imagecreatefrombmp("{$PRIV}/{$file}");
  if (!$src) { echo "读取失败 {$file}\n"; continue; }
  $w = imagesx($src); $h = imagesy($src);

  /* --- tile：整数倍放大，无文字，周期不变 --- */
  $k = max(2, (int) floor(900 / max($w, $h)));
  $TW = $w * $k; $TH = $h * $k;
  $tile = imagecreatetruecolor($TW, $TH);
  imagecopyresized($tile, $src, 0, 0, 0, 0, $TW, $TH, $w, $h);
  imagejpeg($tile, "{$PUB}/{$slug}-tile.jpg", 92);
  imagedestroy($tile);

  /* --- t：长边 360 的缩略 --- */
  $s = 360 / max($w, $h);
  $tw = max(1, (int) round($w * $s)); $th = max(1, (int) round($h * $s));
  $th2 = imagecreatetruecolor($tw, $th);
  imagecopyresampled($th2, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
  $white = imagecolorallocate($th2, 255, 255, 255);
  $dark  = imagecolorallocate($th2, 0, 0, 0);
  imagettftext($th2, 7, 0, $tw - 74, $th - 8, $dark,  $FONTB, "TLLOS · {$code}");
  imagettftext($th2, 7, 0, $tw - 75, $th - 9, $white, $FONTB, "TLLOS · {$code}");
  imagejpeg($th2, "{$PUB}/{$slug}-t.jpg", 90);
  imagedestroy($th2);
  imagedestroy($src);
  echo "{$slug}: tile {$TW}x{$TH}, thumb {$tw}x{$th}\n";
}
exec('chown -R www-data:www-data ' . escapeshellarg($PUB));
echo "done\n";
