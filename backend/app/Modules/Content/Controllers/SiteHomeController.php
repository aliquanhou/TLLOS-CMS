<?php

namespace App\Modules\Content\Controllers;

use App\Core\Module\ModuleManager;
use App\Core\Theme\TemplateResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * 站点首页（2026-12-27 建立，2026-12-28 改版为「商品价值导向」）
 *
 * 主次关系不变：站点主体是内容系统，商城是站内的可停用模块。
 * 但版面的重心调过来了——首页第一屏和前半页讲「花型商品本身值多少」，
 * 文章挪到页面末段，只作为专业背书，不再占据黄金位置。
 *
 * 与 ArticlePageController 同一套模板层级：主题 views 目录优先级最高，换主题即换版式。
 */
class SiteHomeController extends Controller
{
    public function __construct(protected TemplateResolver $resolver)
    {
    }

    public function index(Request $request)
    {
        $modules    = app(ModuleManager::class);
        $mallActive = $modules->isBundleActive('mall');

        // 最新内容：首页只留 3 条，把版面让给花型（文章是背书，不是主角）
        $latest = DB::table('posts')
            ->where('post_type', 'post')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderByDesc('is_top')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get(['id', 'title', 'slug', 'summary', 'views', 'published_at']);

        // 分类（只列有已发布内容的）
        $categories = DB::table('terms as t')
            ->join('term_relationships as r', 'r.term_id', '=', 't.id')
            ->join('posts as p', 'p.id', '=', 'r.post_id')
            ->where('t.taxonomy', 'post_category')
            ->where('p.post_type', 'post')
            ->where('p.status', 1)
            ->whereNull('p.deleted_at')
            ->groupBy('t.id', 't.name', 't.slug')
            ->selectRaw('t.id, t.name, t.slug, count(*) as cnt')
            ->orderByDesc('cnt')
            ->limit(8)
            ->get();

        $stats = [
            'posts' => (int) DB::table('posts')
                ->where('post_type', 'post')->where('status', 1)->whereNull('deleted_at')->count(),
            'pages' => (int) DB::table('posts')
                ->where('post_type', 'page')->where('status', 1)->whereNull('deleted_at')->count(),
            'patterns' => 0,
            'series'   => 0,
        ];

        // 花型频道：只有商城启用时才准备数据（停用时这张卡片连查都不查）
        $patterns = collect();
        $series   = collect();

        if ($mallActive) {
            $stats['patterns'] = (int) DB::table('posts')
                ->where('post_type', 'product')->where('status', 1)->whereNull('deleted_at')->count();

            // 首页精选：按销量取 8 款。卡片要能直接看出工艺规格，所以把 width/height/colors 解析出来。
            $rows = DB::table('posts as po')
                ->leftJoin('products as p', 'p.id', '=', 'po.id')
                ->where('po.post_type', 'product')
                ->where('po.status', 1)
                ->whereNull('po.deleted_at')
                ->orderByDesc('p.sales')
                ->orderByDesc('po.id')
                ->limit(8)
                ->get(['po.id', 'po.title', 'p.main_image', 'p.price', 'p.sales', 'p.specs']);

            foreach ($rows as $row) {
                $sp = json_decode((string) ($row->specs ?? ''), true);
                $sp = is_array($sp) ? $sp : [];
                $w  = (float) ($sp['width'] ?? 0);
                $h  = (float) ($sp['height'] ?? 0);

                $row->ratio     = round($w > 0 && $h > 0 ? min(1.34, max(0.75, $w / $h)) : 1, 4);
                $row->thumb     = $this->thumbOf((string) ($row->main_image ?? ''));
                $row->full      = (string) ($row->main_image ?? '');
                $row->priceText = rtrim(rtrim(number_format((float) ($row->price ?? 0), 2, '.', ''), '0'), '.');
                $row->specText  = implode(' · ', array_filter([
                    ($w > 0 && $h > 0) ? round($w) . '×' . round($h) : '',
                    !empty($sp['colors']) ? $sp['colors'] . ' 色' : '',
                ]));
                $row->colors    = (int) ($sp['colors'] ?? 0);
                $row->width     = (int) round($w);
                $row->height    = (int) round($h);
                $patterns->push($row);
            }

            // 主题系列：二级分类 + 实际在售款数（含三级子类），只取有货的前 8 个
            $series = collect(DB::select(
                'select c2.id, c2.name, c2.name_en, count(distinct p.id) as cnt
                   from product_categories c2
              left join product_categories c3 on c3.parent_id = c2.id
              left join products p on p.category_id in (c2.id, c3.id)
                        and p.status = 1 and p.deleted_at is null
                  where c2.level = 2 and c2.status = 1
               group by c2.id, c2.name, c2.name_en
                 having cnt > 0
               order by cnt desc, c2.id
                  limit 8'
            ));

            // 系列总数（页面上要写「49 个系列」这类总量，不能拿上面 limit 8 的长度凑）
            $stats['series'] = (int) DB::table('product_categories')
                ->where('level', 2)->where('status', 1)->count();
        }

        $template = $this->resolver->resolveOr(['home', 'content.home'], 'content.home');

        $siteName = (string) (setting('站点名称') ?: setting('site_name') ?: 'TLLOS');

        return response()
            ->view($template, [
                'siteName'   => $siteName,
                'slogan'     => (string) (setting('站点副标题') ?: setting('site_slogan') ?: '花型与针织工艺资料库'),
                'latest'     => $latest,
                'categories' => $categories,
                'stats'      => $stats,
                'mallActive' => $mallActive,
                'patterns'   => $patterns,
                'series'     => $series,
                'template'   => $template,
                'seoTitle'   => $siteName,
                'seoDesc'    => (string) (setting('站点描述') ?: '花型设计、针织工艺与提花图案资料站点'),
                'canonical'  => url('/'),
            ])
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }

    /** 列表缩略图：/x/j483.jpg -> /x/j483-t.jpg（与归档页同规则） */
    protected function thumbOf(string $url): string
    {
        if ($url === '') {
            return '/placeholder.svg';
        }
        $thumb = preg_replace('#/([^/]+)\.jpe?g$#i', '/$1-t.jpg', $url);

        return $thumb ?: $url;
    }
}
