<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $post->title }}</title>
    <meta name="robots" content="noindex,follow">
    <link rel="canonical" href="{{ $canonical }}">
    <style>
        html, body { margin: 0; padding: 0; background: #fff; }
        body { font: 15px/1.8 -apple-system, "Segoe UI", "Microsoft YaHei", sans-serif; color: #2f3a44; }
        .wrap { max-width: 720px; margin: 0 auto; padding: 20px 18px 28px; }
        h1 { font-size: 22px; line-height: 1.4; margin: 0 0 6px; }
        .meta { font-size: 12px; color: #8a949e; margin: 0 0 16px; }
        img { max-width: 100%; height: auto; border-radius: 6px; }
        a { color: #0b6bcb; }
        .foot { margin-top: 22px; padding-top: 12px; border-top: 1px solid #eef1f4; font-size: 12px; color: #8a949e; }
        .foot a { color: #8a949e; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>{{ $post->title }}</h1>
    <p class="meta">
        {{ $post->published_at ?? '' }}
        @if (!empty($post->summary)) · {{ $post->summary }} @endif
    </p>

    <div>{!! $post->content !!}</div>

    <p class="foot">
        本文嵌自 <a href="{{ $canonical }}" target="_blank" rel="noopener">TLLOS</a>
    </p>
</div>
</body>
</html>
