<?php

namespace App\Http\Controllers;

use App\Services\ShareCardService;
use Illuminate\Http\Request;

/**
 * 分享短链：/s/{code} → 302 到真实页面
 *
 * code = 类型首字母 + base62(id)
 *   p 花型详情   c 分类列表   h 首页
 *
 * 不建映射表：id 直接编码，少一张表少一处维护，
 * 反正这些页面本身就是公开的，不存在枚举风险。
 *
 * 另有一条分支：社媒抓取器（WhatsApp / Facebook / X / Telegram / Slack / Discord / LinkedIn）
 * 不跑 JS，只会看到 SPA 的全局中文 og 标签——所以命中抓取器时这里直接返回一份
 * 带该花型 og 标签的 HTML（视图 share.card），普通浏览器照旧 302。
 */
class ShortLinkController extends Controller
{
    private const CHARS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** 社媒 / 搜索引擎的链接预览抓取器 UA 特征 */
    private const CRAWLER_UA = [
        'facebookexternalhit',
        'facebookcatalog',
        'whatsapp',
        'twitterbot',
        'telegrambot',
        'slackbot',
        'discordbot',
        'linkedinbot',
        'embedly',
        'pinterest',
        'redditbot',
        'skypeuripreview',
        'vkshare',
        'line-poker',
        'iframely',
        'googlebot',
        'bingbot',
        'applebot',
    ];

    public function go(Request $request, string $code)
    {
        $code = trim($code);

        if ($code === 'h') {
            return redirect('/shop/home');
        }

        $type = $code[0] ?? '';
        $id   = self::decode(substr($code, 1));

        if ($id <= 0) {
            abort(404);
        }

        $target = match ($type) {
            'p' => '/shop/pattern/' . $id,
            'c' => '/shop/patterns?category_id=' . $id,
            default => null,
        };

        if ($target === null) {
            abort(404);
        }

        // 抓取器：给一张带这件花型的卡片，而不是让它去读 SPA 的通用 og
        // ?preview=1 让真人也能看到卡片本身（用来核对"发出去到底什么样"）
        $wantPreview = self::isCrawler((string) $request->userAgent())
            || $request->query('preview') === '1';

        if ($type === 'p' && $wantPreview) {
            $card = $this->preview($request, $code, $id);
            if ($card !== null) {
                return $card;
            }
        }

        return redirect($target);
    }

    /** 组装并渲染 og 卡片；商品不存在时返回 null 走普通跳转 */
    private function preview(Request $request, string $code, int $id)
    {
        $cards = new ShareCardService();
        $p     = $cards->product($id);
        if ($p === null) {
            return null;
        }

        $lang = ShareCardService::langFrom($request->query('lang'), $request->header('Accept-Language'));
        $data = $cards->payload($p, $lang);

        return response()->view('share.card', [
            'title'     => $data['title'],
            'desc'      => $data['desc'],
            'price'     => $data['price'],
            'spec'      => $data['spec'],
            'lang'      => $data['lang'],
            'locale'    => $data['locale'],
            'pageUrl'   => url('/' . ltrim($data['path'], '/')),
            'shortUrl'  => url('/s/' . $code . ($lang === 'zh' ? '' : '?lang=' . $lang)),
            'imageUrl'  => url('/s/' . $code . '/card'),
            'updatedAt' => $data['updated_date'],
        ])->header('X-Robots-Tag', 'noindex');
    }

    /** UA 命中抓取器特征 */
    public static function isCrawler(string $ua): bool
    {
        $ua = strtolower($ua);
        if ($ua === '') {
            return false;
        }

        foreach (self::CRAWLER_UA as $needle) {
            if (str_contains($ua, $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function decode(string $s): int
    {
        $len = strlen($s);
        if ($len === 0 || $len > 9) {
            return 0;
        }

        $n = 0;
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::CHARS, $s[$i]);
            if ($pos === false) {
                return 0;
            }
            $n = $n * 62 + $pos;
        }

        return $n;
    }
}
