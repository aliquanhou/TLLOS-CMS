<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $brand }}">

    @php
        // O-02 / O-03：每页的 meta 与结构化数据由 SeoBuilder 统一算，
        // 控制器传了 $seo 就用它的，没传就按当前页面类型推断。
        $seo = $seo ?? app(\App\Core\Seo\SeoBuilder::class)->resolve(request(), get_defined_vars());
        // 子视图用 @section('title') 写过的标题优先（它比自动推断更准）。
        // 但子视图只负责说"这页叫什么"，品牌名一律在这里补——
        // 过去各视图自己拼 ' · TLLOS'，站点改名后 title 里全是半截站名。
        $__siteShort = (string) (setting('web.website_site_name') ?: setting('站点名称') ?: setting('site_name') ?: 'TLLOS');
        // 首页这类视图自己已经把品牌写进 section title 了，按"品牌词"判断是否需要补，避免 "… · TLLOS 花型库" 重复
        $__brandWord = trim((string) (explode(' ', $__siteShort)[0] ?? '')) ?: $__siteShort;
        $sectionTitle = trim((string) $__env->yieldContent('title'));
        $seoTitle = $sectionTitle !== ''
            ? (str_contains($sectionTitle, $__brandWord) ? $sectionTitle : $sectionTitle . ' · ' . $__siteShort)
            : ($seo['title'] ?? ($seoTitle ?? $__siteShort));
        $seoDesc = $seo['description'] ?? ($seoDesc ?? '');
        // 搜索页、预览页这类「同一内容有无数种入口」的页面，无论控制器传什么，一律不收录，
        // 否则搜索引擎会把参数组合当独立页面收进去，稀释权重。
        $seoRobotsForced = request()->is('search*', 'preview/*', 'embed/*', 'attachment/*', 'api/*')
            ? 'noindex,nofollow' : null;
        $seoRobot = $seoRobotsForced ?? ($seo['robots'] ?? ($seoRobots ?? 'index,follow'));
        $seoImage = $seo['og_image'] ?? ($ogImage ?? null);
        $seoCanonical = $seo['canonical'] ?? ($canonical ?? null);
        // 多语言 + 规范链接：canonical 一律等于「当前语言下的规范 URL」。
        // 控制器算出来的 canonical 是按对象 slug 拼的：它不知道语言前缀，也照顾不到列表页
        // （实测 /articles 会错指到某一篇文章）。统一以当前请求路径为准；
        // 控制器明确置空的（受保护内容、搜索/预览/附件）保持为空，不在这里补。
        $__lm = app(\App\Core\I18n\LocaleManager::class);
        if (is_string($seoCanonical) && $seoCanonical !== ''
            && !request()->is('search*', 'preview/*', 'embed/*', 'attachment/*', 'api/*')) {
            $__code = (string) $__lm->codeOf(app()->getLocale());
            $__path = ltrim(request()->path(), '/');
            if ($__code !== '' && ($__path === $__code || str_starts_with($__path, $__code . '/'))) {
                $__path = ltrim(substr($__path, strlen($__code)), '/');
            }
            $seoCanonical = $__lm->url($__path === '' ? '/' : '/' . $__path);
        }
    @endphp

    {{-- 标题一律走 $seoTitle：它已经合并了子视图的 section title 与品牌名，
         再用 @yield 会让 section 原样顶掉品牌名（这就是 "归档" 孤零零出现在 <title> 里的原因） --}}
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDesc }}">
    @if(!empty($seoKeywords))
        <meta name="keywords" content="{{ $seoKeywords }}">
    @endif
    @if(!empty($seoCanonical))
        <link rel="canonical" href="{{ $seoCanonical }}">
    @endif
    @if(!empty($site_locales) && count($site_locales) > 1)
        @foreach($site_locales as $loc)
    <link rel="alternate" hreflang="{{ $loc['code'] === 'zh' ? 'zh-CN' : $loc['code'] }}" href="{{ $loc['url'] }}">
        @endforeach
    @endif
    <meta property="og:site_name" content="{{ $siteBrandName ?? 'TLLOS' }}">
    <meta property="og:type" content="{{ $seo['og_type'] ?? ($ogType ?? 'website') }}">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDesc }}">
    @if(!empty($seoCanonical))<meta property="og:url" content="{{ $seoCanonical }}">@endif
    @if(!empty($seoImage))
        <meta property="og:image" content="{{ $seoImage }}">
        <meta name="twitter:card" content="{{ $seo['twitter_card'] ?? 'summary_large_image' }}">
        <meta name="twitter:image" content="{{ $seoImage }}">
        <meta name="twitter:title" content="{{ $seoTitle }}">
        <meta name="twitter:description" content="{{ $seoDesc }}">
    @endif
    <meta name="robots" content="{{ $seoRobot }}">
    @if(!empty($seo['jsonld']))
        {!! \App\Core\Seo\SeoBuilder::renderJsonLd($seo['jsonld']) !!}
    @endif
    @stack('head')
    @php do_action('site.head'); @endphp
    @include('partials.styles')
</head>
