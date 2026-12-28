<?php
/**
 * 补齐缺失的花型派生图
 *   xxx.jpg      -> xxx-t.jpg    宽 360 等比缩放（列表/瀑布流用）
 *   xxx.jpg      -> xxx-tile.jpg 与原图同尺寸（详情页 CSS repeat 平铺用）
 * 已存在的一律跳过，不覆盖。
 */
$dir = '/var/www/tllos/_saas/tenants/shop/public/images/patterns/gallery';
$files = glob($dir . '/p*.jpg');
$madeT = 0; $madeTile = 0; $skip = 0; $fail = 0;

foreach ($files as $f) {
    if (str_ends_with($f, '-t.jpg') || str_ends_with($f, '-tile.jpg')) continue;
    $t    = preg_replace('/\.jpg$/', '-t.jpg', $f);
    $tile = preg_replace('/\.jpg$/', '-tile.jpg', $f);
    $needT = !file_exists($t);
    $needTile = !file_exists($tile);
    if (!$needT && !$needTile) { $skip++; continue; }

    $info = @getimagesize($f);
    if (!$info) { fwrite(STDERR, "无法读取: " . basename($f) . "\n"); $fail++; continue; }

    if ($needT) {
        $w = $info[0]; $h = $info[1];
        $tw = 360;
        $th = max(1, (int)round($h * $tw / $w));
        $src = @imagecreatefromjpeg($f);
        if (!$src) { fwrite(STDERR, "解码失败: " . basename($f) . "\n"); $fail++; continue; }
        $dst = imagecreatetruecolor($tw, $th);
        // 保留白底，避免透明区域变黑
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $tw, $th, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        if (imagejpeg($dst, $t, 86)) { $madeT++; chown($t, 'www-data'); chgrp($t, 'www-data'); }
        imagedestroy($src); imagedestroy($dst);
    }

    if ($needTile) {
        if (copy($f, $tile)) { $madeTile++; chown($tile, 'www-data'); chgrp($tile, 'www-data'); }
    }
}

echo "新建缩略图: $madeT\n";
echo "新建平铺图: $madeTile\n";
echo "已存在跳过: $skip\n";
echo "失败: $fail\n";
