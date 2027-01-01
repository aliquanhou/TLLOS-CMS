<?php

namespace App\Modules\Content\Controllers;

use App\Core\Content\FieldFilter;
use App\Core\Theme\TemplateResolver;
use App\Core\I18n\LocaleManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * 站点通用列表页（2026-12-27）
 *
 * 收拢 WordPress 那几类「同一套列表、换个筛选条件」的页面：
 *   /taxonomy/{taxonomy}/{term}   分类法归档（分类、标签、自定义 taxonomy）
 *   /author/{id}                  作者归档
 *   /date/{year}/{month?}         日期归档
 *   /search                       站内搜索
 *
 * 它们共用一个列表视图 content/list.blade.php，模板层级各自独立，
 * 所以主题可以只改「分类归档」而不管其他三页。
 */
class SitePageController extends Controller
{
    public function __construct(protected TemplateResolver $resolver, protected FieldFilter $fieldFilter)
    {
    }

    /** GET /taxonomy/{taxonomy}/{term} */
    /**
     * 旧首页地址兜底：/home、/index、/index.html 还出现在外部链接、旧书签和手机上手动输入的地址里，
     * 站点首页实际是 /，这里统一 301 过去，避免用户撞见 404。
     */
    public function homeAlias(Request $request)
    {
        $codes = array_values(array_filter(app(LocaleManager::class)->allCodes()));
        $first = $request->segment(1);
        $to = ($first !== null && in_array($first, $codes, true)) ? '/' . $first : '/';

        return redirect($to, 301);
    }
    public function taxonomy(Request $request, string $taxonomy, string $term)
    {
        $tax = preg_replace('/[^a-z0-9_\-]/i', '', $taxonomy) ?: '';
        $slug = preg_replace('/[^a-z0-9_\-]/i', '', $term) ?: '';

        $termRow = DB::table('terms')
            ->where('taxonomy', $tax)
            ->where('slug', $slug)
            ->first();

        abort_if(!$termRow, 404);

        $query = DB::table('posts')
            ->whereIn('posts.id', function ($q) use ($termRow) {
                $q->select('post_id')->from('term_relationships')->where('term_id', $termRow->id);
            })
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at')
            ->select($this->cols());

        return $this->viewList($request, $query, [
            'title'      => (string) $termRow->name,
            'sub'        => $tax === 'post_tag' ? '标签' : '分类归档',
            'kind'       => $tax === 'post_tag' ? 'tag' : 'taxonomy',
            'desc'       => (string) ($termRow->description ?? ''),
            'keyword'    => '',
            'emptyText'  => $tax === 'post_tag' ? '这个标签下还没有内容。' : '这个分类下还没有内容。',
            'candidates' => [
                "content.taxonomy.{$tax}-{$slug}",
                "content.taxonomy.{$tax}",
                'content.taxonomy',
                'content.list',
            ],
            'canonical'  => url("/taxonomy/{$tax}/{$slug}"),
            'context'    => ['taxonomy' => $tax, 'term' => $termRow],
        ]);
    }

    /** GET /author/{id} */
    public function author(Request $request, int $id)
    {
        $author = $id > 0
            ? DB::table('admins')->where('id', $id)->first(['id', 'username', 'nickname'])
            : null;

        $name = $author
            ? ((string) ($author->nickname ?: $author->username))
            : '站方';

        $query = DB::table('posts')
            ->where('posts.author_id', $id)
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at')
            ->select($this->cols());

        return $this->viewList($request, $query, [
            'title'      => $name . ' 的内容',
            'sub'        => '作者归档',
            'kind'       => 'author',
            'keyword'    => '',
            'emptyText'  => '这位作者还没有公开内容。',
            'candidates' => [
                'content.author-' . $id,
                'content.author',
                'content.list',
            ],
            'canonical'  => url("/author/{$id}"),
            'context'    => ['authorId' => $id, 'authorName' => $name],
            'field_type' => 'post',
        ]);
    }

    /** GET /date/{year} 与 /date/{year}/{month} */
    public function date(Request $request, string $year, string $month = '')
    {
        if (!preg_match('/^\d{4}$/', $year)) {
            abort(404);
        }
        if ($month !== '' && !preg_match('/^(0[1-9]|1[0-2])$/', $month)) {
            abort(404);
        }

        $query = DB::table('posts')
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at')
            ->select($this->cols());

        $label = $year . ' 年';
        if ($month === '') {
            $query->whereYear('posts.published_at', (int) $year);
        } else {
            $query->whereYear('posts.published_at', (int) $year)
                ->whereMonth('posts.published_at', (int) $month);
            $label .= (int) $month . ' 月';
        }

        return $this->viewList($request, $query, [
            'title'      => $label . '的内容',
            'sub'        => '日期归档',
            'kind'       => 'date',
            'keyword'    => '',
            'emptyText'  => '这个时间段没有发布内容。',
            'candidates' => [
                'content.date-' . $year . ($month !== '' ? '-' . $month : ''),
                'content.date',
                'content.list',
            ],
            'canonical'  => url('/date/' . $year . ($month !== '' ? '/' . $month : '')),
            'context'    => ['year' => $year, 'month' => $month],
        ]);
    }

    /**
     * GET /archive —— 归档矩阵（S-04）
     *
     * WordPress 里分类、标签、作者、日期、类型是五套互不相干的 URL，想「同时按
     * 分类+作者+月份看」只能装插件或者手工拼查询串。这里把五维收进一个入口：
     *   /archive                          出矩阵导航（每类有多少条）
     *   /archive?type=product&year=2026    组合筛，任意维度可叠加，都能分页、都能分享
     */
    public function archiveMatrix(Request $request)
    {
        $type = trim((string) $request->input('type', ''));
        $category = trim((string) $request->input('category', ''));
        $tag = trim((string) $request->input('tag', ''));
        $author = (int) $request->input('author', 0);
        $year = trim((string) $request->input('year', ''));
        $month = trim((string) $request->input('month', ''));

        $active = array_filter([
            'type' => $type, 'category' => $category, 'tag' => $tag,
            'author' => $author > 0 ? (string) $author : '',
            'year' => preg_match('/^\d{4}$/', $year) ? $year : '',
            'month' => preg_match('/^(0[1-9]|1[0-2])$/', $month) ? $month : '',
        ], fn ($v) => $v !== '');

        if ($active === []) {
            return $this->archiveOverview($request);
        }

        $query = DB::table('posts')
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at')
            ->select($this->cols());

        if (isset($active['type'])) {
            $query->where('posts.post_type', $active['type']);
        }

        // 分类与标签走同一张关系表，靠 terms.taxonomy 区分
        foreach ([['category', ['post_category', 'product_cat']], ['tag', ['post_tag', 'product_tag']]] as [$dim, $taxonomies]) {
            if (!isset($active[$dim])) {
                continue;
            }
            $termId = DB::table('terms')
                ->whereIn('taxonomy', $taxonomies)
                ->where('slug', $active[$dim])
                ->value('id');
            if (!$termId) {
                $query->whereRaw('1 = 0');
                continue;
            }
            $query->whereIn('posts.id', function ($q) use ($termId) {
                $q->select('post_id')->from('term_relationships')->where('term_id', $termId);
            });
        }

        if (isset($active['author'])) {
            $query->where('posts.author_id', (int) $active['author']);
        }
        if (isset($active['year'])) {
            $query->whereYear('posts.published_at', (int) $active['year']);
        }
        if (isset($active['month'])) {
            $query->whereMonth('posts.published_at', (int) $active['month']);
        }

        $titleParts = array_filter([
            $active['type'] ?? '',
            $active['category'] ?? '',
            $active['tag'] ?? '',
            isset($active['year']) ? $active['year'] . ' 年' : '',
            isset($active['month']) ? (int) $active['month'] . ' 月' : '',
            isset($active['author']) ? '作者 #' . $active['author'] : '',
        ]);

        return $this->viewList($request, $query, [
            'title'      => '归档：' . implode(' · ', $titleParts),
            'sub'        => '组合归档',
            'kind'       => 'archive-matrix',
            'keyword'    => '',
            'emptyText'  => '这组条件没有内容，换个组合试试。',
            'candidates' => ['content.archive-matrix-result', 'content.archive', 'content.list'],
            'canonical'  => url('/archive') . '?' . http_build_query($active),
            'context'    => ['archive' => $active],
        ]);
    }

    /** 归档矩阵导航页：五类归档各自的入口与条数 */
    protected function archiveOverview(Request $request)
    {
        $base = fn () => DB::table('posts')->where('status', 1)->whereNull('deleted_at');

        $types = $base()->select('post_type', DB::raw('count(*) as c'))
            ->groupBy('post_type')->orderByDesc('c')->get();

        $terms = DB::table('terms as t')
            ->join('term_relationships as r', 'r.term_id', '=', 't.id')
            ->join('posts as p', function ($j) {
                $j->on('p.id', '=', 'r.post_id')->where('p.status', 1)->whereNull('p.deleted_at');
            })
            ->select('t.taxonomy', 't.name', 't.slug', DB::raw('count(*) as c'))
            ->groupBy('t.taxonomy', 't.name', 't.slug')
            ->orderByDesc('c')
            ->get();

        $authors = $base()->where('author_id', '>', 0)
            ->select('author_id', DB::raw('count(*) as c'))
            ->groupBy('author_id')->orderByDesc('c')->get();

        $adminNames = DB::table('admins')
            ->whereIn('id', $authors->pluck('author_id')->all() ?: [0])
            ->pluck('username', 'id')->toArray();

        $months = $base()
            ->whereNotNull('published_at')
            ->select(DB::raw("DATE_FORMAT(published_at, '%Y-%m') as ym"), DB::raw('count(*) as c'))
            ->groupBy('ym')->orderByDesc('ym')->get();

        $template = $this->resolver->resolveOr(
            ['content.archive-matrix', 'content.archive-overview', 'content.list'],
            'content.list'
        );

        return response()
            ->view($template, [
                'types' => $types,
                'terms' => $terms,
                'authors' => $authors,
                'adminNames' => $adminNames,
                'months' => $months,
                'totalPosts' => (int) $base()->count(),
                'template' => $template,
                'seoTitle' => '归档',
                'seoDesc' => '按分类、标签、作者、年月、内容类型浏览全部内容',
                'canonical' => url('/archive'),
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }

    /**
     * GET /search?q=
     *
     * 与 WP 的区别：除了标题、摘要、正文，还会命中自定义字段的值
     * （花型的花宽、色数、机号这些都存在 post_meta 里，搜不到等于白存）。
     */
    public function search(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $q = mb_substr($q, 0, 60);

        $query = DB::table('posts')
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at')
            ->select($this->cols());

        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like) {
                $w->where('posts.title', 'like', $like)
                    ->orWhere('posts.summary', 'like', $like)
                    ->orWhere('posts.content', 'like', $like)
                    ->orWhereIn('posts.id', function ($m) use ($like) {
                        $m->select('post_id')->from('post_meta')->where('meta_value', 'like', $like);
                    });
            });
        } else {
            // 空关键词不返回全站内容，只显示搜索框
            $query->whereRaw('1 = 0');
        }

        return $this->viewList($request, $query, [
            'title'      => $q === '' ? '搜索' : '搜索：' . $q,
            'sub'        => $q === '' ? '输入关键词，标题、正文与参数值都会被搜索' : '搜索结果',
            'kind'       => 'search',
            'keyword'    => $q,
            'emptyText'  => $q === '' ? '输入关键词开始搜索。' : '没有找到相关内容，换个词试试。',
            'candidates' => [
                'content.search',
                'content.list',
            ],
            'canonical'  => url('/search') . ($q !== '' ? '?q=' . urlencode($q) : ''),
            // 搜索结果页不进索引，避免搜索引擎把站内搜索当成内容页收录
            'robots'     => 'noindex,follow',
            'context'    => ['q' => $q],
        ]);
    }

    /**
     * GET /{type} —— 自定义内容类型的归档
     *
     * 只有后台建的类型（is_builtin=0）且开了 has_archive 才给归档页，
     * 否则 404。内置类型继续走 /articles?type=xxx。
     */
    public function typeArchive(Request $request, string $type)
    {
        $ct = DB::table('content_types')
            ->where('key', $type)
            ->where('status', 1)
            ->where('is_builtin', 0)
            ->first();

        abort_if(!$ct, 404);
        abort_unless((int) $ct->has_archive === 1, 404);

        $query = DB::table('posts')
            ->where('posts.post_type', $type)
            ->where('posts.status', 1)
            ->whereNull('posts.deleted_at')
            ->select($this->cols());

        return $this->viewList($request, $query, [
            'title'      => (string) $ct->label,
            'sub'        => (string) ($ct->description ?: '内容归档'),
            'kind'       => 'type',
            'keyword'    => '',
            'emptyText'  => '这个类型下还没有内容。',
            'candidates' => [
                "content.archive-{$type}",
                "content.type-{$type}",
                'content.type',
                'content.list',
            ],
            'canonical'  => url("/{$type}"),
            'context'    => ['type' => $type, 'typeLabel' => $ct->label],
            'field_type' => $type,
        ]);
    }

    /**
     * GET /attachment/{id} —— 媒体附件页（WP 的 attachment 模板）
     *
     * 媒体库里的每个文件都有一个可分享的落地页：图片直接看大图，
     * 文件给出下载入口和元信息。候选链 `attachment` → `content.attachment`。
     */
    public function attachment(Request $request, int $id)
    {
        $media = DB::table('media')->where('id', $id)->first();
        abort_if(!$media, 404);

        $template = $this->resolver->resolveOr(['attachment', 'content.attachment'], 'content.attachment');

        return response()
            ->view($template, [
                'media'     => $media,
                'template'  => $template,
                'seoTitle'  => (string) ($media->name ?: '附件'),
                'seoDesc'   => '站点附件',
                'canonical' => url('/attachment/' . $id),
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }

    /**
     * GET /privacy —— 隐私政策页（WP 的 privacy-policy 模板）
     *
     * 内容不写死：设置 `privacy_page_id` 指向哪个页面就渲染哪个页面；
     * 没配就出一页说明，告诉你去哪儿配。候选链 `privacy` → `content.privacy`。
     */
    public function privacy(Request $request)
    {
        $settings = app(\App\Core\Setting\SettingManager::class);
        $pageId = 0;
        foreach (['privacy_page_id', 'site.privacy_page_id', 'general.privacy_page_id'] as $key) {
            $v = (int) $settings->get($key, 0);
            if ($v > 0) {
                $pageId = $v;
                break;
            }
        }

        $page = $pageId > 0
            ? DB::table('posts')->where('id', $pageId)->where('post_type', 'page')
                ->where('status', 1)->whereNull('deleted_at')->first()
            : null;

        $template = $this->resolver->resolveOr(['privacy', 'content.privacy'], 'content.privacy');

        return response()
            ->view($template, [
                'page'      => $page,
                'pageId'    => $pageId,
                'template'  => $template,
                'seoTitle'  => $page ? (string) $page->title : '隐私政策',
                'seoDesc'   => '隐私政策与数据使用说明',
                'canonical' => url('/privacy'),
                'robots'    => 'index,follow',
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }

    /**
     * GET /embed/{id} —— 极简嵌入页（WP 的 embed 模板）
     *
     * 只有内容本身，没有页头页脚，供 iframe 引用：把一篇文章/一个花型说明
     * 嵌到别的站点或文档里。候选链 `embed` → `content.embed`。
     */
    public function embed(Request $request, int $id)
    {
        $post = DB::table('posts')
            ->where('id', $id)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        abort_if(!$post, 404);

        $template = $this->resolver->resolveOr(['embed', 'content.embed'], 'content.embed');

        return response()
            ->view($template, [
                'post'     => $post,
                'template' => $template,
                'canonical' => url('/post/' . $post->slug),
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
        // 允许被别站 iframe 这件事由 nginx 的 /embed/ location 统一处理
        // （见 sites-available/shop.tllos.com）。这里不再重复设置 X-Frame-Options，
        // 否则同一个头出现两次，浏览器行为不可预期。
    }

    /** 列表页统一的取数与渲染 */
    protected function viewList(Request $request, $query, array $opts)
    {
        $pageSize = 12;

        // 字段筛选（C-03）：类型里只要有一个字段打了 filterable，这一页就自动长出筛选条，
        // 不需要为每种内容类型写一套筛选代码。
        $fieldType = (string) ($opts['field_type'] ?? '');
        $fieldDefs = [];
        $fieldLabels = [];
        $fieldBuckets = [];
        $activeFields = [];
        $activeRaw = [];
        $sortOptions = [];
        $appliedSort = '';

        if ($fieldType !== '') {
            $fieldDefs = $this->fieldFilter->defs($fieldType);
            $sortOptions = $this->fieldFilter->sortDefs($fieldType);
            $activeFields = $this->fieldFilter->active($fieldType, $request->query());
            $activeRaw = array_map(fn ($f) => (string) $f['raw'], $activeFields);

            if ($activeFields !== []) {
                $this->fieldFilter->apply($query, $fieldType, $activeFields, 'posts');
            }

            // 分档计数在「已筛未排」的克隆上算，各维度互不干扰
            $fieldBuckets = $fieldDefs === [] ? [] : $this->fieldFilter->buckets($fieldType, (clone $query), $activeFields);
            foreach ($fieldDefs as $key => $def) {
                $fieldLabels[$key] = $this->fieldFilter->labels($def);
            }

            $appliedSort = $this->fieldFilter->applySort($query, $fieldType, (string) $request->input('sort', ''));
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $pageSize));
        $page = min(max(1, (int) $request->input('page', 1)), $lastPage);

        // 没指定（或指定了不认识的）排序时，回落到站点默认排序
        if ($appliedSort === '') {
            $query->orderByDesc('posts.is_top')
                ->orderByDesc('posts.published_at')
                ->orderByDesc('posts.id');
        }

        $rows = $query->forPage($page, $pageSize)->get();

        // 分页链接：保留当前页面的其他查询参数（搜索词等），只换 page
        $baseParams = $request->query();
        unset($baseParams['page']);
        $pagerUrl = function (int $p) use ($request, $baseParams) {
            $params = $baseParams;
            if ($p > 1) {
                $params['page'] = $p;
            }

            return $request->url() . ($params === [] ? '' : '?' . http_build_query($params));
        };

        $candidates = $this->resolver->withPaged($opts['candidates'], $page);
        $template = $this->resolver->resolveOr($candidates, 'content.list');

        return response()
            ->view($template, [
                'listTitle' => $opts['title'],
                'listSub'   => $opts['sub'],
                'listKind'  => $opts['kind'],
                'listDesc'  => (string) ($opts['desc'] ?? ''),
                'rows'      => $rows,
                'total'     => $total,
                'page'      => $page,
                'lastPage'  => $lastPage,
                'pagerUrl'  => $pagerUrl,
                'keyword'   => (string) ($opts['keyword'] ?? ''),
                'emptyText' => (string) ($opts['emptyText'] ?? '这里还没有内容。'),
                'context'   => $opts['context'] ?? [],
                'template'  => $template,
                'fieldType' => $fieldType,
                'fieldDefs' => $fieldDefs,
                'fieldLabels' => $fieldLabels,
                'fieldBuckets' => $fieldBuckets,
                'activeFields' => $activeFields,
                'activeRaw' => $activeRaw,
                'sortOptions' => $sortOptions,
                'appliedSort' => $appliedSort,
                'seoTitle'  => $opts['title'],
                'seoDesc'   => $opts['sub'],
                'canonical' => $opts['canonical'] ?? url()->current(),
                'seoRobots' => $opts['robots'] ?? 'index,follow',
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }

    protected function cols(): array
    {
        return ['posts.id', 'posts.post_type', 'posts.title', 'posts.slug', 'posts.summary',
                'posts.views', 'posts.published_at', 'posts.cover_media_id'];
    }
}
