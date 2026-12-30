<?php

/**
 * SEO 模块离线测试：解析规则 + 体检 + sitemap 剔除判定。
 * 不连库、不起 Laravel、不依赖 vendor。
 * 用法: php tests/seo/seo_resolver_test.php
 */

$root = dirname(__DIR__, 2);
require_once $root . '/app/Modules/Seo/Support/SeoResolver.php';
require_once $root . '/app/Modules/Seo/Support/SeoAudit.php';
require_once $root . '/app/Modules/Seo/Support/SeoPublic.php';

use App\Modules\Seo\Support\SeoAudit;
use App\Modules\Seo\Support\SeoPublic;
use App\Modules\Seo\Support\SeoResolver;

$pass = 0;
$fail = [];

function ok(bool $c, string $m)
{
    global $pass, $fail;
    $c ? $pass++ : $fail[] = $m;
}

function eq($want, $got, string $m)
{
    ok($want === $got, $m . '（期望 ' . var_export($want, true) . '，实际 ' . var_export($got, true) . '）');
}

// ---------------- 路径规范化 ----------------
eq('/shop', SeoResolver::normalizePath('shop'), '相对路径补前导斜杠');
eq('/shop/industries/', SeoResolver::normalizePath('/shop/industries/'), '结尾斜杠保留');
eq('/shop/industries/*', SeoResolver::normalizePath('/shop/industries/*'), '结尾星号保留');
eq('/shop/x', SeoResolver::normalizePath('/shop//x'), '中间重复斜杠压掉');
eq('/shop', SeoResolver::normalizePath('/shop?page=2'), '去掉查询串');
eq('/shop', SeoResolver::normalizePath('https://shop.tllos.com/shop'), '完整 URL 只取路径');

// ---------------- 优先级判定 ----------------
eq(0, SeoResolver::priorityOf('/shop/pattern/1'), '精确路径优先级 0');
eq(1, SeoResolver::priorityOf('/shop/industries/'), '前缀优先级 1');
eq(2, SeoResolver::priorityOf('/shop/industries/*'), '通配优先级 2');

// ---------------- 规则匹配 ----------------
$rows = [
    ['path' => '/shop/industries/knitting', 'title' => '精确', 'status' => 1],
    ['path' => '/shop/industries/', 'title' => '出厂前缀', 'status' => 1],
    ['path' => '/shop/*', 'title' => '大通配', 'status' => 1],
];

eq('精确', SeoResolver::match('/shop/industries/knitting', $rows)['title'], '精确命中优先于前缀与通配');
eq('出厂前缀', SeoResolver::match('/shop/industries/towel', $rows)['title'], '前缀命中');
eq('大通配', SeoResolver::match('/shop/pattern/9', $rows)['title'], '通配兜底');
eq(null, SeoResolver::match('/about', $rows), '都不命中返回 null');

// 两个前缀取最长者
$rows2 = [
    ['path' => '/shop/', 'title' => '短前缀'],
    ['path' => '/shop/industries/', 'title' => '长前缀'],
];
eq('长前缀', SeoResolver::match('/shop/industries/lace', $rows2)['title'], '多前缀取最长');
eq('短前缀', SeoResolver::match('/shop/pattern/3', $rows2)['title'], '不匹配长前缀时用短前缀');

// 前缀不能误伤同名前缀的其他目录
$rows3 = [['path' => '/shop/industries/', 'title' => 'x']];
eq(null, SeoResolver::match('/shop/industries-other/1', $rows3), '/a/ 不匹配 /a-other/');

// ---------------- 合并（apply） ----------------
$global = [
    'site_name'      => 'TLLOS',
    'title_template' => '{title} | {sitename}',
    'default_robots' => 'index, follow',
    'default_og_image' => '/og-default.jpg',
    'hreflang_enabled' => '1',
];
$site = ['title' => '原值标题', 'description' => '原值描述', 'canonical' => '/shop', 'robots' => ''];

$out = SeoResolver::apply($site, $global, null, '/shop');
eq('原值标题 | TLLOS', $out['title'], '无覆盖时用原值并套模板');
eq('原值描述', $out['description'], '无覆盖时描述保持原值');
eq('index, follow', $out['robots'], '无覆盖时用全局默认 robots');
eq('/shop', $out['canonical'], 'canonical 缺省自指');

$ov = ['path' => '/shop', 'title' => '后台标题', 'description' => '后台描述', 'robots' => 'noindex, follow', 'keywords' => '提花,花型'];
$out2 = SeoResolver::apply($site, $global, $ov, '/shop');
eq('后台标题 | TLLOS', $out2['title'], '覆盖标题并套模板');
eq('后台描述', $out2['description'], '覆盖描述');
eq('noindex, follow', $out2['robots'], '覆盖 robots');
eq('提花,花型', $out2['keywords'] ?? '', '覆盖 keywords');

// 空字符串不等于覆盖（控制器层已把空串转 null，这里再确认 null 不覆盖）
$ov2 = ['path' => '/shop', 'title' => null, 'description' => '', 'robots' => null];
$out3 = SeoResolver::apply($site, $global, $ov2, '/shop');
eq('原值标题 | TLLOS', $out3['title'], 'null 标题不覆盖');
eq('原值描述', $out3['description'], '空串描述不覆盖');

// 标题已含站点名不重复拼
eq('TLLOS 针织花型库', SeoResolver::applyTitleTemplate('TLLOS 针织花型库', $global), '标题已含站点名不重复');
// 模板坏掉时回退默认
eq('标题 | TLLOS', SeoResolver::applyTitleTemplate('标题', ['site_name' => 'TLLOS', 'title_template' => '没有占位符']), '模板缺占位符回退');

// hreflang 开关
$withAlt = ['alternates' => ['zh-CN' => '/a', 'en' => '/en/a']];
$out4 = SeoResolver::apply($withAlt, ['hreflang_enabled' => '0'], null, '/a');
ok(! isset($out4['alternates']), 'hreflang 关闭后不输出 alternates');
$out5 = SeoResolver::apply($withAlt, ['hreflang_enabled' => '1'], null, '/a');
ok(isset($out5['alternates']), 'hreflang 开启时保留 alternates');

// 附加 JSON-LD：数组与对象两种写法都要能并进去
$ovJ = ['path' => '/a', 'jsonld_extra' => '[{"@type":"FAQPage"}]'];
$out6 = SeoResolver::apply(['jsonLd' => [['@type' => 'Product']]], $global, $ovJ, '/a');
eq(2, count($out6['jsonLd']), '附加 JSON-LD 数组并入已有');
$ovJ2 = ['path' => '/a', 'jsonld_extra' => '{"@type":"Organization"}'];
$out7 = SeoResolver::apply([], $global, $ovJ2, '/a');
eq(1, count($out7['jsonLd']), '单个 JSON-LD 对象也能并入');
$ovJ3 = ['path' => '/a', 'jsonld_extra' => '{坏 JSON'];
$out8 = SeoResolver::apply([], $global, $ovJ3, '/a');
ok(! isset($out8['jsonLd']), '坏 JSON 直接忽略，不影响出页');

// ---------------- 长度体检 ----------------
$rep = SeoResolver::lengthReport('短', '', ['title_max' => '60', 'desc_max' => '160']);
eq('short', $rep['title_state'], '标题过短判 short');
eq('empty', $rep['desc_state'], '空描述判 empty');
$rep2 = SeoResolver::lengthReport(str_repeat('长', 61), str_repeat('描', 161));
eq('long', $rep2['title_state'], '标题超长判 long');
eq('long', $rep2['desc_state'], '描述超长判 long');

// ---------------- 体检 ----------------
$pages = [
    ['path' => '/a', 'title' => '标题A', 'description' => '描述A'],
    ['path' => '/b', 'title' => '标题A', 'description' => '描述B'],
    ['path' => '/c', 'title' => '', 'description' => ''],
    ['path' => '/d', 'title' => str_repeat('超', 70), 'description' => str_repeat('长', 200)],
    ['path' => '/e', 'title' => '标题E', 'description' => '描述E', 'robots' => 'noindex, follow', 'in_sitemap' => true],
];
$audit = SeoAudit::run($pages, $global);
ok($audit['total_pages'] === 5, '体检统计页面数');
$codes = $audit['counts'];
ok(($codes['missing_title'] ?? 0) === 1, '检出缺标题 1 条');
ok(($codes['missing_desc'] ?? 0) === 1, '检出缺描述 1 条');
ok(($codes['dup_title'] ?? 0) === 2, '重复标题两个页面各报一条');
ok(($codes['title_long'] ?? 0) === 1, '检出超长标题');
ok(($codes['desc_long'] ?? 0) === 1, '检出超长描述');
ok(($codes['noindex_indexable_conflict'] ?? 0) === 1, '检出 noindex 却在 sitemap');

// ---------------- sitemap 剔除 ----------------
$ex = ['noindex' => ['/shop/old', '/shop/industries/'], 'redirect' => ['/legacy']];
ok(SeoPublic::isExcluded('/shop/old', $ex), '精确 noindex 路径被剔除');
ok(SeoPublic::isExcluded('/legacy', $ex), '被 301 的来源路径被剔除');
ok(SeoPublic::isExcluded('/shop/industries/towel', $ex), '前缀 noindex 覆盖子路径');
ok(! SeoPublic::isExcluded('/shop/industries-other', $ex), '前缀不误伤同名前缀');
ok(! SeoPublic::isExcluded('/shop/pattern/1', $ex), '无关路径保留');

echo $fail ? "FAIL " . count($fail) . " 项:\n  - " . implode("\n  - ", $fail) . "\n" : '';
echo "PASS {$pass} 项\n";
exit($fail ? 1 : 0);
