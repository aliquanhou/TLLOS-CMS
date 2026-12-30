<?php

/**
 * 行业场景页 / 产区页的离线测试。不连库、不起 Laravel。
 * 用法: php tests/seo/landing_pages_test.php
 */

$root = dirname(__DIR__, 2);
require_once $root . '/app/Modules/Content/Support/LandingPages.php';

use App\Modules\Content\Support\LandingPages;

$pass = 0;
$fail = [];

function ok(bool $cond, string $msg)
{
    global $pass, $fail;
    if ($cond) { $pass++; } else { $fail[] = $msg; }
}

function has(string $hay, string $needle, string $msg)
{
    ok(strpos($hay, $needle) !== false, $msg . '（缺: ' . $needle . '）');
}

$inds = LandingPages::industries();
$provs = LandingPages::provinces();

// ---- 数据完整性 ----
ok(count($inds) === 8, '行业页 8 个（实际 ' . count($inds) . '）');
ok(count($provs) === 4, '产区页 4 个（实际 ' . count($provs) . '）');

foreach (['knitting', 'towel', 'lace', 'wallcovering', 'carpet', 'towelprint', 'digitalprint'] as $s) {
    ok(isset($inds[$s]), '行业页含 ' . $s);
}
foreach (['zhejiang', 'jiangsu', 'guangdong', 'fujian'] as $s) {
    ok(isset($provs[$s]), '产区页含 ' . $s);
}

// 每个页面该有的字段都得在，缺一个就是半成品
foreach ([['行业', $inds], ['产区', $provs]] as [$tag, $set]) {
    foreach ($set as $slug => $p) {
        $need = ['name', 'name_en', 'title', 'title_en', 'desc', 'desc_en', 'lead', 'lead_en', 'sections', 'sections_en', 'count_label'];
        if ($tag === '产区') { $need[] = 'members'; } else { $need[] = 'devices'; $need[] = 'devices_en'; }
        foreach ($need as $k) {
            ok(!empty($p[$k]), "{$tag} {$slug} 缺字段 {$k}");
        }
        ok(count($p['sections']) >= 3, "{$tag} {$slug} 至少 3 个小节");
        ok(count($p['sections_en']) >= 3, "{$tag} {$slug} 英文至少 3 个小节");
        if (isset($p['devices'])) { ok(count($p['devices']) >= 3, "{$tag} {$slug} 至少 3 行口径"); }
        ok(mb_strlen((string) $p['lead']) >= 40, "{$tag} {$slug} 首段不能是空话（≥40 字）");
    }
}

// ---- 禁区用词：绝对化与承诺 ----
$forbidden = ['唯一', '第一家', '独家', '全国第一', '全球领先', '免费', '包过', '保证'];
foreach ([['行业', $inds], ['产区', $provs]] as [$tag, $set]) {
    foreach ($set as $slug => $p) {
        $blob = json_encode($p, JSON_UNESCAPED_UNICODE);
        foreach ($forbidden as $w) {
            ok(strpos($blob, $w) === false, "{$tag} {$slug} 出现禁用词「{$w}」");
        }
    }
}

// ---- 渲染 ----
$zh = LandingPages::render($inds['knitting'], 'industries', 'knitting', false);
has($zh, '<h1', '中文行业页有 H1');
has($zh, '纬编针织', 'H1 是行业名');
has($zh, 'aria-label="breadcrumb"', '有可见面包屑');
ok(substr_count($zh, '<h2') >= 4, '至少 4 个 H2（三节 + 口径表）');
has($zh, '<table', '有设备/口径表');
has($zh, 'href="/shop"', '链回花型库');
has($zh, 'https://bmp.tllos.com/h5.html', '链到手机版 CAD');
has($zh, 'href="/shop/industries/towel"', '有到相邻行业的内链');
has($zh, '本库收录', '数量标了口径');

$en = LandingPages::render($inds['knitting'], 'industries', 'knitting', true);
has($en, 'Circular Knitting', '英文页 H1');
ok(strpos($en, '花型库') === false, '英文页无中文残留（花型库）');
ok(strpos($en, '首页') === false, '英文页无中文残留（首页）');
ok(strpos($en, '本库收录') === false, '英文页无中文口径说明');

// 产区页
$zj = LandingPages::render($provs['zhejiang'], 'regions', 'zhejiang', false);
has($zj, '浙江', '产区页 H1');
has($zj, '11003', '产值页写了 C1761 登记数');
has($zj, '绍兴柯桥', '列出了县市集群');
ok(strpos($zj, 'href="/shop/industries/') !== false, '产区页链到行业页');

// 总览页
$idx = LandingPages::renderIndex('industries', false);
ok(substr_count($idx, '/shop/industries/') === 8, '行业总览列出 8 个链接');
has($idx, '/shop/regions', '总览互链到产区总览');

// 未知 slug
ok(LandingPages::find('industries', 'no-such') === null, '未知 slug 返回 null（入口门给 404）');
ok(LandingPages::find('regions', 'knitting') === null, '跨类取 slug 也返回 null');

// 转义
$evil = ['name' => '<script>x</script>', 'name_en' => 'x', 'title' => 't', 'title_en' => 't', 'desc' => 'd', 'desc_en' => 'd',
    'lead' => str_repeat('a', 50), 'lead_en' => 'a', 'sections' => [['<b>s</b>', '<i>c</i>']], 'sections_en' => [['s', 'c']],
    'devices' => [['<k>', '<v>']], 'devices_en' => [['k', 'v']], 'count_label' => 'x'];
$out = LandingPages::render($evil, 'industries', 'x', false);
ok(strpos($out, '<script>') === false, '页名字段被转义');

echo $fail ? "FAIL " . count($fail) . " 项:\n  - " . implode("\n  - ", $fail) . "\n" : '';
echo "PASS {$pass} 项\n";
exit($fail ? 1 : 0);
