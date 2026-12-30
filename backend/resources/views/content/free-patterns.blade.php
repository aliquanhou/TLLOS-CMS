@php
    $L = $en ? '/en' : '';
    $qs = function (array $patch) use ($q, $size, $colors) {
        $p = array_filter(array_merge(['q' => $q, 'size' => $size, 'colors' => $colors ?: ''], $patch), fn ($v) => $v !== '' && $v !== null);
        return $p ? ('?' . http_build_query($p)) : '';
    };
    $T = $en ? [
        'h1' => 'Free pattern library',
        'lead' => 'Machine-ready jacquard BMP, free to download — no account, no payment.',
        'why' => 'Every file here is an 8-bit indexed BMP, 1 px = 1 needle, verified readable by our CAD. Take it, knit it, test it. If you need it decomposed into machine files or re-coloured, that is a separate CAD tool — this page is just the raw source.',
        'search' => 'Search by name',
        'size' => 'Width bucket',
        'any' => 'Any width',
        'colors' => 'Max colours',
        'colorsAny' => 'Any',
        'apply' => 'Filter',
        'reset' => 'Reset',
        'found' => 'patterns, free download',
        'needle' => 'needles',
        'rows' => 'rows',
        'col' => 'colours',
        'dl' => 'Download BMP',
        'detail' => 'Details',
        'empty' => 'Nothing matches this filter yet.',
        'prev' => 'Previous',
        'next' => 'Next',
        'note' => 'Free download is for the raw BMP source. Machine files, CAD decomposition and pattern editing live in the CAD site.',
        'buckets' => ['s' => '≤192', 'm' => '193–300', 'l' => '301–600', 'xl' => '>600'],
    ] : [
        'h1' => '免费花型库',
        'lead' => '能上机的提花 BMP，免费下载——不用注册，不用付款。',
        'why' => '这里的每一件都是 8bit 索引 BMP，1 像素 = 1 针，逐件校验过能被 CAD 直接读入。拿去试织、拿去改色都行。要把花型分解成上机文件，那是独立 CAD 站的事；这里只给源文件。',
        'search' => '按名称搜索',
        'size' => '花宽档',
        'any' => '不限花宽',
        'colors' => '最多色数',
        'colorsAny' => '不限',
        'apply' => '筛选',
        'reset' => '重置',
        'found' => '件花型，免费下载',
        'needle' => '针',
        'rows' => '行',
        'col' => '色',
        'dl' => '下载 BMP',
        'detail' => '看详情',
        'empty' => '这个筛选条件下暂时没有花型。',
        'prev' => '上一页',
        'next' => '下一页',
        'note' => '免费给的是花型源文件；上机文件、CAD 分解与改花在独立 CAD 站里做。',
        'buckets' => ['s' => '≤192', 'm' => '193–300', 'l' => '301–600', 'xl' => '>600'],
    ];
@endphp
<!doctype html>
<html lang="{{ $en ? 'en' : 'zh-CN' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $meta['title'] }}</title>
<meta name="description" content="{{ $meta['desc'] }}">
<link rel="canonical" href="{{ $meta['url'] }}">
<link rel="alternate" hreflang="zh-CN" href="{{ $meta['altZh'] }}">
<link rel="alternate" hreflang="en" href="{{ $meta['altEn'] }}">
<link rel="alternate" hreflang="x-default" href="{{ $meta['altZh'] }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $meta['title'] }}">
<meta property="og:description" content="{{ $meta['desc'] }}">
<meta property="og:url" content="{{ $meta['url'] }}">
<script type="application/ld+json">{!! json_encode($meta['jsonLd'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<style>
  :root{--ink:#14171a;--dim:#6b7480;--line:#e4e8ec;--bg:#f7f8fa;--ok:#0b6b33}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.65 -apple-system,system-ui,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}
  .wrap{max-width:1080px;margin:0 auto;padding:28px 18px 56px}
  h1{font-size:24px;margin:0 0 8px}
  .lead{margin:0 0 6px;font-size:16px}
  .why{color:var(--dim);margin:0 0 20px;font-size:13.5px;max-width:760px}
  form.filters{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px;margin-bottom:16px}
  label{display:block;font-size:12px;color:var(--dim);margin-bottom:4px}
  input[type=text],select{height:36px;border:1px solid var(--line);border-radius:8px;padding:0 10px;background:#fff;font:inherit;min-width:120px}
  button{height:36px;border:0;border-radius:8px;padding:0 16px;background:var(--ink);color:#fff;font:inherit;cursor:pointer}
  a.reset{font-size:13px;color:var(--dim);text-decoration:none;padding:0 4px 8px}
  .count{color:var(--dim);font-size:13px;margin:0 0 12px}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:14px}
  .card{background:#fff;border:1px solid var(--line);border-radius:10px;overflow:hidden;display:flex;flex-direction:column}
  .thumb{background:#0f1419;display:flex;align-items:center;justify-content:center;height:150px;overflow:hidden}
  .thumb img{max-width:100%;max-height:150px;image-rendering:pixelated}
  .body{padding:10px 12px 12px;display:flex;flex-direction:column;gap:6px;flex:1}
  .name{font-weight:600;font-size:14px;line-height:1.35;min-height:38px}
  .spec{color:var(--dim);font-size:12.5px}
  .acts{display:flex;gap:8px;align-items:center;margin-top:auto}
  .btn{display:inline-block;padding:7px 12px;border-radius:8px;background:var(--ok);color:#fff;text-decoration:none;font-size:13px}
  .lnk{font-size:12.5px;color:var(--dim);text-decoration:none}
  .pager{display:flex;gap:12px;justify-content:center;margin:24px 0 8px;font-size:14px}
  .pager a,.pager span{padding:6px 12px;border:1px solid var(--line);border-radius:8px;background:#fff;text-decoration:none;color:var(--ink)}
  .pager .off{color:#b9c0c8}
  .foot{color:var(--dim);font-size:12.5px;margin-top:24px;max-width:760px}
  .empty{background:#fff;border:1px dashed var(--line);border-radius:10px;padding:28px;text-align:center;color:var(--dim)}
</style>
</head>
<body>
<div class="wrap">
  <h1>{{ $T['h1'] }}</h1>
  <p class="lead">{{ $T['lead'] }}</p>
  <p class="why">{{ $T['why'] }}</p>

  <form class="filters" method="get" action="{{ $L }}/shop/free">
    <div>
      <label for="q">{{ $T['search'] }}</label>
      <input id="q" type="text" name="q" value="{{ $q }}" placeholder="{{ $en ? 'e.g. floral' : '如 花卉' }}">
    </div>
    <div>
      <label for="size">{{ $T['size'] }}</label>
      <select id="size" name="size">
        <option value="">{{ $T['any'] }}</option>
        @foreach($T['buckets'] as $k => $label)
          <option value="{{ $k }}" @selected($size === $k)>{{ $label }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="colors">{{ $T['colors'] }}</label>
      <select id="colors" name="colors">
        <option value="">{{ $T['colorsAny'] }}</option>
        @foreach([2,3,4,5,6,8,10] as $c)
          <option value="{{ $c }}" @selected($colors === $c)>{{ $c }}</option>
        @endforeach
      </select>
    </div>
    <button type="submit">{{ $T['apply'] }}</button>
    <a class="reset" href="{{ $L }}/shop/free">{{ $T['reset'] }}</a>
  </form>

  <p class="count">{{ $total }} {{ $T['found'] }}</p>

  @if(empty($items))
    <div class="empty">{{ $T['empty'] }}</div>
  @else
    <div class="grid">
      @foreach($items as $it)
        <div class="card">
          <div class="thumb">
            <img src="{{ $it['preview'] }}" alt="{{ $it['name'] }}" width="{{ $it['width'] }}" height="{{ $it['height'] }}" loading="lazy">
          </div>
          <div class="body">
            <div class="name">{{ $it['name'] }}</div>
            <div class="spec">
              {{ $it['width'] }} {{ $T['needle'] }} × {{ $it['height'] }} {{ $T['rows'] }} ·
              {{ $it['colors'] }} {{ $T['col'] }} · {{ $it['kb'] }} KB
            </div>
            <div class="acts">
              <a class="btn" href="{{ $it['file'] }}" rel="nofollow">{{ $T['dl'] }}</a>
              <a class="lnk" href="{{ $it['detail'] }}">{{ $T['detail'] }} →</a>
            </div>
          </div>
        </div>
      @endforeach
    </div>
  @endif

  @if($pages > 1)
    <div class="pager">
      @if($page > 1)
        <a href="{{ $L }}/shop/free{{ $qs(['page' => $page - 1]) }}" rel="prev">{{ $T['prev'] }}</a>
      @else
        <span class="off">{{ $T['prev'] }}</span>
      @endif
      <span>{{ $page }} / {{ $pages }}</span>
      @if($page < $pages)
        <a href="{{ $L }}/shop/free{{ $qs(['page' => $page + 1]) }}" rel="next">{{ $T['next'] }}</a>
      @else
        <span class="off">{{ $T['next'] }}</span>
      @endif
    </div>
  @endif

  <p class="foot">{{ $T['note'] }}</p>
</div>
</body>
</html>
