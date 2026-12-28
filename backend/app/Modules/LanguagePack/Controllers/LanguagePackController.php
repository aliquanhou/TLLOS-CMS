<?php

namespace App\Modules\LanguagePack\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\I18n\LocaleManager;
use App\Modules\LanguagePack\Services\PackService;
use Illuminate\Http\Request;

/**
 * 语言包：前台按域下发词条，后台看清单、重编译。
 *
 * 公开接口
 *   GET  /api/v1/i18n/catalog                语言与域清单
 *   GET  /api/v1/i18n/{locale}/{domain}      某语言某域的词典（带 ETag）
 * 后台接口
 *   GET  /api/v1/admin/language-pack         清单 + 站点默认/启用语言
 *   POST /api/v1/admin/language-pack/compile 重新编译全部 PO
 */
class LanguagePackController extends BaseController
{
    public function __construct(protected PackService $packs)
    {
    }

    /** 公开：语言与域的清单（不吐词条内容） */
    public function catalog()
    {
        return $this->success($this->summary());
    }

    /** 公开：某语言某域词典，带 ETag 让浏览器/CDN 长缓存 */
    public function dictionary(string $locale, string $domain)
    {
        $locale = preg_replace('/[^A-Za-z_\-]/', '', $locale);
        $domain = preg_replace('/[^a-z]/', '', strtolower($domain));

        $messages = $this->packs->dictionary($locale, $domain);

        if ($messages === []) {
            return $this->error('语言包不存在', 404);
        }

        $etag = '"' . md5(json_encode($messages)) . '"';

        if (request()->headers->get('If-None-Match') === $etag) {
            return response('', 304);
        }

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'locale' => $locale,
                'domain' => $domain,
                'count' => count($messages),
                'messages' => $messages,
            ],
        ])->setEtag(md5(json_encode($messages)))
            ->setPublic()
            // 以前是 7 天：改了 PO 编译出来，前台最多要等一周才更新。
            // 现在浏览器每次最多缓存 60 秒，之后带 If-None-Match 回源校验，内容没变只走 304。
            ->setMaxAge(60);
    }

    /** 后台：语言包总览 */
    public function index()
    {
        $manager = app(LocaleManager::class);

        return $this->success([
            'packs' => $this->packs->catalog(),
            'supported' => $this->summary()['supported'],
            'site_default' => $manager->defaultLocale(),
            'site_enabled' => $manager->enabled(),
            'base_path' => $this->packs->basePath(),
        ]);
    }

    /** 后台：重新编译全部 PO */
    public function compile(Request $request)
    {
        $report = $this->packs->compileAll();

        return $this->success(['compiled' => $report], '编译完成');
    }

    protected function summary(): array
    {
        $supported = [];
        foreach ((array) config('i18n.supported', []) as $locale => $meta) {
            $supported[] = [
                'locale' => $locale,
                'code' => (string) ($meta['code'] ?? $locale),
                'native' => (string) ($meta['native'] ?? $locale),
            ];
        }

        return [
            'supported' => $supported,
            'packs' => $this->packs->catalog(),
            'domains' => ['admin', 'site', 'console', 'content'],
        ];
    }
}
