<?php

declare(strict_types=1);

namespace App\Modules\Product\Services;

use App\Modules\Product\Models\Product;
use App\Modules\Product\Models\ProductCategory;
use Illuminate\Support\Facades\DB;

/**
 * 图案投放：一份 8 位索引 BMP + 若干元数据 → 一件可售数字商品。
 *
 * 一次调用做完五件事，少任何一件前台就不完整：
 *   1. 解析 BMP 头拿宽/高/位深/真实色数（不靠调用方自报）
 *   2. BMP 原件存到 storage/app/private/patterns/（下载用）
 *   3. 渲三张售卖图 xxx.jpg / xxx-t.jpg / xxx-tile.jpg
 *   4. 建商品（走 Eloquent，saved 钩子自动双写 posts / post_meta / terms）
 *   5. 写英文翻译到 content_translations（/en 站读这里）
 */
class PatternPublisher
{
    public const SOURCE = 'tllos-publish';

    /** 8 位索引 BMP 头解析：不依赖 GD，纯字节读取 */
    public static function parseBmp(string $path): array
    {
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            throw new \RuntimeException('无法读取上传文件');
        }
        $hdr = fread($fh, 54);
        $size = filesize($path);
        fclose($fh);

        if (strlen((string) $hdr) < 54 || substr((string) $hdr, 0, 2) !== 'BM') {
            throw new \RuntimeException('不是 BMP 文件（缺少 BM 文件头）');
        }

        $w = unpack('V', substr($hdr, 18, 4))[1];
        $h = unpack('V', substr($hdr, 22, 4))[1];
        $bits = unpack('v', substr($hdr, 28, 2))[1];
        $clrUsed = unpack('V', substr($hdr, 46, 4))[1];
        $dataOff = unpack('V', substr($hdr, 10, 4))[1];

        if ($w > 5000) {
            throw new \RuntimeException("花宽 {$w} 针超出上限 5000");
        }
        if ($bits !== 8) {
            throw new \RuntimeException("只接受 8 位索引 BMP，当前是 {$bits} 位。"
                . '提花的成圈/集圈/浮线靠调色板索引区分，自动量化会打乱色号，必须由创作端导出 8 位索引 BMP');
        }

        // 真实用到的色数：统计像素字节里出现过几种值（跳过每行 4 字节对齐填充）
        $raw = file_get_contents($path, false, null, $dataOff);
        $stride = (($w * $bits + 31) >> 5) << 2;
        $rows = min($h, 2000);
        $pix = '';
        for ($y = 0; $y < $rows; $y++) {
            $pix .= substr((string) $raw, $y * $stride, $w);
        }
        $colors = $pix === '' ? ($clrUsed ?: 256) : count(count_chars($pix, 1));

        return [
            'width' => (int) $w,
            'height' => (int) $h,
            'bits' => (int) $bits,
            'colors' => (int) $colors,
            'bytes' => (int) $size,
            'repeat_2976' => ($w > 0 && 2976 % $w === 0) ? (int) (2976 / $w) : 0,
        ];
    }

    /**
     * @param  array  $in  name / name_en / category_id / series / price / stock / status / subtitle / detail / force
     * @return array  投放结果，含 id、前台链接、specs
     */
    public function publish(string $tmpBmp, array $in, int $adminId = 0): array
    {
        // 注意：租户应用的 public 目录不是 core/public，而是 tenants/{slug}/public
        // storage_path() 已被 useStoragePath 指到 tenants/{slug}/storage，所以从它反推
        $tenantRoot = dirname(storage_path());
        $priv = storage_path('app/private/patterns');
        $pub = $tenantRoot . '/public/images/patterns/gallery';
        foreach ([$priv, $pub] as $d) {
            if (! is_dir($d)) {
                @mkdir($d, 0755, true);
            }
        }

        $specs = self::parseBmp($tmpBmp);

        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            throw new \RuntimeException('name 不能为空');
        }
        $categoryId = (int) ($in['category_id'] ?? 0);
        $cat = ProductCategory::find($categoryId);
        if (! $cat) {
            throw new \RuntimeException("category_id={$categoryId} 不存在，先用 GET /api/v1/admin/categories 取一个");
        }

        // 同名同尺寸去重，避免同一个花型被反复投放
        $dup = Product::where('name', $name)
            ->whereNull('deleted_at')
            ->where('source', self::SOURCE)
            ->first();
        if ($dup && empty($in['force'])) {
            throw new \RuntimeException("已存在同名图案 #{$dup->id}（{$name}）；确实要再投一件请带 force=1");
        }

        $series = trim((string) ($in['series'] ?? '')) ?: '原创';
        $price = number_format((float) ($in['price'] ?? 1), 2, '.', '');
        $stock = (int) ($in['stock'] ?? 9999);
        $status = isset($in['status']) ? (int) $in['status'] : 1;
        $w = $specs['width'];
        $h = $specs['height'];
        $colors = $specs['colors'];
        $kb = round($specs['bytes'] / 1024, 1);
        $repeat = $specs['repeat_2976'];

        $enName = trim((string) ($in['name_en'] ?? ''));
        $warnings = [];
        if ($enName === '') {
            $warnings[] = '未提供 name_en，已用占位英文名，建议补上以免 /en 站显示不自然';
        }

        // ---- 1. 先建商品拿 id（图名与下载文件名都按 id 定，稳定可预测）
        $product = new Product();
        $product->source = self::SOURCE;
        $product->merchant_id = 0;
        $product->brand_id = 0;
        $product->sales = 0;
        $product->views = 0;
        $product->favorites = 0;
        $product->is_sku = 0;
        $product->weight = 0;
        $product->is_free_shipping = 1;
        $product->shipping_fee = 0;
        $product->is_hot = 0;
        $product->is_recommend = 0;
        $product->is_new = 1;
        $product->on_sale_at = now();
        $product->fill([
            'category_id' => $categoryId,
            'name' => $name,
            'subtitle' => (string) ($in['subtitle'] ?? ($series . ' · ' . $w . '×' . $h . ' 针 · ' . $colors . ' 色 · 8 位 BMP')),
            'description' => (string) ($in['description'] ?? ($name . '，属「' . $series . '」系列。' . $w . '×' . $h
                . ' 针，' . $colors . ' 色的 8 位索引 BMP 原文件。TLLOS 原创设计，独立知识产权，面向全球销售，付款后即时下载。')),
            'price' => $price,
            'original_price' => $in['original_price'] ?? $price,
            'stock' => $stock,
            'unit' => '份',
            'is_virtual' => 1,
            'status' => $status,
        ]);
        $product->specs = $specs;
        $product->save();

        $id = (int) $product->id;
        $slug = 'p' . $id;
        $code = 'P' . sprintf('%05d', $id);

        // ---- 2. 存 BMP 原件（不转码、不重采样：色号必须原样）
        $dlName = 'custom_' . $code . '.bmp';
        $destBmp = $priv . '/' . $dlName;
        if (! @copy($tmpBmp, $destBmp)) {
            $product->forceDelete();

            throw new \RuntimeException('BMP 原件写入失败，请检查 storage/app/private/patterns 权限');
        }
        @chmod($destBmp, 0644);

        // ---- 3. 渲三张图
        $rendered = PatternImageRenderer::render($destBmp, $slug, $pub);
        if ($rendered === null) {
            $product->forceDelete();

            throw new \RuntimeException('BMP 无法解码成图片（GD 打不开），请确认是标准 8 位索引 BMP');
        }

        // ---- 4. 回填图片与下载文件
        $img = '/images/patterns/gallery/' . $slug . '.jpg';
        $product->fill([
            'cover_image' => $img,
            'main_image' => $img,
            'images' => [$img],
            'download_file' => $dlName,
            'detail' => (string) ($in['detail'] ?? $this->detailHtml($name, $series, $w, $h, $colors, $kb, $repeat)),
        ]);
        $product->save();

        // ---- 5. 英文翻译（/en 站读 content_translations）
        if ($enName === '') {
            $enName = 'Pattern ' . $code . ' · ' . $w . '×' . $h;
        }
        $enSub = $series . ' · ' . $w . '×' . $h . ' needles · ' . $colors . ' colours · 8-bit BMP';
        $enDesc = 'Original jacquard pattern from the ' . $series . ' series. ' . $w . '×' . $h
            . ' needles, ' . $colors . ' colours, 8-bit indexed BMP source file. An original TLLOS design with full IP ownership, sold worldwide with instant download.';
        $this->putT($id, 'name', $enName);
        $this->putT($id, 'subtitle', $enSub);
        $this->putT($id, 'description', $enDesc);
        $this->putT($id, 'detail', $this->detailHtmlEn($series, $w, $h, $colors, $kb, $repeat));

        // Product 上没有 name_en 的 fillable，直接赋属性
        $product->name_en = $enName;
        $product->save();

        // ---- 6. 分类词条名回写：syncTerms 读的是旧 categories 表，名字可能对不上
        $this->fixTerm($categoryId, (string) $cat->name);

        // ---- 7. 花型源文件元数据入库
        // CAD 侧 /api/v1/patterns/{id}/meta 与 preview.bmp 只读 pattern_files，
        // 这张表不写，买家点「导入 CAD」就永远取不到花型（历史漏写导致新上架商品全部失败）。
        $this->syncPatternFile($id, $destBmp);

        return [
            'id' => $id,
            'code' => $code,
            'name' => $name,
            'name_en' => $enName,
            'category_id' => $categoryId,
            'category' => (string) $cat->name,
            'price' => $price,
            'status' => $status,
            'specs' => $specs,
            'download_file' => $dlName,
            'cover_image' => $img,
            'images' => [
                'cover' => $img,
                'thumb' => '/images/patterns/gallery/' . $slug . '-t.jpg',
                'tile' => '/images/patterns/gallery/' . $slug . '-tile.jpg',
            ],
            'front' => 'https://shop.tllos.com/shop/pattern/' . $id,
            'warnings' => $warnings,
        ];
    }

    private function putT(int $id, string $field, string $value): void
    {
        DB::table('content_translations')->updateOrInsert(
            ['entity_type' => 'product', 'entity_id' => $id, 'locale' => 'en', 'field' => $field],
            ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    /**
     * 把 BMP 的物理事实写进 pattern_files：CAD 预览与元数据只认这张表。
     * 宽/高/位深/压缩/真实色数/调色板/字节数/sha256 全部现扫现算，不信任调用方自报。
     */
    private function syncPatternFile(int $productId, string $path): void
    {
        try {
            $raw = @file_get_contents($path);
            if ($raw === false || strlen($raw) < 54 || substr($raw, 0, 2) !== 'BM') {
                return;
            }
            $dataOff = unpack('V', substr($raw, 10, 4))[1];
            $hs      = unpack('V', substr($raw, 14, 4))[1];
            $w       = unpack('l', substr($raw, 18, 4))[1];
            $hRaw    = unpack('l', substr($raw, 22, 4))[1];
            $bits    = unpack('v', substr($raw, 28, 2))[1];
            $comp    = unpack('V', substr($raw, 30, 4))[1];
            $clrUsed = unpack('V', substr($raw, 46, 4))[1];
            if ($w <= 0 || $hRaw === 0 || $bits !== 8 || $comp !== 0) {
                return;
            }
            $h = abs($hRaw);

            // 调色板：紧跟文件头（biSize 可能是 40/108/124，按它算起点才不会读错）
            $palStart = 14 + $hs;
            $palN = $clrUsed ?: 256;
            $pal = [];
            for ($i = 0; $i < $palN; $i++) {
                $o = $palStart + $i * 4;
                if ($o + 3 >= strlen($raw)) break;
                $pal[$i] = sprintf('#%02X%02X%02X', ord($raw[$o + 2]), ord($raw[$o + 1]), ord($raw[$o]));
            }

            // 真实用到哪些色号：BMP 每行按 4 字节对齐，必须按 stride 跨行
            $stride = (int) (((($w * 8 + 31) >> 5)) * 4);
            $rows = min($h, 2000);
            $used = [];
            for ($y = 0; $y < $rows; $y++) {
                $off = $dataOff + $y * $stride;
                if ($off + $w > strlen($raw)) break;
                for ($x = 0; $x < $w; $x++) {
                    $used[ord($raw[$off + $x])] = true;
                }
            }
            ksort($used);
            $map = [];
            foreach (array_keys($used) as $idx) {
                if (isset($pal[$idx])) {
                    $map[(string) $idx] = $pal[$idx];
                }
            }

            DB::table('pattern_files')->updateOrInsert(
                ['product_id' => $productId],
                [
                    'file_name'    => basename($path),
                    'width'        => $w,
                    'height'       => $h,
                    'bpp'          => $bits,
                    'compression'  => $comp,
                    'colors_used'  => count($used) ?: 1,
                    'palette_json' => json_encode($map, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT),
                    'bytes'        => strlen($raw),
                    'sha256'       => hash('sha256', $raw),
                    'cad_ready'    => 1,
                    'scanned_at'   => now(),
                ]
            );
        } catch (\Throwable $e) {
            // 元数据写失败不该让商品上架失败，但会留下痕迹方便排查
            @error_log('[pattern_files] product ' . $productId . ' sync failed: ' . $e->getMessage());
        }
    }

    private function fixTerm(int $categoryId, string $name): void
    {
        try {
            $slug = 'cat-' . $categoryId;
            $row = DB::table('terms')->where('taxonomy', 'product_cat')->where('slug', $slug)->first();
            if ($row) {
                DB::table('terms')->where('id', $row->id)->update(['name' => $name, 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            // 词条修正失败不影响商品本身
        }
    }

    private function detailHtml(string $name, string $series, int $w, int $h, int $colors, float $kb, int $repeat): string
    {
        $repeatZh = $repeat > 0
            ? '花宽 ' . $w . ' 针，2976 针机台可整圈平铺 ' . $repeat . ' 次，接缝落在花型边界'
            : '花宽 ' . $w . ' 针，与 2976 针不成整数倍，上机请按机台针数缩放或重新排花';

        return '<p><strong>' . $name . '</strong></p>'
            . '<p>属「' . $series . '」系列的原创提花纹样。</p>'
            . '<ul>'
            . '<li>花型尺寸：' . $w . ' × ' . $h . ' 针</li>'
            . '<li>色数：' . $colors . ' 色（8 位索引 BMP）</li>'
            . '<li>文件：BMP 原文件，' . $kb . ' KB</li>'
            . '<li>所属系列：' . $series . '</li>'
            . '<li>整圈参考：' . $repeatZh . '</li>'
            . '</ul>'
            . '<p><strong>授权与交付</strong></p>'
            . '<ul>'
            . '<li>标准商业授权：可用于自有产品的设计、打样与批量生产，可自由改色与重排</li>'
            . '<li>不得转售、再分发原文件，或作为素材库提供给第三方</li>'
            . '<li>独家买断：可联系我们签订买断协议，购得后该纹样从本库下架</li>'
            . '<li>交付：付款后在「我的图案」或订单详情页即时下载 BMP 原文件</li>'
            . '</ul>';
    }

    private function detailHtmlEn(string $series, int $w, int $h, int $colors, float $kb, int $repeat): string
    {
        $repeatEn = $repeat > 0
            ? 'Width ' . $w . ' needles divides 2976 evenly (' . $repeat . ' repeats), seam falls on the pattern edge'
            : 'Width ' . $w . ' needles is not a divisor of 2976 — scale or re-arrange to your machine width';

        return '<p><strong>' . $series . ' series</strong></p>'
            . '<ul>'
            . '<li>Pattern size: ' . $w . ' × ' . $h . ' needles</li>'
            . '<li>Colours: ' . $colors . ' (8-bit indexed BMP)</li>'
            . '<li>File: BMP source, ' . $kb . ' KB</li>'
            . '<li>Series: ' . $series . '</li>'
            . '<li>Machine fit: ' . $repeatEn . '</li>'
            . '</ul>'
            . '<p><strong>Licence &amp; delivery</strong></p>'
            . '<ul>'
            . '<li>Standard commercial licence: use in your own products for design, sampling and production; recolour and re-arrange freely</li>'
            . '<li>Resale, redistribution of the source file, or offering it as a stock library is not permitted</li>'
            . '<li>Exclusive buyout: contact us for a buyout agreement, after which the pattern leaves this library</li>'
            . '<li>Delivery: instant BMP download from My Patterns or the order page after payment</li>'
            . '</ul>';
    }
}
