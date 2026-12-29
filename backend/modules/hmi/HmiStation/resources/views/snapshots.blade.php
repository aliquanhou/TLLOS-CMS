@extends('hmi::layout')
@section('title', $device->machine . ' 快照 · 值守台')
@section('body')

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;align-items:center">
  @foreach($keys as $k => $label)
    <a href="/hmi/device/{{ $device->id }}/snapshots?key={{ $k }}"
       style="padding:5px 11px;border:1px solid var(--line);border-radius:6px;background:#fff;{{ $key === $k ? 'background:#0b5fff;color:#fff;border-color:#0b5fff' : '' }}">{{ $k }}</a>
  @endforeach
  <span class="dim" style="margin-left:6px">{{ $keys[$key] }}</span>
  <button type="button" id="pull" class="primary" style="margin-left:auto">现在拉一次</button>
</div>

<div id="pull-out" class="notice" style="display:none"></div>

<div class="panel">
  <h2>版本（最近 40 版）</h2>
  @if($versions->isEmpty())
    <div class="empty">还没有 {{ $key }} 快照。点上面「现在拉一次」，或等定时任务（10 分钟一轮）。</div>
  @else
  <table>
    <thead><tr><th>时间</th><th>指纹</th><th>大小</th><th>对比</th></tr></thead>
    <tbody>
    @foreach($versions as $i => $v)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($v->taken_at)->format('Y-m-d H:i:s') }}
          @if($i === 0)<span class="tag ok">最新</span>@endif</td>
        <td class="mono dim">{{ substr($v->body_hash, 0, 12) }}</td>
        <td class="dim">{{ number_format($v->size) }} B</td>
        <td>
          @if($aId === $v->id || $bId === $v->id)<span class="tag warn">已选中</span>@endif
          <a href="/hmi/device/{{ $device->id }}/snapshots?key={{ $key }}&a={{ $v->id }}&b={{ $aId === $v->id ? ($bId ?: '') : ($aId ?: $versions->first()->id) }}">对比</a>
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

@if($diff !== null)
<div class="panel">
  <h2>差异（{{ count($diff) }} 处变化）</h2>
  @if(count($diff) === 0)
    <div class="empty">两版完全一致</div>
  @else
  <table>
    <thead><tr><th>键</th><th>旧值</th><th>新值</th><th>类型</th></tr></thead>
    <tbody>
    @foreach($diff as $d)
      <tr>
        <td class="mono">{{ $d['key'] }}</td>
        <td class="mono dim">{{ $d['old'] === null ? '（无）' : $d['old'] }}</td>
        <td class="mono">{{ $d['new'] === null ? '（已删除）' : $d['new'] }}</td>
        <td>
          @if($d['kind'] === 'added')<span class="tag ok">新增</span>
          @elseif($d['kind'] === 'removed')<span class="tag bad">移除</span>
          @else<span class="tag warn">改值</span>@endif
        </td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
@endif

<div class="panel">
  <h2>当前值（{{ count($current) }} 项）</h2>
  @if(count($current) === 0)
    <div class="empty">没有可解析的键值（可能是 HMI 回的格式与预期不同，原文见下表）</div>
  @else
  <table>
    <thead><tr><th style="width:280px">键</th><th>值</th></tr></thead>
    <tbody>
    @foreach($current as $k => $v)
      <tr><td class="mono">{{ $k }}</td><td class="mono">{{ $v }}</td></tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<script>
(function () {
  var btn = document.getElementById('pull');
  var out = document.getElementById('pull-out');
  var token = document.querySelector('meta[name="csrf-token"]').content;

  btn.addEventListener('click', async function () {
    btn.disabled = true;
    out.style.display = 'block';
    out.textContent = '正在连 HMI 拉 {{ $key }} …';
    try {
      var r = await fetch(location.pathname + '/../snapshot', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json'},
        body: JSON.stringify({key: '{{ $key }}'})
      });
      var d = await r.json();
      if (d.ok) {
        out.textContent = d.saved
          ? '已保存新版本（' + d.lines + ' 项）。刷新后可见。'
          : '与上一版一致（' + d.lines + ' 项），没有写新版本。';
        if (d.saved) setTimeout(function () { location.reload(); }, 900);
      } else {
        out.textContent = '没拉成功：' + (d.error || '未知原因') + (d.reply ? '｜原文：' + d.reply : '');
      }
    } catch (e) {
      out.textContent = '请求失败：' + e;
    } finally {
      btn.disabled = false;
    }
  });
})();
</script>
@endsection
