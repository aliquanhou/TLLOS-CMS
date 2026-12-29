@extends('hmi::layout')
@section('title', '站点自检 · 值守台')
@section('body')

<div class="panel">
  <h2>表行数</h2>
  <table>
    <thead><tr><th>表</th><th>行数</th></tr></thead>
    <tbody>
    @foreach($counts as $t => $n)
      <tr><td class="mono">{{ $t }}</td><td>{{ number_format($n) }}</td></tr>
    @endforeach
    </tbody>
  </table>
</div>

<div class="panel">
  <h2>最近上报流水（20 条）</h2>
  @if($raw->isEmpty())<div class="empty">还没有上报进来</div>@else
  <table>
    <thead><tr><th>时间</th><th>机器</th><th>类型</th><th>字节</th><th>来源 IP</th><th>HTTP</th></tr></thead>
    <tbody>
    @foreach($raw as $r)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($r->recv_at)->format('m-d H:i:s') }}</td>
        <td class="mono">{{ $r->machine ?: '—' }}</td>
        <td>{{ $r->kind ?: '—' }}</td>
        <td class="dim">{{ $r->body_len }}</td>
        <td class="mono dim">{{ $r->src_ip }}</td>
        <td><span class="tag {{ $r->http_status === 200 ? 'ok' : 'bad' }}">{{ $r->http_status }}</span></td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="panel">
  <h2>运行信息</h2>
  <table>
    <tr><th style="width:180px">站点</th><td>{{ $app }}</td></tr>
    <tr><th>PHP</th><td class="mono">{{ $php }}</td></tr>
    <tr><th>上报入口</th><td class="mono">POST /api/v1/hmi/push（别名 /api/v1/hmi/alarm）</td></tr>
    <tr><th>自检接口</th><td class="mono">GET /api/v1/hmi/health</td></tr>
  </table>
</div>
@endsection
