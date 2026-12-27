<?php

namespace App\Modules\Content\Controllers;

use App\Core\Module\ModuleManager;
use App\Core\Theme\TemplateResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * 站点首页（2026-12-27）
 *
 * 这里的主次关系是硬的：站点主体是内容系统，商城是站内的一个可停用模块。
 * 所以首页由内容内核渲染，商城只在「mall 业务包已启用」时作为一个频道出现在页面上；
 * 停掉商城，首页照样成立，只是少一个频道——这就是「商城寄生在 CMS 里」的可见证据。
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

        // 最新内容（文章为主；页面不进门面列表）
        $latest = DB::table('posts')
            ->where('post_type', 'post')
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderByDesc('is_top')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(4)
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
        ];

        // 花型频道：只有商城启用时才准备数据（停用时这张卡片连查都不查）
        $patterns = collect();
        if ($mallActive) {
            $stats['patterns'] = (int) DB::table('posts')
                ->where('post_type', 'product')->where('status', 1)->whereNull('deleted_at')->count();

            $rows = DB::table('posts as po')
                ->leftJoin('products as p', 'p.id', '=', 'po.id')
                ->where('po.post_type', 'product')
                ->where('po.status', 1)
                ->whereNull('po.deleted_at')
                ->orderByDesc('p.sales')
                ->orderByDesc('po.id')
                ->limit(6)
                ->get(['po.id', 'po.title', 'p.main_image', 'p.price', 'p.specs']);

            foreach ($rows as $row) {
                $sp = json_decode((string) ($row->specs ?? ''), true);
                $sp = is_array($sp) ? $sp : [];
                $w  = (float) ($sp['width'] ?? 0);
                $h  = (float) ($sp['height'] ?? 0);

                $row->ratio     = round($w > 0 && $h > 0 ? min(1.34, max(0.75, $w / $h)) : 1, 4);
                $row->thumb     = $this->thumbOf((string) ($row->main_image ?? ''));
                $row->priceText = rtrim(rtrim(number_format((float) ($row->price ?? 0), 2, '.', ''), '0'), '.');
                $row->specText  = implode(' · ', array_filter([
                    ($w > 0 && $h > 0) ? round($w) . '×' . round($h) : '',
                    !empty($sp['colors']) ? $sp['colors'] . ' 色' : '',
                ]));
                $patterns->push($row);
            }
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
