<section class="wrap narrow">
  <h2>开通新站点</h2>
  <p class="muted">填两个字段就行，系统会自动建库、装好后台、配好证书。</p>

  <form method="post" action="/console/new" class="card form" id="newForm">
    <?= \Tllos\App::csrfField() ?>

    <label>站点名称
      <input type="text" name="name" required maxlength="30" placeholder="例如：福多多针织">
      <small class="muted">显示在站点标题上的名字</small>
    </label>

    <label>站点标识
      <input type="text" name="slug" required pattern="[a-z][a-z0-9-]{2,23}" id="slug"
             placeholder="例如：fuduoduo">
      <small class="muted">只能用小写字母、数字、连字符，3–24 位。开通后不建议改。</small>
    </label>

    <div class="preview">
      你的站点地址：<strong id="hostPreview">—</strong>
    </div>

    <button class="btn block">创建站点</button>
  </form>

  <p class="muted small">创建后大约需要 1 分钟完成安装，页面会自动刷新状态。</p>
</section>

<script>
const slug = document.getElementById('slug');
const host = document.getElementById('hostPreview');
const base = <?= json_encode(\Tllos\App::cfg('saas.base_domain')) ?>;
function render() {
  const v = slug.value.trim();
  host.textContent = v ? v + '.' + base : '—';
}
slug.addEventListener('input', render);
render();
</script>
