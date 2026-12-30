<?php

namespace App\Modules\Content\Controllers;

use App\Core\Content\BlockRenderer;
use App\Core\Content\FieldFilter;
use App\Core\Content\PatternAttrs;
use App\Core\Content\RelatedService;
use App\Core\Content\PatternFilter;
use Illuminate\Routing\Controller;
use App\Core\Theme\TemplateResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 服务端渲染的内容页（2026-12-26，模板层级第一版）
 *
 * 与 /api/v1/posts 的区别：这里是真 HTML，给浏览器和搜索引擎吃；
 * 内容是内容块体系里的同一份数据，经 BlockRenderer 渲染，与 PDF 打样单同源。
 *
 * 模板由当前主题接管：候选链命中第一个存在的视图，主题 views 目录优先级最高，
 * 所以换主题就换版式，不改代码。
 */
class ArticlePageController extends Controller
{
    public function __construct(
        protected TemplateResolver $resolver,
        protected FieldFilter $fieldFilter,
        protected RelatedService $relatedService
    ) {
    }

    /** GET /post/{slug} 与 /page/{slug} */
    public function single(Request $request, string $slug)
    {
        $post = DB::table('posts')
            ->where('slug', $slug)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        abort_if(!$post, 404);

        // C-09：设了访问密码的内容，先给密码表单；解锁状态只存 session，不写 cookie 明文
        if ($this->needsPassword($post)) {
            if (!$this->unlocked($post)) {
                return $this->passwordWall($request, $post);
            }
        }

        DB::table('posts')->where('id', $post->id)->increment('views');

        return $this->renderSingle($request, $post, false);
    }

    /** POST /post/{slug}/unlock —— 校验访问密码 */
    public function unlock(Request $request, string $slug)
    {
        $post = DB::table('posts')
            ->where('slug', $slug)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        abort_if(!$post, 404);

        $input = (string) $request->input('password', '');
        $hash = (string) ($post->password ?? '');

        if ($hash === '' || $input === '' || !password_verify($input, $hash)) {
            // 失败不退化成 500，也不告诉对方「密码错在哪个字符」
            return redirect('/' . $this->publicPathOf($post) . '/' . $post->slug)
                ->with('pwd_error', '密码不正确');
        }

        $request->session()->put($this->unlockKey($post), true);

        return redirect('/' . $this->publicPathOf($post) . '/' . $post->slug);
    }

    protected function needsPassword(object $post): bool
    {
        return (string) ($post->password ?? '') !== '';
    }

    protected function unlocked(object $post): bool
    {
        return (bool) request()->session()->get($this->unlockKey($post), false);
    }

    protected function unlockKey(object $post): string
    {
        return 'tllos:post-unlock:' . (int) $post->id;
    }

    protected function passwordWall(Request $request, object $post)
    {
        // 注意：这里不把 $post 交给视图。
        // head 里的 SeoBuilder 会从视图变量里推 description —— 一旦拿到 $post，
        // 就会把受保护正文写进 <meta description> 与 JSON-LD，等于在锁外面贴着门缝看。
        return response()
            ->view('content.password', [
                'postTitle' => $post->title,
                'action'    => '/' . $this->publicPathOf($post) . '/' . $post->slug,
                'error'     => (string) $request->session()->get('pwd_error', ''),
                'seoTitle'  => '受保护的内容 · ' . $post->title,
                'seoDesc'   => '该内容需要密码才能查看',
                'seoRobots' => 'noindex,nofollow',
                'canonical' => '',
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /**
     * GET /preview/{id}（必须带有效签名，见 tllos:preview-link）
     *
     * 草稿、待审、定时、私有内容在公开 URL 上一律 404 —— 这是对的，别改。
     * 但作者要能看自己要发的东西是什么样。
     * 我们没有前台登录态（商城是 token 的 SPA），所以用签名 URL：
     * 一条 24 小时有效、只读、不进搜索引擎、不涨浏览量的预览链接。
     */
    public function preview(Request $request, int $id)
    {
        $post = DB::table('posts')
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->first();

        abort_if(!$post, 404);

        return $this->renderSingle($request, $post, true);
    }

    /**
     * GET /{type}/{slug} —— 自定义内容类型的内容详情
     *
     * 内置类型走专用路由（/post、/page），这里只接「后台新建的类型」：
     * 类型表里没有、或已停用、或是内置类型，一律 404。
     * 这样后台建一个类型就能立刻有前台 URL，不需要再改代码。
     */
    public function typedSingle(Request $request, string $type, string $slug)
    {
        abort_if(!$this->customType($type), 404);

        $post = DB::table('posts')
            ->where('post_type', $type)
            ->where('slug', $slug)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        abort_if(!$post, 404);

        DB::table('posts')->where('id', $post->id)->increment('views');

        return $this->renderSingle($request, $post, false);
    }

    /**
     * 内容的公开 URL 前缀：页面是 /page，其余（文章与自定义类型）就是 post_type 本身。
     * product 不经过这里（它的详情是 /shop/pattern/{id}），所以不必特殊处理。
     */
    protected function publicPathOf(object $post): string
    {
        return (string) $post->post_type === 'page' ? 'page' : (string) $post->post_type;
    }

    /** 后台新建的内容类型（内置 post/page/product 不算，它们有自己的路由） */
    protected function customType(string $key): ?object
    {
        return DB::table('content_types')
            ->where('key', $key)
            ->where('status', 1)
            ->where('is_builtin', 0)
            ->first();
    }

    protected function renderSingle(Request $request, object $post, bool $isPreview)
    {
        $blocks = $this->decodeBlocks($post->content_blocks ?? null);

        // 同一份块数据：有块就渲染块，没有块（历史内容）就用存的 HTML 兜底
        $bodyHtml = $blocks !== []
            ? BlockRenderer::render($blocks, ['base_url' => $request->getSchemeAndHttpHost()])
            : (string) ($post->content ?? '');

        $terms = DB::table('terms as t')
            ->join('term_relationships as r', 'r.term_id', '=', 't.id')
            ->where('r.post_id', $post->id)
            ->get(['t.id', 't.taxonomy', 't.name', 't.slug']);

        $template = $this->resolver->resolveOr(
            $this->resolver->contentCandidates('content.single', (string) $post->post_type, (string) $post->slug, (int) $post->id),
            'content.single'
        );

        $statusLabel = [0 => '草稿', 2 => '待审核', 3 => '回收站', 4 => '定时发布', 5 => '私有'][(int) $post->status] ?? '';

        $response = response()
            ->view($template, [
                'post'      => $post,
                'blocks'    => $blocks,
                'bodyHtml'  => $bodyHtml,
                'terms'     => $terms,
                'prev'      => $isPreview ? null : $this->neighbor($post, '<'),
                'next'      => $isPreview ? null : $this->neighbor($post, '>'),
                'related'   => $isPreview ? [] : $this->related($post),
                'comments'  => $isPreview ? [] : $this->comments((int) $post->id),
                'commentTotal' => $isPreview ? 0 : $this->commentCount((int) $post->id),
                // 自定义字段里标记「前台显示」的那部分，按定义顺序出参数表
                'fieldRows' => app(\App\Core\Content\FieldService::class)->frontRows((int) $post->id, (string) $post->post_type),
                'template'  => $template,
                'templateOwner' => $this->resolver->owner($template),
                'canonical' => $isPreview ? '' : url('/' . $this->publicPathOf($post) . '/' . $post->slug),
                'seoTitle'  => ($isPreview ? '【预览】' : '') . ($post->seo_title ?: $post->title),
                'seoDesc'   => $post->seo_description ?: ($post->summary ?: ''),
                'seoKeywords' => $post->seo_keywords ?: '',
                'seoRobots' => $isPreview ? 'noindex,nofollow' : 'index,follow',
                'previewStatus' => $isPreview ? $statusLabel : '',
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));

        if ($isPreview) {
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        // C-09：密码保护内容即使是已解锁的会话，也不许进共享缓存/被搜索引擎抓
        if ($this->needsPassword($post) && !$isPreview) {
            $response->header('Cache-Control', 'private, no-store, max-age=0');
            $response->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /** GET /articles —— 内容归档列表（可按分类、类型、关键词筛选） */
    public function archive(Request $request)
    {
        $type = (string) $request->input('type', 'post');
        if (!in_array($type, ['post', 'page', 'product'], true)) {
            $type = 'post';
        }
        $keyword = trim((string) $request->input('keyword', ''));
        $category = trim((string) $request->input('category', ''));
        $pageSize = 12;

        // 花型参数档位（只有 product 归档用得上）
        $filters = [
            'needle' => PatternFilter::validKey('needle', $request->input('needle')),
            'colors' => PatternFilter::validKey('colors', $request->input('colors')),
            'bits'   => PatternFilter::validKey('bits', $request->input('bits')),
        ];

        $query = DB::table('posts')
            ->where('posts.post_type', $type)
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at');

        if ($category !== '') {
            $termId = DB::table('terms')
                ->where('taxonomy', $type === 'product' ? 'product_cat' : 'post_category')
                ->where('slug', $category)
                ->value('id');
            $termId ? $query->whereIn('posts.id', function ($q) use ($termId) {
                $q->select('post_id')->from('term_relationships')->where('term_id', $termId);
            }) : $query->whereRaw('1 = 0');
        }

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('posts.title', 'like', '%' . $keyword . '%')
                    ->orWhere('posts.summary', 'like', '%' . $keyword . '%');
            });
        }

        // 分页既能走 ?page=2，也能走 /articles/page/2
        $page = max(1, (int) ($request->input('page') ?: $request->route('page') ?: 1));

        $cols = ['posts.id', 'posts.post_type', 'posts.title', 'posts.slug', 'posts.summary',
                 'posts.views', 'posts.published_at', 'posts.cover_media_id'];

        // 商品类归档补上主图与价格（products 与 posts 同 id 一一对应，商品已并入内容体系）
        if ($type === 'product') {
            $query->leftJoin('products as p', 'p.id', '=', 'posts.id')
                ->addSelect(array_merge($cols, ['p.main_image', 'p.price', 'p.specs', 'p.sales']));

            foreach ($filters as $dim => $key) {
                PatternFilter::apply($query, $dim, $key);
            }
        } else {
            $query->select($cols);
        }

        // 字段筛选（C-03）：花型参数、工艺、任意自定义字段都能成为筛选维度，
        // 只要字段定义上 filterable=1。参数形如 f_pattern_width=100-160。
        $activeFields = $this->fieldFilter->active($type, $request->all());
        if ($activeFields !== []) {
            $this->fieldFilter->apply($query, $type, $activeFields);
        }

        $fieldDefs = $this->fieldFilter->defs($type);
        // 花型参数已经有专门的档位条（PatternFilter：机号/色数/位数），
        // 这里把这四个维度从通用筛选里去掉，免得同一页出现两套一样的筛选。
        if ($type === 'product') {
            foreach (['pattern_width', 'pattern_height', 'repeat_colors', 'color_bits'] as $dup) {
                unset($fieldDefs[$dup]);
            }
        }
        $sortOptions = $this->fieldFilter->sortDefs($type);
        $fieldBuckets = $fieldDefs === [] ? [] : $this->fieldFilter->buckets($type, (clone $query), $activeFields);
        $fieldLabels = [];
        foreach ($fieldDefs as $fk => $fdef) {
            $fieldLabels[$fk] = $this->fieldFilter->labels($fdef);
        }

        // total 必须算在筛选之后，否则筛完了页头还是"共 483 条"
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $pageSize));

        $appliedSort = $this->fieldFilter->applySort($query, $type, (string) $request->input('sort', ''));
        if ($appliedSort === '') {
            $query->orderByDesc('posts.is_top')
                ->orderByDesc('posts.published_at')
                ->orderByDesc('posts.id');
        }

        $rows = $query->forPage($page, $pageSize)->get();

        // 瀑布流需要每张卡的画幅比例与缩略图：比例取花型真实花宽/花高（夹到 0.55–1.9），
        // 缩略图沿用前台的 -t.jpg 规则，避免列表加载整幅原图。
        // 参数一律走字段系统（PatternAttrs），不再解析 products.specs。
        if ($type === 'product') {
            $attrBag = PatternAttrs::batch($rows->pluck('id')->all());
            foreach ($rows as $row) {
                $sp = $attrBag[(int) $row->id] ?? [];
                $w = (float) ($sp['pattern_width'] ?? 0);
                $h = (float) ($sp['pattern_height'] ?? 0);

                // 花型是四方连续图案，裁哪块都能接上：比例只做“窗口友好”的错落区间（3:4 ~ 4:3），
                // 图片 cover 铺满卡片，既不留白也不会出现长条空卡。
                $row->ratio = round($w > 0 && $h > 0 ? min(1.34, max(0.75, $w / $h)) : 1, 4);
                $row->thumb = $this->thumbOf((string) ($row->main_image ?? ''));
                $row->priceText = rtrim(rtrim(number_format((float) ($row->price ?? 0), 2, '.', ''), '0'), '.');
                $row->specText = implode(' · ', array_filter([
                    PatternAttrs::sizeText($sp),
                    !empty($sp['repeat_colors']) ? $sp['repeat_colors'] . ' 色' : (!empty($sp['color_bits']) ? $sp['color_bits'] . ' bit' : ''),
                    $sp['pattern_format'] ?? '',
                ]));
                if (preg_match('/J\s*\d{1,4}/i', (string) $row->title, $m)) {
                    $row->no = strtoupper(preg_replace('/\s+/', '', $m[0]));
                }
            }
        }

        $template = $this->resolver->resolveOr(
            $this->resolver->withPaged($this->resolver->contentCandidates('content.archive', $type), $page),
            'content.archive'
        );

        return response()
            ->view($template, [
                'rows'     => $rows,
                'total'    => $total,
                'page'     => $page,
                'lastPage' => $lastPage,
                'type'     => $type,
                'keyword'  => $keyword,
                'category' => $category,
                'filters'  => $filters,
                'facetDefs' => PatternFilter::ranges(),
                'facets'   => $type === 'product' ? PatternFilter::facets($keyword, $category) : [],
                'activeFilterCount' => count(array_filter($filters)),
                'fieldType' => $type,
                'fieldDefs' => $fieldDefs,
                'fieldLabels' => $fieldLabels,
                'fieldBuckets' => $fieldBuckets,
                'activeFields' => $activeFields,
                'activeRaw' => array_map(fn ($f) => (string) $f['raw'], $activeFields),
                'sortOptions' => $sortOptions,
                'appliedSort' => $appliedSort,
                'template' => $template,
                'seoTitle' => '内容归档',
                'seoDesc'  => '全部已发布内容',
                'canonical' => url('/articles'),
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }

    /** 上一篇 / 下一篇（同类型、已发布、按发布时间） */
    protected function neighbor(object $post, string $op): ?object
    {
        return DB::table('posts')
            ->where('post_type', $post->post_type)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->where($op === '<' ? 'published_at' : 'published_at', $op, $post->published_at)
            ->orderBy('published_at', $op === '<' ? 'desc' : 'asc')
            ->first(['id', 'title', 'slug', 'published_at']);
    }

    /**
     * 相关内容（C-08）：读物化表，没建过就当场建一次。
     * 表为空说明这条内容确实没有可推荐的（站里只有它一篇），此时退回旧的「同分类」算法。
     */
    protected function related(object $post, int $limit = 4): array
    {
        $rows = $this->relatedService->for($post, $limit);
        if ($rows !== []) {
            return $rows;
        }

        return $this->relatedByTerms($post, $limit);
    }

    /** 旧算法兜底：同分类、排除自身 */
    protected function relatedByTerms(object $post, int $limit = 4): array
    {
        $termIds = DB::table('term_relationships')->where('post_id', $post->id)->pluck('term_id')->all();
        if ($termIds === []) {
            return [];
        }

        $ids = DB::table('term_relationships')
            ->whereIn('term_id', $termIds)
            ->where('post_id', '<>', $post->id)
            ->pluck('post_id')
            ->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('posts')
            ->whereIn('id', array_slice($ids, 0, 40))
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get(['id', 'title', 'slug', 'summary', 'published_at'])
            ->all();
    }

    /** 列表缩略图：/x/j483.jpg -> /x/j483-t.jpg（与前台 thumbUrl 同规则） */
    protected function thumbOf(string $url): string
    {
        if ($url === '') {
            return '/placeholder.svg';
        }
        $thumb = preg_replace('#/([^/]+)\.jpe?g$#i', '/$1-t.jpg', $url);

        return $thumb ?: $url;
    }

    /** 已审核通过的文章评论（服务端直出，利于 SEO 与首屏） */
    protected function comments(int $postId, int $limit = 30): array
    {
        return DB::table('product_comments as c')
            ->leftJoin('users as u', 'c.user_id', '=', 'u.id')
            ->where('c.post_id', $postId)
            ->where('c.comment_type', 'post')
            ->where('c.is_show', 1)
            ->orderByDesc('c.id')
            ->limit($limit)
            ->get(['c.id', 'c.content', 'c.reply', 'c.reply_at', 'c.created_at', 'u.nickname'])
            ->all();
    }

    protected function commentCount(int $postId): int
    {
        return (int) DB::table('product_comments')
            ->where('post_id', $postId)
            ->where('comment_type', 'post')
            ->where('is_show', 1)
            ->count();
    }

    protected function decodeBlocks(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}

