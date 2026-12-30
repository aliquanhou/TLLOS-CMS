@extends('layouts.site')

@section('title', $siteName . ' · ' . $slogan)

@section('nosidebar', '1')

@php
    $__lm   = app(\App\Core\I18n\LocaleManager::class);
    $__code = (string) $__lm->codeOf(app()->getLocale());
    $__code = in_array($__code, ['zh', 'en', 'ja'], true) ? $__code : 'zh';

    // 语言前缀：当前 URL 已带 /en、/ja 时，站内链接必须跟着带，否则点一下就掉回中文站
    $L      = (request()->segment(1) === $__code && $__code !== 'zh') ? '/' . $__code : '';
    $shop   = $L . '/shop';
    $browse = $L . '/shop/patterns';

    $patternTotal = (int) ($stats['patterns'] ?? 0);
    $seriesTotal  = (int) ($stats['series'] ?? 0);
    $seriesAll    = $series ?? collect();
    $picks        = $patterns ?? collect();
    $heroPics     = $picks->take(4);
    $latest       = $latest ?? collect();

    // 后台定制器里显式写过首页大标题就用站主的，没写过才用这套新文案
    $cz          = app(\App\Core\Theme\Customizer::class)->all();
    $customHero  = trim((string) ($cz['home_hero_title'] ?? ''));
    $customLede  = trim((string) ($cz['home_hero_sub'] ?? ''));

    $C = [
        'zh' => [
            'eyebrow' => 'TLLOS · ORIGINAL JACQUARD LIBRARY',
            'h1'      => '原创提花花型',
            'h1b'     => '为提花圆机量产准备',
            'lede'    => $patternTotal . ' 款自主设计的针织提花图案，1 像素 = 1 针，8 位索引 BMP 直上提花圆机。选中即买，付款即下载。',
            'cta1'    => '浏览全部 ' . $patternTotal . ' 款花型',
            'cta2'    => '价格与授权',
            'trust'   => ['即时下载', '8 位索引 BMP', '商用授权', '全球交付'],
            'st'      => [$patternTotal, '在售花型', $seriesTotal, '主题系列', '2976', '针机台适配', '100%', '原创设计'],
            'pickT'   => '精选花型',
            'pickD'   => '按人气挑选，每款都是可直接上机的 8 位索引 BMP',
            'all'     => '全部 ' . $patternTotal . ' 款 →',
            'serT'    => '按主题系列浏览',
            'serD'    => $seriesTotal . ' 个系列，覆盖几何、花卉、动物、抽象与意境题材',
            'stepT'   => '三步拿到可上机的花型',
            'steps'   => [
                ['挑选', '按系列筛选，看清宽 × 高与色数，确认适合你的机台'],
                ['支付', '在线下单，支付成功即刻生效'],
                ['下载上机', '下载原尺寸 8 位索引 BMP，直接导入提花机'],
            ],
            'licT'    => '价格与授权',
            'licD'    => '单张买断使用权，也可按系列打包；需要独占版权可直接洽谈',
            'lic'     => [
                ['单张购买', '¥1', '起 / 张', '单款永久使用，付款后立即下载原图 BMP', '立即选购', $browse],
                ['主题系列包', '按系列', '打包计价', '同一系列多款一起买，成本更低', '即将开放', ''],
                ['版权买断', '独占', '作品下架', '买断后该花型从图库下架，仅授权给你', '联系洽谈', $L . '/page/about'],
            ],
            'noteT'   => '花型与工艺资料',
            'noteD'   => '提花工艺、花型设计与上机实践的记录',
            'noteAll' => '全部文章 →',
            'more'    => '查看',
        ],
        'en' => [
            'eyebrow' => 'TLLOS · ORIGINAL JACQUARD LIBRARY',
            'h1'      => 'Original Jacquard Patterns',
            'h1b'     => 'Ready for production knitting',
            'lede'    => $patternTotal . ' in-house designs, 1 pixel = 1 needle, 8-bit indexed BMP that loads straight into your jacquard machine. Pick it, pay, download.',
            'cta1'    => 'Browse all ' . $patternTotal . ' patterns',
            'cta2'    => 'Pricing & licensing',
            'trust'   => ['Instant download', '8-bit indexed BMP', 'Commercial licence', 'Worldwide delivery'],
            'st'      => [$patternTotal, 'Patterns on sale', $seriesTotal, 'Theme series', '2976', 'Needle-ready', '100%', 'Original design'],
            'pickT'   => 'Featured patterns',
            'pickD'   => 'Chosen by popularity — every one is a machine-ready 8-bit indexed BMP',
            'all'     => 'All ' . $patternTotal . ' patterns →',
            'serT'    => 'Browse by theme',
            'serD'    => $seriesTotal . ' series across geometric, floral, fauna, abstract and ambience',
            'stepT'   => 'Three steps to a machine-ready pattern',
            'steps'   => [
                ['Choose', 'Filter by series, check width × height and colour count against your machine'],
                ['Pay', 'Check out online — the order is active the moment payment clears'],
                ['Download & knit', 'Grab the original-size 8-bit indexed BMP and load it'],
            ],
            'licT'    => 'Pricing & licensing',
            'licD'    => 'Buy a single pattern, bundle a whole series, or license it exclusively',
            'lic'     => [
                ['Single pattern', '¥1', 'from / each', 'Permanent use of one pattern, instant download of the original BMP', 'Browse patterns', $browse],
                ['Series bundle', 'Per series', 'bundled price', 'Several patterns from one theme, better value', 'Coming soon', ''],
                ['Copyright buyout', 'Exclusive', 'delisted', 'Once bought out the pattern leaves the library and is licensed to you alone', 'Contact us', $L . '/page/about'],
            ],
            'noteT'   => 'Pattern & craft notes',
            'noteD'   => 'Notes on jacquard craft, pattern design and running them on the machine',
            'noteAll' => 'All articles →',
            'more'    => 'View',
        ],
        'ja' => [
            'eyebrow' => 'TLLOS · オリジナルジャカードライブラリ',
            'h1'      => 'オリジナルジャカード柄',
            'h1b'     => '量産機にそのまま投入',
            'lede'    => '自社デザイン' . $patternTotal . '点。1ピクセル＝1針、8bitインデックスBMPなのでジャカード機にそのまま読み込めます。選んで、支払って、すぐダウンロード。',
            'cta1'    => $patternTotal . '点すべてを見る',
            'cta2'    => '価格とライセンス',
            'trust'   => ['即時ダウンロード', '8bitインデックスBMP', '商用ライセンス', '世界中に配信'],
            'st'      => [$patternTotal, '販売中の柄', $seriesTotal, 'テーマシリーズ', '2976', '針対応', '100%', 'オリジナル'],
            'pickT'   => '注目の柄',
            'pickD'   => '人気順に選んだ、すぐ稼働できる8bitインデックスBMP',
            'all'     => '全' . $patternTotal . '点 →',
            'serT'    => 'テーマ別に見る',
            'serD'    => $seriesTotal . 'シリーズ。幾何・花卉・動物・抽象・情景まで',
            'stepT'   => '3ステップで稼働できる柄を',
            'steps'   => [
                ['選ぶ', 'シリーズで絞り込み、幅×高さと色数を機台に合わせて確認'],
                ['支払う', 'オンライン決済。完了と同時に有効になります'],
                ['ダウンロード', '原寸8bitインデックスBMPを機台へ読み込み'],
            ],
            'licT'    => '価格とライセンス',
            'licD'    => '単品購入、シリーズまとめ買い、独占ライセンスから選べます',
            'lic'     => [
                ['単品購入', '¥1', '〜 / 点', '1柄を永続利用。決済後すぐ原図BMPをダウンロード', '購入する', $browse],
                ['シリーズパック', 'シリーズ単位', 'まとめ価格', '同じテーマをまとめて購入するとお得', '近日公開', ''],
                ['著作権買い取り', '独占', '図庫から削除', '買い取った柄は図庫から外れ、あなた専用になります', 'お問い合わせ', $L . '/page/about'],
            ],
            'noteT'   => '柄と技術の資料',
            'noteD'   => 'ジャカード技術、柄設計、実際の稼働記録',
            'noteAll' => 'すべての記事 →',
            'more'    => '見る',
        ],
    ][$__code];

    $heroTitle = $customHero !== '' ? $customHero : $C['h1'];
    $heroLede  = $customLede !== '' ? $customLede : $C['lede'];
@endphp

@push('head')
@verbatim
<style>
    /* ================= 首页专用样式（hp- 命名空间，不碰全局样式） ================= */
    .hp-hero {
        position: relative; overflow: hidden;
        background: #0b1f2a;
        background-image:
            radial-gradient(900px 420px at 16% -12%, rgba(226, 176, 74, .18), transparent 62%),
            radial-gradient(820px 420px at 94% 6%, rgba(56, 132, 189, .26), transparent 58%);
        color: #fff;
        padding: 58px 20px 74px;
    }
    .hp-hero__in {
        max-width: 1080px; margin: 0 auto;
        display: grid; grid-template-columns: minmax(0, 1.02fr) minmax(0, .98fr);
        gap: 48px; align-items: center;
    }
    .hp-eyebrow {
        font-size: 11.5px; letter-spacing: .2em; text-transform: uppercase;
        color: rgba(255, 255, 255, .5); font-weight: 600;
    }
    .hp-hero h1 {
        margin: 16px 0 0; font-size: 46px; line-height: 1.14; letter-spacing: -.02em;
        font-weight: 800; color: #fff;
    }
    .hp-hero h1 span {
        display: block; margin-top: 8px; font-size: 20px; font-weight: 500;
        letter-spacing: 0; color: rgba(255, 255, 255, .66);
    }
    .hp-lede {
        margin: 20px 0 0; font-size: 15.5px; line-height: 1.85; max-width: 33em;
        color: rgba(255, 255, 255, .76);
    }
    .hp-hero__cta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 30px; }
    .hp-btn {
        display: inline-flex; align-items: center; justify-content: center;
        height: 50px; padding: 0 26px; border-radius: 10px;
        font-size: 15px; font-weight: 600; text-decoration: none;
        transition: transform .16s ease, background .16s ease, border-color .16s ease;
    }
    .hp-btn--solid { background: var(--accent); color: #16232e; }
    .hp-btn--solid:hover { transform: translateY(-1px); background: #eec063; text-decoration: none; }
    .hp-btn--line { border: 1px solid rgba(255, 255, 255, .34); color: #fff; }
    .hp-btn--line:hover { background: rgba(255, 255, 255, .1); border-color: rgba(255, 255, 255, .6); text-decoration: none; }
    .hp-trust {
        list-style: none; display: flex; flex-wrap: wrap; gap: 8px 22px;
        margin: 28px 0 0; padding: 0; font-size: 12.5px; color: rgba(255, 255, 255, .58);
    }
    .hp-trust li { display: inline-flex; align-items: center; gap: 7px; }
    .hp-trust li::before {
        content: ""; width: 13px; height: 13px; flex: none; border-radius: 50%;
        background: rgba(226, 176, 74, .18);
        box-shadow: inset 0 0 0 1px rgba(226, 176, 74, .55);
    }

    .hp-art { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .hp-art figure {
        margin: 0; border-radius: 12px; overflow: hidden; aspect-ratio: 1 / 1;
        background: #12303f; box-shadow: 0 14px 34px rgba(0, 0, 0, .3);
        border: 1px solid rgba(255, 255, 255, .08);
    }
    .hp-art figure:nth-child(2), .hp-art figure:nth-child(4) { transform: translateY(20px); }
    .hp-art img { display: block; width: 100%; height: 100%; object-fit: cover; }

    /* ---- 数据条：上浮压住 hero 底边 ---- */
    .hp-stats {
        position: relative; z-index: 2; margin: -46px 0 0;
        display: grid; grid-template-columns: repeat(4, 1fr);
        background: #fff; border: 1px solid var(--line); border-radius: 14px;
        box-shadow: 0 12px 34px rgba(11, 31, 42, .09); overflow: hidden;
    }
    .hp-stats div { padding: 22px 16px; text-align: center; }
    .hp-stats div + div { border-left: 1px solid var(--line); }
    .hp-stats b {
        display: block; font-size: 27px; line-height: 1.2; letter-spacing: -.02em; color: var(--brand);
    }
    .hp-stats span { display: block; margin-top: 3px; font-size: 12px; color: var(--ink-soft); }

    /* ---- 区块通用 ---- */
    .hp-sec { margin-top: 46px; }
    .hp-sec__head {
        display: flex; align-items: flex-end; justify-content: space-between;
        gap: 16px; margin-bottom: 18px;
    }
    .hp-sec__head h2 { margin: 0; font-size: 22px; letter-spacing: -.01em; }
    .hp-sec__head p { margin: 7px 0 0; font-size: 13.5px; color: var(--ink-soft); }
    .hp-sec__head > a { font-size: 13px; color: var(--brand); white-space: nowrap; }
    .hp-sec__head > a:hover { text-decoration: none; opacity: .8; }

    /* ---- 精选花型卡 ---- */
    .hp-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .hp-card {
        display: block; background: #fff; border: 1px solid var(--line); border-radius: 12px;
        overflow: hidden; color: inherit; text-decoration: none;
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .hp-card:hover {
        transform: translateY(-3px); border-color: var(--accent);
        box-shadow: 0 12px 26px rgba(11, 31, 42, .1); text-decoration: none;
    }
    .hp-card__pic { aspect-ratio: 1 / 1; background: #f3f5f7; overflow: hidden; }
    .hp-card__pic img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .45s ease; }
    .hp-card:hover .hp-card__pic img { transform: scale(1.045); }
    .hp-card__b { padding: 12px 13px 14px; }
    .hp-card__t {
        font-size: 13.5px; font-weight: 600; line-height: 1.45; margin: 0;
        display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden;
    }
    .hp-card__m {
        display: flex; align-items: baseline; justify-content: space-between; gap: 8px;
        margin-top: 7px; font-size: 11.5px; color: var(--ink-soft);
    }
    .hp-card__p { font-size: 14.5px; font-weight: 700; color: var(--brand); }
    .hp-card__p em { font-style: normal; font-size: 11px; font-weight: 500; color: var(--ink-soft); margin-left: 2px; }

    /* ---- 主题系列 ---- */
    .hp-series { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
    .hp-serie {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        padding: 17px 18px; min-height: 56px;
        background: #fff; border: 1px solid var(--line); border-radius: 10px;
        color: inherit; text-decoration: none;
        transition: border-color .16s ease, box-shadow .16s ease, transform .16s ease;
    }
    .hp-serie:hover {
        border-color: var(--brand); transform: translateY(-1px);
        box-shadow: 0 8px 18px rgba(11, 31, 42, .07); text-decoration: none;
    }
    .hp-serie b { font-size: 14px; font-weight: 600; }
    .hp-serie span { font-size: 12px; color: var(--ink-soft); white-space: nowrap; }

    /* ---- 三步 ---- */
    .hp-steps { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .hp-step {
        position: relative; background: #fff; border: 1px solid var(--line);
        border-radius: 12px; padding: 24px 22px 22px;
    }
    .hp-step__n {
        font-size: 12px; font-weight: 700; letter-spacing: .1em; color: var(--accent);
    }
    .hp-step h3 { margin: 10px 0 7px; font-size: 16px; }
    .hp-step p { margin: 0; font-size: 13.5px; line-height: 1.75; color: var(--ink-soft); }

    /* ---- 价格与授权 ---- */
    .hp-lic { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .hp-lic__c {
        display: flex; flex-direction: column; background: #fff;
        border: 1px solid var(--line); border-radius: 14px; padding: 26px 22px 22px;
    }
    .hp-lic__c--hi {
        border-color: var(--brand); box-shadow: 0 14px 32px rgba(15, 61, 92, .13);
        background: linear-gradient(180deg, #fff 0%, #f7fafc 100%);
    }
    .hp-lic__name { font-size: 15px; font-weight: 600; }
    .hp-lic__price {
        margin: 12px 0 2px; font-size: 34px; font-weight: 800; letter-spacing: -.03em; color: var(--brand);
        line-height: 1.1;
    }
    .hp-lic__unit { font-size: 12.5px; color: var(--ink-soft); }
    .hp-lic__desc {
        margin: 14px 0 20px; font-size: 13.5px; line-height: 1.75;
        color: var(--ink-soft); flex: 1;
    }
    .hp-lic__go {
        display: inline-flex; align-items: center; justify-content: center;
        height: 44px; border-radius: 9px; font-size: 14px; font-weight: 600;
        background: var(--brand); color: #fff; text-decoration: none;
    }
    .hp-lic__go:hover { text-decoration: none; opacity: .9; }
    .hp-lic__go--off {
        background: #f1f4f7; color: #98a2ad; cursor: default;
    }
    .hp-lic__go--off:hover { opacity: 1; }

    /* ---- 资料 ---- */
    .hp-notes { background: #fff; border: 1px solid var(--line); border-radius: 12px; overflow: hidden; }
    .hp-note {
        display: flex; align-items: center; justify-content: space-between; gap: 18px;
        padding: 16px 20px; color: inherit; text-decoration: none;
    }
    .hp-note + .hp-note { border-top: 1px solid var(--line); }
    .hp-note:hover { background: #fafbfc; text-decoration: none; }
    .hp-note b { font-size: 14.5px; font-weight: 600; }
    .hp-note span { font-size: 12.5px; color: var(--ink-soft); white-space: nowrap; }

    @media (max-width: 980px) {
        .hp-hero { padding: 46px 20px 64px; }
        .hp-hero__in { grid-template-columns: 1fr; gap: 36px; }
        .hp-hero h1 { font-size: 36px; }
        .hp-art { max-width: 460px; }
        .hp-grid, .hp-series { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    @media (max-width: 720px) {
        .hp-hero { padding: 36px 18px 56px; }
        .hp-hero h1 { font-size: 30px; margin-top: 12px; }
        .hp-hero h1 span { font-size: 16px; margin-top: 6px; }
        .hp-lede { font-size: 14.5px; line-height: 1.8; margin-top: 16px; }
        .hp-hero__cta { margin-top: 24px; }
        .hp-btn { width: 100%; height: 50px; }
        .hp-trust { gap: 7px 16px; font-size: 12px; margin-top: 22px; }
        .hp-art { gap: 9px; }
        .hp-art figure:nth-child(2), .hp-art figure:nth-child(4) { transform: translateY(10px); }

        .hp-stats { margin-top: -34px; grid-template-columns: 1fr 1fr; border-radius: 12px; }
        .hp-stats div { padding: 16px 10px; }
        .hp-stats div:nth-child(3) { border-left: 0; }
        .hp-stats div:nth-child(n+3) { border-top: 1px solid var(--line); }
        .hp-stats b { font-size: 22px; }

        .hp-sec { margin-top: 34px; }
        .hp-sec__head { align-items: baseline; gap: 10px; }
        .hp-sec__head h2 { font-size: 19px; }
        .hp-sec__head p { font-size: 12.5px; margin-top: 5px; }
        .hp-sec__head > a { font-size: 12.5px; }

        .hp-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
        .hp-card__b { padding: 10px 11px 12px; }
        .hp-card__t { font-size: 12.5px; }

        .hp-series { grid-template-columns: 1fr 1fr; gap: 9px; }
        .hp-serie { padding: 14px 13px; min-height: 52px; }
        .hp-serie b { font-size: 13px; }

        .hp-steps, .hp-lic { grid-template-columns: 1fr; gap: 10px; }
        .hp-step { padding: 18px 18px 18px; }
        .hp-lic__c { padding: 20px 18px 18px; }
        .hp-lic__price { font-size: 28px; }

        .hp-note { padding: 14px 16px; gap: 12px; }
        .hp-note b { font-size: 13.5px; }
    }
</style>
@endverbatim
@endpush

@section('hero')
<section class="hp-hero">
    <div class="hp-hero__in">
        <div class="hp-hero__copy">
            <div class="hp-eyebrow">{{ $C['eyebrow'] }}</div>
            <h1>{{ $heroTitle }}<span>{{ $C['h1b'] }}</span></h1>
            <p class="hp-lede">{{ $heroLede }}</p>
            <div class="hp-hero__cta">
                <a class="hp-btn hp-btn--solid" href="{{ $browse }}">{{ $C['cta1'] }}</a>
                <a class="hp-btn hp-btn--line" href="#license">{{ $C['cta2'] }}</a>
            </div>
            <ul class="hp-trust">
                @foreach($C['trust'] as $t)
                    <li>{{ $t }}</li>
                @endforeach
            </ul>
        </div>

        @if($heroPics->isNotEmpty())
            <div class="hp-art">
                @foreach($heroPics as $i => $p)
                    <figure>
                        <img src="{{ $p->thumb }}"
                             @if($p->full && $p->full !== $p->thumb)
                             srcset="{{ $p->thumb }} 360w, {{ $p->full }} 960w"
                             sizes="(max-width: 720px) 44vw, 250px"
                             @endif
                             alt="{{ $p->title }}"
                             @if($i === 0) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
                    </figure>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection

@section('content')
    <section class="hp-stats" aria-label="{{ $C['h1'] }}">
        <div><b>{{ number_format((int) $C['st'][0]) }}</b><span>{{ $C['st'][1] }}</span></div>
        <div><b>{{ number_format((int) $C['st'][2]) }}</b><span>{{ $C['st'][3] }}</span></div>
        <div><b>{{ $C['st'][4] }}</b><span>{{ $C['st'][5] }}</span></div>
        <div><b>{{ $C['st'][6] }}</b><span>{{ $C['st'][7] }}</span></div>
    </section>

    @if($mallActive && $picks->isNotEmpty())
        <section class="hp-sec">
            <div class="hp-sec__head">
                <div>
                    <h2>{{ $C['pickT'] }}</h2>
                    <p>{{ $C['pickD'] }}</p>
                </div>
                <a href="{{ $browse }}">{{ $C['all'] }}</a>
            </div>
            <div class="hp-grid">
                @foreach($picks as $p)
                    <a class="hp-card" href="{{ $shop }}/pattern/{{ $p->id }}">
                        <div class="hp-card__pic">
                            <img src="{{ $p->thumb }}" alt="{{ $p->title }}" loading="lazy" decoding="async">
                        </div>
                        <div class="hp-card__b">
                            <p class="hp-card__t">{{ $p->title }}</p>
                            <div class="hp-card__m">
                                <span>{{ $p->specText ?: 'BMP' }}</span>
                                <b class="hp-card__p">¥{{ $p->priceText }}<em>/ 张</em></b>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if($mallActive && $seriesAll->isNotEmpty())
        <section class="hp-sec">
            <div class="hp-sec__head">
                <div>
                    <h2>{{ $C['serT'] }}</h2>
                    <p>{{ $C['serD'] }}</p>
                </div>
                <a href="{{ $browse }}">{{ $C['all'] }}</a>
            </div>
            <div class="hp-series">
                @foreach($seriesAll as $s)
                    @php
                        $sName = $__code === 'zh' ? $s->name : ($s->name_en ?: $s->name);
                    @endphp
                    <a class="hp-serie" href="{{ $shop }}/patterns?category_id={{ $s->id }}">
                        <b>{{ $sName }}</b>
                        <span>{{ (int) $s->cnt }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if($mallActive)
        <section class="hp-sec">
            <div class="hp-sec__head">
                <div><h2>{{ $C['stepT'] }}</h2></div>
            </div>
            <div class="hp-steps">
                @foreach($C['steps'] as $i => $step)
                    <div class="hp-step">
                        <div class="hp-step__n">0{{ $i + 1 }}</div>
                        <h3>{{ $step[0] }}</h3>
                        <p>{{ $step[1] }}</p>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($mallActive)
        <section class="hp-sec" id="license">
            <div class="hp-sec__head">
                <div>
                    <h2>{{ $C['licT'] }}</h2>
                    <p>{{ $C['licD'] }}</p>
                </div>
            </div>
            <div class="hp-lic">
                @foreach($C['lic'] as $i => $lic)
                    <div class="hp-lic__c{{ $i === 0 ? ' hp-lic__c--hi' : '' }}">
                        <div class="hp-lic__name">{{ $lic[0] }}</div>
                        <div class="hp-lic__price">{{ $lic[1] }}</div>
                        <div class="hp-lic__unit">{{ $lic[2] }}</div>
                        <p class="hp-lic__desc">{{ $lic[3] }}</p>
                        @if($lic[5] !== '')
                            <a class="hp-lic__go" href="{{ $lic[5] }}">{{ $lic[4] }}</a>
                        @else
                            <span class="hp-lic__go hp-lic__go--off">{{ $lic[4] }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if($latest->isNotEmpty())
        <section class="hp-sec">
            <div class="hp-sec__head">
                <div>
                    <h2>{{ $C['noteT'] }}</h2>
                    <p>{{ $C['noteD'] }}</p>
                </div>
                <a href="{{ $L }}/articles">{{ $C['noteAll'] }}</a>
            </div>
            <div class="hp-notes">
                @foreach($latest as $row)
                    <a class="hp-note" href="{{ $L }}/post/{{ $row->slug }}">
                        <b>{{ $row->title }}</b>
                        <span>{{ !empty($row->published_at) ? date('Y-m-d', strtotime($row->published_at)) : '' }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if(request()->boolean('debug'))
        <p style="margin-top:14px"><span class="tpl-badge">模板 {{ $template }}</span></p>
    @endif
@endsection
