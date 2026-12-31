<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use App\Modules\Content\Support\LandingPages;
use App\Modules\Seo\Support\SeoPublic;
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
                // 图片扩展：花型详情页的最大流量入口是图片搜索（W-025）。
                // 文件真的在盘上才提交——把 404 的图塞进 sitemap 只会拉低整站信任。
                $imgLoc = self::patternImage($base, (int) $row->id);
                // 同一件花型有中英两个规范地址，两个都要能被单独抓取（W-014）
                $urls[] = [
                    'loc'      => $base . '/shop/pattern/' . $row->id,
                    'lastmod'  => $lastmod,
                    'freq'     => 'daily',
                    'priority' => '0.7',
                    'images'   => $imgLoc ? [$imgLoc] : [],
                ];
                $urls[] = [
                    'loc'      => $base . '/en/shop/pattern/' . $row->id,
                    'lastmod'  => $lastmod,
                    'freq'     => 'daily',
                    'priority' => '0.6',
                    'images'   => $imgLoc ? [$imgLoc] : [],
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

        // 花型列表页：站内导航实际都指 /shop/patterns，真正的流量入口在这里，
        // 不在 sitemap 里就只能靠内链被发现（2026-12-31）。中文一份、英文一份。
        array_splice($urls, 3, 0, [[
            'loc'      => $base . '/shop/patterns',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '0.9',
        ], [
            'loc'      => $base . '/en/shop/patterns',
            'lastmod'  => date('c'),
            'freq'     => 'daily',
            'priority' => '0.8',
        ]]);

        // 行业场景页与产区页（2026-12-31）：u 由服务端直出、有自指 canonical 与 hreflang，
        // 不从 sitemap 递进去就只能等内链慢慢传权重。slug 直接从数据源取，不在这里手抄一份名单。
        $landingUrls = [];
        foreach ([['industries', array_keys(LandingPages::industries())],
                  ['regions', array_keys(LandingPages::provinces())]] as [$kind, $slugs]) {
            $landingUrls[] = [
                'loc'      => $base . '/shop/' . $kind,
                'lastmod'  => date('c'),
                'freq'     => 'weekly',
                'priority' => '0.6',
            ];
            $landingUrls[] = [
                'loc'      => $base . '/en/shop/' . $kind,
                'lastmod'  => date('c'),
                'freq'     => 'weekly',
                'priority' => '0.5',
            ];
            foreach ($slugs as $slug) {
                $landingUrls[] = [
                    'loc'      => $base . '/shop/' . $kind . '/' . $slug,
                    'lastmod'  => date('c'),
                    'freq'     => 'weekly',
                    'priority' => '0.6',
                ];
                $landingUrls[] = [
                    'loc'      => $base . '/en/shop/' . $kind . '/' . $slug,
                    'lastmod'  => date('c'),
                    'freq'     => 'weekly',
                    'priority' => '0.5',
                ];
            }
        }
        array_splice($urls, 3 + count($staticUrls), 0, $landingUrls);

        // 后台 SEO 配置（模块 seo）生效：设了 noindex 的路径、被 301 掉的来源路径
        // 一律从 sitemap 剔掉——把 noindex 页塞进 sitemap 是自相矛盾的信号
        $excludes = SeoPublic::sitemapExcludes();
        if ($excludes['noindex'] !== [] || $excludes['redirect'] !== []) {
            $urls = array_values(array_filter($urls, static function (array $u) use ($excludes): bool {
                $p = parse_url((string) $u['loc'], PHP_URL_PATH);

                return ! SeoPublic::isExcluded(is_string($p) ? $p : '/', $excludes);
            }));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
            . ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        foreach ($urls as $u) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1) . "</loc>\n";
            if ($u['lastmod']) {
                $xml .= '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
            }
            $xml .= '    <changefreq>' . $u['freq'] . "</changefreq>\n";
            $xml .= '    <priority>' . $u['priority'] . "</priority>\n";
            // image:loc 必填；没有图片的 URL 不输出 image 节点，保持 XML 合法
            foreach (($u['images'] ?? []) as $imageLoc) {
                if (!is_string($imageLoc) || $imageLoc === '') {
                    continue;
                }
                $xml .= "    <image:image>\n";
                $xml .= '      <image:loc>' . htmlspecialchars($imageLoc, ENT_XML1) . "</image:loc>\n";
                $xml .= "    </image:image>\n";
            }
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * 花型封面图的公开地址；文件不存在返回 null。
     * 命名规则与 PatternPreviewController::meta 的 web_preview 一致（p{id}.jpg）。
     *
     * 注意：SaaS 下图片落在**租户**站点根（nginx root），不在 core/public，
     * 所以先按 DOCUMENT_ROOT 查（承接该请求的站点根），再退回 public_path()。
     * 2026-12-31 实测：core/public/images 下 0 张，租户 public 下 3501 张。
     */
    private static function patternImage(string $base, int $id): ?string
    {
        $rel = '/images/patterns/gallery/p' . $id . '.jpg';

        $roots = [];
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : '';
        if ($docRoot !== '') {
            $roots[] = rtrim($docRoot, '/');
        }
        $roots[] = rtrim(public_path(), '/');

        foreach ($roots as $root) {
            if ($root !== '' && file_exists($root . $rel)) {
                return $base . $rel;
            }
        }

        return null;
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
