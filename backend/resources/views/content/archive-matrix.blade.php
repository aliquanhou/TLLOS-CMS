@extends('layouts.site')

@section('title', '归档 · TLLOS')

@section('content')
    <div class="crumb">
        <a href="/">首页</a> /
        <a href="/articles">内容</a> /
        归档
    </div>

    <div class="sheet">
        <div class="archive-head">
            <h1>归档</h1>
            <div class="sub">
                全部 {{ $totalPosts }} 条内容，可按类型、分类、标签、作者、月份任意组合查看。
            </div>
        </div>

        @if($types->isNotEmpty())
            <div class="facets">
                <div class="facet">
                    <span class="facet__label">内容类型</span>
                    @foreach($types as $t)
                        <a class="chip" href="/archive?type={{ urlencode($t->post_type) }}">{{ $t->post_type }}<i>{{ $t->c }}</i></a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($terms->isNotEmpty())
            @php
                $byTax = [];
                foreach ($terms as $t) {
                    $byTax[$t->taxonomy][] = $t;
                }
                $taxLabel = ['post_category' => '文章分类', 'product_cat' => '花型分类', 'post_tag' => '标签', 'product_tag' => '花型标签'];
            @endphp
            <div class="facets">
                @foreach($byTax as $tax => $rows)
                    <div class="facet">
                        <span class="facet__label">{{ $taxLabel[$tax] ?? $tax }}</span>
                        @foreach($rows as $t)
                            <a class="chip" href="/archive?{{ $tax === 'post_category' || $tax === 'product_cat' ? 'category' : 'tag' }}={{ urlencode($t->slug) }}">{{ $t->name }}<i>{{ $t->c }}</i></a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif

        @if($authors->isNotEmpty())
            <div class="facets">
                <div class="facet">
                    <span class="facet__label">作者</span>
                    @foreach($authors as $a)
                        <a class="chip" href="/archive?author={{ (int) $a->author_id }}">{{ $adminNames[$a->author_id] ?? ('作者 #' . $a->author_id) }}<i>{{ $a->c }}</i></a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($months->isNotEmpty())
            <div class="facets">
                <div class="facet">
                    <span class="facet__label">月份</span>
                    @foreach($months as $m)
                        <a class="chip" href="/archive?year={{ substr($m->ym, 0, 4) }}&amp;month={{ substr($m->ym, 5, 2) }}">{{ $m->ym }}<i>{{ $m->c }}</i></a>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="facets">
            <div class="facet">
                <span class="facet__label">其他入口</span>
                <a class="chip" href="/articles">全部内容</a>
                <a class="chip" href="/date/{{ date('Y') }}">{{ date('Y') }} 年</a>
                <a class="chip" href="/search">站内搜索</a>
            </div>
        </div>
    </div>
@endsection
