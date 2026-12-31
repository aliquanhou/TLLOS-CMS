<?php

namespace App\Modules\Content\Controllers;

use App\Core\Module\ModuleManager;
use App\Core\Theme\TemplateResolver;
use App\Modules\Content\Support\LandingPages;
use App\Modules\Content\Support\ListBody;
use App\Modules\Content\Support\PatternBody;
use App\Modules\Content\Support\SeoShell;
use App\Modules\Seo\Support\SeoPublic;
use App\Modules\Product\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * 商城入口门（2026-12-27）
 *
 * 商城是一个可整包停用的业务包（bundle=mall），它的前端 SPA 部署在 public/shop/。
 * 这个控制器是「门」：所有 /shop 下的页面请求都先过这里，由平台判断商城开没开——
 *
 *   开着  → 吐出 SPA 的 index.html，商城就像往常一样跑；
 *   关着  → 不吐 SPA，改渲染一张「这个频道暂未开放」的说明页，引导回内容站。
 *
 * 为什么要绕这一道，而不是让 nginx 直接把 /shop 指到静态 index.html：
 * 那样「商城关没关」这个判断就落在 nginx 配置里，改一次开关要改服务器、还要 reload；
 * 放在这里，后台点一下开关立刻生效，符合「平台管模块、模块不自作主张」的分工。
 *
 * 静态资源（/shop/assets/*.js 等）由 nginx 的 try_files 直接命中文件，不经过这里。
 *
 * 2026-12-29 增补（台账 W-016~W-023）：SPA 的壳对不跑 JS 的抓取方是一个空页，
 * 所以商品详情页在这里把 title / og:* / canonical / ld+json / 静态正文按该商品真值填一遍。
 * 这层只做「同一份数据的另一种呈现」，不加新字段、不改动前端构建链。
 */
class ShopEntryController extends Controller
{
    public function __construct(protected TemplateResolver $resolver)
    {
    }

    public function entry(Request $request)
    {
        $mallActive = app(ModuleManager::class)->isBundleActive('mall');

        if (!$mallActive) {
            return $this->closedPage();
        }

        $index = public_path('shop/index.html');
        if (!File::exists($index)) {
            return response(
                '<!doctype html><meta charset="utf-8"><title>商城前端未部署</title>'
                . '<p style="font:16px/1.8 system-ui;padding:40px">商城模块已启用，但前端文件 <code>public/shop/index.html</code> 不存在。</p>',
                503
            )->header('Content-Type', 'text/html; charset=utf-8');
        }

        $html = File::get($index);

        // 语言前缀：/en/shop/… 是英文站，/shop/… 是默认语言（中文）
        $path = (string) $request->getPathInfo();
        $locale = $this->pathLocale($path);
        // 前缀占了 "/en" 三个字符（含前导斜杠），别只减语言码长度
        $inner = $locale === null ? $path : (rtrim(substr($path, strlen($locale) + 1), '/') ?: '/');
        $en = ($locale === 'en');

        // 无前缀却显式要英文（分享链接带 ?lang=en）：301 到 /en 规范地址，
        // 不让同一份内容以两个 URL 出现，否则 canonical 与 hreflang 互相打架
        if ($locale === null
            && preg_match('~^/shop/pattern/\d+/?$~', $inner)
            && str_starts_with(strtolower((string) $request->query('lang', '')), 'en')) {
            return redirect('/en' . $path, 301);
        }

        // 商品详情页：把壳填成一张能被读懂的页面
        if (preg_match('~^/shop/pattern/(\d+)/?$~', $inner, $m)) {
            $seo = $this->patternSeo((int) $m[1], $en);

            if ($seo === null) {
                // 不存在或已下架：壳照常给前端（前端自己渲染 404 页），但状态码与索引策略如实
                $html = SeoShell::render($html, $en ? [
                    'title' => 'Pattern not found · TLLOS Pattern Library',
                    'description' => 'This pattern does not exist or has been delisted. Browse all jacquard BMP patterns at the TLLOS Pattern Library.',
                    'canonical' => url('/en/shop'),
                    'image' => url('/og-default.jpg'),
                    'robots' => 'noindex, follow',
                    'lang' => 'en',
                    'siteName' => 'TLLOS Pattern Library',
                    'locale' => 'en_US',
                ] : [
                    'title' => '花型不存在 · TLLOS 花型库',
                    'description' => '该花型不存在或已下架，可在 TLLOS 花型库浏览全部在售提花 BMP。',
                    'canonical' => url('/shop'),
                    'image' => url('/og-default.jpg'),
                    'robots' => 'noindex, follow',
                ]);

                return $this->htmlResponse($html, 404);
            }

            $html = SeoShell::render($html, $this->seoSafe($seo, $path));

            return $this->htmlResponse($html);
        }

        // 商城首页与花型列表页：给一份真实标题与可读正文，
        // 否则爬虫进来只有空 #app（列表页是整站的入口，比详情页更该先修）
        if (preg_match('~^/shop(/patterns)?/?$~', $inner)) {
            $html = SeoShell::render($html, $this->seoSafe($this->listSeo($en), $path));

            return $this->htmlResponse($html);
        }

        // 其余页面（首页/帮助/关于/联系/协议，以及需登录的功能页）：
        // 之前这些页的 canonical 一律指向 /shop/，等于自己声明「我是首页的副本」，
        // 搜索引擎会把它们合并掉——英文内页永远进不了索引。这里逐页给标题与自指 canonical。
        // 行业场景页 / 产区页（含总览页）：/shop/industries[/{slug}]、/shop/regions[/{slug}]
        // 这两个目录不进 SPA 路由，由服务端直出正文——它们要的正是「爬虫与买家都能直接读到」
        if (preg_match('~^/shop/(industries|regions)(?:/([a-z0-9\-]+))?/?$~', $inner, $m)) {
            $kind = $m[1];
            $slug = isset($m[2]) ? (string) $m[2] : '';

            $zhPath = '/shop/' . $kind . ($slug !== '' ? '/' . $slug : '');
            $enPath = '/en' . $zhPath;
            $alternates = [
                'zh-CN' => url($zhPath),
                'en'    => url($enPath),
                'x-default' => url($zhPath),
            ];

            $status = 200;
            $crumbs = [
                ['name' => $en ? 'Home' : '首页', 'url' => url($en ? '/en' : '/')],
                ['name' => LandingPages::kindLabel($kind, $en), 'url' => url(($en ? '/en' : '') . '/shop/' . $kind)],
            ];

            if ($slug === '') {
                $label = LandingPages::kindLabel($kind, $en);
                $seo = [
                    'title' => $en
                        ? $label . ' · process, file format and machine files | TLLOS'
                        : $label . ' · 工艺、文件格式与上机文件 | TLLOS 花型库',
                    'description' => $en
                        ? 'Pick your industry or cluster: what the machines expect, how the artwork becomes a machine file.'
                        : '按行业或产区索引：机器要什么格式、一张图怎么变成上机文件。',
                    'canonical' => url(($en ? '/en' : '') . '/shop/' . $kind),
                    'image' => url('/og-default.jpg'),
                    'ogType' => 'website',
                    'robots' => 'index, follow',
                    'bodyHtml' => LandingPages::renderIndex($kind, $en),
                    'lang' => $en ? 'en' : null,
                    'siteName' => $en ? 'TLLOS Pattern Library' : null,
                    'locale' => $en ? 'en_US' : null,
                    'alternates' => $alternates,
                ];
            } else {
                $page = LandingPages::find($kind, $slug);

                if ($page === null) {
                    $status = 404;
                    $seo = [
                        'title' => $en ? 'Page not found · TLLOS Pattern Library' : '页面不存在 · TLLOS 花型库',
                        'description' => $en
                            ? 'This page does not exist. Browse industries or clusters from the library.'
                            : '该页面不存在，可从花型库进入行业或产区索引。',
                        'canonical' => url(($en ? '/en' : '') . '/shop/' . $kind),
                        'image' => url('/og-default.jpg'),
                        'robots' => 'noindex, follow',
                        'bodyHtml' => LandingPages::renderIndex($kind, $en),
                        'alternates' => $alternates,
                    ];
                } else {
                    $name = $en ? ($page['name_en'] ?? $page['name']) : $page['name'];
                    $crumbs[] = ['name' => (string) $name, 'url' => url(($en ? '/en' : '') . $zhPath)];

                    $seo = [
                        'title' => (string) ($en ? ($page['title_en'] ?? $page['title']) : $page['title']),
                        'description' => (string) ($en ? ($page['desc_en'] ?? $page['desc']) : $page['desc']),
                        'canonical' => url(($en ? '/en' : '') . $zhPath),
                        'image' => url('/og-default.jpg'),
                        'ogType' => 'website',
                        'robots' => 'index, follow',
                        'bodyHtml' => LandingPages::render($page, $kind, $slug, $en),
                        'lang' => $en ? 'en' : null,
                        'siteName' => $en ? 'TLLOS Pattern Library' : null,
                        'locale' => $en ? 'en_US' : null,
                        'alternates' => $alternates,
                    ];
                }
            }

            // 面包屑结构化数据与可见面包屑逐条对应，不另编一层
            if ($status === 200) {
                $items = [];
                foreach ($crumbs as $i => $c) {
                    $items[] = [
                        '@type' => 'ListItem',
                        'position' => $i + 1,
                        'name' => $c['name'],
                        'item' => $c['url'],
                    ];
                }
                $seo['jsonLd'] = [
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => $items,
                    ],
                ];
            }

            $html = SeoShell::render($html, $this->seoSafe($seo, $path, $status));

            return $this->htmlResponse($html, $status);
        }

        $page = $this->pageSeo($inner, $en);
        if ($page !== null) {
            $html = SeoShell::render($html, $this->seoSafe($page, $path));
        }

        return $this->htmlResponse($html);
    }

    /**
     * 公开内容页与功能页的 SEO 上下文；不认识的路径返回 null（保持原样交给前端 404）。
     * canonical 一律自指，公开页给出中英 hreflang 互指。
     */
    protected function pageSeo(string $inner, bool $en): ?array
    {
        $only = '/' . trim($inner, '/');
        if ($only === '/') {
            $only = '/shop';
        }

        // 需登录或属于交易流程：给壳给标题，但不进索引（免得索引出一堆登录页）
        $private = [
            '/shop/login' => ['登录', 'Sign in'],
            '/shop/downloads' => ['订单下载', 'Order download'],
            '/shop/my-patterns' => ['我的图案', 'My patterns'],
            '/shop/coupons' => ['领券中心', 'Coupons'],
            '/shop/user' => ['我的账户', 'My account'],
            '/shop/orders' => ['我的订单', 'My orders'],
            '/shop/order' => ['订单详情', 'Order detail'],
            '/shop/checkout' => ['确认订单', 'Checkout'],
            '/shop/pay' => ['支付', 'Payment'],
        ];
        foreach ($private as $prefix => $names) {
            if ($only === $prefix || str_starts_with($only, $prefix . '/')) {
                return [
                    'title' => $names[$en ? 1 : 0] . ($en ? ' · TLLOS Pattern Library' : ' · TLLOS 花型库'),
                    'description' => $en
                        ? 'Sign in or use your order number to reach your patterns and downloads.'
                        : '登录或用订单号查看花型与下载记录。',
                    'canonical' => url(($en ? '/en' : '') . $only),
                    'image' => url('/og-default.jpg'),
                    'robots' => 'noindex, follow',
                    'lang' => $en ? 'en' : null,
                    'siteName' => $en ? 'TLLOS Pattern Library' : null,
                    'locale' => $en ? 'en_US' : null,
                ];
            }
        }

        $pages = [
            '/shop/home' => [
                'zh' => ['TLLOS 花型库 - 针织提花 BMP 图案下载', '针织提花 BMP 花型库：8bit 索引 BMP，1 像素 = 1 针，付款即下载，可直接导入 CAD 分解。'],
                'en' => ['TLLOS Pattern Library · Jacquard BMP Patterns', 'Jacquard BMP patterns for circular knitting machines. 8-bit indexed BMP, 1 px = 1 needle, instant download after payment, ready to import into knit CAD.'],
            ],
            '/shop/help' => [
                'zh' => ['使用帮助：如何把 BMP 花型导入 CAD · TLLOS 花型库', '下单、付款、下载与导入 CAD 的完整步骤，含 BMP 位深、色数与花宽对齐机台的注意事项。'],
                'en' => ['How to import a BMP pattern into knit CAD · TLLOS', 'Step-by-step: order, pay, download, then load the BMP into your knit CAD. Notes on bit depth, colour count and matching pattern width to machine width.'],
            ],
            '/shop/about' => [
                'zh' => ['关于我们 · TLLOS 花型库', 'TLLOS 花型库由福多多针织圆机厂出品，专售原创针织提花 BMP 源文件。'],
                'en' => ['About TLLOS · TLLOS Pattern Library', 'TLLOS Pattern Library is run by Fuduoduo circular knitting machine works. We sell original jacquard BMP source files.'],
            ],
            '/shop/contact' => [
                'zh' => ['联系我们 · TLLOS 花型库', '电话 0532-85501573，邮箱 service@tllos.com，工作日 9:00–18:00。'],
                'en' => ['Contact us · TLLOS Pattern Library', 'Phone +86 532 8550 1573, email service@tllos.com, Monday to Friday 9:00–18:00 (UTC+8).'],
            ],
            '/shop/agreement/user' => [
                'zh' => ['用户协议 · TLLOS 花型库', '花型文件的使用许可范围：可用于自有产品的打样与生产，不得转售或再分发源文件。'],
                'en' => ['Terms of Service · TLLOS Pattern Library', 'Licence scope for pattern files: use in your own sampling and production; resale or redistribution of the source file is not permitted.'],
            ],
            '/shop/agreement/privacy' => [
                'zh' => ['隐私政策 · TLLOS 花型库', '我们收集哪些信息、用于什么目的、保存多久，以及你如何要求删除。'],
                'en' => ['Privacy Policy · TLLOS Pattern Library', 'What we collect, why we collect it, how long we keep it, and how to ask us to delete it.'],
            ],
        ];

        if (!isset($pages[$only])) {
            return null;
        }

        $copy = $pages[$only][$en ? 'en' : 'zh'];
        $zhUrl = url($only);
        $enUrl = url('/en' . $only);

        $body = $en
            ? '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:760px;margin:0 auto;padding:28px 20px;color:#1b1b1b">'
                . '<h1 style="font-size:22px;margin:0 0 10px">' . e($copy[0]) . '</h1>'
                . '<p style="margin:0 0 14px">' . e($copy[1]) . '</p>'
                . '<p style="margin:0"><a href="' . e(url('/en/shop/patterns')) . '" style="color:#0b6b33">Browse all jacquard BMP patterns</a>'
                . ' · <a href="' . e(url('/en/shop/pattern/1494')) . '" style="color:#0b6b33">Sample pattern</a></p>'
                . '</div>'
            : '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:760px;margin:0 auto;padding:28px 20px;color:#1b1b1b">'
                . '<h1 style="font-size:22px;margin:0 0 10px">' . e($copy[0]) . '</h1>'
                . '<p style="margin:0 0 14px">' . e($copy[1]) . '</p>'
                . '<p style="margin:0"><a href="' . e(url('/shop/patterns')) . '" style="color:#0b6b33">浏览全部提花 BMP 花型</a>'
                . ' · <a href="' . e(url('/shop/pattern/1494')) . '" style="color:#0b6b33">看一件样例</a></p>'
                . '</div>';

        // 首页必须带真实清单：只给一段简介，这个页面在抓取方眼里就是一张薄页，
        // 与列表页重复又没内容，最后哪个都进不去索引（2026-12-31）。
        // 复用 listSeo 的正文（24 件在售花型 + 总数），canonical 仍自指首页。
        if ($only === '/shop/home') {
            $body .= $this->listSeo($en)['bodyHtml'];
        }

        return [
            'title' => $copy[0],
            'description' => $copy[1],
            'canonical' => $en ? $enUrl : $zhUrl,
            'image' => url('/og-default.jpg'),
            'ogType' => 'website',
            'robots' => 'index, follow',
            'bodyHtml' => $body,
            'lang' => $en ? 'en' : null,
            'siteName' => $en ? 'TLLOS Pattern Library' : null,
            'locale' => $en ? 'en_US' : null,
            'keywords' => $en
                ? 'TLLOS, jacquard BMP pattern, circular knitting machine, knit CAD, import BMP'
                : null,
            'alternates' => ['zh-CN' => $zhUrl, 'en' => $enUrl, 'x-default' => $zhUrl],
        ];
    }

    /**
     * URL 首段是不是语言前缀（与前端口径一致：2–3 字母，可带 -xx）。
     * /shop /api /admin /articles 这类站点路径都是 4 个字母以上，不会误判。
     */
    protected function pathLocale(string $path): ?string
    {
        if (preg_match('~^/([a-z]{2,3}(?:-[a-z]{2,4})?)(?=/|$)~i', $path, $m)) {
            return strtolower($m[1]);
        }

        return null;
    }

    /**
     * 商城首页 / 列表页的 SEO 上下文：标题 + 一段真实可读的清单。
     * 拿在售商品的前 24 件铺成静态列表，爬虫与分享预览都能读到东西。
     */
    protected function listSeo(bool $en): array
    {
        $base = DB::table('products')->where('status', 1)->whereNull('deleted_at');

        $total = (clone $base)->count();

        $items = (clone $base)->orderByDesc('id')->limit(24)->get(['id', 'name', 'name_en', 'main_image', 'cover_image']);

        // 规格与封面：一次 whereIn 取完，不逐条查表
        $metas = DB::table('pattern_files')
            ->whereIn('product_id', $items->pluck('id')->all())
            ->get(['product_id', 'width', 'height', 'colors_used'])
            ->keyBy('product_id');

        $cards = [];
        foreach ($items as $it) {
            $img = (string) ($it->main_image ?: $it->cover_image ?: '');
            if ($img !== '' && !preg_match('~^https?://~i', $img)) {
                $img = url($img);
            }
            $meta = $metas->get($it->id);
            $cards[] = [
                'id'     => (int) $it->id,
                'name'   => $en && trim((string) $it->name_en) !== '' ? (string) $it->name_en : (string) $it->name,
                'img'    => $img,
                'w'      => $meta->width ?? null,
                'h'      => $meta->height ?? null,
                'colors' => $meta->colors_used ?? null,
            ];
        }

        $body = ListBody::render($cards, $total, $en, 'https://bmp.tllos.com/h5.html');

        $alternates = [
            'zh-CN' => url('/shop'),
            'en' => url('/en/shop'),
            'x-default' => url('/shop'),
        ];

        if ($en) {
            $desc = $total . ' jacquard BMP patterns for circular knitting machines. 8-bit indexed BMP, '
                . '1 px = 1 needle, instant download after payment, ready to import into knit CAD.';

            return [
                'title' => 'Pattern Library · ' . $total . ' Jacquard BMP Patterns | TLLOS Pattern Library',
                'description' => $desc,
                'canonical' => url('/en/shop'),
                'image' => url('/og-default.jpg'),
                'ogType' => 'website',
                'robots' => 'index, follow',
                'bodyHtml' => $body,
                'lang' => 'en',
                'siteName' => 'TLLOS Pattern Library',
                'locale' => 'en_US',
                'keywords' => 'TLLOS, pattern library, jacquard pattern, BMP pattern, circular knitting machine patterns, knitting design, knit CAD',
                'alternates' => $alternates,
            ];
        }

        $desc = $total . ' 款在售针织提花 BMP 花型，8bit 索引格式，1 像素 = 1 针，付款即下载，可直接导入 CAD 分解。';

        return [
            'title' => '花型库 · ' . $total . ' 款针织提花 BMP 花型 | TLLOS 花型库',
            'description' => $desc,
            'canonical' => url('/shop'),
            'image' => url('/og-default.jpg'),
            'ogType' => 'website',
            'robots' => 'index, follow',
            'bodyHtml' => $body,
            'alternates' => $alternates,
        ];
    }

    /**
     * 一件商品的 SEO 上下文；查不到返回 null（由入口门转成 404 + noindex）。
     * $en=true 时输出英文版（台账 W-051 直译英文名 + W-052 英文页无中文残留）。
     */
    protected function patternSeo(int $id, bool $en = false): ?array
    {
        $p = Product::query()->where('id', $id)->where('status', 1)->first();

        if (!$p) {
            return null;
        }

        // 原始列：name 是中文真名，name_en 是直译英文名。不能用 getAttribute，
        // 否则会受当前 locale 的译文回落影响，中英文两个版本会串。
        $zhName = trim((string) $p->getRawOriginal('name'));
        $enName = trim((string) $p->getRawOriginal('name_en'));
        if ($zhName === '') {
            $zhName = (string) $p->name;
        }
        if ($enName === '') {
            $enName = $zhName;
        }
        $name = $en ? $enName : $zhName;

        $meta = DB::table('pattern_files')->where('product_id', $id)->first();
        $w = $meta->width ?? null;
        $h = $meta->height ?? null;
        $colors = $meta->colors_used ?? null;

        $img = (string) ($p->main_image ?: $p->cover_image ?: '');
        $imgUrl = $img === ''
            ? url('/og-default.jpg')
            : (preg_match('~^https?://~i', $img) ? $img : url($img));

        $price = number_format((float) $p->price, 2, '.', '');
        $zhUrl = url('/shop/pattern/' . $id);
        $enUrl = url('/en/shop/pattern/' . $id);
        $canonical = $en ? $enUrl : $zhUrl;
        // 中英两版互指，搜索引擎才知道这是同一件花型的两副面孔（W-015）
        $alternates = ['zh-CN' => $zhUrl, 'en' => $enUrl, 'x-default' => $zhUrl];

        // 分类名与同类花型：面包屑与正文内链要用。两条按主键的查询，不扫表。
        // 查不到就给 null/空数组，正文会自己省掉这两块，不编造分类。
        $catName = null;
        $siblings = [];
        $catId = (int) ($p->category_id ?? 0);
        if ($catId > 0) {
            $catRow = DB::table('product_categories')->where('id', $catId)->first(['name', 'name_en']);
            if ($catRow) {
                $catEn = trim((string) ($catRow->name_en ?? ''));
                $catName = ($en && $catEn !== '') ? $catEn : (string) $catRow->name;
            }
            $sibRows = Product::query()
                ->where('status', 1)
                ->where('category_id', $catId)
                ->where('id', '!=', $id)
                ->orderByDesc('id')
                ->limit(3)
                ->get(['id', 'name', 'name_en']);
            foreach ($sibRows as $s) {
                $sibZh = trim((string) $s->getRawOriginal('name'));
                $sibEn = trim((string) $s->getRawOriginal('name_en'));
                $siblings[] = [
                    'id'   => (int) $s->id,
                    'name' => ($en && $sibEn !== '') ? $sibEn : $sibZh,
                ];
            }
        }

        // 正文与面包屑共用的一份上下文（W-024）
        $bodyCtx = [
            'id'         => $id,
            'name'       => $name,
            'width'      => $w,
            'height'     => $h,
            'colors'     => $colors,
            'price'      => $price,
            'image'      => $imgUrl,
            'category'   => $catName,
            'homeUrl'    => url($en ? '/en' : '/'),
            'libraryUrl' => url($en ? '/en/shop' : '/shop'),
            'siblings'   => $siblings,
            'bmpUrl'     => 'https://bmp.tllos.com/h5.html',
            'canonical'  => $canonical,
        ];

        if ($en) {
            $size = ($w && $h) ? ($w . '×' . $h . ' px') : '';
            $colorTxt = $colors ? (', ' . $colors . ' colors') : '';

            $title = $name . ($size !== '' ? ' · ' . $size : '') . ' Jacquard BMP Pattern | TLLOS Pattern Library';
            $descFull = $name . ($size !== '' ? ', ' . $size : '') . $colorTxt
                . '. 8-bit indexed BMP pattern, 1 px = 1 needle. Instant download after payment, ready to import into knit CAD.';

            return [
                'title' => $title,
                'description' => mb_substr($descFull, 0, 150),
                'canonical' => $canonical,
                'image' => $imgUrl,
                'ogType' => 'product',
                'robots' => 'index, follow',
                'bodyHtml' => PatternBody::render($bodyCtx, true),
                'lang' => 'en',
                'siteName' => 'TLLOS Pattern Library',
                'locale' => 'en_US',
                'keywords' => 'TLLOS, pattern library, jacquard pattern, BMP pattern, circular knitting machine patterns, knitting design, knit CAD',
                'alternates' => $alternates,
                'jsonLd' => [
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'Product',
                        'name' => $name,
                        'image' => [$imgUrl],
                        'description' => mb_substr($descFull, 0, 300),
                        'sku' => 'TLLOS-P' . str_pad((string) $id, 6, '0', STR_PAD_LEFT),
                        'brand' => ['@type' => 'Brand', 'name' => 'TLLOS'],
                        'inLanguage' => 'en',
                        'offers' => [
                            '@type' => 'Offer',
                            'url' => $canonical,
                            'priceCurrency' => 'CNY',
                            'price' => $price,
                            'availability' => 'https://schema.org/InStock',
                            'itemCondition' => 'https://schema.org/NewCondition',
                        ],
                    ],
                    PatternBody::breadcrumb($bodyCtx, true),
                ],
            ];
        }

        $size = ($w && $h) ? ($w . '×' . $h . ' 像素') : '';
        $colorTxt = $colors ? ('，' . $colors . ' 色') : '';

        $desc = trim((string) ($p->subtitle ?: ''));
        if ($desc === '') {
            $desc = trim((string) preg_replace('~\s+~u', ' ', strip_tags((string) $p->description)));
            $desc = mb_substr($desc, 0, 110);
        }

        $title = $name . ($size !== '' ? ' · ' . $size : '') . ' 针织提花 BMP 花型 | TLLOS 花型库';

        $bits = array_values(array_filter(
            [$name, $size . $colorTxt],
            fn ($v) => trim((string) $v) !== ''
        ));

        $descFull = implode('，', $bits) . '。'
            . ($desc !== '' ? $desc . '。' : '')
            . '8bit BMP 原件，1 像素 = 1 针，付款即下载，可直接导入 CAD 分解。';

        $bodyCtx['desc'] = $desc;

        return [
            'title' => $title,
            'description' => mb_substr($descFull, 0, 150),
            'canonical' => $canonical,
            'image' => $imgUrl,
            'ogType' => 'product',
            'robots' => 'index, follow',
            'bodyHtml' => PatternBody::render($bodyCtx, false),
            'alternates' => $alternates,
            'jsonLd' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Product',
                    'name' => $name,
                    'image' => [$imgUrl],
                    'description' => mb_substr($descFull, 0, 300),
                    'sku' => 'TLLOS-P' . str_pad((string) $id, 6, '0', STR_PAD_LEFT),
                    'brand' => ['@type' => 'Brand', 'name' => 'TLLOS'],
                    'offers' => [
                        '@type' => 'Offer',
                        'url' => $canonical,
                        'priceCurrency' => 'CNY',
                        'price' => $price,
                        'availability' => 'https://schema.org/InStock',
                        'itemCondition' => 'https://schema.org/NewCondition',
                    ],
                ],
                PatternBody::breadcrumb($bodyCtx, false),
            ],
        ];
    }

    /**
     * 后台 SEO 配置（模块 seo）对前台 head 的覆盖。
     *
     * 两条保命规则：
     *   1. 只在 200 的页面上生效。404 已明确 noindex，不能被一条配置洗回 index，
     *      否则「不存在的花型」会变成可收录的空页。
     *   2. 页面自己判了 noindex 的（如已下架），配置也不改它的索引策略。
     */
    private function seoSafe(array $seo, string $path, int $status = 200): array
    {
        if ($status !== 200) {
            return $seo;
        }
        if (stripos((string) ($seo['robots'] ?? ''), 'noindex') !== false) {
            return $seo;
        }

        return SeoPublic::apply($seo, $path);
    }

    private function htmlResponse(string $html, int $status = 200)
    {
        // 入口 HTML 绝不缓存：前端发版后旧 hash 资源会被清掉，缓存住就是白屏
        return response($html, $status)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /** 商城停用时的说明页：仍是内容站的皮，不另起一套样式 */
    protected function closedPage()
    {
        $template = $this->resolver->resolveOr(['shop-off'], 'content.shop-off');

        return response()
            ->view($template, [
                'seoTitle' => '频道暂未开放 · ' . (string) (setting('站点名称') ?: 'TLLOS'),
                'seoDesc'  => '该频道当前未启用。',
                'canonical' => url('/shop'),
                'template' => $template,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }
}
