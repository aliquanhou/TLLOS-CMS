@extends('layouts.site')

@section('title', $siteName . ' · ' . $slogan)

@section('nosidebar', '1')

@php
    // T-06：首页各区块的显隐与大标题文案由主题定制器决定，模板不再写死
    $cz = app(\App\Core\Theme\Customizer::class)->all();
    $heroTitle = trim((string) $cz['home_hero_title']) !== '' ? $cz['home_hero_title'] : $siteName;
    $heroSub = trim((string) $cz['home_hero_sub']) !== '' ? $cz['home_hero_sub'] : $slogan;
    $heroCta = trim((string) $cz['home_hero_cta']) !== '' ? $cz['home_hero_cta'] : '浏览内容';
    $heroLink = trim((string) $cz['home_hero_link']) !== '' ? $cz['home_hero_link'] : '/articles';

    // 多语言：列表与分类名按当前语言替换
    $__t = app(\App\Core\I18n\ContentTranslator::class);
    $latest = $__t->posts($latest ?? []);
    $patterns = $__t->posts($patterns ?? []);
    $categories = $__t->terms($categories ?? []);
@endphp

@if($cz['home_show_hero'])
    @section('hero')
        <section class="hero">
            <div class="hero__inner">
                <div class="hero__kicker">TLLOS · CONTENT SYSTEM</div>
                <h1>{{ $heroTitle }}</h1>
                <p class="hero__slogan">{{ $heroSub }}</p>
                <div class="hero__actions">
                    <a class="btn btn--lg" href="{{ $heroLink }}">{{ $heroCta }}</a>
                    @if($mallActive)
                        <a class="btn btn--ghost btn--lg" href="/shop">进入花型商城</a>
                    @endif
                </div>
                <div class="hero__stats">
                    <div><b>{{ $stats['posts'] }}</b><span>篇文章</span></div>
                    @if($mallActive)
                        <div><b>{{ $stats['patterns'] }}</b><span>款花型</span></div>
                    @endif
                    <div><b>{{ $categories->count() }}</b><span>个分类</span></div>
                </div>
            </div>
        </section>
    @endsection
@endif

@section('content')
    @if($cz['home_show_latest'])
    <div class="home-sec">
        <div class="home-sec__head">
            <h2>最新内容</h2>
            <a href="/articles">全部 {{ $stats['posts'] }} 篇 →</a>
        </div>

        @if($latest->isEmpty())
            <div class="empty">还没有发布的内容。到后台「内容 → 文章」新建第一篇。</div>
        @else
            <div class="cards cards--home">
                @foreach($latest as $row)
                    <a class="card" href="/post/{{ $row->slug }}" style="color:inherit;text-decoration:none">
                        <h2>{{ $row->title }}</h2>
                        <p>{{ \Illuminate\Support\Str::limit($row->summary ?: '暂无摘要', 90) }}</p>
                        <div class="foot">
                            <span>{{ !empty($row->published_at) ? date('Y-m-d', strtotime($row->published_at)) : '' }}</span>
                            <span>{{ (int) $row->views }} 阅读</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
    @endif

    @if($cz['home_show_archive'] && $categories->isNotEmpty())
        <div class="home-sec">
            <div class="home-sec__head">
                <h2>分类</h2>
                <a href="/articles">更多 →</a>
            </div>
            <div class="catgrid">
                @foreach($categories as $cat)
                    <a class="catcard" href="/articles?category={{ urlencode($cat->slug) }}">
                        <b>{{ $cat->name }}</b>
                        <span>{{ (int) $cat->cnt }} 篇</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if($cz['home_show_products'] && $mallActive && $patterns->isNotEmpty())
        <div class="home-sec">
            <div class="home-sec__head">
                <h2>花型商城 <small>模块已启用</small></h2>
                <a href="/shop">全部 {{ $stats['patterns'] }} 款 →</a>
            </div>
            <div class="mason mason--home">
                @foreach($patterns as $row)
                    <a class="pcard" href="/shop/pattern/{{ $row->id }}" style="--ar: {{ $row->ratio ?? 1 }}">
                        <div class="pcard__pic">
                            <x-media-img :id="$row->cover_media_id ?? 0" :src="$row->thumb ?? '/placeholder.svg'" :alt="$row->title" size="medium" sizes="(max-width: 720px) 50vw, 320px" />
                        </div>
                        <div class="pcard__body">
                            <div class="pcard__name">{{ $row->title }}</div>
                            <div class="pcard__meta">
                                <span>{{ $row->specText ?: 'BMP 原文件' }}</span>
                                <b class="pcard__price">¥{{ $row->priceText ?: '—' }}</b>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if(request()->boolean('debug'))
        <p style="margin-top:14px"><span class="tpl-badge">模板 {{ $template }}</span></p>
    @endif
@endsection
