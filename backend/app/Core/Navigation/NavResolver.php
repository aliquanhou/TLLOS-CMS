<?php

namespace App\Core\Navigation;

use App\Core\Module\ModuleManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 站点菜单解析（S-01）
 *
 * 菜单项只存「指向什么」（type + object_id / url），真实 URL 在渲染时统一算出来。
 * 这样内容换 slug、分类改名、商城模块停用，菜单都不会留死链。
 * （把 URL 在保存时烤进库的做法，一改就 404。）
 *
 * 支持的目标类型：
 *   home      首页
 *   post      任意内容（按 post_type 自动走 /{type}/{slug}）
 *   page      页面
 *   term      分类法词条（分类、标签等一切 taxonomy）
 *   author    作者归档
 *   date      日期归档（url 里存 2026 或 2026-12）
 *   search    搜索结果页（url 里存关键词）
 *   archive   归档总览
 *   shop      商城入口（模块停用则不输出）
 *   link      站内相对链接
 *   custom    任意 URL
 */
class NavResolver
{
    public const TYPES = [
        'home', 'post', 'page', 'term', 'author', 'date', 'search', 'archive', 'shop', 'link', 'custom',
    ];

    /** type => 中文名，后台下拉直接用 */
    public const TYPE_LABELS = [
        'home'    => '首页',
        'post'    => '内容（文章/商品等）',
        'page'    => '页面',
        'term'    => '分类 / 标签',
        'author'  => '作者归档',
        'date'    => '日期归档',
        'search'  => '搜索结果',
        'archive' => '归档总览',
        'shop'    => '商城首页',
        'link'    => '站内链接',
        'custom'  => '自定义 URL',
    ];

    /** 读一套菜单的树（带 url），60 秒缓存，改菜单会主动 bump */
    public function tree(string $key, bool $withFallback = true): array
    {
        if (!Schema::hasTable('nav_menus') || !Schema::hasTable('nav_items')) {
            return $withFallback ? $this->fallback() : [];
        }

        $rows = Cache::remember('tllos:navtree:' . $key, 60, function () use ($key) {
            $menu = DB::table('nav_menus')->where('key', $key)->first();
            if (!$menu) {
                return [];
            }

            return DB::table('nav_items')
                ->where('menu_id', $menu->id)
                ->where('status', 1)
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();
        });

        if (empty($rows)) {
            return $withFallback ? $this->fallback() : [];
        }

        $tree = $this->build($rows, 0);

        // 模块停用时，指向该模块的菜单项自动隐身（不是删掉配置）
        return $this->filterUnavailable($tree);
    }

    /** 把一个菜单项解析成 URL（不改库，纯计算） */
    public function urlFor(array $item): string
    {
        $type = (string) ($item['type'] ?? 'custom');
        $id = (int) ($item['object_id'] ?? 0);
        $raw = trim((string) ($item['url'] ?? ''));

        try {
            switch ($type) {
                case 'home':
                    return '/';

                case 'archive':
                    return '/archive';

                case 'shop':
                    return '/shop';

                case 'search':
                    return '/search' . ($raw !== '' ? '?q=' . rawurlencode($raw) : '');

                case 'date':
                    // url 里存 2026 或 2026-12
                    $parts = array_values(array_filter(explode('-', $raw)));
                    if (!$parts) {
                        return '/archive';
                    }
                    $url = '/date/' . (int) $parts[0];
                    if (!empty($parts[1])) {
                        $url .= '/' . (int) $parts[1];
                    }

                    return $url;

                case 'author':
                    return $id > 0 ? '/author/' . $id : '/';

                case 'term':
                    $term = $id > 0 ? DB::table('terms')->where('id', $id)->first() : null;

                    return $term ? '/taxonomy/' . $term->taxonomy . '/' . $term->slug : '#';

                case 'post':
                case 'page':
                    $post = $id > 0 ? DB::table('posts')->where('id', $id)->whereNull('deleted_at')->first() : null;
                    if (!$post) {
                        return '#';
                    }
                    $postType = (string) $post->post_type;
                    if ($postType === 'page') {
                        return '/page/' . $post->slug;
                    }
                    if ($postType === 'post') {
                        return '/post/' . $post->slug;
                    }

                    // 自定义内容类型：/{type}/{slug}
                    return '/' . $postType . '/' . $post->slug;

                case 'custom':
                    return $raw !== '' ? $raw : '#';

                case 'link':
                default:
                    if ($raw === '') {
                        return '#';
                    }

                    return str_starts_with($raw, 'http') || str_starts_with($raw, '/') ? $raw : '/' . ltrim($raw, '/');
            }
        } catch (Throwable $e) {
            return '#';
        }
    }

    /** 某个菜单项是否指向当前页面（给导航加 aria-current / 高亮） */
    public function isActive(array $item, ?string $currentUrl = null): bool
    {
        $url = $this->urlFor($item);
        if ($url === '' || $url === '#' || $url === '/') {
            return $currentUrl === $url;
        }
        $currentUrl = $currentUrl ?? '/' . ltrim(request()->path(), '/');

        return str_starts_with($currentUrl, $url);
    }

    /** 后台编辑用：把内容/词条列表压缩成可选项（避免前端再打三个接口） */
    public function options(): array
    {
        $posts = [];
        if (Schema::hasTable('posts')) {
            $posts = DB::table('posts')
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->limit(300)
                ->get(['id', 'title', 'post_type', 'slug'])
                ->map(fn ($p) => [
                    'id'    => (int) $p->id,
                    'type'  => (string) $p->post_type,
                    'label' => $p->title . '（' . $p->post_type . '）',
                ])
                ->all();
        }

        $terms = [];
        if (Schema::hasTable('terms')) {
            $terms = DB::table('terms')
                ->orderBy('taxonomy')
                ->orderBy('sort')
                ->limit(300)
                ->get(['id', 'name', 'taxonomy'])
                ->map(fn ($t) => [
                    'id'    => (int) $t->id,
                    'type'  => (string) $t->taxonomy,
                    'label' => $t->name . '（' . $t->taxonomy . '）',
                ])
                ->all();
        }

        return [
            'types'   => self::TYPES,
            'labels'  => self::TYPE_LABELS,
            'posts'   => $posts,
            'terms'   => $terms,
            'presets' => [
                ['type' => 'home', 'title' => '首页'],
                ['type' => 'archive', 'title' => '归档'],
                ['type' => 'shop', 'title' => '花型商城'],
            ],
        ];
    }

    /** 菜单变动后让树缓存与整页缓存都失效 */
    public function flush(?string $key = null): void
    {
        if ($key !== null) {
            Cache::forget('tllos:navtree:' . $key);
        } else {
            try {
                foreach (DB::table('nav_menus')->pluck('key') as $k) {
                    Cache::forget('tllos:navtree:' . $k);
                }
            } catch (Throwable $e) {
                // 表还不存在时忽略
            }
        }

        \App\Core\Content\ContentVersion::bump('nav');
    }

    // ---------------------------------------------------------------- 内部

    protected function build(array $rows, int $parentId): array
    {
        $out = [];
        foreach ($rows as $row) {
            if ((int) ($row['parent_id'] ?? 0) !== $parentId) {
                continue;
            }
            $row['url'] = $this->urlFor($row);
            $row['children'] = $this->build($rows, (int) $row['id']);
            $out[] = $row;
        }

        return $out;
    }

    protected function filterUnavailable(array $items): array
    {
        $mallOn = true;
        try {
            $mallOn = app(ModuleManager::class)->isEnabled('shop');
        } catch (Throwable $e) {
            $mallOn = true;
        }

        $out = [];
        foreach ($items as $item) {
            if (($item['type'] ?? '') === 'shop' && !$mallOn) {
                continue;
            }
            if (!empty($item['children'])) {
                $item['children'] = $this->filterUnavailable($item['children']);
            }
            $out[] = $item;
        }

        return $out;
    }

    /** 后台还没配菜单时，别让前台光秃秃——给一套兜底项 */
    protected function fallback(): array
    {
        $items = [
            ['title' => '内容', 'type' => 'link', 'url' => '/articles', 'target' => '_self', 'children' => []],
            ['title' => '归档', 'type' => 'archive', 'url' => '/archive', 'target' => '_self', 'children' => []],
            ['title' => '使用帮助', 'type' => 'link', 'url' => '/page/help', 'target' => '_self', 'children' => []],
            ['title' => '关于', 'type' => 'link', 'url' => '/page/about', 'target' => '_self', 'children' => []],
        ];

        $mallOn = true;
        try {
            $mallOn = app(ModuleManager::class)->isEnabled('shop');
        } catch (Throwable $e) {
            $mallOn = true;
        }

        if ($mallOn) {
            array_splice($items, 1, 0, [[
                'title' => '花型商城', 'type' => 'shop', 'url' => '/shop', 'target' => '_self', 'children' => [],
            ]]);
        }

        return $items;
    }
}
