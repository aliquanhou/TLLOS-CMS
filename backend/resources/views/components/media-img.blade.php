{{--
    响应式图片组件（O-06 + M-03）

    用法：
      <x-media-img :id="123" alt="花型 J120" size="medium" sizes="(max-width: 720px) 50vw, 300px" />

    输出 <picture>：
      - 支持 WebP 的浏览器拿 WebP（同尺寸文件更小）
      - 其余浏览器拿原格式
      - 每个 <source>/<img> 都带 srcset 全档，浏览器按容器宽度自己挑
      - 非首屏默认 loading="lazy" decoding="async"

    媒体不存在时输出空，不吐破图。
--}}
@props([
    'id' => null,
    'src' => null,        // 只拿到 URL、没有媒体 id 时的退路（普通 img）
    'alt' => '',
    'size' => 'medium',   // 兜底用的那一档（老浏览器定位到它）
    'sizes' => '100vw',
    'lazy' => true,
    'class' => '',
])

@php
    $mediaId = (int) $id;
    $row = null;

    if ($mediaId > 0) {
        static $cache = [];
        if (!array_key_exists($mediaId, $cache)) {
            $cache[$mediaId] = \Illuminate\Support\Facades\DB::table('media')
                ->where('id', $mediaId)
                ->first(['id', 'url', 'path', 'sizes', 'width', 'height', 'name']);
        }
        $row = $cache[$mediaId];
    }

    $sizesMap = [];
    if ($row && !empty($row->sizes)) {
        $decoded = json_decode($row->sizes, true);
        if (is_array($decoded)) {
            $sizesMap = $decoded;
        }
    }

    // 按宽度升序，srcset 的顺序不影响结果但便于阅读
    uasort($sizesMap, fn ($a, $b) => ($a['width'] ?? 0) <=> ($b['width'] ?? 0));

    $fallback = $row ? $row->url : null;
    if ($row && isset($sizesMap[$size]['file'])) {
        $fallback = '/storage/' . $sizesMap[$size]['file'];
    } elseif ($row && isset($sizesMap['medium']['file'])) {
        $fallback = '/storage/' . $sizesMap['medium']['file'];
    }

    $webpSet = [];
    $stdSet = [];
    foreach ($sizesMap as $s) {
        if (!empty($s['webp'])) {
            $webpSet[] = '/storage/' . $s['webp'] . ' ' . (int) $s['width'] . 'w';
        }
        if (!empty($s['file'])) {
            $stdSet[] = '/storage/' . $s['file'] . ' ' . (int) $s['width'] . 'w';
        }
    }

    $w = $sizesMap[$size]['width'] ?? ($row->width ?? null);
    $h = $sizesMap[$size]['height'] ?? ($row->height ?? null);
@endphp

@if($fallback)
    <picture>
        @if($webpSet)
            <source type="image/webp" srcset="{{ implode(', ', $webpSet) }}" sizes="{{ $sizes }}">
        @endif
        <img
            src="{{ $fallback }}"
            @if($stdSet) srcset="{{ implode(', ', $stdSet) }}" sizes="{{ $sizes }}" @endif
            alt="{{ $alt ?: ($row->name ?? '') }}"
            @if($w) width="{{ $w }}" @endif
            @if($h) height="{{ $h }}" @endif
            @if($lazy) loading="lazy" decoding="async" @else fetchpriority="high" @endif
            @if($class) class="{{ $class }}" @endif
        >
    </picture>
@elseif($src)
    {{-- 只有 URL 没有媒体 id（老数据的 thumb）：退化成普通 img，行为与改造前一致 --}}
    <img
        src="{{ $src }}"
        alt="{{ $alt }}"
        @if($lazy) loading="lazy" decoding="async" @endif
        @if($class) class="{{ $class }}" @endif
    >
@endif
