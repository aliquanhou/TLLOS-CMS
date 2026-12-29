@php
    // 页脚三栏：有哪栏渲染哪栏，全空就不出这块
    $footAreas = array_values(array_filter(['footer1', 'footer2', 'footer3'], fn ($a) => $widgets->has($a)));
    // T-06：页脚文案由定制器决定，没填就用站点名兜底
    $footText = trim((string) ($custom['footer_text'] ?? ''));
    $footNote = trim((string) ($custom['footer_note'] ?? ''));
@endphp
@if(count($footAreas))
    <div class="foot-cols foot-cols--{{ min(count($footAreas), 3) }}">
        @foreach($footAreas as $fa)
            @include('content.widgets', ['area' => $fa])
        @endforeach
    </div>
@endif

<footer class="site-foot">
    <div>{{ $footText !== '' ? $footText : '© ' . date('Y') . ' ' . ($siteBrandName ?? 'TLLOS') }}@if($footNote !== '') · {{ $footNote }}@endif</div>
    {{-- 页脚声明：技术背书 + 备案号。备案号工信部要求已备案站点在页面底部展示并链接到备案系统，四个子站统一这一份 --}}
    <div style="margin-top:8px;font-size:12px;opacity:.72">
        Powered by <a href="https://tllos.com/" target="_blank" rel="noopener" style="color:inherit;text-decoration:none">TLL OS</a>
        <span style="margin:0 8px;opacity:.5">&middot;</span>
        <a href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener" style="color:inherit;text-decoration:none">鲁ICP备2025191415号-2</a>
    </div>
</footer>

<script>
    // 花型原图按 1 像素 = 1 针保存，页面里只能缩略展示；点图直接看原图，方便核对单针
    document.addEventListener('click', function (e) {
        var el = e.target;
        if (el && el.tagName === 'IMG' && el.closest('.body')) {
            window.open(el.currentSrc || el.src, '_blank', 'noopener');
        }
    });
</script>
