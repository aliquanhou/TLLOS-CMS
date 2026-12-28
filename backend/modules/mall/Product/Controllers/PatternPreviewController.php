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
        $row = $this->ensurePatternFile((int) $id);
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

    /** 全目录：一次分页拿全花型清单（含元数据与预览地址） */
    public function catalog(Request $request)
    {
        $page = max(1, (int) $request->input("page", 1));
        $per  = min(100, max(1, (int) $request->input("per_page", 24)));
        $q    = trim((string) $request->input("q", ""));

        $base = DB::table("products as p")
            ->join("pattern_files as f", "f.product_id", "=", "p.id")
            ->where("p.status", 1)
            ->whereNull("p.deleted_at")
            ->where("f.cad_ready", 1);

        if ($q !== "") {
            $base->where(function ($w) use ($q) {
                $w->where("p.name", "like", "%" . $q . "%")
                  ->orWhere("p.name_en", "like", "%" . $q . "%");
            });
        }

        // 分类：含全部子分类
        $catId = (int) $request->input("category_id", 0);
        $cats  = DB::table("product_categories")->get(["id", "parent_id", "name", "name_en", "level"]);
        $byId  = [];
        $children = [];
        foreach ($cats as $c) {
            $byId[(int) $c->id] = $c;
            $children[(int) $c->parent_id][] = (int) $c->id;
        }
        $pathOf = function ($id) use ($byId) {
            $names = [];
            $guard = 0;
            while (isset($byId[$id]) && $guard++ < 6) {
                array_unshift($names, $byId[$id]->name);
                $id = (int) $byId[$id]->parent_id;
            }
            return implode(" / ", $names);
        };
        if ($catId > 0) {
            $ids = [$catId];
            $stack = [$catId];
            while ($stack) {
                $cur = array_pop($stack);
                foreach ($children[$cur] ?? [] as $ch) {
                    if (!in_array($ch, $ids, true)) { $ids[] = $ch; $stack[] = $ch; }
                }
            }
            $base->whereIn("p.category_id", $ids);
        }

        if ($request->filled("width_min"))  { $base->where("f.width", ">=", (int) $request->input("width_min")); }
        if ($request->filled("width_max"))  { $base->where("f.width", "<=", (int) $request->input("width_max")); }
        if ($request->filled("height_min")) { $base->where("f.height", ">=", (int) $request->input("height_min")); }
        if ($request->filled("height_max")) { $base->where("f.height", "<=", (int) $request->input("height_max")); }
        if ($request->filled("colors_max")) { $base->where("f.colors_used", "<=", (int) $request->input("colors_max")); }

        $total = (clone $base)->count();

        $sort = (string) $request->input("sort", "new");
        switch ($sort) {
            case "width_asc":  $base->orderBy("f.width", "asc"); break;
            case "width_desc": $base->orderBy("f.width", "desc"); break;
            case "colors":     $base->orderBy("f.colors_used", "asc")->orderBy("p.id", "desc"); break;
            default:           $base->orderByDesc("p.id");
        }

        $rows = $base->forPage($page, $per)->get([
            "p.id", "p.name", "p.name_en", "p.cover_image", "p.price", "p.category_id",
            "f.width", "f.height", "f.colors_used", "f.bytes", "f.sha256", "f.cad_ready",
        ]);

        $host = "https://shop.tllos.com";
        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                "id"          => (int) $r->id,
                "name"        => $r->name,
                "name_en"     => $r->name_en,
                "thumb"       => $r->cover_image ? $host . $r->cover_image : null,
                "price"       => $r->price,
                "width"       => (int) $r->width,
                "height"      => (int) $r->height,
                "colors"      => (int) $r->colors_used,
                "bytes"       => (int) $r->bytes,
                "sha256"      => $r->sha256,
                "cad_ready"   => (bool) $r->cad_ready,
                "category_id" => (int) $r->category_id,
                "category"    => $pathOf((int) $r->category_id),
                "preview_bmp" => $host . "/api/v1/patterns/" . (int) $r->id . "/preview.bmp",
                "meta_url"    => $host . "/api/v1/patterns/" . (int) $r->id . "/meta",
                "detail_url"  => $host . "/shop/pattern/" . (int) $r->id,
            ];
        }

        return response()->json([
            "code" => 200,
            "data" => [
                "total"    => $total,
                "page"     => $page,
                "per_page" => $per,
                "pages"    => (int) ceil($total / $per),
                "list"     => $list,
            ],
        ], 200, ["Access-Control-Allow-Origin" => "*"]);
    }

    public function previewBmp(Request $request, $id)
    {
        $row = $this->ensurePatternFile((int) $id);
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
            "Content-Disposition"         => "attachment; filename=\"TLLOS-pattern-" . (int) $id . "-" . $w . "x" . $h . ".bmp\"",
            "Cache-Control"               => "public, max-age=3600",
            "Access-Control-Allow-Origin" => "*",
            "Access-Control-Expose-Headers" => "X-Pattern-Width, X-Pattern-Height, X-Original-Width, Content-Disposition",
            "X-Pattern-Width"             => (string) $newW,
            "X-Pattern-Height"            => (string) $h,
            "X-Original-Width"            => (string) $w,
        ]);
    }

    /**
     * 取花型源文件记录；缺记录时现场补建（自愈）。
     *
     * 为什么需要这一层：上架入口不止 PatternPublisher 一个（后台导入、外部脚本直写库、
     * 历史批量导入），任何一条路漏写 pattern_files，买家点「导入 CAD」就永远 404。
     * 这里兜底：只要 products.download_file 指向的原件还在，就现场扫描入库再返回。
     */
    private function ensurePatternFile(int $id)
    {
        $row = DB::table("pattern_files")->where("product_id", $id)->first();
        if ($row) {
            return $row;
        }

        $dl = DB::table("products")->where("id", $id)->value("download_file");
        if (!$dl) {
            return null;
        }
        $name = basename((string) $dl);
        $path = storage_path("app/private/patterns/" . $name);
        if (!is_file($path)) {
            return null;
        }

        $meta = $this->scanBmp($path);
        if ($meta === null) {
            return null;
        }
        $meta["file_name"] = $name;
        $meta["scanned_at"] = now();

        try {
            DB::table("pattern_files")->updateOrInsert(["product_id" => $id], $meta);
        } catch (\Throwable $e) {
            // 写失败也把本次结果返回，至少这一单能预览；下次访问会重试写入
            return (object) array_merge(["product_id" => $id], $meta);
        }

        return DB::table("pattern_files")->where("product_id", $id)->first();
    }

    /** 现场解析 8 位索引 BMP 的物理事实（宽高/真实色数/调色板/sha256） */
    private function scanBmp(string $path): ?array
    {
        $d = @file_get_contents($path);
        if ($d === false || strlen($d) < 54 || substr($d, 0, 2) !== "BM") {
            return null;
        }
        $dataOff = unpack("V", substr($d, 10, 4))[1];
        $hs      = unpack("V", substr($d, 14, 4))[1];
        $w       = unpack("l", substr($d, 18, 4))[1];
        $hRaw    = unpack("l", substr($d, 22, 4))[1];
        $bpp     = unpack("v", substr($d, 28, 2))[1];
        $comp    = unpack("V", substr($d, 30, 4))[1];
        $clrUsed = unpack("V", substr($d, 46, 4))[1];
        if ($w <= 0 || $hRaw === 0 || $bpp !== 8 || $comp !== 0) {
            return null;
        }
        $h = abs($hRaw);

        $palStart = 14 + $hs;
        $palN = $clrUsed ?: 256;
        $pal = [];
        for ($i = 0; $i < $palN; $i++) {
            $o = $palStart + $i * 4;
            if ($o + 3 >= strlen($d)) break;
            $pal[$i] = sprintf("#%02X%02X%02X", ord($d[$o + 2]), ord($d[$o + 1]), ord($d[$o]));
        }

        $stride = (int) (((($w * 8 + 31) >> 5)) * 4);
        $used = [];
        for ($y = 0; $y < min($h, 2000); $y++) {
            $off = $dataOff + $y * $stride;
            if ($off + $w > strlen($d)) break;
            for ($x = 0; $x < $w; $x++) {
                $used[ord($d[$off + $x])] = true;
            }
        }
        ksort($used);
        $map = [];
        foreach (array_keys($used) as $idx) {
            if (isset($pal[$idx])) {
                $map[(string) $idx] = $pal[$idx];
            }
        }

        return [
            "width"        => $w,
            "height"       => $h,
            "bpp"          => $bpp,
            "compression"  => $comp,
            "colors_used"  => count($used) ?: 1,
            "palette_json" => json_encode($map, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT),
            "bytes"        => strlen($d),
            "sha256"       => hash("sha256", $d),
            "cad_ready"    => 1,
        ];
    }
}
