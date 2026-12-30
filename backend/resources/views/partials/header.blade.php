@php
    // S-01：站点头部菜单来自「导航」配置（nav_menus/nav_items），不再写死在模板里。
    // 没配过就由 NavResolver 给一套兜底项，前台不会空着。
    $navKey = (string) (setting('nav_primary_key') ?: 'primary');
    $navResolver = app(\App\Core\Navigation\NavResolver::class);
    $navItems = $navResolver->tree($navKey);
    $navCurrent = '/' . ltrim(request()->path(), '/');
@endphp
<header class="site-head">
    <div class="site-head-inner">
        <a class="brand" href="/">
            @if(!empty($siteLogo))
                <img class="brand-logo" src="{{ $siteLogo }}" alt="{{ $siteBrandName ?? 'TLLOS' }}">
            @endif
            {{ $siteBrandName ?? 'TLLOS' }}<small>{{ $siteBrandSub ?? '' }}</small>
        </a>
        <nav class="nav">
            @foreach($navItems as $item)
                @php
                    $hasKids = !empty($item['children']);
                    $on = $navResolver->isActive($item, $navCurrent);
                @endphp
                @if($hasKids)
                    <div class="nav-drop{{ $on ? ' on' : '' }}">
                        <a href="{{ $item['url'] }}" target="{{ $item['target'] ?? '_self' }}">{{ $item['title'] }}<span class="nav-caret"></span></a>
                        <div class="nav-sub">
                            @foreach($item['children'] as $child)
                                <a href="{{ $child['url'] }}" target="{{ $child['target'] ?? '_self' }}"
                                   class="{{ $navResolver->isActive($child, $navCurrent) ? 'on' : '' }}">{{ $child['title'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @else
                    <a href="{{ $item['url'] }}" target="{{ $item['target'] ?? '_self' }}"
                       class="{{ $on ? 'on' : '' }}">{{ $item['title'] }}</a>
                @endif
            @endforeach
        </nav>
        @if(count($site_locales ?? []) > 1)
            <div class="site-lang" role="group" aria-label="{{ __('site.language.switch') }}">
                @foreach($site_locales as $loc)
                    <a href="{{ $loc['url'] }}" hreflang="{{ $loc['code'] }}"
                       class="{{ $loc['current'] ? 'on' : '' }}" title="{{ $loc['name'] }}">{{ $loc['name'] }}</a>
                @endforeach
            </div>
        @endif
    </div>
</header>
<style>
    .site-head .nav { display: flex; align-items: center; gap: 4px; flex-wrap: wrap; }
    .site-head .nav > a, .site-head .nav-drop > a {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 6px 10px; border-radius: 6px; color: inherit; text-decoration: none; line-height: 1.2;
    }
    .site-head .nav > a:hover, .site-head .nav-drop > a:hover,
    .site-head .nav > a.on, .site-head .nav-drop.on > a { background: rgba(0, 0, 0, .06); }
    .site-head .nav-drop { position: relative; }
    .site-head .nav-caret {
        width: 0; height: 0; border-left: 4px solid transparent; border-right: 4px solid transparent;
        border-top: 5px solid currentColor; opacity: .55;
    }
    .site-head .nav-sub {
        position: absolute; left: 0; top: 100%; min-width: 168px; padding: 6px;
        background: #fff; border: 1px solid rgba(0, 0, 0, .08); border-radius: 8px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, .1); display: none; z-index: 30;
    }
    .site-head .nav-drop:hover .nav-sub, .site-head .nav-drop:focus-within .nav-sub { display: block; }
    .site-head .nav-sub a {
        display: block; padding: 7px 10px; border-radius: 6px; color: inherit; text-decoration: none; white-space: nowrap;
    }
    .site-head .nav-sub a:hover, .site-head .nav-sub a.on { background: rgba(0, 0, 0, .06); }
    .site-head .site-lang { display: inline-flex; gap: 2px; margin-left: 12px; padding-left: 12px; border-left: 1px solid rgba(0, 0, 0, .1); }
    .site-head .site-lang a { padding: 4px 8px; border-radius: 5px; font-size: 13px; text-decoration: none; color: inherit; opacity: .6; }
    .site-head .site-lang a:hover { opacity: .9; background: rgba(0, 0, 0, .06); }
    .site-head .site-lang a.on { opacity: 1; font-weight: 600; }
</style>
