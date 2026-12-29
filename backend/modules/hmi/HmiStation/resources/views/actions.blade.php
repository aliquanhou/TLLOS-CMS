@extends('hmi::layout')
@section('title', '操作审计 · 值守台')
@section('body')

<form method="get" action="/hmi/actions" style="display:flex;gap:10px;align-items:flex-end;margin-bottom:14px;flex-wrap:wrap">
  <div style="flex:1;min-width:140px"><label>机器号</label><input name="machine" value="{{ $machine }}" placeholder="如 A01"></div>
  <div style="flex:1;min-width:140px"><label>操作人</label><input name="actor" value="{{ $actor }}" placeholder="登录名"></div>
  <div style="width:130px"><label>最近</label>
    <select name="days">
      @foreach([1, 3, 7, 30, 0] as $d)
        <option value="{{ $d }}" @selected($days === $d)>{{ $d === 0 ? '全部' : $d . ' 天' }}</option>
      @endforeach
    </select>
  </div>
  <div><button class="primary" type="submit">筛选</button></div>
</form>

<div class="panel">
  <h2>处置记录（每页 50 条）</h2>
  @if($page->isEmpty())
    <div class="empty">这个条件下没有记录</div>
  @else
  <table>
    <thead><tr><th>时间</th><th>操作人</th><th>机器</th><th>命令</th><th>HMI 原文</th><th>耗时</th></tr></thead>
    <tbody>
    @foreach($page as $a)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($a->started_at)->format('Y-m-d H:i:s') }}</td>
        <td>{{ $a->actor }}</td>
        <td class="mono"><a href="/hmi/device/{{ $a->device_id }}">{{ $a->machine }}</a></td>
        <td class="mono">{{ $a->cmd }}</td>
        <td>
          @if($a->ok)<span class="tag ok">成功</span>@else<span class="tag bad">失败</span>@endif
          <pre class="mono" style="margin:4px 0 0;white-space:pre-wrap;word-break:break-all">{{ $a->result }}</pre>
        </td>
        <td class="dim">{{ $a->ms }} ms</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<div style="display:flex;gap:10px">
  @if(!$page->onFirstPage())<a href="{{ $page->previousPageUrl() }}">← 上一页</a>@endif
  @if($page->hasMorePages())<a href="{{ $page->nextPageUrl() }}" style="margin-left:auto">下一页 →</a>@endif
</div>
@endsection
