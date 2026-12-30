@php
    // 主题即皮肤：品牌色/强调色/底色/正文色全部读当前主题的 theme.json，
    // 换主题不用改这两个服务端页面，核心视图自动跟着变。
    $themeMeta = app(\App\Core\Theme\ThemeManager::class)->publicConfig();
    $tc = $themeMeta['colors'] ?? [];

    // T-06 主题定制：站主在后台改的那几项叠在主题默认之上（换主题不丢定制）
    $custom = app(\App\Core\Theme\Customizer::class)->all();

    $brand = $custom['color_primary'] ?: ($tc['primary'] ?? '#0f3d5c');
    $accent = $custom['color_accent'] ?: ($tc['accent'] ?? '#e2b04a');
    $themeBg = $custom['color_background'] ?: ($tc['background'] ?? '#ffffff');
    $floor = strtolower($themeBg) === '#ffffff' ? '#f6f7f9' : $themeBg;
    $inkColor = $custom['color_text'] ?: ($tc['text'] ?? '#16202b');
    $wrapMax = (int) ($custom['content_width'] ?: 1080);
    $archiveCols = max(1, (int) ($custom['archive_columns'] ?: 3));

    // 小工具：侧栏有内容才走两栏，否则保持单栏（不让空侧栏留白）
    $widgets = app(\App\Core\Widget\WidgetManager::class);
    $sidebarOn = $widgets->has('sidebar');
    // 首页/说明页这类整幅版式声明 @section('nosidebar') 关掉侧栏，避免侧栏抢门户的版面
    if (trim($__env->yieldContent('nosidebar')) !== '') {
        $sidebarOn = false;
    }

    // 商城是可整包停用的业务包：停用时前台不出现任何商城入口，站点只剩内容
    $mallOn = app(\App\Core\Module\ModuleManager::class)->isBundleActive('mall');
    $shopUrl = function (string $p = '') {
        $m = app(\App\Core\I18n\LocaleManager::class);
        $base = $m->url('/shop', app()->getLocale());

        return $p === '' ? $base : $base . '/' . ltrim($p, '/');
    };

    $siteBrandName = (string) ($custom['brand_name'] ?: (setting('站点名称') ?: 'TLLOS'));
    $siteBrandSub  = (string) ($custom['brand_sub'] ?: (setting('站点副标题') ?: '花型与针织资料'));
    $siteLogo      = (string) ($custom['logo'] ?? '');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $site_locale ?? 'zh_CN') }}">
@include('partials.head')
<body>
@php do_action('site.body.start'); @endphp
{{-- 下面每一块都是独立视图，主题只要在 themes/<key>/views/partials/ 放同名文件即可接管，
     没放的那块自动回落到内核版本——这就是「主题只写想改的那几块」。 --}}
@include('partials.header')

@if(!empty($previewStatus))
    <div class="pv-bar">
        预览模式 · {{ $previewStatus }} · 此页不公开、不进搜索引擎、不计浏览量
    </div>
@endif

@hasSection('hero')
    @yield('hero')
@endif

@include('partials.tpl-debug')

<div class="wrap {{ $sidebarOn ? 'wrap--aside' : '' }}">
    <div class="main">
        @yield('content')
    </div>
    @if($sidebarOn)
        @include('partials.sidebar')
    @endif
</div>

@php do_action('site.footer.before'); @endphp
@include('partials.footer')
@php do_action('site.body.end'); @endphp
</body>
</html>
