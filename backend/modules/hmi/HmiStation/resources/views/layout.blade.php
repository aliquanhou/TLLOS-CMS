@php($me = session('hmi_admin'))
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', '值守台')</title>
<style>
:root{--ink:#101418;--dim:#5b6673;--line:#e2e6eb;--bg:#f6f7f9;--ok:#0a7d4f;--warn:#b45309;--bad:#b42318;--brand:#0b5fff}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.55 -apple-system,"Segoe UI","Microsoft YaHei",sans-serif}
a{color:var(--brand);text-decoration:none}
header.top{display:flex;align-items:center;gap:18px;padding:10px 20px;background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:9}
header.top .brand{font-weight:700;letter-spacing:.5px}
header.top nav{display:flex;gap:14px}
header.top nav a{color:var(--dim)}
header.top nav a.on{color:var(--ink);font-weight:600}
header.top .me{margin-left:auto;color:var(--dim);display:flex;gap:12px;align-items:center}
.wrap{padding:18px 20px 60px;max-width:1360px;margin:0 auto}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:18px}
.card{background:#fff;border:1px solid var(--line);border-radius:8px;padding:12px 14px}
.card .k{color:var(--dim);font-size:12px}
.card .v{font-size:24px;font-weight:700;margin-top:2px}
.panel{background:#fff;border:1px solid var(--line);border-radius:8px;overflow:hidden;margin-bottom:18px}
.panel h2{margin:0;padding:11px 14px;font-size:13px;font-weight:600;border-bottom:1px solid var(--line);background:#fafbfc}
table{width:100%;border-collapse:collapse}
th,td{padding:8px 12px;text-align:left;border-bottom:1px solid var(--line);vertical-align:top}
th{font-size:12px;color:var(--dim);font-weight:600;background:#fafbfc}
tr:last-child td{border-bottom:0}
.tag{display:inline-block;padding:1px 7px;border-radius:10px;font-size:12px;border:1px solid}
.tag.ok{color:var(--ok);border-color:#bfe3d2;background:#f0faf5}
.tag.bad{color:var(--bad);border-color:#f2c9c4;background:#fdf2f1}
.tag.warn{color:var(--warn);border-color:#f3d7b0;background:#fff8ef}
.mono{font-family:ui-monospace,Consolas,monospace;font-size:12.5px}
.dim{color:var(--dim)}
.empty{padding:26px;text-align:center;color:var(--dim)}
form.inline{display:inline}
button{font:inherit;padding:5px 11px;border:1px solid var(--line);background:#fff;border-radius:6px;cursor:pointer}
button.primary{background:var(--brand);border-color:var(--brand);color:#fff}
button.danger{color:var(--bad);border-color:#f2c9c4}
input,select{font:inherit;padding:6px 9px;border:1px solid var(--line);border-radius:6px;background:#fff;width:100%}
label{display:block;font-size:12px;color:var(--dim);margin-bottom:4px}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.err{color:var(--bad);font-size:13px;margin:0 0 10px}
.notice{background:#fff8ef;border:1px solid #f3d7b0;border-radius:8px;padding:12px 14px;margin-bottom:16px}
@media(max-width:760px){
  .wrap{padding:12px 12px 48px}
  header.top{flex-wrap:wrap;padding:8px 12px;gap:10px}
  header.top nav{gap:10px;flex-wrap:wrap;font-size:13px}
  header.top .me{margin-left:0;width:100%;font-size:12px}
  .grid2{grid-template-columns:1fr}
  /* 表格在手机上横向滚动，整页不跟着横向跑（W2-7：手机打开无横向滚动） */
  .panel{overflow-x:auto}
  table{font-size:12.5px;min-width:520px}
  th,td{padding:7px 9px}
  .card .v{font-size:20px}
  button{padding:7px 12px}
}
</style>
</head>
<body>
<header class="top">
  <span class="brand">TLL 值守台</span>
  <nav>
    <a href="/hmi" class="{{ request()->path() === 'hmi' ? 'on' : '' }}">机台总览</a>
    <a href="/hmi/alarms" class="{{ str_starts_with(request()->path(), 'hmi/alarms') ? 'on' : '' }}">报警流</a>
    <a href="/hmi/actions" class="{{ str_starts_with(request()->path(), 'hmi/actions') ? 'on' : '' }}">操作审计</a>
    <a href="/hmi/devices" class="{{ str_starts_with(request()->path(), 'hmi/devices') ? 'on' : '' }}">设备管理</a>
    <a href="/hmi/system" class="{{ str_starts_with(request()->path(), 'hmi/system') ? 'on' : '' }}">站点自检</a>
  </nav>
  <span class="me">
    <span>{{ $me['nickname'] ?: ($me['username'] ?? '') }}</span>
    <form class="inline" method="post" action="/hmi/logout">@csrf<button>退出</button></form>
  </span>
</header>
<div class="wrap">@yield('body')</div>
</body>
</html>
