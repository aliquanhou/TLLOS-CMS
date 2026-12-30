<?php

namespace App\Core\Content;

/**
 * 内容类型注册中心（地基 G-05）
 *
 * 平台内置 post（文章）、page（页面）；任何模块都可以在启动时注册自己的类型，
 * 注册后自动获得同一套 CRUD 与列表能力，不必各自建表。
 *
 * 例：
 *   app(PostTypeManager::class)->register('portfolio', [
 *       'label'      => '作品集',
 *       'taxonomies' => ['portfolio_category'],
 *       'supports'   => ['title', 'content', 'cover'],
 *   ]);
 */
class PostTypeManager
{
    /** @var array<string, array> */
    protected array $types = [];

    /** @var array<string, array> */
    protected array $taxonomies = [];

    public function __construct()
    {
        // 内置类型
        $this->register('post', [
            'label'      => '文章',
            'taxonomies' => ['post_category', 'post_tag'],
            'supports'   => ['title', 'summary', 'content', 'cover', 'seo'],
        ]);

        $this->register('page', [
            'label'      => '页面',
            'taxonomies' => [],
            'supports'   => ['title', 'content', 'cover', 'seo', 'parent'],
            'hierarchical' => true,
        ]);

        // 内置分类法
        $this->registerTaxonomy('post_category', ['label' => '文章分类', 'hierarchical' => true]);
        $this->registerTaxonomy('post_tag', ['label' => '文章标签', 'hierarchical' => false]);

        // 商品：由商城模块声明的内容类型。
        // 商品主体不再只存在于 products 表，而是先是一个 post（post_type=product），
        // 这样它天然获得内容系统的列表、分类、搜索、封面、SEO、状态机能力；
        // 价格/库存/SKU/下载文件等电商专属字段仍由 products 表承载（1:1，同 id）。
        // 这一层是「商城寄生在骨架上」的关键：内容系统不需要知道商品是什么，
        // 只按 post_type 派发；商城模块自己解释 product 的扩展字段。
        $this->register('product', [
            'label'      => '商品',
            'taxonomies' => ['product_cat'],
            'supports'   => ['title', 'summary', 'content', 'cover', 'seo'],
        ]);

        $this->registerTaxonomy('product_cat', ['label' => '商品分类', 'hierarchical' => true]);
    }

    public function register(string $key, array $options = []): void
    {
        $this->types[$key] = array_merge([
            'key'          => $key,
            'label'        => $key,
            'taxonomies'   => [],
            'supports'     => ['title', 'content'],
            'hierarchical' => false,
            'builtin'      => in_array($key, ['post', 'page'], true),
        ], $options, ['key' => $key]);
    }

    public function registerTaxonomy(string $key, array $options = []): void
    {
        $this->taxonomies[$key] = array_merge([
            'key'          => $key,
            'label'        => $key,
            'hierarchical' => true,
        ], $options, ['key' => $key]);
    }

    public function has(string $key): bool
    {
        $this->hydrate();

        return isset($this->types[$key]);
    }

    public function type(string $key): ?array
    {
        $this->hydrate();

        return $this->types[$key] ?? null;
    }

    public function types(): array
    {
        $this->hydrate();

        return $this->types;
    }

    public function taxonomies(): array
    {
        $this->hydrate();

        return $this->taxonomies;
    }

    /** 某个类型允许挂哪些分类法 */
    public function taxonomiesOf(string $type): array
    {
        $this->hydrate();

        $allowed = $this->types[$type]['taxonomies'] ?? [];

        return array_values(array_intersect_key($this->taxonomies, array_flip($allowed)));
    }

    // ------------------------------------------------------------------ 数据库类型

    /** 是否已把 content_types 表里的类型合进来（每个请求只做一次） */
    protected bool $hydrated = false;

    /**
     * 把后台新建的内容类型（content_types 表）并入注册表。
     *
     * 池子里原本只有代码里写死的 post/page/product，后台新建的类型进不来，
     * 结果就是「建了类型但后台没有它的列表、编辑器也不给发内容」。
     * 这里在第一次取类型时补上，表不存在（安装/迁移期）就静默跳过。
     *
     * 只收 status=1 的类型：停用的类型等于不存在，前台路由也随之 404。
     */
    public function hydrate(): void
    {
        if ($this->hydrated) {
            return;
        }
        $this->hydrated = true;

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('content_types')) {
                return;
            }
            $rows = \Illuminate\Support\Facades\DB::table('content_types')
                ->where('status', 1)
                ->orderBy('sort')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            return;
        }

        foreach ($rows as $r) {
            $key = (string) $r->key;
            if ($key === '' || isset($this->types[$key])) {
                continue; // 内置 post/page/product 以代码定义为准
            }
            $supports = $r->supports;
            if (is_string($supports)) {
                $supports = json_decode($supports, true) ?: ['title', 'content'];
            }
            $this->register($key, [
                'label'       => (string) ($r->label ?: $key),
                'supports'    => is_array($supports) ? $supports : ['title', 'content'],
                'builtin'     => (bool) $r->is_builtin,
                'has_archive' => (bool) $r->has_archive,
                'from_db'     => true,
            ]);
        }
    }

    /** 类型定义改动后（同一次请求内继续读）用它放弃已加载的数据库类型 */
    public function flush(): void
    {
        foreach ($this->types as $key => $def) {
            if (!empty($def['from_db'])) {
                unset($this->types[$key]);
            }
        }
        $this->hydrated = false;
    }
}
