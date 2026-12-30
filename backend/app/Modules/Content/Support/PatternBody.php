<?php

namespace App\Modules\Content\Support;

/**
 * 花型详情页的静态正文（给不跑 JS 的抓取方读的那一份）
 *
 * 背景：商城是 SPA，public/shop/index.html 只有空 <div id="app">。
 * SeoShell 在服务端把壳填成可读页面，但原先只放了 h1 + 两三行 <p>，
 * 于是出现三个问题：
 *   1. 原始 HTML 里没有 <img>，图片搜索抓不到图——花型生意的入口本来就是看图
 *   2. 正文没有内链，从 sitemap 进来的爬虫在详情页走到死胡同
 *   3. 参数（花宽/花高/色数）只在 meta 里，正文里没有可读的结构化文本
 *
 * 这里补上：花型图 + 面包屑 + 参数表 + 用途说明 + 同类花型内链 + 到手机版 CAD 的转化位。
 * 只呈现已有的真实字段，不编造规格。
 *
 * 纯 PHP，不依赖 Laravel 助手函数，可离线单测（tests/seo/pattern_body_test.php）。
 */
class PatternBody
{
    /**
     * @param array{
     *   id:int, name:string, width:?int, height:?int, colors:?int, price:string,
     *   image:string, category:?string, homeUrl:string, libraryUrl:string,
     *   siblings?:array<int,array{id:int,name:string}>, bmpUrl:string, desc?:string
     * } $p
     */
    public static function render(array $p, bool $en = false): string
    {
        $name    = (string) ($p['name'] ?? '');
        $w       = isset($p['width']) && (int) $p['width'] > 0 ? (int) $p['width'] : null;
        $h       = isset($p['height']) && (int) $p['height'] > 0 ? (int) $p['height'] : null;
        $colors  = isset($p['colors']) && (int) $p['colors'] > 0 ? (int) $p['colors'] : null;
        $price   = (string) ($p['price'] ?? '');
        $img     = (string) ($p['image'] ?? '');
        $cat     = trim((string) ($p['category'] ?? ''));
        $desc    = trim((string) ($p['desc'] ?? ''));
        $sibs    = is_array($p['siblings'] ?? null) ? $p['siblings'] : [];
        $bmpUrl  = (string) ($p['bmpUrl'] ?? '');
        $homeUrl = (string) ($p['homeUrl'] ?? '/');
        $libUrl  = (string) ($p['libraryUrl'] ?? '/shop');

        $wrap = '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:760px;margin:0 auto;padding:28px 20px;color:#1b1b1b">';
        $out  = $wrap;

        // ---- 面包屑（给爬虫的层级信号，也是 BreadcrumbList 的可见对应物）----
        $crumbs = [$homeUrl => $en ? 'Home' : '首页', $libUrl => $en ? 'Pattern Library' : '花型库'];
        $nav = '<nav aria-label="breadcrumb" style="margin:0 0 14px;font-size:13px;color:#8a8a8a">';
        $nav .= '<a href="' . self::esc($homeUrl) . '" style="color:#8a8a8a;text-decoration:none">' . self::esc($en ? 'Home' : '首页') . '</a>';
        $nav .= '<span style="margin:0 6px;opacity:.5">&rsaquo;</span>';
        $nav .= '<a href="' . self::esc($libUrl) . '" style="color:#8a8a8a;text-decoration:none">' . self::esc($en ? 'Pattern Library' : '花型库') . '</a>';
        if ($cat !== '') {
            $nav .= '<span style="margin:0 6px;opacity:.5">&rsaquo;</span><span>' . self::esc($cat) . '</span>';
        }
        $nav .= '<span style="margin:0 6px;opacity:.5">&rsaquo;</span><span>' . self::esc($name) . '</span>';
        $nav .= '</nav>';
        $out .= $nav;

        $out .= '<h1 style="font-size:20px;margin:0 0 10px">' . self::esc($name) . '</h1>';

        // ---- 花型图：这是图片搜索的唯一入口，必须出现在原始 HTML 里 ----
        if ($img !== '') {
            $alt = self::alt($name, $w, $h, $colors, $en);
            $out .= '<p style="margin:0 0 12px"><img src="' . self::esc($img) . '" alt="' . self::esc($alt)
                . '" loading="eager" decoding="async" style="max-width:100%;height:auto;image-rendering:pixelated;'
                . 'border:1px solid #e6e6e6;border-radius:4px;background:#fff"></p>';
        }

        // ---- 参数表：把 meta 里的规格变成正文里可读的文本 ----
        $rows = [];
        if ($w !== null) {
            $rows[] = [$en ? 'Repeat width' : '花宽', $w . ($en ? ' needles' : ' 针')];
        }
        if ($h !== null) {
            $rows[] = [$en ? 'Repeat height' : '花高', $h . ($en ? ' courses' : ' 转')];
        }
        if ($colors !== null) {
            $rows[] = [$en ? 'Colors' : '用色', $colors . ($en ? ' colors' : ' 色')];
        }
        $rows[] = [$en ? 'File format' : '文件格式', $en ? '8-bit indexed BMP · 1 px = 1 needle' : '8bit 索引 BMP · 1 像素 = 1 针'];
        if ($price !== '') {
            $rows[] = [$en ? 'Price' : '价格', '¥' . $price];
        }
        if ($rows) {
            $out .= '<table style="border-collapse:collapse;margin:0 0 12px;font-size:14px">';
            foreach ($rows as $r) {
                $out .= '<tr><th scope="row" style="text-align:left;padding:4px 14px 4px 0;color:#666;font-weight:400;'
                    . 'border-bottom:1px solid #eee;white-space:nowrap">' . self::esc($r[0]) . '</th>'
                    . '<td style="padding:4px 0;border-bottom:1px solid #eee">' . self::esc($r[1]) . '</td></tr>';
            }
            $out .= '</table>';
        }

        // ---- 正文：花型用途与上机链路（这一段是长尾词真正落地的地方）----
        if ($desc !== '') {
            $out .= '<p style="margin:0 0 8px">' . self::esc($desc) . '</p>';
        }

        if ($en) {
            $out .= '<p style="margin:0 0 8px">The original 8-bit indexed BMP is delivered right after payment: '
                . '1 pixel = 1 needle, ready to import into knit CAD, decompose by feeder, and export as a machine file. '
                . 'Single-jersey machines take a <code>.wac</code> file, double-jersey machines take a <code>.zip</code>. '
                . 'The repeat width must divide the machine needle count exactly, otherwise a visible seam runs through the fabric.</p>';
            $out .= '<p style="margin:0 0 8px">No software installation needed — the pattern can also be opened on a phone '
                . 'and exported as a machine file directly in the browser.</p>';
        } else {
            $out .= '<p style="margin:0 0 8px">原件付款后即下载：8bit 索引 BMP，1 像素 = 1 针，可直接导入针织 CAD，'
                . '按路分解后导出上机文件。单面机走上机文件，双面机走压缩包；花宽必须能整除机台总针数，'
                . '否则布面会有一道竖缝——这是花型与机台不匹配，不是文件坏了。</p>';
            $out .= '<p style="margin:0 0 8px">不用装软件：也可以在手机浏览器里打开它，直接分解并导出上机文件。</p>';
        }

        // ---- 同类花型内链：给爬虫一条往下的路，也给买家继续挑的路 ----
        if ($sibs) {
            $out .= '<h2 style="font-size:15px;margin:18px 0 8px">' . self::esc($en ? 'More patterns in this category' : '同类花型') . '</h2><ul style="margin:0 0 8px;padding-left:20px">';
            foreach ($sibs as $s) {
                $sid = (int) ($s['id'] ?? 0);
                $snm = (string) ($s['name'] ?? '');
                if ($sid <= 0) {
                    continue;
                }
                $href = ($en ? '/en' : '') . '/shop/pattern/' . $sid;
                $out .= '<li style="margin:0 0 4px"><a href="' . self::esc($href) . '">' . self::esc($snm) . '</a></li>';
            }
            $out .= '</ul>';
        }

        // ---- 转化位：详情页的终点应当是「导出上机文件」，不是「再看一张图」----
        if ($bmpUrl !== '') {
            $out .= '<p style="margin:18px 0 0"><a href="' . self::esc($bmpUrl) . '" rel="noopener" '
                . 'style="display:inline-block;padding:10px 16px;border-radius:6px;background:#111;color:#fff;'
                . 'text-decoration:none;font-weight:600">'
                . self::esc($en ? 'Decompose and export the machine file on a phone' : '在手机上分解并导出上机文件')
                . '</a></p>';
            $out .= '<p style="margin:6px 0 0;font-size:13px;color:#8a8a8a">'
                . self::esc($en ? 'Free, opens in the browser. Up to 5000 needles.' : '免安装，浏览器打开即用，最大 5000 针。')
                . '</p>';
        }

        $out .= '</div>';

        return $out;
    }

    /** 图片 alt：说清这是哪个花型、多少针、几色，不写“图片1” */
    public static function alt(string $name, ?int $w, ?int $h, ?int $colors, bool $en = false): string
    {
        $bits = [$name];
        if ($w !== null && $h !== null) {
            $bits[] = $en ? ($w . '×' . $h . ' needles') : ($w . '×' . $h . ' 针');
        }
        if ($colors !== null) {
            $bits[] = $en ? ($colors . ' colors') : ($colors . ' 色');
        }
        $bits[] = $en ? 'jacquard BMP pattern' : '针织提花 BMP 花型';

        return implode($en ? ' · ' : ' · ', array_filter($bits, fn ($v) => trim((string) $v) !== ''));
    }

    /** BreadcrumbList 结构化数据；与可见面包屑一一对应 */
    public static function breadcrumb(array $p, bool $en = false): array
    {
        $items = [];
        $items[] = [
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => $en ? 'Home' : '首页',
            'item'     => (string) ($p['homeUrl'] ?? '/'),
        ];
        $items[] = [
            '@type'    => 'ListItem',
            'position' => 2,
            'name'     => $en ? 'Pattern Library' : '花型库',
            'item'     => (string) ($p['libraryUrl'] ?? '/shop'),
        ];
        $cat = trim((string) ($p['category'] ?? ''));
        if ($cat !== '') {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => 3,
                'name'     => $cat,
            ];
        }
        $items[] = [
            '@type'    => 'ListItem',
            'position' => count($items) + 1,
            'name'     => (string) ($p['name'] ?? ''),
            'item'     => (string) ($p['canonical'] ?? ''),
        ];

        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
