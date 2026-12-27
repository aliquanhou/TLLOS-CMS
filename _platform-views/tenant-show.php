<section class="wrap">
  <p><a href="/console">← 返回我的站点</a></p>

  <div class="head-row">
    <div>
      <h2><?= e($tenant['name']) ?></h2>
      <p class="mono muted"><?= e($domain['host'] ?? ($tenant['slug'] . '.' . \Tllos\App::cfg('saas.base_domain'))) ?></p>
    </div>
    <div>
      <?= status_badge($tenant['status']) ?>
      <?php if (($tenant['origin'] ?? 'provisioned') === 'adopted'): ?>
        <span class="badge muted">接管站点</span>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($tenant['status'] === 'provisioning'): ?>
    <div class="card notice" id="progress">
      <strong>正在安装…</strong>
      <p class="muted">建库、装后台、配证书，通常 1 分钟内完成。这个页面会自动刷新。</p>
    </div>
  <?php elseif ($tenant['status'] === 'failed'): ?>
    <div class="card notice bad">
      <strong>开通失败</strong>
      <pre class="errbox"><?= e($tenant['last_error'] ?: '未知错误') ?></pre>
      <p class="muted">可以把这个信息发给平台管理员排查。</p>
    </div>
  <?php endif; ?>

  <?php if ($tenant['status'] === 'active' && !empty($tenant['last_error'])): ?>
    <div class="card notice bad">
      <strong>站点已可用，但 HTTPS 还没配好</strong>
      <p class="muted">站点现在是 HTTP 访问状态。把这个信息发给平台管理员补签证书：</p>
      <pre class="errbox"><?= e($tenant['last_error']) ?></pre>
    </div>
  <?php endif; ?>

  <?php if ($tenant['status'] === 'active'): ?>
  <div class="grid2">
    <div class="card">
      <h3>站点地址</h3>
      <p><a href="https://<?= e($domain['host'] ?? '') ?>" target="_blank" rel="noopener">https://<?= e($domain['host'] ?? '') ?></a></p>
      <h3>后台地址</h3>
      <p><a href="https://<?= e($domain['host'] ?? '') ?>/admin" target="_blank" rel="noopener">https://<?= e($domain['host'] ?? '') ?>/admin</a></p>
    </div>

    <div class="card">
      <h3>后台账号</h3>
      <?php if ($adminPassword !== ''): ?>
        <p>账号 <code><?= e($tenant['admin_email'] ?: 'admin') ?></code></p>
        <p>密码
          <code id="pwd" data-visible="0" data-pwd="<?= e($adminPassword) ?>">••••••••</code>
          <button class="link" type="button" onclick="togglePwd()">显示</button>
        </p>
        <p class="muted small">平台只做登记，不会去改站点里真实的登录密码。</p>
      <?php else: ?>
        <p class="muted">还没登记。把该站后台的账号密码填进来，以后在这里随时能查到。</p>
      <?php endif; ?>
      <form method="post" action="/console/tenant/<?= (int) $tenant['id'] ?>/credentials" style="margin-top:10px">
        <?= \Tllos\App::csrfField() ?>
        <input type="text" name="admin_email" placeholder="后台账号（留空不改）" style="max-width:190px">
        <input type="password" name="admin_password" placeholder="后台密码（留空不改）" style="max-width:190px">
        <button class="btn ghost" type="submit">登记</button>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <div class="card">
    <h3>操作</h3>
    <?php if (($tenant['origin'] ?? 'provisioned') === 'adopted'): ?>
      <p class="muted small">
        这是接管进来的既有站点。暂停只放一个标记文件、由 nginx 直接返回 503，不改动任何代码与数据，随时可恢复；
        删除会先整库备份再清空站点目录。
      </p>
    <?php endif; ?>

    <div class="actions">
      <?php if ($tenant['status'] === 'active'): ?>
        <form method="post" action="/console/tenant/<?= (int) $tenant['id'] ?>/suspend" class="inline"
              onsubmit="return confirm('暂停后站点会显示 503，数据与代码不动。确定？')">
          <?= \Tllos\App::csrfField() ?>
          <button class="btn ghost">暂停站点</button>
        </form>
      <?php elseif ($tenant['status'] === 'suspended'): ?>
        <form method="post" action="/console/tenant/<?= (int) $tenant['id'] ?>/resume" class="inline">
          <?= \Tllos\App::csrfField() ?>
          <button class="btn">恢复站点</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if (in_array($tenant['status'], ['active', 'suspended', 'failed'], true)): ?>
      <hr style="border:0;border-top:1px solid rgba(0,0,0,.08);margin:18px 0">
      <form method="post" action="/console/tenant/<?= (int) $tenant['id'] ?>/delete"
            onsubmit="return confirm('删除会先备份数据库再清空站点目录，之后不可恢复。确定删除？')">
        <?= \Tllos\App::csrfField() ?>
        <label style="display:block;margin-bottom:8px">要删除这个站点，请输入标识
          <code><?= e($tenant['slug']) ?></code> 确认
        </label>
        <input type="text" name="confirm_slug" placeholder="<?= e($tenant['slug']) ?>" autocomplete="off"
               style="max-width:220px">
        <button class="btn danger" type="submit">删除站点</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <h3>运维</h3>
    <div class="actions">
      <form method="post" action="/console/tenant/<?= (int) $tenant['id'] ?>/backup" class="inline">
        <?= \Tllos\App::csrfField() ?>
        <button class="btn ghost">立即备份</button>
      </form>
      <button class="btn ghost" type="button" onclick="checkHealth()">健康检查</button>
    </div>
    <p class="muted small" id="opsResult">
      <?php if (!empty($tenant['last_backup_at'])): ?>
        上次备份 <?= e($tenant['last_backup_at']) ?>（<?= human_size((int) $tenant['last_backup_bytes']) ?>）
        · <code><?= e($tenant['last_backup_path']) ?></code>
      <?php else: ?>
        还没有备份记录。备份包含数据库 dump、storage 上传文件与入口三件套，只写备份区，不动站点。
      <?php endif; ?>
    </p>
  </div>

  <div class="card meta">
    <div><span class="muted">标识</span><code><?= e($tenant['slug']) ?></code></div>
    <div><span class="muted">数据库</span><code><?= e($tenant['db_name']) ?></code></div>
    <div><span class="muted">站点根</span><code><?= e($tenant['runtime_path'] ?: '—') ?></code></div>
    <div><span class="muted">来源</span><span><?= ($tenant['origin'] ?? 'provisioned') === 'adopted' ? '接管既有站点' : '平台开通' ?></span></div>
    <div><span class="muted">占用空间</span><span><?= human_size((int) $tenant['storage_used_bytes']) ?></span></div>
    <div><span class="muted">创建时间</span><span><?= e($tenant['created_at']) ?></span></div>
    <div><span class="muted">开通完成</span><span><?= e($tenant['provisioned_at'] ?: '—') ?></span></div>
  </div>
</section>

<script>
async function checkHealth() {
  const el = document.getElementById('opsResult');
  el.textContent = '检查中…';
  try {
    const r = await fetch('/console/tenant/<?= (int) $tenant['id'] ?>/health', {headers: {'Accept': 'application/json'}});
    const d = await r.json();
    if (d.error) { el.textContent = '检查失败：' + d.error; return; }
    el.textContent = (d.ok ? '✓ 正常' : '✗ 异常') + ' · HTTP ' + d.code + ' · ' + d.ms + ' ms · '
      + (d.title || '(无标题)') + ' · ' + d.host;
  } catch (e) {
    el.textContent = '检查失败：' + e.message;
  }
}

function togglePwd() {
  const el = document.getElementById('pwd');
  if (!el) return;
  const shown = el.dataset.visible === '1';
  el.textContent = shown ? '••••••••' : el.dataset.pwd;
  el.dataset.visible = shown ? '0' : '1';
}

<?php if ($tenant['status'] === 'provisioning'): ?>
(function poll() {
  setTimeout(async () => {
    try {
      const r = await fetch('/console/tenant/<?= (int) $tenant['id'] ?>/status', {headers: {'Accept': 'application/json'}});
      const d = await r.json();
      if (d.status && d.status !== 'provisioning') {
        location.reload();
        return;
      }
    } catch (e) {}
    poll();
  }, 3000);
})();
<?php endif; ?>
</script>
