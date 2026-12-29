@extends('hmi::layout')
@section('title', $device->machine . ' · 值守台')
@section('body')

<div class="cards">
  <div class="card"><div class="k">机器号</div><div class="v mono" style="font-size:18px">{{ $device->machine }}</div></div>
  <div class="card"><div class="k">状态</div><div class="v" style="font-size:18px">@if($online)<span class="tag ok">在线</span>@else<span class="tag bad">离线</span>@endif</div></div>
  <div class="card"><div class="k">机台状态字</div><div class="v" style="font-size:18px">{{ $device->state ?: '—' }}</div></div>
  <div class="card"><div class="k">转速</div><div class="v">{{ $device->rpm ?? '—' }}</div></div>
  <div class="card"><div class="k">计圈</div><div class="v">{{ $device->rev ?? '—' }}</div></div>
  <div class="card"><div class="k">最后心跳</div><div class="v" style="font-size:15px">{{ $age !== null ? $age . ' 秒前' : '从未' }}</div></div>
</div>

<div class="panel">
  <h2>上报凭据</h2>
  <table>
    <tr><th style="width:160px">上报 key</th><td class="mono">{{ $device->key_hint ?: '—' }} <span class="dim">（库里只有指纹，原文不可再取）</span></td></tr>
    <tr><th>远程通道</th><td class="mono">{{ $device->rc_host ? ($device->rc_host . ':' . $device->rc_port) : '未配置' }}
      @if($device->rc_allow_ip)<span class="dim"> · 仅允许 {{ $device->rc_allow_ip }}</span>@endif</td></tr>
    <tr><th>远程令牌</th><td>{!! $hasToken ? '<span class="tag ok">已设置</span>' : '<span class="tag bad">未设置</span>' !!}</td></tr>
  </table>
</div>

<div class="panel">
  <h2>远程通道设置</h2>
  <form method="post" action="/hmi/devices/{{ $device->id }}/remote" style="padding:14px">
    @csrf
    <div class="grid2">
      <div><label>HMI 地址（内网 IP 或域名）</label><input name="rc_host" value="{{ $device->rc_host }}" placeholder="如 10.0.0.21"></div>
      <div><label>端口</label><input name="rc_port" value="{{ $device->rc_port }}" placeholder="8899"></div>
      <div><label>允许来源 IP（留空不限）</label><input name="rc_allow_ip" value="{{ $device->rc_allow_ip }}"></div>
      <div><label>远程令牌（留空表示不修改）</label><input name="rc_token" placeholder="HMI 侧 rc.tok 的值"></div>
    </div>
    <div style="margin-top:12px"><button class="primary" type="submit">保存</button></div>
  </form>
</div>

<div class="panel">
  <h2>最近报警（20 条）</h2>
  @if($alarms->isEmpty())<div class="empty">无</div>@else
  <table>
    <thead><tr><th>收到</th><th>代码</th><th>原文</th><th>重复</th><th>处理</th></tr></thead>
    <tbody>
    @foreach($alarms as $a)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($a->recv_at)->format('m-d H:i:s') }}</td>
        <td class="mono">{{ $a->code }}</td>
        <td>{{ $a->text }}</td>
        <td class="dim">{{ $a->dup_count > 1 ? '×' . $a->dup_count : '' }}</td>
        <td>@if($a->handled)<span class="tag ok">已处理</span>@else<span class="tag warn">待处理</span>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="panel">
  <h2>最近心跳（30 条）</h2>
  @if($beats->isEmpty())<div class="empty">无</div>@else
  <table>
    <thead><tr><th>时间</th><th>转速</th><th>计圈</th><th>状态字</th></tr></thead>
    <tbody>
    @foreach($beats as $b)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($b->recv_at)->format('m-d H:i:s') }}</td>
        <td>{{ $b->rpm ?? '—' }}</td>
        <td>{{ $b->rev ?? '—' }}</td>
        <td>{{ $b->state ?: '—' }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="panel">
  <h2>快照（最近 10 版）</h2>
  @if($snapshots->isEmpty())<div class="empty">还没有快照</div>@else
  <table>
    <thead><tr><th>时间</th><th>类型</th><th>指纹</th><th>大小</th></tr></thead>
    <tbody>
    @foreach($snapshots as $s)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($s->taken_at)->format('Y-m-d H:i') }}</td>
        <td class="mono">{{ $s->snap_key }}</td>
        <td class="mono dim">{{ substr($s->body_hash, 0, 12) }}</td>
        <td class="dim">{{ number_format(strlen($s->body)) }} B</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="panel">
  <h2>操作记录（最近 20 条）</h2>
  @if($actions->isEmpty())<div class="empty">还没有远程操作</div>@else
  <table>
    <thead><tr><th>时间</th><th>操作人</th><th>命令</th><th>结果</th><th>耗时</th></tr></thead>
    <tbody>
    @foreach($actions as $a)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($a->started_at)->format('m-d H:i:s') }}</td>
        <td>{{ $a->actor }}</td>
        <td class="mono">{{ $a->cmd }}</td>
        <td>{!! $a->ok ? '<span class="tag ok">成功</span>' : '<span class="tag bad">失败</span>' !!} <span class="dim">{{ \Illuminate\Support\Str::limit($a->result, 60) }}</span></td>
        <td class="dim">{{ $a->ms }} ms</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
@endsection
