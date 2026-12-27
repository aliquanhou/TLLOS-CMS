<?php

namespace App\Modules\Content\Controllers;

use App\Core\Module\ModuleManager;
use App\Core\Theme\TemplateResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\File;

/**
 * 商城入口门（2026-12-27）
 *
 * 商城是一个可整包停用的业务包（bundle=mall），它的前端 SPA 部署在 public/shop/。
 * 这个控制器是「门」：所有 /shop 下的页面请求都先过这里，由平台判断商城开没开——
 *
 *   开着  → 吐出 SPA 的 index.html，商城就像往常一样跑；
 *   关着  → 不吐 SPA，改渲染一张「这个频道暂未开放」的说明页，引导回内容站。
 *
 * 为什么要绕这一道，而不是让 nginx 直接把 /shop 指到静态 index.html：
 * 那样「商城关没关」这个判断就落在 nginx 配置里，改一次开关要改服务器、还要 reload；
 * 放在这里，后台点一下开关立刻生效，符合「平台管模块、模块不自作主张」的分工。
 *
 * 静态资源（/shop/assets/*.js 等）由 nginx 的 try_files 直接命中文件，不经过这里。
 */
class ShopEntryController extends Controller
{
    public function __construct(protected TemplateResolver $resolver)
    {
    }

    public function entry(Request $request)
    {
        $mallActive = app(ModuleManager::class)->isBundleActive('mall');

        if (!$mallActive) {
            return $this->closedPage();
        }

        $index = public_path('shop/index.html');
        if (!File::exists($index)) {
            return response(
                '<!doctype html><meta charset="utf-8"><title>商城前端未部署</title>'
                . '<p style="font:16px/1.8 system-ui;padding:40px">商城模块已启用，但前端文件 <code>public/shop/index.html</code> 不存在。</p>',
                503
            )->header('Content-Type', 'text/html; charset=utf-8');
        }

        // 入口 HTML 绝不缓存：前端发版后旧 hash 资源会被清掉，缓存住就是白屏
        return response(File::get($index))
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /** 商城停用时的说明页：仍是内容站的皮，不另起一套样式 */
    protected function closedPage()
    {
        $template = $this->resolver->resolveOr(['shop-off'], 'content.shop-off');

        return response()
            ->view($template, [
                'seoTitle' => '频道暂未开放 · ' . (string) (setting('站点名称') ?: 'TLLOS'),
                'seoDesc'  => '该频道当前未启用。',
                'canonical' => url('/shop'),
                'template' => $template,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('X-TLLOS-Template', $template . '@' . (string) $this->resolver->owner($template));
    }
}
