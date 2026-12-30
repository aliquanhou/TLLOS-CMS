<?php

/**
 * ListBody 离线单测：不连数据库、不启 Laravel，纯函数验证。
 * 用法: php tests/seo/list_body_test.php
 */

$root = dirname(__DIR__, 2);
require_once $root . '/app/Modules/Content/Support/PatternBody.php';
require_once $root . '/app/Modules/Content/Support/ListBody.php';

use App\Modules\Content\Support\ListBody;

$pass = 0;
$fail = [];

function ok(bool $cond, string $msg)
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail[] = $msg;
    }
}

function has(string $hay, string $needle, string $msg)
{
    ok(strpos($hay, $needle) !== false, $msg . '（缺: ' . $needle . '）');
}

function countOf(string $hay, string $needle): int
{
    return substr_count($hay, $needle);
}

$cards = [
    ['id' => 2072, 'name' => '弧瓣八环绣', 'img' => 'https://shop.tllos.com/images/patterns/gallery/p2072.jpg', 'w' => 180, 'h' => 180, 'colors' => 3],
    ['id' => 1978, 'name' => '羽叶五绣',   'img' => 'https://shop.tllos.com/images/patterns/gallery/p1978.jpg', 'w' => 216, 'h' => 216, 'colors' => 4],
    ['id' => 100,  'name' => '没图的花型', 'img' => '', 'w' => null, 'h' => null, 'colors' => null],
    ['id' => 0,    'name' => '坏数据应跳过', 'img' => '', 'w' => null, 'h' => null, 'colors' => null],
];

$zh = ListBody::render($cards, 1144, false, 'https://bmp.tllos.com/h5.html');

// 结构
has($zh, '<h1', '中文页有 H1');
has($zh, '花型库', '中文页 H1 是花型库');
has($zh, '<h2', '中文页有 H2');
has($zh, '最新上传 3 款', 'H2 用的是有效卡片数，不是数组长度');
has($zh, '1144 款在售', '首段用总数 1144，不是本页条数');
has($zh, 'aria-label="breadcrumb"', '有可见面包屑');
has($zh, 'grid-template-columns', '卡片用网格布局');

// 图片：这是本次改动的全部目的
ok(countOf($zh, '<img') === 2, '有图的卡片才出 <img>（实际 ' . countOf($zh, '<img') . ' 条）');
ok(countOf($zh, 'loading="lazy"') === 2, '列表图用 lazy，不抢首屏带宽');
has($zh, 'p2072.jpg', '第一件图地址正确');
ok(countOf($zh, 'src=""') === 0, '不输出空 src（避免把 404 图喂给爬虫）');
has($zh, 'alt="弧瓣八环绣 · 180×180 针 · 3 色 · 针织提花 BMP 花型"', 'alt 与详情页口径一致');

// 链接
has($zh, 'href="/shop/pattern/2072"', '卡片链到详情页');
has($zh, 'href="/shop"', '有「浏览全部花型」入口');
has($zh, 'https://bmp.tllos.com/h5.html', '有手机版 CAD 转化位');

// 坏数据
ok(strpos($zh, '坏数据应跳过') === false, 'id=0 的卡片被跳过');
ok(countOf($zh, '<li') === 3, '有效的三张卡片都渲染（第三张无图用占位）');

// 英文版
$en = ListBody::render($cards, 1200, true, 'https://bmp.tllos.com/h5.html');
has($en, 'Pattern Library', '英文页 H1');
has($en, 'Latest 3 patterns', '英文 H2');
has($en, 'href="/en/shop/pattern/2072"', '英文卡片链到 /en');
ok(strpos($en, '花型库') === false, '英文页无中文残留');
ok(strpos($en, '最新上传') === false, '英文页无中文 H2 残留');

// 转义
$xss = ListBody::render([['id' => 1, 'name' => '<script>alert(1)</script>', 'img' => '/a.jpg', 'w' => null, 'h' => null, 'colors' => null]], 1);
ok(strpos($xss, '<script>') === false, '花型名里的脚本被转义');
has($xss, '&lt;script&gt;', '转义成实体');

// 空列表不能让页面塌掉
$empty = ListBody::render([], 0, false);
has($empty, '<h1', '空列表仍有 H1');
ok(countOf($empty, '<img') === 0, '空列表无 img');

echo $fail
    ? "FAIL " . count($fail) . " 项:\n  - " . implode("\n  - ", $fail) . "\n"
    : '';
echo "PASS {$pass} 项\n";
exit($fail ? 1 : 0);
