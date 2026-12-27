@extends('layouts.site')

@section('content')
    <article class="wrap single pwd-wall">
        <h1 class="pwd-title">{{ $postTitle ?? '受保护的内容' }}</h1>
        <p class="pwd-tip">这篇内容需要密码才能查看。</p>

        @if(!empty($error))
            <div class="pwd-err">{{ $error }}</div>
        @endif

        <form method="post" action="{{ $action }}" class="pwd-form">
            @csrf
            <input type="password" name="password" autocomplete="off" placeholder="请输入访问密码" required autofocus>
            <button type="submit">进入</button>
        </form>

        <p class="pwd-meta">如果你是从别人那里拿到的链接，请向对方索要密码。</p>
    </article>

    <style>
        .pwd-wall { max-width: 420px; margin: 56px auto; }
        .pwd-title { font-size: 22px; margin: 0 0 10px; }
        .pwd-tip { color: #555; margin: 0 0 18px; }
        .pwd-form { display: flex; gap: 8px; }
        .pwd-form input {
            flex: 1; padding: 10px 12px; border: 1px solid rgba(0, 0, 0, .18);
            border-radius: 8px; font-size: 15px;
        }
        .pwd-form button {
            padding: 10px 18px; border: 0; border-radius: 8px; cursor: pointer;
            background: #1f6feb; color: #fff; font-size: 15px;
        }
        .pwd-err {
            margin: 0 0 12px; padding: 8px 12px; border-radius: 8px;
            background: #fdecea; color: #b3261e; font-size: 14px;
        }
        .pwd-meta { margin-top: 16px; color: #888; font-size: 13px; }
    </style>
@endsection
