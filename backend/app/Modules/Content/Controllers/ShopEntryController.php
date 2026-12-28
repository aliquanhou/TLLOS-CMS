<?php

namespace App\Modules\Content\Controllers;

use App\Core\Module\ModuleManager;
use App\Core\Theme\TemplateResolver;
use App\Modules\Content\Support\SeoShell;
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

        // 商品详情页：把壳填成一张能被读懂的页面
        if (preg_match('~^/shop/pattern/(\d+)/?$~', $request->getPathInfo(), $m)) {
            $seo = $this->patternSeo((int) $m[1]);

            if ($seo === null) {
                // 不存在或已下架：壳照常给前端（前端自己渲染 404 页），但状态码与索引策略如实
                $html = SeoShell::render($html, [
                    'title' => '花型不存在 · TLLOS 花型库',
                    'description' => '该花型不存在或已下架，可在 TLLOS 花型库浏览全部在售提花 BMP。',
                    'canonical' => url('/shop'),
                    'image' => url('/og-default.jpg'),
                    'robots' => 'noindex, follow',
                ]);

                return $this->htmlResponse($html, 404);
            }

            $html = SeoShell::render($html, $seo);
        }

        return $this->htmlResponse($html);
    }

    /**
     * 一件商品的 SEO 上下文；查不到返回 null（由入口门转成 404 + noindex）。
     */
    protected function patternSeo(int $id): ?array
    {
        $p = Product::query()->where('id', $id)->where('status', 1)->first();

        if (!$p) {
            return null;
        }

        $meta = DB::table('pattern_files')->where('product_id', $id)->first();
        $w = $meta->width ?? null;
        $h = $meta->height ?? null;
        $colors = $meta->colors_used ?? null;

        $size = ($w && $h) ? ($w . '×' . $h . ' 像素') : '';
        $colorTxt = $colors ? ('，' . $colors . ' 色') : '';

        $img = (string) ($p->main_image ?: $p->cover_image ?: '');
        $imgUrl = $img === ''
            ? url('/og-default.jpg')
            : (preg_match('~^https?://~i', $img) ? $img : url($img));

        $desc = trim((string) ($p->subtitle ?: ''));
        if ($desc === '') {
            $desc = trim((string) preg_replace('~\s+~u', ' ', strip_tags((string) $p->description)));
            $desc = mb_substr($desc, 0, 110);
        }

        $price = number_format((float) $p->price, 2, '.', '');
        $canonical = url('/shop/pattern/' . $id);

        $title = $p->name . ($size !== '' ? ' · ' . $size : '') . ' 针织提花 BMP 花型 | TLLOS 花型库';

        $bits = array_values(array_filter(
            [$p->name, $size . $colorTxt],
            fn ($v) => trim((string) $v) !== ''
        ));

        $descFull = implode('，', $bits) . '。'
            . ($desc !== '' ? $desc . '。' : '')
            . '8bit BMP 原件，1 像素 = 1 针，付款即下载，可直接导入 CAD 分解。';

        $body = '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:760px;margin:0 auto;padding:28px 20px;color:#1b1b1b">'
            . '<h1 style="font-size:20px;margin:0 0 10px">' . e($p->name) . '</h1>'
            . '<p style="margin:0 0 6px">' . e(ltrim($size . $colorTxt, '，')) . ' · 8bit BMP 原件 · 1 像素 = 1 针</p>'
            . '<p style="margin:0 0 6px">价格 ¥' . $price . '，付款即下载原文件，可直接导入 CAD 分解。</p>'
            . ($desc !== '' ? '<p style="margin:0">' . e($desc) . '</p>' : '')
            . '</div>';

        return [
            'title' => $title,
            'description' => mb_substr($descFull, 0, 150),
            'canonical' => $canonical,
            'image' => $imgUrl,
            'ogType' => 'product',
            'robots' => 'index, follow',
            'bodyHtml' => $body,
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $p->name,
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
        ];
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
