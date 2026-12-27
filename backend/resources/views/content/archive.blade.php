@extends('layouts.site')

@section('title', $seoTitle . ' · TLLOS')

@php
    // 防御：这个视图可能被分类归档、日期归档、搜索页当成模板命中（WordPress 语义里
    // archive 就是通用列表模板）。那些页面只传通用列表变量，这里给缺的补默认值，
    // 避免出现 Undefined variable $type 这种 500。缺默认值不报错，样式也还是列表。
    $type = $type ?? 'post';
    $category = $category ?? '';
    $keyword = $keyword ?? '';
    $filters = $filters ?? ['needle' => '', 'colors' => '', 'bits' => ''];
    $facetDefs = $facetDefs ?? [];
    $facets = $facets ?? [];

    // 商品已并入内容体系（同 id、同 slug、同状态机），所以商品归档和文章归档共用这一套模板，
    // 只是卡片链接指向花型详情页，并带上主图与价格。
    $tabLabels = ['post' => '文章', 'page' => '页面', 'product' => '花型商品'];
    $typeLabel = $tabLabels[$type] ?? '内容';
    $linkOf = function ($row) {
        return $row->post_type === 'product'
            ? '/pattern/' . $row->id
            : ($row->post_type === 'page' ? '/page/' . $row->slug : '/post/' . $row->slug);
    };

    // 多语言：列表标题与摘要按当前语言替换
    $rows = app(\App\Core\I18n\ContentTranslator::class)->posts($rows ?? []);
@endphp

@section('content')
    <div class="crumb">
        <a href="/">首页</a> /
        <a href="/articles">内容</a>
        @if($type !== 'post') / {{ $typeLabel }} @endif
    </div>

    <div class="sheet">
        <div class="archive-head">
            <h1>{{ $keyword !== '' ? '搜索：' . $keyword : ($category !== '' ? '分类：' . $category : '全部' . $typeLabel) }}</h1>
            <div class="sub">共 {{ $total }} 条 · 第 {{ $page }} / {{ $lastPage }} 页</div>

            <div class="tabs">
                @foreach($tabLabels as $k => $label)
                    <a class="{{ $type === $k ? 'on' : '' }}"
                       href="/articles{{ $k === 'post' ? '' : '?type=' . $k }}">{{ $label }}</a>
                @endforeach
            </div>

            <form class="searchbar" method="get" action="/articles">
                @if($type !== 'post')
                    <input type="hidden" name="type" value="{{ $type }}">
                @endif
                @if($category !== '')
                    <input type="hidden" name="category" value="{{ $category }}">
                @endif
                <input type="search" name="keyword" value="{{ $keyword }}" placeholder="搜索{{ $typeLabel }}标题或摘要…">
                <button type="submit">搜索</button>
            </form>

            @if($type === 'product' && !empty($facets))
                @php
                    // 每个档位是一条可分享的 URL：点已选中的档位=取消，其他条件保持
                    $facetUrl = function (string $dim, string $key) use ($category, $keyword, $filters) {
                        $q = array_filter([
                            'type'     => 'product',
                            'keyword'  => $keyword,
                            'category' => $category,
                        ], fn ($v) => $v !== '' && $v !== null);
                        foreach ($filters as $d => $v) {
                            if ($v !== '' && $d !== $dim) {
                                $q[$d] = $v;
                            }
                        }
                        if ($key !== '' && ($filters[$dim] ?? '') !== $key) {
                            $q[$dim] = $key;
                        }
                        return '/articles?' . http_build_query($q);
                    };
                @endphp
                <div class="facets">
                    @foreach($facetDefs as $dim => $conf)
                        <div class="facet">
                            <span class="facet__label">{{ $conf['label'] }}</span>
                            @foreach($conf['items'] as $key => $item)
                                @php
                                    $on  = ($filters[$dim] ?? '') === $key;
                                    $cnt = (int) ($facets[$dim][$key] ?? 0);
                                @endphp
                                @if($cnt > 0 || $on)
                                    <a class="chip {{ $on ? 'on' : '' }}" href="{{ $facetUrl($dim, $on ? '' : $key) }}">{{ $item['label'] }}<i>{{ $cnt }}</i></a>
                                @else
                                    <span class="chip is-off">{{ $item['label'] }}<i>0</i></span>
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                    @if($activeFilterCount > 0)
                        <div class="facet facet--reset">
                            <span class="facet__label">已选 {{ $activeFilterCount }} 项</span>
                            <a class="chip chip--clear" href="/articles?type=product{{ $keyword !== '' ? '&keyword=' . urlencode($keyword) : '' }}{{ $category !== '' ? '&category=' . urlencode($category) : '' }}">清除筛选</a>
                        </div>
                    @endif
                </div>
            @endif

            @include('content.partials.field-filter')
        </div>

        @if($rows->isEmpty())
            <div class="empty">
                @if($keyword !== '')
                    没有匹配「{{ $keyword }}」的内容。
                @elseif($type === 'product')
                    还没有上架的花型商品。
                @else
                    还没有内容。到后台「内容 → 文章」新建第一篇。
                @endif
            </div>
        @elseif($type === 'product')
            {{-- 花型商品一律瀑布流：卡片比例取花型真实画幅（花宽÷花高），列高天然错落，图片不裁不留白 --}}
            <div class="mason">
                @foreach($rows as $row)
                    <a class="pcard" href="/shop/pattern/{{ $row->id }}" style="--ar: {{ $row->ratio ?? 1 }}">
                        <div class="pcard__pic">
                            <x-media-img :id="$row->cover_media_id ?? 0" :src="$row->thumb ?? '/placeholder.svg'" :alt="$row->title" size="medium" sizes="(max-width: 720px) 50vw, 320px" />
                            @if(!empty($row->no))
                                <span class="pcard__no">{{ $row->no }}</span>
                            @endif
                        </div>
                        <div class="pcard__body">
                            <div class="pcard__name">{{ $row->title }}</div>
                            <div class="pcard__meta">
                                <span>{{ $row->specText ?? 'BMP 原文件' }}</span>
                                <b class="pcard__price">¥{{ $row->priceText ?? '—' }}</b>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @else
            <div class="cards">
                @foreach($rows as $row)
                    <a class="card" href="{{ $linkOf($row) }}" style="color:inherit;text-decoration:none">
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

        @if(!$rows->isEmpty() && $lastPage > 1)
                @php
                    // 483 条商品有 41 页，全量列出来会撑出横向滚动条；只显示首尾 + 当前页附近
                    $win = [];
                    for ($i = 1; $i <= $lastPage; $i++) {
                        if ($i === 1 || $i === $lastPage || abs($i - $page) <= 2) {
                            $win[] = $i;
                        }
                    }
                    $prevItem = 0;
                    $qs = function (int $p) use ($type, $category, $keyword, $filters) {
                        return '/articles?' . http_build_query(array_filter(array_merge([
                            'type' => $type === 'post' ? '' : $type,
                            'category' => $category,
                            'keyword' => $keyword,
                            'page' => $p > 1 ? $p : '',
                        ], $filters)));
                    };
                @endphp
                <div class="pager">
                    @foreach($win as $i)
                        @if($prevItem && $i - $prevItem > 1)
                            <span class="gap">…</span>
                        @endif
                        @if($i === $page)
                            <span class="cur">{{ $i }}</span>
                        @else
                            <a href="{{ $qs($i) }}">{{ $i }}</a>
                        @endif
                        @php $prevItem = $i; @endphp
                    @endforeach
                </div>
        @endif
    </div>

    @if(request()->boolean('debug'))
        <p style="margin-top:14px"><span class="tpl-badge">模板 {{ $template }}</span></p>
    @endif
@endsection
