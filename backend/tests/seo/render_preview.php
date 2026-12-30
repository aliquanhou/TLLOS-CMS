<?php

/**
 * 端到端预览：拿真实的 public/shop/index.html 外壳 + 一份样例数据，
 * 走 SeoShell::render，输出「抓取方看到的完整 HTML」和「可肉眼看的正文页」。
 *
 * 用法：
 *   php tests/seo/render_preview.php <shell.html> <输出目录> [zh|en]
 *
 * 这一步不连数据库、不写生产，只验证注入逻辑落在真实模板上是否干净。
 */

$shellPath = $argv[1] ?? '';
$outDir    = $argv[2] ?? '';
$lang      = $argv[3] ?? 'zh';

if (!is_file($shellPath) || $outDir === '') {
    fwrite(STDERR, "用法：php render_preview.php <shell.html> <输出目录> [zh|en]\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require_once $root . '/app/Modules/Content/Support/PatternBody.php';
require_once $root . '/app/Modules/Content/Support/SeoShell.php';

use App\Modules\Content\Support\PatternBody;
use App\Modules\Content\Support\SeoShell;

$en = ($lang === 'en');

$ctx = [
    'id'         => 2072,
    'name'       => $en ? 'Lobed Eight-Ring Medallion' : '弧瓣八环绣',
    'width'      => 180,
    'height'     => 180,
    'colors'     => 3,
    'price'      => '1.00',
    'image'      => 'https://shop.tllos.com/images/patterns/gallery/p2072.jpg',
    'category'   => $en ? 'Medallion' : '团花',
    'homeUrl'    => $en ? 'https://shop.tllos.com/en' : 'https://shop.tllos.com/',
    'libraryUrl' => $en ? 'https://shop.tllos.com/en/shop' : 'https://shop.tllos.com/shop',
    'siblings'   => $en
        ? [['id' => 2048, 'name' => 'Eight-Way Linked Branches'], ['id' => 2049, 'name' => 'Hexagonal Medallion']]
        : [['id' => 2048, 'name' => '八方连枝'], ['id' => 2049, 'name' => '六角团花']],
    'bmpUrl'     => 'https://bmp.tllos.com/h5.html',
    'canonical'  => $en ? 'https://shop.tllos.com/en/shop/pattern/2072' : 'https://shop.tllos.com/shop/pattern/2072',
    'desc'       => $en ? '' : '十族团花批26·密铺最小单元',
];

$name  = $ctx['name'];
$size  = $en ? '180×180 px' : '180×180 像素';
$title = $name . ' · ' . $size . ($en ? ' Jacquard BMP Pattern | TLLOS Pattern Library' : ' 针织提花 BMP 花型 | TLLOS 花型库');
$desc  = $en
    ? $name . ', 180×180 px, 3 colors. 8-bit indexed BMP pattern, 1 px = 1 needle. Instant download after payment, ready to import into knit CAD.'
    : $name . '，180×180 像素，3 色。' . $ctx['desc'] . '。8bit BMP 原件，1 像素 = 1 针，付款即下载，可直接导入 CAD 分解。';

$product = [
    '@context'    => 'https://schema.org',
    '@type'       => 'Product',
    'name'        => $name,
    'image'       => [$ctx['image']],
    'description' => mb_substr($desc, 0, 300),
    'sku'         => 'TLLOS-P002072',
    'brand'       => ['@type' => 'Brand', 'name' => 'TLLOS'],
    'offers'      => [
        '@type'         => 'Offer',
        'url'           => $ctx['canonical'],
        'priceCurrency' => 'CNY',
        'price'         => '1.00',
        'availability' => 'https://schema.org/InStock',
        'itemCondition' => 'https://schema.org/NewCondition',
    ],
];

$seo = [
    'title'       => $title,
    'description' => mb_substr($desc, 0, 150),
    'canonical'   => $ctx['canonical'],
    'image'       => $ctx['image'],
    'ogType'      => 'product',
    'robots'      => 'index, follow',
    'bodyHtml'    => PatternBody::render($ctx, $en),
    'alternates'  => $en
        ? ['zh-CN' => 'https://shop.tllos.com/shop/pattern/2072', 'en' => 'https://shop.tllos.com/en/shop/pattern/2072', 'x-default' => 'https://shop.tllos.com/shop/pattern/2072']
        : ['zh-CN' => 'https://shop.tllos.com/shop/pattern/2072', 'en' => 'https://shop.tllos.com/en/shop/pattern/2072', 'x-default' => 'https://shop.tllos.com/shop/pattern/2072'],
    'jsonLd'      => [$product, PatternBody::breadcrumb($ctx, $en)],
] + ($en ? ['lang' => 'en', 'siteName' => 'TLLOS Pattern Library', 'locale' => 'en_US'] : []);

$html = SeoShell::render(file_get_contents($shellPath), $seo);

if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

$full = $outDir . DIRECTORY_SEPARATOR . 'crawler-full-' . $lang . '.html';
file_put_contents($full, $html);

// 肉眼可看的版本：去掉 SPA 的脚本与样式引用，只留 head 里的 SEO 标签和正文
$readable = preg_replace('~<(script|link)[^>]*?(/shop/assets/[^>]*?)>~i', '', $html);
$readable = str_replace('<div id="app"></div>', '<div id="app">' . $seo['bodyHtml'] . '</div>', $readable);
$readable = preg_replace('~<div id="app">(?:(?!</div>).)*?</div>\s*</div>~is', '<div id="app">' . $seo['bodyHtml'] . '</div>', $readable, 1);
$pure = $outDir . DIRECTORY_SEPARATOR . 'crawler-view-' . $lang . '.html';
file_put_contents($pure, $html);

// ---- 抓取方视角的硬指标 ----
$metrics = [
    'bytes'            => strlen($html),
    'sitemap_shell'    => strlen(file_get_contents($shellPath)),
    'img_count'        => preg_match_all('~<img\s~i', $html),
    'img_with_alt'     => preg_match_all('~<img[^>]+alt="[^"]+"~i', $html),
    'h1'               => preg_match_all('~<h1~i', $html),
    'h2'               => preg_match_all('~<h2~i', $html),
    'p'                => preg_match_all('~<p[ >]~i', $html),
    'a_internal'       => preg_match_all('~<a\s+href="/[^"]*"~i', $html),
    'table'            => preg_match_all('~<table~i', $html),
    'ldjson_blocks'    => preg_match_all('~application/ld\+json~i', $html),
    'has_breadcrumb'   => str_contains($html, 'BreadcrumbList') ? 1 : 0,
    'app_div_count'    => preg_match_all('~<div id="app"~i', $html),
    'raw_placeholders' => preg_match_all('~\$\{|\{\{|%7B%7B~', strip_tags($html)),
];

echo json_encode($metrics, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
echo "写出：{$full}\n";
