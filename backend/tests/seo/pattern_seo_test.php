<?php

/**
 * 花型详情页 SEO 正文与结构化数据的离线测试。
 *
 * 不连数据库、不起 Laravel：PatternBody 与 SeoShell 都是纯 PHP，
 * 直接喂固定数据断言输出。跑法：
 *   php tests/seo/pattern_seo_test.php
 *
 * 判据（对应台账 W-024 / W-025）：
 *   1. 原始 HTML 里必须有 <img>，带具体 alt——图片搜索的唯一入口
 *   2. 必须输出 BreadcrumbList，且与可见面包屑层数一致
 *   3. 必须有一落到同类花型的内链，爬虫不在详情页走死胡同
 *   4. 必须有到手机版 CAD 的转化位
 *   5. 所有用户数据一律转义，不允许原样吐出
 *   6. SeoShell 要能同时输出多块 ld+json
 */

$root = dirname(__DIR__, 2);
require_once $root . '/app/Modules/Content/Support/PatternBody.php';
require_once $root . '/app/Modules/Content/Support/SeoShell.php';

use App\Modules\Content\Support\PatternBody;
use App\Modules\Content\Support\SeoShell;

$pass = 0;
$fail = [];

function ok(bool $cond, string $msg): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail[] = $msg;
    }
}

$ctx = [
    'id'         => 2072,
    'name'       => '弧瓣八环绣',
    'width'      => 180,
    'height'     => 180,
    'colors'     => 3,
    'price'      => '1.00',
    'image'      => 'https://shop.tllos.com/images/patterns/gallery/p2072.jpg',
    'category'   => '团花',
    'homeUrl'    => 'https://shop.tllos.com/',
    'libraryUrl' => 'https://shop.tllos.com/shop',
    'siblings'   => [
        ['id' => 2048, 'name' => '八方连枝'],
        ['id' => 2049, 'name' => '六角团花'],
        ['id' => 2050, 'name' => '八角回纹'],
    ],
    'bmpUrl'     => 'https://bmp.tllos.com/h5.html',
    'canonical'  => 'https://shop.tllos.com/shop/pattern/2072',
    'desc'       => '十族团花批26·密铺最小单元',
];

// ---------- 中文版 ----------
$zh = PatternBody::render($ctx, false);

ok(str_contains($zh, '<img src="https://shop.tllos.com/images/patterns/gallery/p2072.jpg"'), '中文正文含花型图 <img src>');
ok((bool) preg_match('~<img[^>]+alt="[^"]*弧瓣八环绣[^"]*180×180 针[^"]*3 色~u', $zh), '图片 alt 写清了名称/针数/色数');
ok(str_contains($zh, '<h1'), '正文含 H1');
ok(str_contains($zh, '<table'), '正文含参数表');
ok(str_contains($zh, '<th scope="row"'), '参数表用 th scope 标行名');
ok(str_contains($zh, '180 针'), '参数表含花宽');
ok(str_contains($zh, '180 转'), '参数表含花高');
ok(str_contains($zh, '8bit 索引 BMP'), '参数表含文件格式');
ok(str_contains($zh, '¥1.00'), '参数表含价格');
ok(str_contains($zh, '十族团花批26'), '正文含商品描述');
ok(str_contains($zh, '花宽必须能整除机台总针数'), '正文含花宽与总针数的关系说明');
ok(str_contains($zh, 'https://bmp.tllos.com/h5.html'), '正文含到手机版 CAD 的转化位');
ok(str_contains($zh, '最大 5000 针'), '转化位标注 5000 针上限');
ok(substr_count($zh, 'href="/shop/pattern/') === 3, '同类花型内链恰好 3 条');
ok(str_contains($zh, 'href="https://shop.tllos.com/shop"'), '面包屑含花型库链接');
ok(str_contains($zh, '团花'), '面包屑含分类名');
ok(!str_contains($zh, '</div><div'), '正文容器只有一个，没有多余包裹');

// ---------- 英文版 ----------
// 真实英文页拿的是 name_en / name_en 分类名，不是中文名回落，所以这里换英文数据
$enCtx = $ctx;
$enCtx['name'] = 'Lobed Eight-Ring Medallion';
$enCtx['category'] = 'Medallion';
$enCtx['siblings'] = [
    ['id' => 2048, 'name' => 'Eight-Way Linked Branches'],
    ['id' => 2049, 'name' => 'Hexagonal Medallion'],
    ['id' => 2050, 'name' => 'Octagon Fret'],
];
// 英文页控制器不传 desc（中文描述不该出现在英文页），这里照实模拟
unset($enCtx['desc']);
$en = PatternBody::render($enCtx, true);
ok(str_contains($en, 'Repeat width'), '英文版参数用英文标签');
ok(str_contains($en, 'needles'), '英文版针数单位是 needles');
ok(str_contains($en, 'href="/en/shop/pattern/2048"'), '英文版同类内链走 /en 前缀');
ok(str_contains($en, 'Export') || str_contains($en, 'export the machine file'), '英文版有导出上机文件的转化位');
ok(!preg_match('~[\x{4e00}-\x{9fff}]~u', strip_tags($en)), '英文版正文无中文残留');
ok(str_contains($en, 'Home'), '英文版面包屑用 Home');

// ---------- 转义 ----------
$xss = $ctx;
$xss['name'] = '<script>alert(1)</script>';
$xss['desc'] = '"><img src=x onerror=alert(1)>';
$bad = PatternBody::render($xss, false);
ok(!str_contains($bad, '<script>alert(1)</script>'), '花型名中的 script 被转义');
ok(!str_contains($bad, 'onerror=alert(1)>'), '描述中的属性注入被转义');

// ---------- 缺分类时降级 ----------
$noCat = $ctx;
$noCat['category'] = null;
$noCat['siblings'] = [];
$plain = PatternBody::render($noCat, false);
$crumb = PatternBody::breadcrumb($noCat, false);
ok(count($crumb['itemListElement']) === 3, '无分类时面包屑为 3 层（首页/花型库/花型）');
ok(!str_contains($plain, '同类花型'), '无同类花型时不输出空标题');

// ---------- BreadcrumbList 结构 ----------
$crumbFull = PatternBody::breadcrumb($ctx, false);
ok($crumbFull['@type'] === 'BreadcrumbList', '结构化数据是 BreadcrumbList');
ok(count($crumbFull['itemListElement']) === 4, '有分类时面包屑为 4 层');
$positions = array_column($crumbFull['itemListElement'], 'position');
ok($positions === [1, 2, 3, 4], 'position 连续从 1 开始');
ok(json_decode(json_encode($crumbFull), true) !== null, 'BreadcrumbList 可 JSON 序列化');

// ---------- SeoShell 多块 ld+json ----------
$shell = '<!DOCTYPE html><html lang="zh-CN"><head><title>x</title>'
    . '<meta name="description" content="d"><link rel="canonical" href="https://shop.tllos.com/">'
    . '</head><body><div id="app"></div></body></html>';

$one = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'A'];
$out1 = SeoShell::render($shell, ['title' => 'T', 'description' => 'D', 'canonical' => 'https://shop.tllos.com/p', 'image' => 'i.jpg', 'jsonLd' => $one]);
ok(substr_count($out1, 'application/ld+json') === 1, '单个结构化数据仍输出 1 块（旧行为不变）');

$out2 = SeoShell::render($shell, ['title' => 'T', 'description' => 'D', 'canonical' => 'https://shop.tllos.com/p', 'image' => 'i.jpg', 'jsonLd' => [$one, $crumbFull]]);
ok(substr_count($out2, 'application/ld+json') === 2, '列表形式输出 2 块 ld+json');
ok(str_contains($out2, 'BreadcrumbList'), '第二块是 BreadcrumbList');
ok(str_contains($out2, '<title>T</title>'), '标题仍被替换');
ok(str_contains($out2, '<link rel="canonical" href="https://shop.tllos.com/p">'), 'canonical 仍被替换');
ok(str_contains($out2, '<div id="app">'), '正文仍注入 #app');

// ---------- 结果 ----------
echo "PASS {$pass}\n";
if ($fail) {
    echo 'FAIL ' . count($fail) . "\n";
    foreach ($fail as $f) {
        echo "  x {$f}\n";
    }
    exit(1);
}
echo "SEO 正文与结构化数据测试全部通过\n";
