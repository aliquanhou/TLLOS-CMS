@extends('layouts.site')

@section('title', '页面不存在 · TLLOS')

@section('content')
    <div class="sheet" style="padding:56px 32px;text-align:center">
        <div style="font-size:52px;line-height:1;color:#c9d3dd;font-weight:700">404</div>
        <h1 style="font-size:22px;margin:14px 0 8px">这个页面不存在</h1>
        <p style="color:#55616e;font-size:14px;margin:0 0 22px">
            内容可能已下线、被删除，或者链接写错了。
        </p>
        <p style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a class="btn" href="/">回到首页</a>
            <a class="btn" href="/articles" style="background:#55616e">看看全部内容</a>
        </p>
    </div>
@endsection
