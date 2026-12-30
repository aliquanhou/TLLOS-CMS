<?php

namespace App\Modules\Content\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Content\PostTypeManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 公开只读 API（E-06）
 *
 * 和站内 /api/v1/posts 的区别：
 *   - 站内接口服务于自己的前端，字段与结构随开发变化；
 *   - 这里是「对外契约」，只出稳定字段、只出已发布内容、有版本前缀与自描述，
 *     第三方（App / 小程序 / 静态站点生成器 / 数据看板）可以照着写。
 *
 * 三条硬规矩：
 *   1) 只读：全组只有 GET，一个写入口都没有；
 *   2) 只出公开发布的内容（status=1、未删除、已到发布时间），草稿与私密内容永远不出；
 *   3) 字段白名单：不把内部列（作者 id、排序值、meta 原始结构）直接抛出去。
 */
class PublicApiController extends BaseController
{
    /** 对外契约版本：字段只增不改，改名走 v2 */
    protected const VERSION = 'v1';

    /** 列表默认返回的字段 */
    protected const LIST_FIELDS = ['id', 'type', 'title', 'slug', 'summary', 'cover', 'published_at', 'updated_at'];

    public function index()
    {
        return $this->success([
            'name' => 'TLLOS Public API',
            'version' => self::VERSION,
            'auth' => 'none（只读，无需 token）',
            'rate_limit' => '60 次/分钟/IP',
            'pagination' => [
                'params' => ['page' => '页码，从 1 开始', 'page_size' => '每页条数，1–50，默认 10'],
                'response' => ['total' => '总条数', 'page' => '当前页', 'page_size' => '每页条数', 'last_page' => '总页数'],
            ],
            'endpoints' => [
                ['method' => 'GET', 'path' => '/api/v1/public/posts', 'desc' => '内容列表', 'params' => ['type' => '内容类型，默认 post', 'category' => '分类别名', 'taxonomy' => '分类法名，默认按类型推断', 'keyword' => '标题/摘要模糊搜索', 'order' => 'newest|oldest|views|title', 'with' => '传 content 时附带正文']],
                ['method' => 'GET', 'path' => '/api/v1/public/posts/{slug}', 'desc' => '单篇内容', 'params' => ['with' => '传 content 时附带正文']],
                ['method' => 'GET', 'path' => '/api/v1/public/types', 'desc' => '可用的内容类型'],
                ['method' => 'GET', 'path' => '/api/v1/public/taxonomies/{taxonomy}/terms', 'desc' => '分类法下的词条'],
                ['method' => 'GET', 'path' => '/api/v1/public/search', 'desc' => '跨类型搜索', 'params' => ['q' => '关键词，必填']],
            ],
        ]);
    }

    public function posts(Request $request)
    {
        $type = (string) $request->input('type', 'post');
        $manager = app(PostTypeManager::class);
        if (!$manager->has($type)) {
            return $this->error('未知的内容类型：' . $type, 404);
        }

        $pageSize = min(max((int) $request->input('page_size', 10), 1), 50);
        $page = max((int) $request->input('page', 1), 1);

        $query = $this->published()->where('post_type', $type);

        if ($category = (string) $request->input('category', '')) {
            $taxonomy = (string) $request->input('taxonomy', $type === 'product' ? 'product_cat' : 'post_category');
            $termId = DB::table('terms')->where('taxonomy', $taxonomy)->where('slug', $category)->value('id');
            if (!$termId) {
                return $this->success(['list' => [], 'total' => 0, 'page' => $page, 'page_size' => $pageSize, 'last_page' => 0]);
            }
            $query->whereIn('id', function ($q) use ($termId) {
                $q->select('post_id')->from('term_relationships')->where('term_id', $termId);
            });
        }

        if ($kw = trim((string) $request->input('keyword', ''))) {
            $query->where(function ($q) use ($kw) {
                $q->where('title', 'like', '%' . $kw . '%')->orWhere('summary', 'like', '%' . $kw . '%');
            });
        }

        $order = (string) $request->input('order', 'newest');
        match ($order) {
            'oldest' => $query->orderBy('published_at')->orderBy('id'),
            'views' => $query->orderByDesc('views')->orderByDesc('id'),
            'title' => $query->orderBy('title'),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };

        $total = (clone $query)->count();
        $rows = $query->offset(($page - 1) * $pageSize)->limit($pageSize)->get();

        $withContent = $request->input('with') === 'content';

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'list' => $this->shape($rows, $withContent),
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
                'last_page' => (int) ceil($total / max($pageSize, 1)),
            ],
            'api_version' => self::VERSION,
            'timestamp' => time(),
        ])->header('Cache-Control', 'public, max-age=60');
    }

    public function post(Request $request, string $slug)
    {
        $row = $this->published()->where('slug', $slug)->first();
        if (!$row) {
            return $this->error('内容不存在', 404);
        }

        $data = $this->shape(collect([$row]), true)[0];

        $data['taxonomies'] = DB::table('term_relationships as tr')
            ->join('terms as t', 't.id', '=', 'tr.term_id')
            ->where('tr.post_id', $row->id)
            ->get(['t.taxonomy', 't.name', 't.slug'])
            ->groupBy('taxonomy')
            ->map(fn ($items) => $items->map(fn ($i) => ['name' => $i->name, 'slug' => $i->slug])->values())
            ->toArray();

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => $data,
            'api_version' => self::VERSION,
            'timestamp' => time(),
        ])->header('Cache-Control', 'public, max-age=60');
    }

    public function types()
    {
        $manager = app(PostTypeManager::class);
        $manager->hydrate();

        return $this->success([
            'types' => collect($manager->types())->map(function ($t, $key) {
                return [
                    'key' => $key,
                    'label' => $t['label'] ?? $key,
                    'taxonomies' => $t['taxonomies'] ?? [],
                    'builtin' => (bool) ($t['builtin'] ?? false),
                ];
            })->values()->all(),
        ]);
    }

    public function terms(string $taxonomy)
    {
        $rows = DB::table('terms')->where('taxonomy', $taxonomy)->orderByDesc('count')->get(['name', 'slug', 'description', 'count']);

        return $this->success(['taxonomy' => $taxonomy, 'terms' => $rows]);
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if ($q === '') {
            return $this->error('缺少查询词 q', 422);
        }

        $pageSize = min(max((int) $request->input('page_size', 10), 1), 50);
        $page = max((int) $request->input('page', 1), 1);

        $query = $this->published()->where(function ($w) use ($q) {
            $w->where('title', 'like', '%' . $q . '%')
              ->orWhere('summary', 'like', '%' . $q . '%')
              ->orWhere('content', 'like', '%' . $q . '%');
        });

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('published_at')->offset(($page - 1) * $pageSize)->limit($pageSize)->get();

        return $this->success([
            'list' => $this->shape($rows, false),
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'last_page' => (int) ceil($total / max($pageSize, 1)),
        ]);
    }

    /** 公开发布的口径只有一处：改可见性规则就改这里 */
    protected function published()
    {
        return DB::table('posts')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    /** 字段白名单：内部列（author_id / sort / meta / content_blocks 原始结构）不外抛 */
    protected function shape($rows, bool $withContent): array
    {
        $out = [];
        foreach ($rows as $r) {
            $item = [
                'id' => (int) $r->id,
                'type' => $r->post_type,
                'title' => $r->title,
                'slug' => $r->slug,
                'summary' => $r->summary,
                'cover' => $r->cover_media_id ? (int) $r->cover_media_id : null,
                'published_at' => $r->published_at,
                'updated_at' => $r->updated_at,
            ];
            if ($withContent) {
                $item['content'] = $r->content;
                $item['content_blocks'] = $r->content_blocks ? json_decode($r->content_blocks, true) : null;
                $item['seo'] = array_filter([
                    'title' => $r->seo_title,
                    'keywords' => $r->seo_keywords,
                    'description' => $r->seo_description,
                ]);
            }
            $out[] = $item;
        }

        return $out;
    }
}
