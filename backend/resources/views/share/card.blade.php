<!DOCTYPE html>
<html lang="{{ $lang === 'ja' ? 'ja' : ($lang === 'zh' ? 'zh-CN' : 'en') }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $title }} · {{ $lang === 'zh' ? 'TLLOS 花型库' : 'TLLOS Pattern Library' }}</title>

{{-- 平台抓取这一段，聊天窗口里的卡片就是这个 --}}
<meta property="og:type" content="product">
<meta property="og:site_name" content="TLLOS Pattern Library">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $pageUrl }}">
<meta property="og:image" content="{{ $imageUrl }}">
<meta property="og:image:secure_url" content="{{ $imageUrl }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:locale" content="{{ $locale }}">
<meta property="product:price:amount" content="{{ ltrim($price, '¥$') }}">
<meta property="product:price:currency" content="{{ str_starts_with($price, '$') ? 'USD' : 'CNY' }}">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $desc }}">
<meta name="twitter:image" content="{{ $imageUrl }}">

<link rel="canonical" href="{{ $pageUrl }}">
<meta http-equiv="refresh" content="2;url={{ $pageUrl }}">

<style>
  :root { color-scheme: dark; }
  * { box-sizing: border-box; }
  body {
    margin: 0; min-height: 100vh; display: grid; place-items: center;
    background: #0e1014; color: #f2f3f5;
    font: 15px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    padding: 24px;
  }
  .card { width: min(520px, 100%); }
  .shot { width: 100%; border-radius: 14px; display: block; background: #12141a; }
  .meta { margin-top: 18px; }
  .price { font-size: 24px; font-weight: 700; letter-spacing: -.4px; }
  .price small { font-size: 12px; font-weight: 500; opacity: .62; margin-left: 6px; letter-spacing: 0; }
  h1 { font-size: 20px; margin: 6px 0 8px; letter-spacing: -.3px; }
  .spec { font-size: 12.5px; opacity: .68; }
  .cta {
    display: inline-block; margin-top: 20px; padding: 12px 22px;
    border-radius: 10px; background: #1f7a5c; color: #fff;
    text-decoration: none; font-weight: 600; font-size: 14px;
  }
  .foot { margin-top: 16px; font-size: 11.5px; opacity: .45; }
</style>
</head>
<body>
  <div class="card">
    <img class="shot" src="{{ $imageUrl }}" width="1200" height="630" alt="{{ $title }}">
    <div class="meta">
      <div class="price">{{ $price }}<small>{{ $lang === 'zh' ? (str_starts_with($price, '¥') ? '人民币 · 付款即下' : '') : 'USD · instant download' }}</small></div>
      <h1>{{ $title }}</h1>
      <div class="spec">{{ $spec }}</div>
      <a class="cta" href="{{ $pageUrl }}">{{ $lang === 'zh' ? '查看花型详情' : 'Open pattern page' }}</a>
      <div class="foot">
        TLLOS Pattern Library{{ $updatedAt !== '' ? ' · ' . $updatedAt : '' }}
      </div>
    </div>
  </div>
</body>
</html>
