@extends('hmi::layout')
@section('title', '机台总览 · 值守台')
@section('body')

<div class="cards">
  <div class="card"><div class="k">在册机台</div><div class="v">{{ $stat['total'] }}</div></div>
  <div class="card"><div class="k">在线</div><div class="v" style="color:var(--ok)">{{ $stat['online'] }}</div></div>
  <div class="card"><div class="k">离线</div><div class="v" style="color:{{ $stat['offline'] > 0 ? 'var(--bad)' : 'var(--dim)' }}">{{ $stat['offline'] }}</div></div>
  <div class="card"><div class="k">今日报警</div><div class="v">{{ $stat['alarm_today'] }}</div></div>
  <div class="card"><div class="k">未处理报警</div><div class="v" style="color:{{ $stat['alarm_open'] > 0 ? 'var(--warn)' : 'var(--dim)' }}">{{ $stat['alarm_open'] }}</div></div>
</div>

<div class="panel">
  <h2>机台状态（离线判定：{{ 150 }} 秒无心跳）</h2>
  @if($rows->isEmpty())
    <div class="empty">还没有在册机台。到「设备管理」登记机器，拿到上报 key 后填进 HMI 的 push 配置。</div>
  @else
  <table>
    <thead><tr><th>机器号</th><th>名称</th><th>状态</th><th>机台状态字</th><th>转速</th><th>计圈</th><th>最后心跳</th><th>远程通道</th></tr></thead>
    <tbody>
    @foreach($rows as $d)
      <tr>
        <td><a href="/hmi/device/{{ $d->id }}">{{ $d->machine }}</a></td>
        <td>{{ $d->name ?: '—' }}</td>
        <td>@if($d->online)<span class="tag ok">在线</span>@else<span class="tag bad">离线</span>@endif</td>
        <td>{{ $d->state ?: '—' }}</td>
        <td>{{ $d->rpm !== null ? $d->rpm : '—' }}</td>
        <td>{{ $d->rev !== null ? $d->rev : '—' }}</td>
        <td class="dim">{{ $d->last_seen_at ? \Illuminate\Support\Carbon::parse($d->last_seen_at)->diffForHumans() : '从未上报' }}</td>
        <td class="mono dim">{{ $d->rc_host ? ($d->rc_host . ':' . $d->rc_port) : '未配置' }}</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div class="panel">
  <h2>最近报警</h2>
  @if($latest->isEmpty())
    <div class="empty">暂无报警</div>
  @else
  <table>
    <thead><tr><th>时间</th><th>机器</th><th>代码</th><th>原文</th><th>重复</th><th>处理</th></tr></thead>
    <tbody>
    @foreach($latest as $a)
      <tr>
        <td class="dim">{{ \Illuminate\Support\Carbon::parse($a->recv_at)->format('m-d H:i:s') }}</td>
        <td>@php($dm = $rows->firstWhere('machine', $a->machine))@if($dm)<a href="/hmi/device/{{ $dm->id }}">{{ $a->machine }}</a>@else{{ $a->machine }}@endif</td>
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
@endsection
