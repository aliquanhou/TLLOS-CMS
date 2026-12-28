<?php

namespace App\Core\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 页面 meta 与结构化数据（O-02 / O-03）
 *
 * 一个页面该有什么 meta，不该由每个主题各写一遍。这里按「页面属于哪一类」统一推断：
 *   首页 → WebSite + SearchAction
 *   内容页 → Article（商品再加 Product/Offer） + BreadcrumbList
 *   列表/归档页 → CollectionPage + ItemList
 *   搜索页 → noindex
 *
 * 视图只消费结果：head.blade.php 读 $seoTllos，主题想改就覆盖 partials.head。
 */
class SeoBuilder
{
    public function resolve(Request $request, array $vars = []): array
    {
        // 设置项的键在不同版本里叫法不同（中文键 / snake_case 键），这里按同一口径回退，
        // 避免出现「页面标题有名字、meta 里却是 TLLOS」这种割裂。
        $site = (string) (setting('站点名称') ?: setting('site_name') ?: config('app.name') ?: 'TLLOS');
        $suffix = (string) (setting('站点副标题') ?: setting('site_slogan') ?: '');
        $base = $this->origin($request);

        $siteTitle = $suffix !== '' ? $site . ' · ' . $suffix : $site;

        // 站点描述常常只填了个名字、或干脆没填；这种「描述」对 SEO 等于没有，兜一层
        $siteDesc = trim((string) (setting('站点描述') ?: setting('site_description') ?: ''));
        if (mb_strlen($siteDesc) < 10) {
            $siteDesc = $siteTitle;
        }

        $seo = [
            'title' => $siteTitle,
            'description' => $siteDesc,
            'canonical' => $base . $request->getPathInfo(),
            'og_type' => 'website',
            'og_image' => null,
            'robots' => 'index,follow',
            'jsonld' => [],
            'twitter_card' => null,
        ];

        $path = trim($request->path(), '/');

        // 1) 内容页：视图把 $post / $article / $item 传了进来就用它，否则按 slug 查
        $row = $this->pickPost($vars);
        if (!$row) {
            $row = $this->postFromPath($path);
        }

        if ($row) {
            return $this->forPost($seo, $row, $request, $site, $base);
        }

        // 2) 首页
        if ($path === '' || $path === '/') {
            $seo['og_type'] = 'website';
            $seo['jsonld'][] = [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $site,
                'url' => $base . '/',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $base . '/search?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ];

            return $seo;
        }

        // 3) 搜索页不索引
        if (str_starts_with($path, 'search')) {
            $seo['robots'] = 'noindex,follow';
            $q = (string) $request->input('q', '');
            $seo['title'] = '搜索' . ($q !== '' ? '：' . $q : '') . ' · ' . $site;

            return $seo;
        }

        // 4) 列表/归档：ItemList 只放前 10 条（再多对搜索没意义，只增体积）
        $seo['og_type'] = 'website';
        $seo['title'] = $this->listTitle($path) . ' · ' . $site;

        // 描述不能停在站点名上（"站点名 · 副标题"在搜索结果里等于没写）。
        // 站主填了「站点描述」就用它，没填就按页面类型给一句能说清"这页是什么"的描述。
        if (trim((string) $seo['description']) === '' || $seo['description'] === $siteTitle) {
            $seo['description'] = $this->listDescription($path, $siteTitle);
        }

        $items = $this->listItemsFromVars($vars);
        if ($items !== []) {
            $seo['jsonld'][] = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'itemListElement' => array_map(fn ($it, $i) => [
                    '@type' => 'ListItem',
                    'position' => $i + 1,
                    'name' => $it['title'],
                    'url' => $base . '/' . ltrim($it['path'], '/'),
                ], $items, array_keys($items)),
            ];
        }

        return $seo;
    }

    // ------------------------------------------------------------------ 内部

    protected function forPost(array $seo, $row, Request $request, string $site, string $base): array
    {
        $row = is_array($row) ? (object) $row : $row;

        // C-09：受密码保护的内容，锁外面只能看到标题。
        // 绝不能把正文/摘要写进 meta 与 JSON-LD——那等于把机密贴在门上。
        if ((string) ($row->password ?? '') !== '') {
            $title = (string) ($row->title ?? '');
            $seo['title'] = '受保护的内容 · ' . $title . ' · ' . $site;
            $seo['description'] = '该内容需要密码才能查看';
            $seo['robots'] = 'noindex,nofollow';
            $seo['og_type'] = 'website';
            $seo['canonical'] = '';
            $seo['jsonld'] = [];

            return $seo;
        }

        $title = (string) ($row->seo_title ?? '') ?: (string) ($row->title ?? '');
        $desc = (string) ($row->seo_description ?? '')
            ?: (string) ($row->summary ?? '')
            ?: mb_substr(trim(strip_tags((string) ($row->content ?? ''))), 0, 150);

        $seo['title'] = $title . ' · ' . $site;
        $seo['description'] = $desc;
        $seo['og_type'] = ($row->post_type ?? 'post') === 'post' ? 'article' : 'website';
        $seo['twitter_card'] = 'summary_large_image';

        $slug = (string) ($row->slug ?? '');
        $type = (string) ($row->post_type ?? 'post');
        $pagePath = $type === 'page' ? '/page/' . $slug : ($type === 'post' ? '/post/' . $slug : '/' . $type . '/' . $slug);
        $seo['canonical'] = $base . $pagePath;

        if (!empty($row->cover_media_id)) {
            $seo['og_image'] = $base . '/attachment/' . (int) $row->cover_media_id;
        }

        $seo['jsonld'][] = array_filter([
            '@context' => 'https://schema.org',
            '@type' => (string) ($row->post_type ?? 'post') === 'product' ? 'Product' : 'Article',
            'headline' => $title,
            'description' => $desc,
            'datePublished' => $row->published_at ?? null,
            'dateModified' => $row->updated_at ?? null,
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $seo['canonical']],
            'image' => $seo['og_image'] ? [$seo['og_image']] : null,
        ], fn ($v) => $v !== null && $v !== '');

        // 面包屑：首页 → 类型 → 当前
        $crumbs = [
            ['name' => '首页', 'url' => $base . '/'],
        ];
        $typeLabels = ['post' => '文章', 'page' => '页面', 'product' => '花型'];
        if ($type !== 'page') {
            $crumbs[] = ['name' => $typeLabels[$type] ?? $type, 'url' => $base . '/' . ($type === 'post' ? 'articles' : $type)];
        }
        $crumbs[] = ['name' => $title, 'url' => $seo['canonical']];

        $seo['jsonld'][] = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($c, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $c['name'],
                'item' => $c['url'],
            ], $crumbs, array_keys($crumbs)),
        ];

        return $seo;
    }

    /** 视图已经查过内容时直接复用，避免同一页查两次库 */
    protected function pickPost(array $vars): ?object
    {
        // 只有「单篇详情页」才接受变量嗅探。
        // 列表页与首页的视图里 foreach ($posts as $post) 跑完后 $post 会残留成最后一篇文章，
        // get_defined_vars() 会把这具残骸当成"当前页内容"，于是 /articles、/ 的 meta description
        // 被串成某一篇文章的摘要（实测：/articles 串到 post#1、首页串到 post#2 的 summary）。
        if (!$this->isSinglePath((string) request()->path())) {
            return null;
        }

        foreach (['post', 'article', 'content', 'item', 'row'] as $k) {
            $v = $vars[$k] ?? null;
            if (is_object($v) && isset($v->slug)) {
                return $v;
            }
            if (is_array($v) && isset($v['slug'])) {
                return (object) $v;
            }
        }

        return null;
    }

    protected function postFromPath(string $path): ?object
    {
        if ($path === '') {
            return null;
        }

        // /post/{slug} · /page/{slug} · /{type}/{slug}
        $segs = explode('/', $path);
        if (count($segs) !== 2) {
            return null;
        }

        [$first, $slug] = $segs;
        if (!preg_match('/^[a-z0-9_-]+$/i', $slug)) {
            return null;
        }

        // 只有内容类型前缀才可能指向一篇内容。
        // articles / archive / shop 是入口页与列表页，/articles/{slug}、/shop/{any} 都不存在，
        // 把它们放进白名单会让 /articles/xxx 之类的路径被误当成内容页并泄漏文章摘要。
        $allowedPrefix = in_array($first, ['post', 'page', 'product'], true);
        if (!$allowedPrefix) {
            // 可能是自定义类型的 /{type}/{slug}
            $exists = DB::table('content_types')->where('key', $first)->exists();
            if (!$exists) {
                return null;
            }
        }

        return DB::table('posts')
            ->where('slug', $slug)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();
    }

    protected function listItemsFromVars(array $vars): array
    {
        foreach (['posts', 'list', 'items', 'rows'] as $k) {
            $v = $vars[$k] ?? null;
            if (!is_iterable($v)) {
                continue;
            }
            $out = [];
            foreach ($v as $row) {
                $r = is_array($row) ? (object) $row : $row;
                if (!isset($r->slug)) {
                    continue;
                }
                $t = (string) ($r->post_type ?? 'post');
                $prefix = $t === 'post' ? '/post/' : ($t === 'page' ? '/page/' : '/' . $t . '/');
                $out[] = ['title' => (string) ($r->title ?? ''), 'path' => $prefix . $r->slug];
                if (count($out) >= 10) {
                    break;
                }
            }
            if ($out !== []) {
                return $out;
            }
        }

        return [];
    }

    protected function listTitle(string $path): string
    {
        return match ($path) {
            'articles' => '文章',
            'archive' => '归档总览',
            'shop' => '花型图库',
            default => str_starts_with($path, 'taxonomy/') ? '分类归档' : (str_starts_with($path, 'date/') ? '时间归档' : '列表'),
        };
    }

    /** 列表/归档页的描述：让搜索结果的摘要说的是"这一页是什么"，而不是站点名复读 */
    protected function listDescription(string $path, string $siteTitle): string
    {
        if (str_starts_with($path, 'taxonomy/')) {
            return '按分类与标签浏览 ' . $siteTitle . ' 的全部内容。';
        }
        if (str_starts_with($path, 'date/')) {
            return '按年月浏览 ' . $siteTitle . ' 的历史内容。';
        }
        if (str_starts_with($path, 'author/')) {
            return $siteTitle . ' 的作者文章归档。';
        }
        if (str_starts_with($path, 'search')) {
            return '在 ' . $siteTitle . ' 站内搜索内容。';
        }

        return match ($path) {
            'articles' => $siteTitle . ' 的文章归档：工艺、图案与上机要点。',
            'archive' => $siteTitle . ' 的内容总览：按分类、时间与作者浏览全部内容。',
            'shop' => $siteTitle . ' 花型图库。',
            default => $siteTitle . ' 内容列表。',
        };
    }

    /**
     * 当前路径是否指向「一篇内容」（形如 /post/{slug}、/page/{slug}、/{type}/{slug}）。
     * pickPost() 用它挡住列表页的循环残留变量。
     */
    protected function isSinglePath(string $path): bool
    {
        $segs = array_values(array_filter(explode('/', trim($path, '/')), fn ($s) => $s !== ''));
        if (count($segs) !== 2) {
            return false;
        }

        [$first, $slug] = $segs;
        if (preg_match('/^[a-z0-9_-]+$/i', $slug) !== 1) {
            return false;
        }
        if (in_array($first, ['post', 'page', 'product'], true)) {
            return true;
        }

        try {
            return DB::table('content_types')->where('key', $first)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function origin(Request $request): string
    {
        $origin = (string) (setting('站点域名') ?: '');
        if ($origin !== '') {
            return rtrim($origin, '/');
        }

        return $request->getSchemeAndHttpHost();
    }

    /** 把 jsonld 数组渲染成 script 标签（多条时逐个输出） */
    public static function renderJsonLd(array $blocks): string
    {
        $out = '';
        foreach ($blocks as $b) {
            $json = json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                continue;
            }
            $out .= '<script type="application/ld+json">' . $json . '</script>' . "\n";
        }

        return $out;
    }
}
