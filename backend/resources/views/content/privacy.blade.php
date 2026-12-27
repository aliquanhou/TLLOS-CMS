@extends('layouts.site')

@section('title', ($page ? $page->title : '隐私政策') . ' · TLLOS')

@section('content')
    <article class="sheet" style="padding:28px 32px">
        @if ($page)
            <h1 style="font-size:26px;margin:0 0 6px">{{ $page->title }}</h1>
            @if (!empty($page->published_at))
                <p style="font-size:12px;color:#8a949e;margin:0 0 18px">更新于 {{ $page->published_at }}</p>
            @endif
            <div class="prose" style="line-height:1.85;font-size:15px;color:#2f3a44">
                {!! $page->content !!}
            </div>
        @else
            <h1 style="font-size:26px;margin:0 0 14px">隐私政策</h1>
            <div style="line-height:1.85;font-size:15px;color:#2f3a44">
                <p>本站还没有配置隐私政策页。</p>
                <p style="color:#55616e;font-size:14px">
                    做法：新建一篇「页面」写好政策正文，然后在站点设置里把
                    <code style="background:#f4f6f8;padding:1px 5px;border-radius:4px">privacy_page_id</code>
                    设为该页面的 ID（或直接在后台把这篇页面标记为隐私政策页），这一页就会渲染它。
                </p>
                @if ($pageId > 0)
                    <p style="color:#c0392b;font-size:14px">当前设置指向的页面 ID {{ $pageId }} 不存在或未发布，请检查。</p>
                @endif
            </div>
        @endif

        <p style="margin-top:26px;display:flex;gap:10px;flex-wrap:wrap">
            <a class="btn" href="/">回到首页</a>
            <a class="btn" href="/page/about" style="background:#55616e">关于我们</a>
        </p>
    </article>
@endsection
