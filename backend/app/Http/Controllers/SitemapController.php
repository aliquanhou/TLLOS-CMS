<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * 站点地图与 robots（W-07）
 *
 * 只输出已发布（status=1）且未删除的内容；私有（5）与定时（4）一律不进 sitemap。
 * URL 规则与前台保持一致：文章/页面走 /post/{slug}、/page/{slug}，
 * 商品走 /shop/pattern/{id}（2026-12-29 修正：原 /product/{id} 是死路由，实测 404）。
 */
class SitemapController extends Controller
{
    private const LIMIT = 5000;

    public function index(): Response
    {
        $base = rtrim(request()->getSchemeAndHttpHost(), '/');

        $urls = [];

        $rows = DB::table('posts')
            ->whereNull('deleted_at')
            ->where('status', 1)
            ->whereIn('post_type', ['post', 'page', 'product'])
            ->orderByDesc('updated_at')
            ->limit(self::LIMIT)
            ->get(['id', 'post_type', 'slug', 'updated_at']);

        foreach ($rows as $row) {
            $lastmod = $row->updated_at ? date('c', strtotime($row->updated_at)) : null;

            if ($row->post_type === 'product') {
                // 同一件花型有中英两个规范地址，两个都要能被单独抓取（W-014）
                $urls[] = [
                    'loc'      => $base . '/shop/pattern/' . $row->id,
                    'lastmod'  => $lastmod,
                    'freq'     => 'daily',
                    'priority' => '0.7',
                ];
                $urls[] = [
                    'loc'      => $base . '/en/shop/pattern/' . $row->id,
                    'lastmod'  => $lastmod,
                    'freq'     => 'daily',
                    'priority' => '0.6',
                ];
                continue;
            }

            if ($row->post_type === 'page') {
                $loc = $base . '/page/' . $row->slug;
                $priority = '0.6';
                $freq = 'weekly';
            } else {
                $loc = $base . '/post/' . $row->slug;
                $priority = '0.8';
                $freq = 'weekly';
            }

            $urls[] = [
                'loc'      => $loc,
                'lastmod'  => $lastmod,
                'freq'     => $freq,
                'priority' => $priority,
            ];
        }

        array_unshift($urls, [
            'loc'      => $base . '/',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '1.0',
        ]);

        // 商城是独立频道，入口页必须自己进 sitemap，否则爬虫从首页探不到
        array_splice($urls, 1, 0, [[
            'loc'      => $base . '/shop',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '0.9',
        ], [
            'loc'      => $base . '/en/shop',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '0.9',
        ], [
            // 免费花型库：唯一一处能让人什么都不填就拿到源文件的页面，最值得被搜到
            'loc'      => $base . '/shop/free',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '0.8',
        ], [
            'loc'      => $base . '/en/shop/free',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '0.8',
        ]]);

        // 公开内容页：这些页已有独立标题与自指 canonical（ShopEntryController::pageSeo），
        // 不列进来就只能靠内链被发现。中英各一份，与 hreflang 对应。
        $staticPages = ['home', 'help', 'about', 'contact', 'agreement/user', 'agreement/privacy'];
        $staticUrls = [];
        foreach ($staticPages as $slug) {
            $staticUrls[] = [
                'loc'      => $base . '/shop/' . $slug,
                'lastmod'  => date('c'),
                'freq'     => 'weekly',
                'priority' => '0.5',
            ];
            $staticUrls[] = [
                'loc'      => $base . '/en/shop/' . $slug,
                'lastmod'  => date('c'),
                'freq'     => 'weekly',
                'priority' => '0.5',
            ];
        }
        array_splice($urls, 3, 0, $staticUrls);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            if ($u['lastmod']) {
                $xml .= '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
            }
            $xml .= '    <changefreq>' . $u['freq'] . "</changefreq>\n";
            $xml .= '    <priority>' . $u['priority'] . "</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $base = rtrim(request()->getSchemeAndHttpHost(), '/');

        $lines = [
            'User-agent: *',
            'Disallow: /admin/',
            'Disallow: /api/',
            'Allow: /',
            '',
            'Sitemap: ' . $base . '/sitemap.xml',
        ];

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
