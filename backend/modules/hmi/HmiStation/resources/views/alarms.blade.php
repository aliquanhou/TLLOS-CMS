@extends('hmi::layout')
@section('title', '报警流 · 值守台')
@section('body')

<form method="get" action="/hmi/alarms" style="display:flex;gap:10px;align-items:flex-end;margin-bottom:14px;max-width:640px">
  <div style="flex:1"><label>机器号</label><input name="machine" value="{{ $machine }}" placeholder="如 A01"></div>
  <div style="flex:1"><label>范围</label>
    <select name="only">
      <option value="" @selected($only !== 'open')>全部</option>
      <option value="open" @selected($only === 'open')>只看未处理</option>
    </select>
  </div>
  <div><button class="primary" type="submit">筛选</button></div>
</form>

<div class="panel">
  <h2>报警记录（每页 50 条）</h2>
  @if($page->isEmpty())
    <div class="empty">这个条件下没有报警</div>
  @else
  <table>
    <thead><tr><th>收到时间</th><th>设备时间</th><th>机器</th><th>代码</th><th>项目</th><th>原文</th><th>计圈</th><th>重复</th><th>处理</th></tr></thead>
    <tbody>
    @foreach($page as $a)
      <tr>
        <td class="dim mono">{{ \Illuminate\Support\Carbon::parse($a->recv_at)->format('Y-m-d H:i:s') }}</td>
        <td class="dim mono">{{ $a->device_ts ? \Illuminate\Support\Carbon::parse($a->device_ts)->format('m-d H:i:s') : '—' }}</td>
        <td>{{ $a->machine }}</td>
        <td class="mono">{{ $a->code }}</td>
        <td>{{ $a->item ?: '—' }}</td>
        <td>{{ $a->text }}</td>
        <td class="dim">{{ $a->rev ?? '—' }}</td>
        <td class="dim">{{ $a->dup_count > 1 ? '×' . $a->dup_count : '' }}</td>
        <td>
          @if($a->handled)
            <span class="tag ok">已处理</span>
            <span class="dim" style="font-size:12px">{{ $a->handled_by }}</span>
            <form class="inline" method="post" action="/hmi/alarms/{{ $a->id }}/handle">@csrf<input type="hidden" name="undo" value="1"><button style="font-size:12px;padding:2px 8px">撤销</button></form>
          @else
            <form class="inline" method="post" action="/hmi/alarms/{{ $a->id }}/handle">@csrf<button style="font-size:12px;padding:2px 8px">标记已处理</button></form>
          @endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div style="display:flex;gap:10px">
  @if($page->onFirstPage())
    <span></span>
  @else
    <a href="{{ $page->previousPageUrl() }}">← 上一页</a>
  @endif
  @if($page->hasMorePages())
    <a href="{{ $page->nextPageUrl() }}" style="margin-left:auto">下一页 →</a>
  @endif
</div>
@endsection
