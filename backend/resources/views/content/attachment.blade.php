@extends('layouts.site')

@section('title', ($media->name ?: '附件') . ' · TLLOS')

@section('content')
    @php
        $url = (string) ($media->url ?? '');
        $isImage = str_starts_with((string) ($media->mime ?? ''), 'image/');
        $sizeKb = isset($media->size) && (int) $media->size > 0 ? round((int) $media->size / 1024, 1) : null;
    @endphp

    <article class="sheet" style="padding:26px 28px">
        <p style="font-size:12px;color:#8a949e;letter-spacing:.08em;margin:0 0 6px">附件</p>
        <h1 style="font-size:24px;margin:0 0 16px;word-break:break-all">{{ $media->name ?: ('附件 #' . $media->id) }}</h1>

        @if ($isImage && $url !== '')
            <div style="background:#f4f6f8;border:1px solid #e6eaee;border-radius:8px;padding:12px;text-align:center">
                <img src="{{ $url }}" alt="{{ $media->name }}" style="max-width:100%;max-height:620px;height:auto;display:inline-block">
            </div>
        @elseif ($url !== '')
            <p style="margin:0 0 16px">
                <a class="btn" href="{{ $url }}" target="_blank" rel="noopener">下载这个文件</a>
            </p>
        @endif

        <table style="width:100%;border-collapse:collapse;font-size:13px;margin-top:18px;color:#55616e">
            <tr><td style="padding:6px 0;width:110px;color:#8a949e">文件类型</td><td>{{ $media->mime ?: ($media->ext ?: '—') }}</td></tr>
            @if ($sizeKb)
                <tr><td style="padding:6px 0;color:#8a949e">文件大小</td><td>{{ $sizeKb }} KB</td></tr>
            @endif
            @if (!empty($media->created_at))
                <tr><td style="padding:6px 0;color:#8a949e">上传时间</td><td>{{ $media->created_at }}</td></tr>
            @endif
            @if ($url !== '')
                <tr><td style="padding:6px 0;color:#8a949e">直链</td><td style="word-break:break-all">{{ $url }}</td></tr>
            @endif
        </table>

        <p style="margin-top:24px;display:flex;gap:10px;flex-wrap:wrap">
            <a class="btn" href="/">回到首页</a>
            <a class="btn" href="/articles" style="background:#55616e">看看全部内容</a>
        </p>
    </article>
@endsection
