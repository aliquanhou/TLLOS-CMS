@extends('hmi::layout')
@section('title', $device->machine . ' · 通信配置')
@php($canOperate = \App\Modules\HmiStation\Http\Middleware\HmiAuth::canOperate(session('hmi_admin') ?? []))
@section('body')

<div class="panel" style="margin-bottom:16px">
  <div style="padding:14px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
    <div>
      <div class="dim" style="font-size:12px">机器号</div>
      <div class="mono" style="font-size:18px;font-weight:700">{{ $device->machine }}</div>
    </div>
    <div style="margin-left:auto;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <span class="tag {{ $verdict['class'] }}">{{ $verdict['title'] }}</span>
      <a href="/hmi/device/{{ $device->id }}">进单机详情 →</a>
      <a href="/hmi/devices">← 设备管理</a>
    </div>
  </div>
  <div style="padding:0 14px 14px;color:var(--dim);font-size:13px">{{ $verdict['hint'] }}</div>
</div>

@if(session('errors') && session('errors')->any())
  <div class="notice" style="border-color:#f2c9c4;background:#fdf2f1">
    @foreach(session('errors')->all() as $e)<div class="err" style="margin:0">{{ $e }}</div>@endforeach
  </div>
@endif

@if($newKey !== '')
<div class="notice">
  <strong>新的上报 key（只显示这一次，关掉这页就查不到了）：</strong>
  <div style="display:flex;gap:8px;align-items:center;margin:8px 0">
    <code class="mono" id="newkey" style="font-size:15px">{{ $newKey }}</code>
    <button type="button" onclick="copyEl('newkey', this)">复制</button>
  </div>
  已经替你填进下面第一步的命令里，照着敲到 HMI 上就行。
</div>
@endif

@if($newToken !== '')
<div class="notice">
  <strong>新的远程令牌（只显示这一次）：</strong>
  <div style="display:flex;gap:8px;align-items:center;margin:8px 0">
    <code class="mono" id="newtok" style="font-size:15px">{{ $newToken }}</code>
    <button type="button" onclick="copyEl('newtok', this)">复制</button>
  </div>
  站点已经存好（加密），你只需要在 HMI 上执行第二步里的 <code class="mono">CMD rc.tok 1 …</code>。
</div>
@endif

{{-- 第一步：站点侧给机器的东西 --}}
<div class="panel">
  <h2>第一步 · 站点这一侧（报给机器填什么）</h2>
  <div style="padding:14px">
    <table style="margin-bottom:12px">
      <tr><th style="width:150px">上报地址</th><td class="mono">{{ $pushUrl }}</td></tr>
      <tr><th>机器号</th><td class="mono">{{ $device->machine }}</td></tr>
      <tr><th>上报 key</th><td class="mono">{{ $device->key_hint ?: '—' }} <span class="dim">（库里只有指纹，明文只在生成时出现一次）</span></td></tr>
      <tr><th>最近成功上报</th><td>
        @if($lastAt)
          <span class="mono">{{ $lastAt }}</span>
          <span class="dim">（{{ \App\Modules\HmiStation\Support\CommCheck::humanAgo((int) $age) }}前）</span>
        @else
          <span class="dim">还没收到过</span>
        @endif
      </td></tr>
      <tr><th>A 通道判定</th><td><span class="tag {{ $a['class'] }}">{{ $a['label'] }}</span> <span class="dim">{{ $a['detail'] }}</span></td></tr>
    </table>

    @if($canOperate)
    <form method="post" action="/hmi/setup/{{ $device->id }}/key" class="inline"
          onsubmit="return confirm('重置后旧 key 立即失效，机器那边必须重新 push.key。继续？')">
      @csrf<button class="danger">生成新的上报 key</button>
      <span class="dim" style="font-size:12px;margin-left:8px">生成后明文只出现一次，请当场敲进 HMI</span>
    </form>
    @else
      <div class="notice" style="margin:0">你的账号只有查看权限，不能重置 key。</div>
    @endif

    @foreach($commands as $step)
      @if($step['key'] === 'a')
        <div style="margin-top:16px">
          <div style="font-weight:600;margin-bottom:4px">{{ $step['title'] }}</div>
          <div class="dim" style="font-size:12.5px;margin-bottom:8px">{{ $step['note'] }}</div>
          @foreach($step['lines'] as $ln)
            <div style="display:flex;gap:10px;align-items:center;margin-bottom:6px">
              <span class="dim" style="width:92px;flex:none;font-size:12px">{{ $ln['label'] }}</span>
              <code class="mono" id="cmd-a-{{ $loop->index }}" style="flex:1;background:#0f1419;color:#e8ecf1;padding:6px 10px;border-radius:6px;word-break:break-all">{{ $ln['text'] }}</code>
              <button type="button" style="flex:none" onclick="copyEl('cmd-a-{{ $loop->index }}', this)">复制</button>
            </div>
          @endforeach
        </div>
      @endif
    @endforeach
  </div>
</div>

{{-- 第二步：机器侧给站点的东西 --}}
<div class="panel">
  <h2>第二步 · 机器这一侧（站点连过去要用的）</h2>
  <div style="padding:14px">
    <div class="dim" style="font-size:12.5px;margin-bottom:10px">
      填 HMI 的地址和 8899 端口。令牌两边必须一致：可以让站点生成一个（只显示一次），也可以把 HMI 上已有的值贴进来。
    </div>

    <form method="post" action="/hmi/setup/{{ $device->id }}">
      @csrf
      <div class="grid2">
        <div><label>HMI 地址（内网 IP 或可路由域名）</label><input name="rc_host" value="{{ old('rc_host', $device->rc_host) }}" placeholder="如 10.0.0.21"></div>
        <div><label>端口</label><input name="rc_port" value="{{ old('rc_port', $device->rc_port ?: 8899) }}" placeholder="8899"></div>
        <div><label>允许来源 IP（留空不限）</label><input name="rc_allow_ip" value="{{ old('rc_allow_ip', $device->rc_allow_ip) }}" placeholder="如 1.117.221.61"></div>
        <div><label>远程令牌（留空不改）</label><input name="rc_token" placeholder="{{ $hasToken ? '已设置，留空保持不变' : '粘贴 HMI 侧 rc.tok 的值' }}"></div>
      </div>
      <div style="margin-top:10px;display:flex;gap:14px;align-items:center;flex-wrap:wrap">
        <label style="display:flex;gap:6px;align-items:center;color:var(--ink);font-size:13px;margin:0">
          <input type="checkbox" name="gen_token" value="1" style="width:auto"> 站点代生成令牌（推荐）
        </label>
        <button class="primary" type="submit" @if(!$canOperate) disabled style="opacity:.5" @endif>保存通信配置</button>
        <span class="dim" style="font-size:12px">当前令牌：{!! $hasToken ? '<span class="tag ok">已设置</span>' : '<span class="tag bad">未设置</span>' !!}</span>
      </div>
    </form>

    @foreach($commands as $step)
      @if($step['key'] === 'b')
        <div style="margin-top:18px">
          <div style="font-weight:600;margin-bottom:4px">{{ $step['title'] }}</div>
          <div class="dim" style="font-size:12.5px;margin-bottom:8px">{{ $step['note'] }}</div>
          @foreach($step['lines'] as $ln)
            <div style="display:flex;gap:10px;align-items:center;margin-bottom:6px">
              <span class="dim" style="width:92px;flex:none;font-size:12px">{{ $ln['label'] }}</span>
              <code class="mono" id="cmd-b-{{ $loop->index }}" style="flex:1;background:#0f1419;color:#e8ecf1;padding:6px 10px;border-radius:6px;word-break:break-all">{{ $ln['text'] }}</code>
              <button type="button" style="flex:none" onclick="copyEl('cmd-b-{{ $loop->index }}', this)">复制</button>
            </div>
          @endforeach
        </div>
      @endif
    @endforeach
  </div>
</div>

{{-- 第三步：双向自检 --}}
<div class="panel">
  <h2>第三步 · 双向自检（两条都通就是通信成功）</h2>
  <div style="padding:14px">
    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
      <button class="primary" type="button" id="probe-btn">开始自检</button>
      <span class="dim" style="font-size:12px">会真连一次 HMI 的 8899 读一条只读查询，并落一条操作审计。</span>
    </div>

    <div id="probe-out" style="display:none">
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:10px">
        <span id="v-badge" class="tag"></span>
        <span id="v-hint" class="dim" style="font-size:13px"></span>
      </div>
      <div class="grid2">
        <div class="card">
          <div class="k">A 上报（机器 → 站点）</div>
          <div style="margin:6px 0"><span id="a-badge" class="tag"></span></div>
          <div id="a-detail" class="dim" style="font-size:12.5px"></div>
        </div>
        <div class="card">
          <div class="k">B 处置（站点 → 机器 8899）</div>
          <div style="margin:6px 0"><span id="b-badge" class="tag"></span> <span id="b-ms" class="dim" style="font-size:12px"></span></div>
          <div id="b-detail" class="dim" style="font-size:12.5px"></div>
        </div>
      </div>
      <pre id="b-reply" class="mono" style="margin:12px 0 0;background:#0f1419;color:#e8ecf1;padding:12px;border-radius:8px;white-space:pre-wrap;word-break:break-all;display:none"></pre>
    </div>
  </div>
</div>

<p class="dim" style="font-size:12px">
  口径：A 通道 150 秒内收到过成功上报算通；B 通道以 HMI 回的原文为准，原文不是 OK 就是没通。
  key 与令牌在库里分别是 HMAC 与密文，页面永远拿不回明文，丢了只能重新生成。
</p>

<script>
function copyEl(id, btn) {
  var el = document.getElementById(id);
  if (!el) return;
  var text = el.textContent.trim();
  var done = function () { var t = btn.textContent; btn.textContent = '已复制'; setTimeout(function () { btn.textContent = t; }, 1200); };
  if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, function () {}); }
  else {
    var r = document.createRange(); r.selectNodeContents(el);
    var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
    try { document.execCommand('copy'); done(); } catch (e) {}
    s.removeAllRanges();
  }
}

(function () {
  var btn = document.getElementById('probe-btn');
  var out = document.getElementById('probe-out');
  if (!btn) return;
  var token = document.querySelector('meta[name="csrf-token"]').content;

  function paint(d) {
    out.style.display = 'block';
    var v = d.verdict || {};
    document.getElementById('v-badge').textContent = v.title || '';
    document.getElementById('v-badge').className = 'tag ' + (v.class || '');
    document.getElementById('v-hint').textContent = v.hint || '';

    var a = d.a || {}, b = d.b || {};
    document.getElementById('a-badge').textContent = a.label || '';
    document.getElementById('a-badge').className = 'tag ' + (a.class || '');
    document.getElementById('a-detail').textContent = a.detail || '';

    document.getElementById('b-badge').textContent = b.label || '';
    document.getElementById('b-badge').className = 'tag ' + (b.class || '');
    document.getElementById('b-detail').textContent = b.detail || '';
    document.getElementById('b-ms').textContent = b.ms ? (b.ms + ' ms') : '';

    var pre = document.getElementById('b-reply');
    if (b.reply) { pre.style.display = 'block'; pre.textContent = b.reply; }
    else { pre.style.display = 'none'; pre.textContent = ''; }
  }

  btn.addEventListener('click', async function () {
    btn.disabled = true;
    var label = btn.textContent;
    btn.textContent = '自检中…';
    try {
      var r = await fetch(location.pathname.replace(/\/$/, '') + '/probe', {
        method: 'POST',
        headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}
      });
      paint(await r.json());
    } catch (e) {
      paint({verdict: {title: '自检失败', hint: String(e), class: 'bad'}, a: {}, b: {}});
    } finally {
      btn.disabled = false;
      btn.textContent = label;
    }
  });
})();
</script>
@endsection
