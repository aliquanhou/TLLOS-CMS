@extends('layouts.site')

{{--
    knit 主题的文章版式（主题接管示例）

    这个文件存在的意义：证明「模板层级 + 主题可接管布局」是真的。
    当前主题切到 knit 时，/post/{slug} 会命中本文件而不是核心的 content/single.blade.php；
    切回 default 就回到核心版式，不需要改任何代码。
--}}

@push('head')
    <style>
        .knit-hero {
            background: linear-gradient(135deg, #0f3d5c 0%, #14496b 55%, #1b5a80 100%);
            color: #eaf3f9; padding: 34px 32px 30px; border-radius: 10px 10px 0 0;
        }
        .knit-hero .kicker { font-size: 12px; letter-spacing: .18em; color: #9dc3da; text-transform: uppercase; }
        .knit-hero h1 { font-size: 27px; line-height: 1.4; margin: 10px 0 12px; color: #fff; }
        .knit-hero .kmeta { font-size: 13px; color: #a9c8db; display: flex; gap: 14px; flex-wrap: wrap; }
        .knit-hero .kmeta .tag { background: rgba(226,176,74,.18); color: #e2b04a; padding: 2px 9px; border-radius: 999px; }
        .knit-body { padding: 28px 32px 34px; }
        .knit-cols { display: grid; grid-template-columns: minmax(0, 1fr) 250px; gap: 30px; }
        .knit-side { border-left: 1px solid #e5e8ec; padding-left: 22px; }
        .knit-side h4 { font-size: 13px; color: #0f3d5c; margin: 0 0 10px; letter-spacing: .04em; }
        .knit-side .param { font-size: 13px; color: #55616e; padding: 6px 0; border-bottom: 1px dashed #e5e8ec; }
        .knit-side .param b { color: #16202b; font-weight: 600; }
        .knit-side .rel { font-size: 13px; line-height: 1.6; padding: 7px 0; border-bottom: 1px dashed #e5e8ec; }
        @media (max-width: 860px) {
            .knit-cols { grid-template-columns: 1fr; }
            .knit-side { border-left: 0; padding-left: 0; border-top: 1px solid #e5e8ec; padding-top: 16px; }
            .knit-body { padding: 20px 18px 24px; }
            .knit-hero { padding: 24px 18px 22px; }
        }
    </style>
@endpush

@section('title', $seoTitle . ' · TLLOS 针织')

@section('content')
    <div class="crumb">
        <a href="/">首页</a> /
        <a href="/articles">{{ $post->post_type === 'page' ? '页面' : '内容' }}</a> /
        <span>{{ $post->title }}</span>
    </div>

    <article class="sheet" style="overflow:hidden">
        <header class="knit-hero">
            <div class="kicker">TLLOS · KNIT LIBRARY</div>
            <h1>{{ $post->title }}</h1>
            <div class="kmeta">
                @if(!empty($post->published_at))
                    <span>{{ date('Y-m-d', strtotime($post->published_at)) }}</span>
                @endif
                <span>{{ (int) $post->views + 1 }} 次阅读</span>
                @foreach($terms as $t)
                    <a class="tag" href="/articles?category={{ urlencode($t->slug) }}" style="text-decoration:none">{{ $t->name }}</a>
                @endforeach
            </div>
        </header>

        <div class="knit-body">
            <div class="knit-cols">
                <div class="body">
                    @if(!empty($post->summary))
                        <p style="font-size:15px;color:#3c4c5c;border-left:3px solid #e2b04a;padding-left:14px;margin:0 0 22px">
                            {{ $post->summary }}
                        </p>
                    @endif

                    {!! $bodyHtml !!}

                    <div class="article-foot">
                        <div>
                            @if($prev)
                                <a href="/{{ $post->post_type === 'page' ? 'page' : 'post' }}/{{ $prev->slug }}">← {{ \Illuminate\Support\Str::limit($prev->title, 20) }}</a>
                            @endif
                        </div>
                        <div>
                            @if($next)
                                <a href="/{{ $post->post_type === 'page' ? 'page' : 'post' }}/{{ $next->slug }}">{{ \Illuminate\Support\Str::limit($next->title, 20) }} →</a>
                            @endif
                        </div>
                    </div>
                </div>

                <aside class="knit-side">
                    <h4>内容信息</h4>
                    <div class="param">类型 <b>{{ $post->post_type }}</b></div>
                    @if(!empty($post->published_at))
                        <div class="param">发布 <b>{{ date('Y-m-d', strtotime($post->published_at)) }}</b></div>
                    @endif
                    <div class="param">浏览 <b>{{ (int) $post->views + 1 }}</b></div>

                    @if(!empty($related))
                        <h4 style="margin-top:20px">相关内容</h4>
                        @foreach($related as $r)
                            <div class="rel"><a href="/post/{{ $r->slug }}">{{ \Illuminate\Support\Str::limit($r->title, 30) }}</a></div>
                        @endforeach
                    @endif

                    <h4 style="margin-top:20px">快捷入口</h4>
                    <div class="rel"><a href="/shop/patterns">花型库</a></div>
                    <div class="rel"><a href="/articles">全部内容</a></div>
                </aside>
            </div>
        </div>
    </article>

    @include('content.comments')

    @if(request()->boolean('debug'))
        <p style="margin-top:14px"><span class="tpl-badge">模板 {{ $template }} · 来源 {{ $templateOwner }}</span></p>
    @endif
@endsection
