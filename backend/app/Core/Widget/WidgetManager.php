<?php

namespace App\Core\Widget;

use App\Models\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

/**
 * 小工具（widget）管理器
 *
 * 三件事：定义「区域」与「类型」、按区域取数据、把每种类型要用的数据先算好交给视图。
 * 视图里不做查询——模板只负责排版，数据口径留在这里，前后台不会各写一套。
 */
class WidgetManager
{
    /** 区域：key => [label, hint, 建议数量] */
    public const AREAS = [
        'sidebar' => [
            'label' => '正文侧栏',
            'hint' => '文章页 / 归档页右侧。建议 2–4 个，多了会压正文。侧栏为空时前台自动单栏，不留空白。',
        ],
        'after_content' => [
            'label' => '正文之后',
            'hint' => '文章正文底部、评论区上方，适合放相关推荐、订阅提示。',
        ],
        'footer1' => [
            'label' => '页脚 第 1 栏',
            'hint' => '全站页脚，一般放站点说明。',
        ],
        'footer2' => [
            'label' => '页脚 第 2 栏',
            'hint' => '全站页脚，一般放内容目录。',
        ],
        'footer3' => [
            'label' => '页脚 第 3 栏',
            'hint' => '全站页脚，一般放链接 / 联系方式。',
        ],
    ];

    /** 类型：key => [label, desc, 字段定义] */
    public const TYPES = [
        'text' => [
            'label' => '文本块',
            'desc' => '一段纯文本，换行保留。适合简介、公告。',
            'fields' => [
                'body' => ['label' => '内容', 'kind' => 'textarea', 'rows' => 6, 'placeholder' => "支持换行，不支持 HTML"],
            ],
        ],
        'links' => [
            'label' => '链接列表',
            'desc' => '友情链接 / 外部入口，一行一条：名称 | 地址 | 说明（说明可省）。',
            'fields' => [
                'links' => ['label' => '链接（一行一条）', 'kind' => 'textarea', 'rows' => 6, 'placeholder' => "福多多针织｜https://fuduoduo.tllos.com｜花型与设备\n中国纺织机械协会｜https://www.ctma.com.cn"],
            ],
        ],
        'recent' => [
            'label' => '最新内容',
            'desc' => '按发布时间取最新的几条内容，自动带链接。',
            'fields' => [
                'limit' => ['label' => '条数', 'kind' => 'number', 'default' => 5, 'min' => 1, 'max' => 20],
                'post_type' => ['label' => '内容类型', 'kind' => 'select', 'default' => 'post', 'options' => ['post' => '文章', 'product' => '花型商品', 'all' => '全部']],
            ],
        ],
        'categories' => [
            'label' => '分类目录',
            'desc' => '按分类列出入口，带条数。',
            'fields' => [
                'taxonomy' => ['label' => '分类法', 'kind' => 'select', 'default' => 'post_category', 'options' => ['post_category' => '文章分类', 'product_cat' => '花型分类']],
            ],
        ],
        'search' => [
            'label' => '搜索框',
            'desc' => '一个跳转到内容归档的搜索框。',
            'fields' => [],
        ],
        // S-02：小工具与内容块打通。这里不是「再养一套内容」，而是把已有内容的正文
        // 直接嵌进边栏——内容改一次，边栏跟着变，不用两边同步维护。
        'block' => [
            'label' => '嵌入内容',
            'desc' => '把某篇内容的正文原样嵌进这个区域（内容块渲染与正文页同源）。',
            'fields' => [
                'post_id' => ['label' => '内容 ID', 'kind' => 'number', 'default' => 0, 'min' => 0],
            ],
        ],
        'html' => [
            'label' => '自定义 HTML',
            'desc' => '高级用法：原样输出 HTML（管理员信任级别，慎用）。',
            'fields' => [
                'html' => ['label' => 'HTML', 'kind' => 'textarea', 'rows' => 8, 'placeholder' => '<div class="x">…</div>'],
            ],
        ],
    ];

    /** 是否有可用组件（区域是否渲染） */
    public function has(string $area): bool
    {
        return count($this->blocks($area)) > 0;
    }

    /**
     * 取某区域的可渲染数据（已按行情景算好 payload）
     *
     * @return array<int,array{id:int,type:string,title:string,payload:array}>
     */
    public function blocks(string $area): array
    {
        $rows = $this->rows($area);
        $out = [];
        foreach ($rows as $row) {
            $payload = $this->payload($row);
            if ($payload === null) {
                continue;
            }
            $out[] = [
                'id' => (int) $row->id,
                'type' => (string) $row->type,
                'title' => (string) ($row->title ?? ''),
                'payload' => $payload,
            ];
        }

        return $out;
    }

    /** 后台列表：按区域分组，附带类型元数据 */
    public function grouped(): array
    {
        $rows = Widget::orderBy('area')->orderBy('sort')->orderBy('id')->get();
        $map = [];
        foreach ($rows as $row) {
            $map[$row->area][] = [
                'id' => (int) $row->id,
                'area' => $row->area,
                'type' => $row->type,
                'title' => (string) ($row->title ?? ''),
                'settings' => $row->settings ?: [],
                'sort' => (int) $row->sort,
                'status' => (int) $row->status,
            ];
        }

        $areas = [];
        foreach (self::AREAS as $key => $def) {
            $areas[] = [
                'key' => $key,
                'label' => $def['label'],
                'hint' => $def['hint'],
                'items' => $map[$key] ?? [],
            ];
        }

        return [
            'areas' => $areas,
            'types' => self::TYPES,
        ];
    }

    /** 清缓存（前台渲染与接口都读这里） */
    public function flush(): void
    {
        Cache::forget('widgets:all');
    }

    protected function rows(string $area): array
    {
        $all = Cache::remember('widgets:all', 120, function () {
            return Widget::where('status', 1)
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->groupBy('area')
                ->map(fn ($g) => $g->all())
                ->all();
        });

        return $all[$area] ?? [];
    }

    /** 每种类型在这里准备数据；返回 null 表示没有内容可显示，整块跳过 */
    protected function payload(Widget $row): ?array
    {
        $s = $row->settings ?: [];

        switch ($row->type) {
            case 'text':
                $body = trim((string) ($s['body'] ?? ''));

                return $body === '' ? null : ['body' => $body];

            case 'html':
                $html = trim((string) ($s['html'] ?? ''));

                return $html === '' ? null : ['html' => $html];

            case 'links':
                $links = $this->parseLinks((string) ($s['links'] ?? ''));

                return $links ? ['links' => $links] : null;

            case 'recent':
                $limit = max(1, min(20, (int) ($s['limit'] ?? 5)));
                $type = (string) ($s['post_type'] ?? 'post');
                $items = $this->recent($type, $limit);

                return $items ? ['items' => $items] : null;

            case 'categories':
                $tax = (string) ($s['taxonomy'] ?? 'post_category');
                $items = $this->categories($tax);

                return $items ? ['items' => $items] : null;

            case 'search':
                return ['action' => '/articles'];

            case 'block':
                return $this->blockPayload((int) ($s['post_id'] ?? 0));

            default:
                return null;
        }
    }

    /**
     * 嵌入内容（S-02）：取某篇已发布内容的正文，按内容块体系渲染
     *
     * 用块渲染器而不是直接吐 HTML，是为了和正文页保持同一份口径：
     * 块以后新增类型（图集、表格、代码），边栏嵌入自动跟着支持。
     */
    protected function blockPayload(int $postId): ?array
    {
        if ($postId <= 0) {
            return null;
        }

        $row = DB::table('posts')
            ->where('id', $postId)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first(['id', 'title', 'slug', 'post_type', 'content_blocks', 'content']);

        if (!$row) {
            return null;
        }

        $blocks = json_decode((string) ($row->content_blocks ?? ''), true);
        $html = is_array($blocks) && $blocks !== []
            ? \App\Core\Content\BlockRenderer::render($blocks, ['base_url' => url('/')])
            : (string) ($row->content ?? '');

        if (trim((string) $html) === '') {
            return null;
        }

        $url = $row->post_type === 'page'
            ? '/page/' . $row->slug
            : '/' . $row->post_type . '/' . $row->slug;

        return [
            'html' => (string) $html,
            'post_id' => (int) $row->id,
            'title' => (string) $row->title,
            'url' => $url,
        ];
    }

    /** 一行一条：名称 | 地址 | 说明 */    protected function parseLinks(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $name = $parts[0] ?? '';
            $url = $parts[1] ?? '';
            if ($name === '' || $url === '') {
                continue;
            }
            // 只放行 http(s) 与站内相对路径，避免 javascript: 之类被塞进 href
            if (!preg_match('#^(https?://|/)#i', $url)) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'url' => $url,
                'desc' => $parts[2] ?? '',
                'external' => str_starts_with($url, 'http'),
            ];
        }

        return $out;
    }

    protected function recent(string $type, int $limit): array
    {
        $q = DB::table('posts')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->where(function ($w) {
                $w->whereNull('published_at')->orWhere('published_at', '<=', now());
            });

        if ($type === 'all') {
            $q->whereIn('post_type', ['post', 'product', 'page']);
        } elseif (in_array($type, ['post', 'product', 'page'], true)) {
            $q->where('post_type', $type);
        } else {
            $q->where('post_type', 'post');
        }

        $rows = $q->orderByDesc('published_at')->orderByDesc('id')->limit($limit)
            ->get(['id', 'post_type', 'title', 'slug', 'published_at']);

        return $rows->map(function ($r) {
            $url = match ($r->post_type) {
                'product' => '/pattern/' . $r->id,
                'page' => '/page/' . $r->slug,
                default => '/post/' . $r->slug,
            };

            return [
                'title' => (string) $r->title,
                'url' => $url,
                'date' => $r->published_at ? date('Y-m-d', strtotime((string) $r->published_at)) : '',
            ];
        })->all();
    }

    protected function categories(string $taxonomy): array
    {
        if (!in_array($taxonomy, ['post_category', 'product_cat'], true)) {
            $taxonomy = 'post_category';
        }

        $rows = DB::table('terms as t')
            ->leftJoin('term_relationships as tr', 'tr.term_id', '=', 't.id')
            ->leftJoin('posts as p', function ($j) {
                $j->on('p.id', '=', 'tr.post_id')
                    ->where('p.status', 1)
                    ->whereNull('p.deleted_at');
            })
            ->where('t.taxonomy', $taxonomy)
            ->groupBy('t.id', 't.name', 't.slug', 't.sort')
            ->orderBy('t.sort')
            ->orderBy('t.id')
            ->select('t.name', 't.slug', DB::raw('count(p.id) as cnt'))
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'name' => (string) $r->name,
                'url' => '/articles?type=' . ($taxonomy === 'product_cat' ? 'product' : 'post') . '&category=' . urlencode((string) $r->slug),
                'count' => (int) $r->cnt,
            ];
        }

        return $out;
    }
}
