<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 社媒分享预览卡（OG card）
 *
 * 为什么需要它：商城前台是 Vue SPA，WhatsApp / Facebook / X / Telegram 的抓取器
 * 只读 HTML，不跑 JS。它们抓到 /shop/pattern/1930 时只会看到 index.html 里那套
 * 全局中文 og 标签，于是无论分享哪一件花型，卡片都是同一张「TLLOS 花型库」。
 *
 * 做法：分享用的都是 /s/{code} 短链，抓取命中就在这里直接吐一份带 og 标签的
 * HTML；图片按花型现场合成 1200×630 并缓存，抓取器拿到的是这件花型本身。
 *
 * 图片为什么只用花型不加文字：服务器没有中文字体，GD 画中文会出方块；
 * 标题、规格、价格交给 og:title / og:description，由平台自己排版。
 */
class ShareCardService
{
    /** OG 图片标准尺寸（Facebook / WhatsApp / X 通用大图） */
    public const W = 1200;
    public const H = 630;

    /** 人民币→美元换算，需与前端 pc 构建里的 __USD_RATE__ 保持一致 */
    public const USD_RATE = 7.2;

    /** 平铺单元宽度：小到看不出接缝，大到能看清花型结构 */
    private const TILE_W = 420;

    /**
     * 取商品（只取展示所需字段，不做模型依赖，短链是纯公开页）
     */
    public function product(int $id): ?array
    {
        $row = DB::table('products')
            ->where('id', $id)
            ->where('status', 1)
            ->first(['id', 'name', 'name_en', 'subtitle', 'price', 'specs', 'cover_image', 'updated_at']);

        return $row ? (array) $row : null;
    }

    /**
     * 组装卡片文案
     *
     * @param  array  $p     product 行
     * @param  string $lang  zh | en | ja（ja 暂用英文，字库同理不支持日文）
     */
    public function payload(array $p, string $lang): array
    {
        $zh   = $lang === 'zh';
        $spec = $this->specs($p['specs'] ?? null, $zh);

        $title = $zh
            ? (string) $p['name']
            : (($p['name_en'] ?? '') !== '' ? (string) $p['name_en'] : (string) $p['name']);

        $desc = $zh
            ? trim($spec . ' · 针织提花 BMP 原件，付款即下，可直接导入 CAD 分解')
            : trim($spec . ' · jacquard BMP master file — pay & download instantly, ready for CAD layer breakdown');

        return [
            'id'      => (int) $p['id'],
            'title'   => $title,
            'desc'    => $desc,
            'price'   => $this->price((float) $p['price'], $zh),
            'spec'    => $spec,
            'lang'    => $zh ? 'zh' : ($lang === 'ja' ? 'ja' : 'en'),
            'locale'  => $zh ? 'zh_CN' : ($lang === 'ja' ? 'ja_JP' : 'en_US'),
            'path'    => ($zh ? '' : '/' . $lang) . '/shop/pattern/' . (int) $p['id'],
            'updated' => (string) ($p['updated_at'] ?? ''),
            'updated_date' => substr((string) ($p['updated_at'] ?? ''), 0, 10),
            'cover'   => (string) ($p['cover_image'] ?? ''),
        ];
    }

    /** 规格串：195×195 · 5色 · 8bit BMP */
    private function specs($raw, bool $zh): string
    {
        $s = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : []);
        if (!is_array($s)) {
            return '';
        }
        $parts = [];
        if (!empty($s['width']) && !empty($s['height'])) {
            $parts[] = (int) $s['width'] . '×' . (int) $s['height'] . ($zh ? ' 针' : ' sts');
        }
        if (!empty($s['colors'])) {
            $parts[] = (int) $s['colors'] . ($zh ? ' 色' : ' colors');
        }
        if (!empty($s['bits'])) {
            $parts[] = (int) $s['bits'] . ($zh ? ' 位 BMP' : '-bit BMP');
        }

        return implode(' · ', $parts);
    }

    /** 价格：中文人民币，英文美元（按固定汇率换算，不做四舍五入到整档） */
    public function price(float $cny, bool $zh): string
    {
        if ($zh) {
            return '¥' . (fmod($cny, 1.0) === 0.0 ? (string) (int) $cny : number_format($cny, 2, '.', ''));
        }

        return '$' . number_format($cny / self::USD_RATE, 2, '.', '');
    }

    /**
     * 生成/复用 1200×630 卡片图，返回绝对路径；失败返回 null 由调用方退回默认图
     */
    public function imageFile(int $id, array $p): ?string
    {
        // product() 里字段名是 cover_image，payload() 里才收窄成 cover，两处都要认
        $src = $this->resolveSource((string) ($p['cover'] ?? $p['cover_image'] ?? ''));
        if ($src === null) {
            return null;
        }

        // 商品改动过就换文件名，天然绕开 CDN / 平台侧的图片缓存
        $ver  = substr(md5((string) ($p['updated_at'] ?? '') . '|' . filesize($src)), 0, 8);
        $path = storage_path('app/share-cards/p' . $id . '-' . $ver . '.jpg');

        if (is_file($path) && filesize($path) > 0) {
            return $path;
        }

        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }

        $im = $this->loadImage($src);
        if ($im === null) {
            return null;
        }

        $sw = imagesx($im);
        $sh = imagesy($im);
        if ($sw < 1 || $sh < 1) {
            return null;
        }

        $tw = self::TILE_W;
        $th = max(1, (int) round($sh * $tw / $sw));

        $canvas = imagecreatetruecolor(self::W, self::H);
        // 底色调成布面深灰，接缝处不刺眼
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 18, 20, 24));

        $tile = imagescale($im, $tw, $th, IMG_BICUBIC);
        if ($tile === false) {
            $tile = $im;
            $tw   = $sw;
            $th   = $sh;
        }

        for ($y = 0; $y < self::H; $y += $th) {
            for ($x = 0; $x < self::W; $x += $tw) {
                imagecopy($canvas, $tile, $x, $y, 0, 0, $tw, $th);
            }
        }

        // 底部压一条渐变，避免整图全是花型、平台加白底文字时看不清
        for ($i = 0; $i < 120; $i++) {
            $alpha = (int) (110 - $i * 110 / 120);
            $c = imagecolorallocatealpha($canvas, 10, 12, 14, max(0, 127 - (int) ($i * 1.05)));
            imagefilledrectangle($canvas, 0, self::H - 120 + $i, self::W, self::H - 120 + $i + 1, $c);
        }

        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $ok = imagejpeg($canvas, $path, 82);

        return $ok && is_file($path) ? $path : null;
    }

    /**
     * 底图优选顺序：无缝平铺图（-tile） > 封面 > 内核 public > 默认 OG 图
     *
     * 封面 p1930.jpg 是整张营销卡（左侧写品牌、价、卖点，右侧才是一小块花型），
     * 直接铺满画布会把文字复制九遍。商城派生图里 -tile.jpg 才是纯花型的无缝单元，
     * 所以优先取它；没有派生图的旧花型退回封面。
     */
    private function resolveSource(string $cover): ?string
    {
        $cover = trim($cover);
        if ($cover === '' || str_starts_with($cover, 'http')) {
            return $this->defaultImage();
        }

        $tenantPublic = dirname(storage_path()) . '/public/';
        $base = ltrim($cover, '/');
        $ext  = pathinfo($base, PATHINFO_EXTENSION);
        $stem = $ext !== '' ? substr($base, 0, -strlen($ext) - 1) : $base;

        $candidates = [];
        if ($ext !== '') {
            $candidates[] = $tenantPublic . $stem . '-tile.' . $ext;
            $candidates[] = $tenantPublic . $stem . '-t.' . $ext;
        }
        $candidates[] = $tenantPublic . $base;
        $candidates[] = public_path($base);

        foreach ($candidates as $c) {
            if (is_file($c)) {
                return $c;
            }
        }

        return $this->defaultImage();
    }

    private function defaultImage(): ?string
    {
        $default = public_path('og-default.jpg');

        return is_file($default) ? $default : null;
    }

    /** @return resource|\GdImage|null */
    private function loadImage(string $file)
    {
        $info = @getimagesize($file);
        if ($info === false) {
            return null;
        }

        return match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG  => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            default        => null,
        } ?: null;
    }

    /**
     * 语言判定：URL 显式 lang > 浏览器 Accept-Language
     * 抓取器（Facebook / WhatsApp）多数不带中文头，所以默认落到英文，
     * 与「主要做国外销售」的定位一致。
     */
    public static function langFrom(?string $query, ?string $acceptLanguage): string
    {
        $q = strtolower((string) $query);
        if ($q !== '' && preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/i', $q)) {
            return str_starts_with($q, 'zh') ? 'zh' : (str_starts_with($q, 'ja') ? 'ja' : 'en');
        }

        $al = strtolower((string) $acceptLanguage);
        if ($al !== '') {
            if (str_contains($al, 'zh')) {
                return 'zh';
            }
            if (str_contains($al, 'ja')) {
                return 'ja';
            }
        }

        return 'en';
    }
}
