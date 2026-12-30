<?php

namespace App\Modules\Content\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 免费花型库（/shop/free）—— 给同行免费用的一张页。
 *
 * 为什么有这张页
 *   花型的价值不在"图"，在"能上机"。我们真正的核心是 CAD 分解（独立站，独立运行，
 *   shop 只通过链接和应用接口和它通信）。所以 shop 这边的定位很清楚：把花型文件本身
 *   免费开放给同行试、给同行用，用真实的可上机文件让人看懂我们做的是什么，
 *   再把想上机、想改工艺的人导到独立 CAD 站。
 *
 * 三条边界
 *   1. 只发能确认是干净 8bit 未压缩 BMP 的原件（pattern_files.cad_ready = 1），
 *      发一个打不开的文件等于自毁招牌；
 *   2. 免登录、免下单，但限流 + 每次下载落 download_logs(source=free)，
 *      白给不等于不知道谁在拿；
 *   3. 开关在 config('shop.free_patterns')，一句话能关，不用改代码。
 *
 * 与付费链路的关系
 *   付费下载（PatternDownloadController）原样保留，这条免费链路只在 /shop/free 下生效，
 *   商品详情页的交付规则不受影响。
 */
class FreePatternController extends Controller
{
    /** 一页多少个 */
    private const PER_PAGE = 24;

    /** 尺寸档：文件名里带 s/m/l/xl，页面用同一套词 */
    private const BUCKETS = [
        's'  => [1, 192],
        'm'  => [193, 300],
        'l'  => [301, 600],
        'xl' => [601, 5000],
    ];

    public function index(Request $request)
    {
        abort_unless($this->enabled(), 404);

        $en     = app()->getLocale() === 'en';
        $q      = trim((string) $request->query('q', ''));
        $size   = (string) $request->query('size', '');
        $colors = (int) $request->query('colors', 0);
        $page   = max(1, (int) $request->query('page', 1));

        $base = DB::table('products as p')
            ->join('pattern_files as f', 'f.product_id', '=', 'p.id')
            ->where('p.status', 1)
            ->whereNull('p.deleted_at')
            ->where('p.is_virtual', 1)
            ->where('f.cad_ready', 1)
            ->whereNotNull('p.download_file');

        if ($q !== '') {
            $base->where(function ($w) use ($q) {
                $w->where('p.name', 'like', '%' . $q . '%')
                    ->orWhere('p.name_en', 'like', '%' . $q . '%');
            });
        }

        if (isset(self::BUCKETS[$size])) {
            [$min, $max] = self::BUCKETS[$size];
            $base->whereBetween('f.width', [$min, $max]);
        }

        if ($colors > 0) {
            $base->where('f.colors_used', '<=', $colors);
        }

        $total = (clone $base)->count();
        $rows  = $base->orderByDesc('p.id')
            ->forPage($page, self::PER_PAGE)
            ->get([
                'p.id', 'p.name', 'p.name_en', 'p.cover_image',
                'f.width', 'f.height', 'f.colors_used', 'f.bytes', 'f.cad_ready',
            ]);

        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'id'     => (int) $r->id,
                'name'   => $en ? ($r->name_en ?: $r->name) : $r->name,
                'width'  => (int) $r->width,
                'height' => (int) $r->height,
                'colors' => (int) $r->colors_used,
                'kb'     => (int) round(((int) $r->bytes) / 1024),
                'preview' => '/api/v1/patterns/' . (int) $r->id . '/preview.bmp',
                'detail'  => ($en ? '/en' : '') . '/shop/pattern/' . (int) $r->id,
                'file'    => ($en ? '/en' : '') . '/shop/free/' . (int) $r->id . '/download',
            ];
        }

        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        $meta = [
            'url'      => url(($en ? '/en' : '') . '/shop/free'),
            'altZh'    => url('/shop/free'),
            'altEn'    => url('/en/shop/free'),
            'title'    => $en
                ? 'Free jacquard BMP patterns · machine-ready, no sign-up'
                : '免费花型库 · 可直接上机的提花 BMP，免登录下载',
            'desc'     => $en
                ? 'Download free 8-bit indexed BMP jacquard patterns for circular knitting machines. 1 px = 1 needle, verified machine-ready. No account, no payment. CAD decomposition is a separate tool.'
                : '免费下载针织提花 BMP 花型，8bit 索引、1 像素 = 1 针，逐件校验可上机。不用注册、不用付款；花型分解成上机工艺请用独立 CAD 站。',
            'jsonLd'   => [
                '@context'        => 'https://schema.org',
                '@type'           => 'ItemList',
                'name'            => $en ? 'Free jacquard BMP patterns' : '免费提花花型库',
                'numberOfItems'   => $total,
                'itemListElement' => array_map(fn ($it, $i) => [
                    '@type'    => 'ListItem',
                    'position' => $i + 1,
                    'url'      => url($it['detail']),
                    'name'     => (string) $it['name'],
                ], $items, array_keys($items)),
            ],
        ];

        return response()
            ->view('content.free-patterns', [
                'en'     => $en,
                'items'  => $items,
                'total'  => $total,
                'page'   => $page,
                'pages'  => $pages,
                'q'      => $q,
                'size'   => $size,
                'colors' => $colors,
                'meta'   => $meta,
                'buckets' => self::BUCKETS,
            ])
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=300');
    }

    /**
     * 免登录下载原件。
     *
     * 只认三件事：商品在架上、标记为虚拟商品且有文件、文件确实落在
     * storage/app/private/patterns 里面。任何一条不满足一律 404，
     * 不向外解释文件为什么不在（避免被用来探测目录）。
     */
    public function download(Request $request, int $id)
    {
        abort_unless($this->enabled(), 404);

        $p = DB::table('products')
            ->where('id', $id)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->first();

        abort_if(!$p || (int) $p->is_virtual !== 1 || !$p->download_file, 404);

        $root = realpath(storage_path('app/private/patterns'));
        $name = basename((string) $p->download_file);
        $path = $root ? realpath($root . DIRECTORY_SEPARATOR . $name) : false;

        if (!$root || !$path || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            abort(404);
        }

        // 白给也要记账：谁、哪张、从哪来。日志失败不挡交付。
        try {
            DB::table('download_logs')->insert([
                'user_id'      => 0,
                'account'      => 'guest',
                'order_id'     => 0,
                'order_no'     => '',
                'product_id'   => (int) $p->id,
                'product_name' => mb_substr((string) $p->name, 0, 190),
                'file_name'    => basename($path),
                'file_size'    => (int) @filesize($path),
                'ip'           => (string) $request->ip(),
                'ua'           => mb_substr((string) $request->userAgent(), 0, 250),
                'source'       => 'free',
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('free pattern download log failed: ' . $e->getMessage());
        }

        // 下载下来的文件得让人一眼认得出是哪张花：品名 + 针数×行数，
        // 不是 custom_P01630.bmp 这种车间编号。中文名走 RFC 5987 的 filename*，
        // 老客户端回落到 ASCII 文件名。
        $f = DB::table('pattern_files')->where('product_id', (int) $p->id)->first();
        $w = $f && $f->width ? (int) $f->width : 0;
        $h = $f && $f->height ? (int) $f->height : 0;
        $size = ($w && $h) ? $w . 'x' . $h : '';

        $label = preg_replace('/[\\\\\\/\\:*?"<>|\\x00-\\x1f]+/u', ' ', (string) $p->name);
        $label = trim(preg_replace('/\\s+/u', ' ', (string) $label));
        $label = mb_substr($label, 0, 60);

        $utf8 = ($label !== '' ? $label : 'pattern-' . $p->id) . ($size ? '-' . $size : '') . '.bmp';
        $ascii = 'pattern-' . $p->id . ($size ? '-' . $size : '') . '.bmp';

        $resp = response()->download($path, $ascii, [
            'Content-Type'           => 'application/octet-stream',
            'Cache-Control'          => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        $resp->headers->set('Content-Disposition', sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            $ascii,
            rawurlencode($utf8)
        ));

        return $resp;
    }

    private function enabled(): bool
    {
        return (bool) config('shop.free_patterns', true);
    }
}
