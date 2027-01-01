@extends('layouts.site')

@section('title', $listTitle)

@php
    // 关键词高亮：先转义再加 <mark>，顺序不能反，否则用户输入里的尖括号会变成标签
    $hl = function ($text) use ($keyword) {
        $safe = e((string) $text);
        if ($keyword === '') {
            return $safe;
        }

        return preg_replace(
            '/(' . preg_quote(e($keyword), '/') . ')/iu',
            '<mark>$1</mark>',
            $safe
        ) ?? $safe;
    };

    $linkOf = function ($row) {
        if ($row->post_type === 'product') {
            return '/shop/pattern/' . $row->id;
        }

        return $row->post_type === 'page' ? '/page/' . $row->slug : '/post/' . $row->slug;
    };

    $typeLabel = ['post' => '文章', 'page' => '页面', 'product' => '花型商品'];
@endphp

@section('content')
    <div class="crumb">
        <a href="/">首页</a> /
        <a href="/articles">内容</a> /
        {{ $listSub }}
    </div>

    <div class="sheet">
        <div class="archive-head">
            <h1>{!! $hl($listTitle) !!}</h1>
            <div class="sub">
                @if($total > 0)
                    共 {{ $total }} 条 · 第 {{ $page }} / {{ $lastPage }} 页
                @else
                    {{ $listSub }}
                @endif
            </div>

            @if(!empty($listDesc ?? ''))
                {{-- 词条描述：标签/分类在后台填的正文说明，原样输出，只做换行与转义 --}}
                <div class="term-desc" style="margin:12px 0 6px;padding:12px 14px;background:#f7f8fa;border-left:3px solid #d9dde3;border-radius:4px;font-size:14px;line-height:1.8;color:#4a4f57">
                    {!! nl2br(e($listDesc)) !!}
                </div>
            @endif

            <form class="searchbar" method="get" action="/search">
                <input type="search" name="q" value="{{ $keyword }}" placeholder="搜索标题、正文与参数…">
                <button type="submit">搜索</button>
            </form>

            @include('content.partials.field-filter')
        </div>

        @if($rows->isEmpty())
            <div class="empty" style="padding:26px 28px 34px;color:#6b7885;font-size:14px">
                {{ $emptyText }}
            </div>
        @else
            <div class="cards">
                @foreach($rows as $row)
                    <a class="card" href="{{ $linkOf($row) }}" style="color:inherit;text-decoration:none">
                        <h2>{!! $hl($row->title) !!}</h2>
                        <p>{!! $hl(\Illuminate\Support\Str::limit($row->summary ?: '暂无摘要', 90)) !!}</p>
                        <div class="foot">
                            <span>{{ $typeLabel[$row->post_type] ?? $row->post_type }}</span>
                            <span>{{ !empty($row->published_at) ? date('Y-m-d', strtotime($row->published_at)) : '' }}</span>
                            <span>{{ (int) $row->views }} 阅读</span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif

        @if(!$rows->isEmpty() && $lastPage > 1)
            @php
                $win = [];
                for ($i = 1; $i <= $lastPage; $i++) {
                    if ($i === 1 || $i === $lastPage || abs($i - $page) <= 2) {
                        $win[] = $i;
                    }
                }
                $prevItem = 0;
            @endphp
            <div class="pager">
                @foreach($win as $i)
                    @if($prevItem && $i - $prevItem > 1)
                        <span class="gap">…</span>
                    @endif
                    @if($i === $page)
                        <span class="cur">{{ $i }}</span>
                    @else
                        <a href="{{ $pagerUrl($i) }}">{{ $i }}</a>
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
