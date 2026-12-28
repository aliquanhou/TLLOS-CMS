<?php

namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 花型 CAD 预览与元数据。
 *
 * 1. 元数据只读 pattern_files（扫描期解析 BMP 头得出，不实时算）
 * 2. 预览件 = 原件像素零改动 + 右侧拼接 14 像素品牌条
 *    → CAD 里能看完整花型；但宽度=原宽+14，与交付件针数不同，不可直接上机
 * 3. 纯净原件仍走 PatternDownloadController 的付费校验链路
 */
class PatternPreviewController extends BaseController
{
    private const BAR_W = 14;

    public function meta($id)
    {
        $row = DB::table("pattern_files")->where("product_id", (int) $id)->first();
        if (!$row) {
            return response()->json(["code" => 404, "message" => "该商品无花型源文件"], 404);
        }
        $p = DB::table("products")->where("id", (int) $id)->first();
        $host = "https://shop.tllos.com";

        return response()->json([
            "code" => 200,
            "data" => [
                "product_id"    => (int) $row->product_id,
                "name"          => $p->name ?? null,
                "width"         => (int) $row->width,
                "height"        => (int) $row->height,
                "bpp"           => (int) $row->bpp,
                "compression"   => (int) $row->compression,
                "colors_used"   => (int) $row->colors_used,
                "palette"       => json_decode((string) $row->palette_json, true) ?: new \stdClass(),
                "bytes"         => (int) $row->bytes,
                "sha256"        => $row->sha256,
                "cad_ready"     => (bool) $row->cad_ready,
                "unit"          => "1 像素 = 1 针",
                "preview_bmp"   => $host . "/api/v1/patterns/" . (int) $id . "/preview.bmp",
                "preview_width" => (int) $row->width + self::BAR_W,
                "web_preview"   => $host . "/images/patterns/gallery/p" . (int) $id . ".jpg",
                "note"          => "预览件右侧含 " . self::BAR_W . " 像素品牌条，针数比交付件多 " . self::BAR_W . "；购买后可下载纯净原件",
            ],
        ], 200, ["Access-Control-Allow-Origin" => "*"]);
    }

    public function previewBmp(Request $request, $id)
    {
        $row = DB::table("pattern_files")->where("product_id", (int) $id)->first();
        if (!$row) {
            return response()->json(["code" => 404, "message" => "该商品无花型源文件"], 404);
        }
        $path = storage_path("app/private/patterns/" . basename($row->file_name));
        if (!is_file($path)) {
            return response()->json(["code" => 410, "message" => "源文件缺失"], 410);
        }

        $d = file_get_contents($path);
        if (strlen($d) < 54 || substr($d, 0, 2) !== "BM") {
            return response()->json(["code" => 415, "message" => "源文件格式不支持"], 415);
        }
        $offBits = unpack("V", substr($d, 10, 4))[1];
        $w       = unpack("V", substr($d, 18, 4))[1];
        $hRaw    = unpack("l", substr($d, 22, 4))[1];
        $bpp     = unpack("v", substr($d, 28, 2))[1];
        $comp    = unpack("V", substr($d, 30, 4))[1];
        if ($bpp !== 8 || $comp !== 0) {
            return response()->json(["code" => 415, "message" => "仅支持 8bit 未压缩 BMP"], 415);
        }
        $h   = abs($hRaw);
        $pal = substr($d, 54, 1024);
        $pix = substr($d, $offBits);

        $luma = [];
        for ($i = 0; $i < 256; $i++) {
            $b = ord($pal[$i * 4] ?? "\0");
            $g = ord($pal[$i * 4 + 1] ?? "\0");
            $r = ord($pal[$i * 4 + 2] ?? "\0");
            $luma[$i] = 0.299 * $r + 0.587 * $g + 0.114 * $b;
        }
        $lightIdx = array_search(max($luma), $luma, true);
        $darkIdx  = array_search(min($luma), $luma, true);

        $oldRowBytes = (int) (ceil($w / 4) * 4);
        $newW        = $w + self::BAR_W;
        $newRowBytes = (int) (ceil($newW / 4) * 4);
        $imgSize     = $newRowBytes * $h;

        $out = "";
        for ($y = 0; $y < $h; $y++) {
            $src = substr($pix, $y * $oldRowBytes, $w);
            if (strlen($src) < $w) {
                $src .= str_repeat("\0", $w - strlen($src));
            }
            $bar = "";
            for ($x = 0; $x < self::BAR_W; $x++) {
                if ($x < 2) {
                    $bar .= chr($darkIdx);
                } else {
                    $cell = (int) (((int) ((($x - 2) / 4)) + (int) ($y / 4)) % 2);
                    $bar .= chr($cell ? $lightIdx : $darkIdx);
                }
            }
            $row = $src . $bar;
            $pad = $newRowBytes - strlen($row);
            if ($pad > 0) {
                $row .= str_repeat("\0", $pad);
            }
            $out .= $row;
        }

        $offset   = 14 + 40 + 1024;
        $fileSize = $offset + $imgSize;
        $fh = "BM" . pack("V", $fileSize) . pack("v", 0) . pack("v", 0) . pack("V", $offset);
        $ih = pack("V", 40) . pack("V", $newW) . pack("l", $hRaw)
            . pack("v", 1) . pack("v", 8) . pack("V", 0) . pack("V", $imgSize)
            . pack("V", 2835) . pack("V", 2835) . pack("V", 256) . pack("V", 0);
        $bmp = $fh . $ih . $pal . $out;

        return response($bmp, 200, [
            "Content-Type"                => "image/bmp",
            "Content-Length"              => (string) strlen($bmp),
            "Content-Disposition"         => "inline; filename=\"preview_p" . (int) $id . ".bmp\"",
            "Cache-Control"               => "public, max-age=3600",
            "Access-Control-Allow-Origin" => "*",
            "X-Pattern-Width"             => (string) $newW,
            "X-Pattern-Height"            => (string) $h,
            "X-Original-Width"            => (string) $w,
        ]);
    }
}
