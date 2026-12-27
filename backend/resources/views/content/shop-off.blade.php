@extends('layouts.site')

@section('title', $seoTitle)

@section('nosidebar', '1')

@section('content')
    <div class="crumb"><a href="/">首页</a> / 该频道</div>

    <div class="sheet">
        <div class="closed">
            <div class="closed__icon">◍</div>
            <h1>这个频道暂未开放</h1>
            <p>商城目前作为可选模块处于停用状态。站点的内容、资料与文章不受影响，照常可以浏览。</p>
            <div class="closed__actions">
                <a class="btn" href="/articles">看看内容</a>
                <a class="btn btn--ghost" href="/">回首页</a>
            </div>
            <p class="closed__hint">站长可在后台「系统 → 模块」里重新启用商城业务包。</p>
        </div>
    </div>
@endsection
