@extends('layouts.site')

@php
    // 多语言：当前语言有译文就覆盖标题/摘要/正文，没有就回落原文
    $__t = app(\App\Core\I18n\ContentTranslator::class);
    $post = $__t->post($post);
    $terms = $__t->terms($terms ?? []);

    // 正文是控制器预渲染好的 $bodyHtml，翻译后要按当前语言重渲染一次：
    // 有块的译文就按块渲染，只有纯文本/HTML 译文就直接用。
    if (($__tr = $__t->raw('post_translations', 'post_id', (int) $post->id)) !== null) {
        $__blocks = !empty($__tr->content_blocks) ? json_decode((string) $__tr->content_blocks, true) : null;
        if (is_array($__blocks) && $__blocks !== []) {
            $bodyHtml = \App\Core\Content\BlockRenderer::render($__blocks, ['base_url' => request()->getSchemeAndHttpHost()]);
        } elseif (!empty($__tr->content)) {
            $bodyHtml = (string) $__tr->content;
        }
    }
@endphp

@push('head')
    <script type="application/ld+json">
        {!! json_encode(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $post->title,
            'description' => $post->summary ?: '',
            'datePublished' => $post->published_at ? date('c', strtotime($post->published_at)) : null,
            'dateModified' => $post->updated_at ? date('c', strtotime($post->updated_at)) : null,
            'mainEntityOfPage' => $canonical ?? null,
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <style>
        .rel-patterns{margin-top:18px;padding:20px 28px 24px;background:#fff;border:1px solid #e5e8ec;border-radius:10px}
        .rp-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:14px;flex-wrap:wrap}
        .rp-head h3{margin:0;font-size:16px}
        .rp-head a{font-size:13px;color:#0f3d5c;text-decoration:none}
        .rp-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
        .rp-card{display:block;text-decoration:none;color:inherit;border:1px solid #eceff3;border-radius:8px;overflow:hidden;transition:border-color .15s,transform .15s}
        .rp-card:hover{border-color:#c9d3dd;transform:translateY(-1px)}
        .rp-img{display:block;background:#f6f7f9;aspect-ratio:1/1;overflow:hidden}
        .rp-img img{width:100%;height:100%;object-fit:cover;display:block}
        .rp-name{display:block;padding:8px 10px 2px;font-size:13px;line-height:1.4;color:#16202b}
        .rp-meta{display:block;padding:0 10px 10px;font-size:11px;color:#8a949e}
        @media(max-width:720px){.rp-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    </style>
@endpush

@section('title', $seoTitle)

@section('content')
    <div class="crumb">
        <a href="/">首页</a> /
        <a href="/articles">{{ $post->post_type === 'page' ? '页面' : '内容' }}</a> /
        <span>{{ $post->title }}</span>
    </div>

    <article class="sheet article">
        <h1>{{ $post->title }}</h1>

        <div class="meta">
            @if(!empty($post->published_at))
                <span>{{ date('Y-m-d', strtotime($post->published_at)) }}</span>
            @endif
            <span>{{ (int) $post->views + 1 }} 次阅读</span>
            @foreach($terms as $t)
                <a class="tag" href="/articles?category={{ urlencode($t->slug) }}">{{ $t->name }}</a>
            @endforeach
        </div>

        @if(!empty($post->summary))
            <div class="summary-box">{{ $post->summary }}</div>
        @endif

        <div class="body">
            {!! $bodyHtml !!}
        </div>

        <div class="article-foot">
            <div>
                @if($prev)
                    <a href="/{{ $post->post_type === 'page' ? 'page' : 'post' }}/{{ $prev->slug }}">← {{ \Illuminate\Support\Str::limit($prev->title, 22) }}</a>
                @endif
            </div>
            <div>
                @if($next)
                    <a href="/{{ $post->post_type === 'page' ? 'page' : 'post' }}/{{ $next->slug }}">{{ \Illuminate\Support\Str::limit($next->title, 22) }} →</a>
                @endif
            </div>
        </div>
    </article>

    @if(!empty($fieldRows))
        {{-- 自定义字段里勾了「前台显示」的那些：由字段定义生成，不是硬编码 --}}
        <section class="sheet post-fields">
            <h3>参数</h3>
            <dl class="field-list">
                @foreach($fieldRows as $r)
                    <div class="field-row">
                        <dt>{{ $r['label'] }}</dt>
                        <dd>
                            {{ $r['value'] }}
                            @if(!empty($r['unit']))<em>{{ $r['unit'] }}</em>@endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    @php
        // 本文挂的标签（post_tag）：只做关联展示，点进去是该标签的文章聚合页
        $postTags = collect($terms ?? [])->where('taxonomy', 'post_tag')->values();
    @endphp
    @if($postTags->count())
        <section class="sheet post-tags" style="margin-top:18px;padding:18px 28px 20px">
            <h3 style="margin:0 0 10px;font-size:15px">本文关联的取证主体</h3>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                @foreach($postTags as $t)
                    <a href="/taxonomy/post_tag/{{ $t->slug }}"
                       style="font-size:13px;padding:4px 10px;border:1px solid #e3e6ea;border-radius:14px;color:#3d4650;text-decoration:none">{{ $t->name }}</a>
                @endforeach
            </div>
        </section>
    @endif

    @if(!empty($related))
        <section class="sheet related" style="margin-top:18px;padding:20px 28px 24px">
            <h3>相关内容</h3>
            <ul>
                @foreach($related as $r)
                    <li>
                        <a href="/post/{{ $r->slug }}">{{ $r->title }}</a>
                        @if(!empty($r->published_at))
                            <span style="color:#98a2ad;font-size:12px;margin-left:8px">{{ date('Y-m-d', strtotime($r->published_at)) }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if(request()->boolean('debug'))
        <p style="margin-top:14px"><span class="tpl-badge">模板 {{ $template }} · 来源 {{ $templateOwner }}</span></p>
    @endif

    @php($widgets = app(\App\Core\Widget\WidgetManager::class))
    @if($widgets->has('after_content'))
        <div class="after-content" style="margin-top:18px">
            @include('content.widgets', ['area' => 'after_content'])
        </div>
    @endif

    {{-- 文章 → 花型：读完工艺说明的人，下一步就是挑图 --}}
    <?php
        $__patterns = collect();
        if ((($post->post_type ?? 'post')) === 'post') {
            $__patterns = \Illuminate\Support\Facades\DB::table('posts')
                ->where('post_type', 'product')
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->orderByDesc('published_at')
                ->limit(6)
                ->get(['id', 'title', 'meta', 'summary']);
        }
    ?>
    @if($__patterns->isNotEmpty())
        <section class="rel-patterns">
            <div class="rp-head">
                <h3>挑一款花型上手</h3>
                <a href="/shop/patterns">浏览全部花型 →</a>
            </div>
            <div class="rp-grid">
                @foreach($__patterns as $rp)
                    <?php $__m = json_decode((string) ($rp->meta ?? '{}'), true) ?: []; ?>
                    <a class="rp-card" href="/shop/pattern/{{ $rp->id }}">
                        @if(!empty($__m['main_image']))
                            <span class="rp-img"><img src="{{ $__m['main_image'] }}" alt="{{ $rp->title }}" loading="lazy"></span>
                        @endif
                        <span class="rp-name">{{ $rp->title }}</span>
                        @if(!empty($rp->summary))
                            <span class="rp-meta">{{ \Illuminate\Support\Str::limit($rp->summary, 24) }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @include('content.comments')
@endsection
