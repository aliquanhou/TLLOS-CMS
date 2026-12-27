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
