@extends('layouts.site')

@section('title', $siteName . ' · ' . $slogan)

@section('nosidebar', '1')

@php
    $__lm   = app(\App\Core\I18n\LocaleManager::class);
    $__code = (string) $__lm->codeOf(app()->getLocale());
    $__code = in_array($__code, ['zh', 'en', 'ja'], true) ? $__code : 'zh';

    // 语言前缀：URL 已带 /en、/ja 时站内链接跟着带，否则点一下掉回中文站
    $L = (request()->segment(1) === $__code && $__code !== 'zh') ? '/' . $__code : '';

    $cz         = app(\App\Core\Theme\Customizer::class)->all();
    $customHero = trim((string) ($cz['home_hero_title'] ?? ''));
    $customSub  = trim((string) ($cz['home_hero_sub'] ?? ''));

    $heroTitle = $customHero !== '' ? $customHero : $siteName;
    $heroSub   = $customSub !== '' ? $customSub : $slogan;

    $latest     = $latest ?? collect();
    $categories = $categories ?? collect();
    $picks      = $patterns ?? collect();
    $catCount   = $categories->count();

    $T = [
        'zh' => [
            'read'     => '浏览内容',
            'shop'     => '进入花型商城',
            'latest'   => '最新内容',
            'latestD'  => '花型、工艺与上机实践的记录',
            'allPost'  => '全部 ' . (int) $stats['posts'] . ' 篇 →',
            'patterns' => '花型商城',
            'patternsD'=> '可下载的提花 BMP 花型',
            'allPat'   => '全部 ' . (int) $stats['patterns'] . ' 款 →',
            'cats'     => '分类',
            'allCat'   => '全部内容 →',
            'view'     => '查看',
            'empty'    => '还没有发布的内容。到后台「内容 → 文章」新建第一篇。',
            'st1'      => '篇文章',
            'st2'      => '款花型',
            'st3'      => '个分类',
        ],
        'en' => [
            'read'     => 'Browse articles',
            'shop'     => 'Enter pattern shop',
            'latest'   => 'Latest',
            'latestD'  => 'Notes on patterns, craft and running them on the machine',
            'allPost'  => 'All ' . (int) $stats['posts'] . ' articles →',
            'patterns' => 'Pattern shop',
            'patternsD'=> 'Downloadable jacquard BMP patterns',
            'allPat'   => 'All ' . (int) $stats['patterns'] . ' patterns →',
            'cats'     => 'Categories',
            'allCat'   => 'All content →',
            'view'     => 'View',
            'empty'    => 'Nothing published yet. Create your first post under Content → Articles.',
            'st1'      => 'articles',
            'st2'      => 'patterns',
            'st3'      => 'categories',
        ],
        'ja' => [
            'read'     => '記事を見る',
            'shop'     => '柄ショップへ',
            'latest'   => '最新記事',
            'latestD'  => '柄・技術・稼働の記録',
            'allPost'  => '全' . (int) $stats['posts'] . '件 →',
            'patterns' => '柄ショップ',
            'patternsD'=> 'ダウンロードできるジャカードBMP柄',
            'allPat'   => '全' . (int) $stats['patterns'] . '点 →',
            'cats'     => 'カテゴリ',
            'allCat'   => 'すべての記事 →',
            'view'     => '見る',
            'empty'    => 'まだ記事がありません。管理画面の「コンテンツ → 記事」から作成してください。',
            'st1'      => '記事',
            'st2'      => '柄',
            'st3'      => 'カテゴリ',
        ],
    ][$__code];
@endphp

@push('head')
@verbatim
<style>
    /* ================= 内核兜底首页（hm- 命名空间） =================
       浅色、克制、以排版取胜：没有主题包时也要像一套正式的门面，
       而不是「引擎默认页」。 */
    .hm-hero {
        background: linear-gradient(180deg, #f4f7fa 0%, #ffffff 100%);
        border-bottom: 1px solid var(--line);
        padding: 54px 20px 50px;
    }
    .hm-hero__in {
        max-width: 1080px; margin: 0 auto;
        display: grid; grid-template-columns: minmax(0, 1.12fr) minmax(0, .88fr);
        gap: 44px; align-items: center;
    }
    .hm-kicker {
        display: inline-flex; align-items: center; gap: 8px;
        font-size: 11.5px; font-weight: 600; letter-spacing: .16em; text-transform: uppercase;
        color: var(--brand);
    }
    .hm-kicker::before { content: ""; width: 18px; height: 2px; background: var(--accent); }
    .hm-hero h1 {
        margin: 14px 0 12px; font-size: 40px; line-height: 1.16;
        letter-spacing: -.022em; font-weight: 800; color: var(--ink);
    }
    .hm-hero__sub {
        margin: 0; font-size: 16px; line-height: 1.8; color: #5b6673; max-width: 30em;
    }
    .hm-hero__cta { display: flex; flex-wrap: wrap; gap: 11px; margin-top: 26px; }
    .hm-btn {
        display: inline-flex; align-items: center; justify-content: center;
        height: 48px; padding: 0 24px; border-radius: 10px;
        font-size: 14.5px; font-weight: 600; text-decoration: none;
        transition: transform .16s ease, background .16s ease, border-color .16s ease;
    }
    .hm-btn--solid { background: var(--brand); color: #fff; }
    .hm-btn--solid:hover { background: #0c3149; transform: translateY(-1px); text-decoration: none; }
    .hm-btn--line { border: 1px solid #d3dae2; color: var(--ink); background: #fff; }
    .hm-btn--line:hover { border-color: var(--brand); color: var(--brand); text-decoration: none; }

    .hm-stats {
        display: flex; flex-wrap: wrap; gap: 0; margin-top: 34px;
        border-top: 1px solid var(--line); padding-top: 20px;
    }
    .hm-stats div { padding-right: 30px; margin-right: 30px; border-right: 1px solid var(--line); }
    .hm-stats div:last-child { border-right: 0; margin-right: 0; padding-right: 0; }
    .hm-stats b { display: block; font-size: 24px; line-height: 1.2; letter-spacing: -.02em; color: var(--ink); }
    .hm-stats span { font-size: 12px; color: #7d8794; }

    .hm-hero__art { display: grid; grid-template-columns: 1fr 1fr; gap: 11px; }
    .hm-hero__art figure {
        margin: 0; aspect-ratio: 1 / 1; border-radius: 12px; overflow: hidden;
        background: #eef2f6; border: 1px solid var(--line); box-shadow: 0 10px 26px rgba(11, 31, 42, .07);
    }
    .hm-hero__art figure:nth-child(2) { transform: translateY(16px); }
    .hm-hero__art img { display: block; width: 100%; height: 100%; object-fit: cover; }

    .hm-sec { margin-top: 44px; }
    .hm-sec__head {
        display: flex; align-items: flex-end; justify-content: space-between;
        gap: 16px; margin-bottom: 18px;
    }
    .hm-sec__head h2 { margin: 0; font-size: 21px; letter-spacing: -.012em; }
    .hm-sec__head p { margin: 6px 0 0; font-size: 13px; color: #7d8794; }
    .hm-sec__head > a { font-size: 13px; color: var(--brand); white-space: nowrap; }
    .hm-sec__head > a:hover { text-decoration: none; opacity: .8; }

    /* 文章卡：靠留白和字号层级取悦眼睛，不加多余装饰 */
    .hm-posts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .hm-post {
        display: flex; flex-direction: column; min-height: 168px;
        background: #fff; border: 1px solid var(--line); border-radius: 12px;
        padding: 22px 22px 18px; color: inherit; text-decoration: none;
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .hm-post:hover {
        transform: translateY(-3px); border-color: var(--brand);
        box-shadow: 0 12px 26px rgba(11, 31, 42, .08); text-decoration: none;
    }
    .hm-post h3 {
        margin: 0 0 9px; font-size: 16.5px; line-height: 1.5; font-weight: 600;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .hm-post p {
        margin: 0 0 14px; font-size: 13.5px; line-height: 1.72; color: #69737f;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .hm-post__foot {
        margin-top: auto; display: flex; justify-content: space-between; gap: 10px;
        font-size: 12px; color: #98a2ad;
    }

    /* 花型卡：和主题包同一套卡片语言，尺寸略小 */
    .hm-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .hm-card {
        display: block; background: #fff; border: 1px solid var(--line); border-radius: 12px;
        overflow: hidden; color: inherit; text-decoration: none;
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .hm-card:hover {
        transform: translateY(-3px); border-color: var(--accent);
        box-shadow: 0 12px 26px rgba(11, 31, 42, .09); text-decoration: none;
    }
    .hm-card__pic { aspect-ratio: 1 / 1; background: #f3f5f7; overflow: hidden; }
    .hm-card__pic img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .45s ease; }
    .hm-card:hover .hm-card__pic img { transform: scale(1.045); }
    .hm-card__b { padding: 12px 13px 14px; }
    .hm-card__t {
        margin: 0; font-size: 13.5px; font-weight: 600; line-height: 1.45;
        display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden;
    }
    .hm-card__m {
        display: flex; align-items: baseline; justify-content: space-between; gap: 8px;
        margin-top: 7px; font-size: 11.5px; color: #7d8794;
    }
    .hm-card__p { font-size: 14px; font-weight: 700; color: var(--brand); }

    /* 分类：胶囊，一行铺开 */
    .hm-chips { display: flex; flex-wrap: wrap; gap: 9px; }
    .hm-chip {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 10px 16px; min-height: 42px; border-radius: 999px;
        background: #fff; border: 1px solid var(--line);
        font-size: 13.5px; color: var(--ink); text-decoration: none;
        transition: border-color .16s ease, color .16s ease, background .16s ease;
    }
    .hm-chip:hover { border-color: var(--brand); color: var(--brand); background: #f7fafc; text-decoration: none; }
    .hm-chip i { font-style: normal; font-size: 11.5px; color: #98a2ad; }
    .hm-chip:hover i { color: var(--brand); opacity: .7; }

    .hm-empty {
        padding: 40px 24px; text-align: center; color: #7d8794; font-size: 14px;
        background: #fff; border: 1px dashed var(--line); border-radius: 12px;
    }

    @media (max-width: 980px) {
        .hm-hero__in { grid-template-columns: 1fr; gap: 32px; }
        .hm-hero h1 { font-size: 33px; }
        .hm-hero__art { max-width: 420px; }
        .hm-posts, .hm-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 720px) {
        .hm-hero { padding: 34px 18px 38px; }
        .hm-hero h1 { font-size: 27px; }
        .hm-hero__sub { font-size: 14.5px; }
        .hm-hero__cta { gap: 9px; margin-top: 22px; }
        .hm-btn { flex: 1 1 100%; height: 48px; }
        .hm-stats { margin-top: 26px; padding-top: 16px; gap: 14px 0; }
        .hm-stats div { padding-right: 16px; margin-right: 16px; }
        .hm-stats b { font-size: 20px; }
        .hm-art { gap: 9px; }

        .hm-sec { margin-top: 32px; }
        .hm-sec__head h2 { font-size: 18px; }
        .hm-sec__head p { font-size: 12.5px; }
        .hm-sec__head > a { font-size: 12.5px; }

        .hm-posts { grid-template-columns: 1fr; gap: 10px; }
        .hm-post { min-height: 0; padding: 18px 18px 16px; }
        .hm-post h3 { font-size: 15.5px; }

        .hm-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
        .hm-card__b { padding: 10px 11px 12px; }
        .hm-card__t { font-size: 12.5px; }

        .hm-chip { padding: 9px 14px; font-size: 13px; }
    }
</style>
@endverbatim
@endpush

@section('hero')
<section class="hm-hero">
    <div class="hm-hero__in">
        <div>
            <div class="hm-kicker">{{ $siteName }}</div>
            <h1>{{ $heroTitle }}</h1>
            @if($heroSub !== '')
                <p class="hm-hero__sub">{{ $heroSub }}</p>
            @endif
            <div class="hm-hero__cta">
                <a class="hm-btn hm-btn--solid" href="{{ $L }}/articles">{{ $T['read'] }}</a>
                @if($mallActive)
                    <a class="hm-btn hm-btn--line" href="{{ $L }}/shop">{{ $T['shop'] }}</a>
                @endif
            </div>
            <div class="hm-stats">
                <div><b>{{ (int) $stats['posts'] }}</b><span>{{ $T['st1'] }}</span></div>
                @if($mallActive)
                    <div><b>{{ (int) $stats['patterns'] }}</b><span>{{ $T['st2'] }}</span></div>
                @endif
                <div><b>{{ $catCount }}</b><span>{{ $T['st3'] }}</span></div>
            </div>
        </div>

        @if($picks->isNotEmpty())
            <div class="hm-hero__art">
                @foreach($picks->take(2) as $p)
                    <figure>
                        <img src="{{ $p->thumb }}" alt="{{ $p->title }}" loading="lazy" decoding="async">
                    </figure>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection

@section('content')
    <section class="hm-sec">
        <div class="hm-sec__head">
            <div>
                <h2>{{ $T['latest'] }}</h2>
                <p>{{ $T['latestD'] }}</p>
            </div>
            @if((int) $stats['posts'] > 0)
                <a href="{{ $L }}/articles">{{ $T['allPost'] }}</a>
            @endif
        </div>

        @if($latest->isEmpty())
            <div class="hm-empty">{{ $T['empty'] }}</div>
        @else
            <div class="hm-posts">
                @foreach($latest as $row)
                    <a class="hm-post" href="{{ $L }}/post/{{ $row->slug }}">
                        <h3>{{ $row->title }}</h3>
                        <p>{{ \Illuminate\Support\Str::limit($row->summary ?: '—', 78) }}</p>
                        <div class="hm-post__foot">
                            <span>{{ !empty($row->published_at) ? date('Y-m-d', strtotime($row->published_at)) : '' }}</span>
                            <span>{{ (int) $row->views }} · {{ $T['view'] }}</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    @if($mallActive && $picks->isNotEmpty())
        <section class="hm-sec">
            <div class="hm-sec__head">
                <div>
                    <h2>{{ $T['patterns'] }}</h2>
                    <p>{{ $T['patternsD'] }}</p>
                </div>
                <a href="{{ $L }}/shop/patterns">{{ $T['allPat'] }}</a>
            </div>
            <div class="hm-grid">
                @foreach($picks as $p)
                    <a class="hm-card" href="{{ $L }}/shop/pattern/{{ $p->id }}">
                        <div class="hm-card__pic">
                            <img src="{{ $p->thumb }}" alt="{{ $p->title }}" loading="lazy" decoding="async">
                        </div>
                        <div class="hm-card__b">
                            <p class="hm-card__t">{{ $p->title }}</p>
                            <div class="hm-card__m">
                                <span>{{ $p->specText ?: 'BMP' }}</span>
                                <b class="hm-card__p">¥{{ $p->priceText }}</b>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if($categories->isNotEmpty())
        <section class="hm-sec">
            <div class="hm-sec__head">
                <div><h2>{{ $T['cats'] }}</h2></div>
                <a href="{{ $L }}/articles">{{ $T['allCat'] }}</a>
            </div>
            <div class="hm-chips">
                @foreach($categories as $cat)
                    <a class="hm-chip" href="{{ $L }}/articles?category={{ urlencode($cat->slug) }}">
                        {{ $cat->name }}<i>{{ (int) $cat->cnt }}</i>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if(request()->boolean('debug'))
        <p style="margin-top:14px"><span class="tpl-badge">模板 {{ $template }}</span></p>
    @endif
@endsection
