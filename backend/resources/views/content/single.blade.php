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
@endpush

@section('title', $seoTitle . ' · TLLOS')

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

    @include('content.comments')
@endsection
