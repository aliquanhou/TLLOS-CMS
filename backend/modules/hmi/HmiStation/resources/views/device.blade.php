@extends('hmi::layout')
@section('title', $device->machine . ' · 值守台')
@php($canOperate = \App\Modules\HmiStation\Http\Middleware\HmiAuth::canOperate(session('hmi_admin') ?? []))
@section('body')

<div class="cards">
  <div class="card"><div class="k">机器号</div><div class="v mono" style="font-size:18px">{{ $device->machine }}</div></div>
  <div class="card"><div class="k">状态</div><div class="v" style="font-size:18px">@if($online)<span class="tag ok">在线</span>@else<span class="tag bad">离线</span>@endif</div></div>
  <div class="card"><div class="k">机台状态字</div><div class="v" style="font-size:18px">{{ $device->state ?: '—' }}</div></div>
  <div class="card"><div class="k">转速</div><div class="v">{{ $device->rpm ?? '—' }}</div></div>
  <div class="card"><div class="k">计圈</div><div class="v">{{ $device->rev ?? '—' }}</div></div>
  <div class="card"><div class="k">最后心跳</div><div class="v" style="font-size:15px">{{ $age !== null ? $age . ' 秒前' : '从未' }}</div></div>
</div>

<p style="margin:-6px 0 16px"><a href="/hmi/setup/{{ $device->id }}">通信配置与双向自检 →</a> <span class="dim" style="font-size:12px">（换机台、换网络、客户自己装机时从这里走）</span></p>

<div class="panel">
  <h2>实时处置（连 HMI 的 8899，原文照回）</h2>
  <div style="padding:14px">
    @if(!$device->rc_host || !$device->rc_port)
      <div class="notice">这台机器还没配远程地址。排查前先在下面「远程通道设置」填 HMI 的内网地址、端口和令牌。</div>
    @elseif(!$hasToken)
      <div class="notice">远程令牌还没填，8899 连不上。先填令牌再回来点按钮。</div>
    @endif

    @if(!$canOperate)
      <div class="notice">你的账号只有查看权限，处置按钮不可用（点了也只会留下一条"权限不足"审计）。需要处置请联系有 operate 权限的人。</div>
    @endif

    <div style="margin-bottom:6px;color:var(--dim);font-size:12px">只读查询（最后一条是对账用，不属于 10 个处置按钮）</div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px">
      @foreach(\App\Modules\HmiStation\Support\RcCommands::readOnly() as $verb => $c)
        <button type="button" class="rc" data-verb="{{ $verb }}" title="{{ $c['hint'] }}">{{ $c['label'] }}</button>
      @endforeach
    </div>

    <div style="margin-bottom:6px;color:var(--dim);font-size:12px">会动机器的操作（点了要确认）</div>
    <div style="display:flex;flex-wrap:wrap;gap:8px">
      @foreach(\App\Modules\HmiStation\Support\RcCommands::writable() as $verb => $c)
        <button type="button" class="rc danger" data-verb="{{ $verb }}"
          data-confirm="{{ \App\Modules\HmiStation\Support\RcCommands::confirmText($verb, $device->machine, $device->rc_host) }}"
          title="{{ $canOperate ? $c['hint'] : '无 operate 权限' }}"
          @if(!$canOperate) disabled style="opacity:.45;cursor:not-allowed" @endif>{{ $c['label'] }}</button>
      @endforeach
    </div>

    <div id="rc-out" style="margin-top:14px;display:none">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;flex-wrap:wrap">
        <strong id="rc-title" class="mono"></strong>
        <span id="rc-meta" class="dim" style="font-size:12px"></span>
      </div>
      <pre id="rc-body" class="mono" style="margin:0;background:#0f1419;color:#e8ecf1;padding:12px;border-radius:8px;white-space:pre-wrap;word-break:break-all;min-height:48px"></pre>
    </div>
  </div>
</div>

<div class="panel">
  <h2>设置快照（通道 C）</h2>
  <div style="padding:14px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
    <a href="/hmi/device/{{ $device->id }}/snapshots?key=cd83" style="font-weight:600">打开快照与差异 →</a>
    <span class="dim">怀疑参数被人动过时，在这里拉一次，和历史版本比差异。</span>
  </div>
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
  <h2>操作记录（最近 20 条）<a href="/hmi/actions?machine={{ urlencode($device->machine) }}" style="float:right;font-size:12px;font-weight:400">全部 →</a></h2>
  @if($actions->isEmpty())<div class="empty">还没有远程操作</div>@else
  <table>
    <thead><tr><th>时间</th><th>操作人</th><th>命令</th><th>结果</th><th>耗时</th></tr></thead>
    <tbody>
    @foreach($actions as $a)
      <tr>
        <td class="mono dim">{{ \Illuminate\Support\Carbon::parse($a->started_at)->format('m-d H:i:s') }}</td>
        <td>{{ $a->actor }}</td>
        <td class="mono">{{ $a->cmd }}</td>
        <td>{!! $a->ok ? '<span class="tag ok">成功</span>' : '<span class="tag bad">失败</span>' !!} <span class="dim mono">{{ \Illuminate\Support\Str::limit($a->result, 70) }}</span></td>
        <td class="dim">{{ $a->ms }} ms</td>
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>

<script>
(function () {
  var token = document.querySelector('meta[name="csrf-token"]').content;
  var out = document.getElementById('rc-out');
  var title = document.getElementById('rc-title');
  var meta = document.getElementById('rc-meta');
  var body = document.getElementById('rc-body');
  var devicePath = location.pathname.replace(/\/$/, '');

  function show(cmd, data) {
    out.style.display = 'block';
    title.textContent = cmd;
    var bits = [];
    if (data.ms !== undefined) bits.push(data.ms + ' ms');
    if (data.stage) bits.push('stage=' + data.stage);
    bits.push(data.ok ? 'OK' : '未成功');
    if (data.note) bits.push(data.note);
    meta.textContent = bits.join(' · ');
    body.textContent = (data.reply && data.reply.length ? data.reply : '(无返回)') + (data.error ? '\n[' + data.error + ']' : '');
    body.style.borderLeft = data.ok ? '3px solid #0a7d4f' : '3px solid #b42318';
  }

  document.querySelectorAll('button.rc').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      var verb = btn.dataset.verb;
      if (btn.dataset.confirm && !confirm(btn.dataset.confirm)) return;
      var label = btn.textContent.trim();
      btn.disabled = true;
      title.textContent = verb;
      meta.textContent = '发送中…';
      body.textContent = '';
      out.style.display = 'block';
      try {
        var r = await fetch(devicePath + '/exec', {
          method: 'POST',
          headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json'},
          body: JSON.stringify({verb: verb})
        });
        var d = await r.json();
        show(label, d);
      } catch (e) {
        show(label, {ok: false, reply: '', error: String(e)});
      } finally {
        btn.disabled = false;
      }
    });
  });
})();
</script>
@endsection
