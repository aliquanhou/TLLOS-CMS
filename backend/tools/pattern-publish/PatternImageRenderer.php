<?php

declare(strict_types=1);

namespace App\Modules\Product\Services;

/**
 * 提花 BMP → 三套售卖图。
 *
 * 前端（pc/src/utils/pattern.js）会按文件名规则自己派生：
 *   xxx.jpg       列表/主图
 *   xxx-t.jpg     列表缩略（前端把 xxx.jpg 换成 xxx-t.jpg）
 *   xxx-tile.jpg  详情页 CSS repeat 平铺（前端把 xxx-t.jpg 换成 xxx-tile.jpg）
 * 少任何一张，前台就是空白图位。
 */
class PatternImageRenderer
{
    /**
     * @return array{W:int,H:int,TW:int,TH:int}|null
     */
    public static function render(string $bmpPath, string $slug, string $pubDir): ?array
    {
        $src = @imagecreatefrombmp($bmpPath);
        if (! $src) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $m = max($w, $h);
        if ($m < 1) {
            imagedestroy($src);

            return null;
        }

        // 主图：2×2 平铺，整数倍放大，长边约 960；2×2 后超 1000 则把单元缩到 500
        $u = (int) floor(960 / (2 * $m));
        if ($u < 1) {
            $u = 1;
        }
        $uw = $w * $u;
        $uh = $h * $u;
        if (max($uw, $uh) > 1000) {
            $sc = 500 / $m;
            $uw = max(1, (int) round($w * $sc));
            $uh = max(1, (int) round($h * $sc));
        }

        $unit = imagecreatetruecolor($uw, $uh);
        imagecopyresized($unit, $src, 0, 0, 0, 0, $uw, $uh, $w, $h);

        $W = $uw * 2;
        $H = $uh * 2;
        $big = imagecreatetruecolor($W, $H);
        for ($ty = 0; $ty < 2; $ty++) {
            for ($tx = 0; $tx < 2; $tx++) {
                imagecopy($big, $unit, $tx * $uw, $ty * $uh, 0, 0, $uw, $uh);
            }
        }
        // 封面不压文字：卡片外已有名称与编号
        imagejpeg($big, "{$pubDir}/{$slug}.jpg", 90);

        // 缩略：长边 360
        $s = 360 / max($W, $H);
        $tw = max(1, (int) round($W * $s));
        $th = max(1, (int) round($H * $s));
        $thumb = imagecreatetruecolor($tw, $th);
        imagecopyresampled($thumb, $big, 0, 0, 0, 0, $tw, $th, $W, $H);
        imagejpeg($thumb, "{$pubDir}/{$slug}-t.jpg", 86);

        imagedestroy($thumb);
        imagedestroy($big);
        imagedestroy($unit);

        // 周期图：单周期整数倍放大，无文字，保证 CSS repeat 无接缝
        $k = max(1, (int) floor(700 / $m));
        if ($m * $k > 1400) {
            $k = 1;
        }
        $TW = $w * $k;
        $TH = $h * $k;
        $tile = imagecreatetruecolor($TW, $TH);
        imagecopyresampled($tile, $src, 0, 0, 0, 0, $TW, $TH, $w, $h);
        imagejpeg($tile, "{$pubDir}/{$slug}-tile.jpg", 88);

        imagedestroy($tile);
        imagedestroy($src);

        return ['W' => $W, 'H' => $H, 'TW' => $TW, 'TH' => $TH];
    }
}
