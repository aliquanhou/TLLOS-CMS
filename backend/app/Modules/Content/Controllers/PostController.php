<?php

namespace App\Modules\Content\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Content\PostTypeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 前台内容接口（地基 G-05）
 *
 * 文章、页面、以及模块注册的自定义类型都走同一套读接口。
 * 只返回已发布（status=1）内容。
 */
class PostController extends BaseController
{
    /** 列表：GET /api/v1/posts?type=post&category=slug&keyword=&page=1&page_size=10 */
    public function index(Request $request)
    {
        $type = (string) $request->input('type', 'post');
        $manager = app(PostTypeManager::class);

        if (!$manager->has($type)) {
            return $this->error('未知的内容类型：' . $type, 404);
        }

        $pageSize = min(max((int) $request->input('page_size', 10), 1), 50);

        $query = DB::table('posts')
            ->where('post_type', $type)
            ->where('status', 1)
            ->whereNull('deleted_at');

        if ($category = $request->input('category')) {
            // 分类法按内容类型推断：文章走 post_category，商品走 product_cat。
            // 也可用 taxonomy 参数显式指定，便于以后加新类型。
            $defaultTaxonomy = $type === 'product' ? 'product_cat' : 'post_category';
            $taxonomy = (string) $request->input('taxonomy', $defaultTaxonomy);

            $termId = DB::table('terms')
                ->where('taxonomy', $taxonomy)
                ->where('slug', $category)
                ->value('id');

            if (!$termId) {
                return $this->success(['list' => [], 'total' => 0, 'page' => 1, 'page_size' => $pageSize]);
            }

            $query->whereIn('id', function ($q) use ($termId) {
                $q->select('post_id')->from('term_relationships')->where('term_id', $termId);
            });
        }

        if ($kw = trim((string) $request->input('keyword', ''))) {
            $query->where(function ($q) use ($kw) {
                $q->where('title', 'like', '%' . $kw . '%')
                    ->orWhere('summary', 'like', '%' . $kw . '%');
            });
        }

        // 按自定义字段精确筛选：?meta_key=pattern_width&meta_value=120
        // 只允许筛「前台显示」的字段——否则等于提供了一台探测内部字段的仪器
        $metaKey = trim((string) $request->input('meta_key', ''));
        $metaValue = $request->input('meta_value');
        if ($metaKey !== '' && $metaValue !== null && $metaValue !== '') {
            $allowed = array_column(
                array_filter(
                    app(\App\Core\Content\FieldService::class)->defs($type),
                    fn ($d) => (int) $d['show_in_front'] === 1
                ),
                'key'
            );

            if (!in_array($metaKey, $allowed, true)) {
                return $this->error('这个字段不对外公开，不能用于筛选：' . $metaKey, 422);
            }

            $query->whereIn('id', function ($q) use ($metaKey, $metaValue) {
                $q->select('post_id')->from('post_meta')
                    ->where('meta_key', $metaKey)
                    ->where('meta_value', (string) $metaValue);
            });
        }

        $total = (clone $query)->count();

        $rows = $query->orderByDesc('is_top')
            ->orderByDesc('sort')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->forPage((int) $request->input('page', 1), $pageSize)
            ->get(['id', 'post_type', 'title', 'slug', 'summary', 'views', 'published_at', 'created_at']);

        // 商品是内容的一种：列表里若含 product，就地补上商城字段，
        // 让前端用一个内容接口就能渲染商品卡片，不必再回商城接口取价格。
        $this->attachProductData($rows->all());

        // ?with_fields=1：批量带上公开字段（一次查询，不是 N+1）
        if ($request->boolean('with_fields')) {
            $byId = app(\App\Core\Content\FieldService::class)
                ->publicFieldsBatch(array_column($rows->all(), 'id'), $type);

            foreach ($rows as $row) {
                $row->fields = $byId[$row->id] ?? [];
            }
        }

        return $this->success([
            'list'      => $rows,
            'total'     => $total,
            'page'      => (int) $request->input('page', 1),
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 给 post_type=product 的条目挂上商城摘要（价格 / 库存 / 图 / 是否虚拟）。
     *
     * 2026-12-27 起不再由内核查 products：内核只抛 content.products.attach 动作，
     * 商城模块（Product\Services\ProductDataAttacher）接管读数并挂到 $row->product。
     * 这样商城停用后内容接口照常可用，只是没有 product 段——内核不依赖商城表。
     *
     * 出于安全只回公开字段：成本价、库存预警值、下载文件路径一律不出现，
     * 下载文件等于白送商品。
     */
    protected function attachProductData(array $rows): void
    {
        app(\App\Core\Hook\HookManager::class)->doAction('content.products.attach', $rows);
    }

    /** 详情：GET /api/v1/posts/{slug} */
    public function show(string $slug)
    {
        $post = DB::table('posts')
            ->where('slug', $slug)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        // 浏览量 +1（不阻塞返回）
        DB::table('posts')->where('id', $post->id)->increment('views');

        $terms = DB::table('terms as t')
            ->join('term_relationships as r', 'r.term_id', '=', 't.id')
            ->where('r.post_id', $post->id)
            ->get(['t.id', 't.taxonomy', 't.name', 't.slug']);

        $blocks = [];
        if (isset($post->content_blocks) && is_string($post->content_blocks) && trim($post->content_blocks) !== '') {
            $decoded = json_decode($post->content_blocks, true);
            $blocks = is_array($decoded) ? $decoded : [];
        }

        $payload = [
            'id'         => $post->id,
            'post_type'  => $post->post_type,
            'title'      => $post->title,
            'slug'       => $post->slug,
            'summary'    => $post->summary,
            'content'    => $post->content,
            // 结构化正文：新前台按 blocks 渲染；老前台继续读 content（同一份数据，两个出口）
            'blocks'     => $blocks,
            'has_blocks' => count($blocks) > 0,
            'views'      => $post->views + 1,
            'seo_title'  => $post->seo_title,
            'seo_keywords'    => $post->seo_keywords,
            'seo_description' => $post->seo_description,
            'published_at'    => $post->published_at,
            'terms'      => $terms,
            // 自定义字段（只出「前台显示」的）：这也是「内容即 API」的落点——
            // 一条内容除了正文，还带着可被程序消费的结构化参数。
            'fields'     => app(\App\Core\Content\FieldService::class)
                ->publicFields((int) $post->id, (string) $post->post_type),
        ];

        if ($post->post_type === 'product') {
            $this->attachProductData([$post]);
            // 商城停用时钩子不注册，这里就是空的——那就干脆不给这个键，
            // 免得调用方拿到一个 null 的 product 段还要判空。
            if (!empty($post->product)) {
                $payload['product'] = $post->product;
            }
        }

        return $this->success($payload);
    }

    /** 分类/标签列表：GET /api/v1/terms?taxonomy=post_category */
    public function terms(Request $request)
    {
        $taxonomy = (string) $request->input('taxonomy', 'post_category');

        $rows = DB::table('terms')
            ->where('taxonomy', $taxonomy)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'slug', 'icon', 'count']);

        return $this->success($rows);
    }

    /** 内容类型清单（供前端动态渲染导航/表单）：GET /api/v1/post-types */
    public function types()    {
        $types = [];
        foreach (app(PostTypeManager::class)->types() as $key => $def) {
            $types[] = [
                'key'      => $key,
                'label'    => $def['label'] ?? $key,
                'builtin'  => (bool) ($def['builtin'] ?? false),
                'taxonomies' => $def['taxonomies'] ?? [],
            ];
        }

        return $this->success($types);
    }

    /**
     * 内容 schema：每种内容类型对外公开哪些字段（key/名称/类型/单位/选项/是否计算）
     *
     * GET /api/v1/content-schema
     * 前端拿到它就能自动渲染筛选条、参数表和详情页字段区，不必把字段名写死在代码里。
     * 这是「内容即 API」的另一半：不只是给数据，还把数据的形状一起给出去。
     */
    public function schema()
    {
        $svc = app(\App\Core\Content\FieldService::class);
        $out = [];

        foreach ($svc->types() as $type) {
            $out[] = [
                'key'    => $type['key'],
                'label'  => $type['label'],
                'fields' => $svc->publicSchema((string) $type['key']),
            ];
        }

        return $this->success($out);
    }
}
