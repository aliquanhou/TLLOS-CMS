@extends('hmi::layout')
@section('title', '设备管理 · 值守台')
@section('body')

@if($newKey)
<div class="notice">
  <strong>上报 key 只显示这一次：</strong>
  <div class="mono" style="font-size:16px;margin:8px 0">{{ $newKey }}</div>
  机器号 <span class="mono">{{ $newMachine }}</span>。请立刻填进 HMI 的 push 配置（key 字段），关掉这页就再也取不回来 —— 只能重置。
  @php($nk = $devices->firstWhere('machine', $newMachine))
  @if($nk) <a href="/hmi/setup/{{ $nk->id }}">打开这台机的通信配置 →</a> @endif
</div>
@endif

<div class="panel">
  <h2>新建设备</h2>
  <form method="post" action="/hmi/devices" style="padding:14px">
    @csrf
    <div class="grid2">
      <div><label>机器号（唯一，设备端 machine 字段）</label><input name="machine" value="{{ old('machine') }}" placeholder="如 A01" required></div>
      <div><label>名称 / 位置</label><input name="name" value="{{ old('name') }}" placeholder="如 一号车间 3 号机"></div>
      <div><label>HMI 地址</label><input name="rc_host" value="{{ old('rc_host') }}" placeholder="如 10.0.0.21"></div>
      <div><label>端口</label><input name="rc_port" value="{{ old('rc_port') }}" placeholder="8899"></div>
    </div>
    @error('machine')<div class="err" style="margin-top:10px">{{ $message }}</div>@enderror
    <div style="margin-top:12px"><button class="primary" type="submit">登记并生成 key</button></div>
  </form>
</div>

<div class="panel">
  <h2>在册设备（{{ $devices->count() }}）</h2>
  @if($devices->isEmpty())
    <div class="empty">还没有设备</div>
  @else
  <table>
    <thead><tr><th>机器号</th><th>名称</th><th>key</th><th>远程通道</th><th>令牌</th><th>最后心跳</th><th style="width:200px">操作</th></tr></thead>
    <tbody>
    @foreach($devices as $d)
      <tr>
        <td class="mono"><a href="/hmi/device/{{ $d->id }}">{{ $d->machine }}</a></td>
        <td>{{ $d->name ?: '—' }}</td>
        <td class="mono dim">{{ $d->key_hint ?: '—' }}</td>
        <td class="mono dim">{{ $d->rc_host ? ($d->rc_host . ':' . $d->rc_port) : '未配置' }}</td>
        <td>{!! $d->has_token ? '<span class="tag ok">有</span>' : '<span class="tag bad">无</span>' !!}</td>
        <td class="dim">{{ $d->last_seen_at ? \Illuminate\Support\Carbon::parse($d->last_seen_at)->diffForHumans() : '从未' }}</td>
        <td>
          <a href="/hmi/setup/{{ $d->id }}" style="margin-right:10px">通信配置</a>
          <form class="inline" method="post" action="/hmi/devices/{{ $d->id }}/rotate" onsubmit="return confirm('重置后旧 key 立即失效，设备要同步改配置。确认？')">
            @csrf<button class="danger">重置 key</button>
          </form>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
@endsection
