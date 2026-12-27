<section class="wrap">
  <div class="head-row">
    <div>
      <h2>我的站点</h2>
      <p class="muted">每个站点是独立的一套系统，互不干扰。</p>
    </div>
    <a class="btn" href="/console/new">＋ 开通新站点</a>
  </div>

  <?php if (!$tenants): ?>
    <div class="card empty">
      <p>还没有站点。</p>
      <a class="btn" href="/console/new">开通第一个</a>
    </div>
  <?php else: ?>
  <table class="table">
    <thead>
      <tr><th>站点</th><th>域名</th><th>状态</th><th>占用</th><th>创建</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach ($tenants as $t): ?>
      <tr>
        <td><strong><?= e($t['name']) ?></strong><br><span class="mono muted"><?= e($t['slug']) ?></span></td>
        <td class="mono"><?= e($t['primary_host'] ?? '—') ?></td>
        <td><?= status_badge($t['status']) ?></td>
        <td class="muted"><?= human_size((int) $t['storage_used_bytes']) ?></td>
        <td class="muted"><?= ago($t['created_at']) ?></td>
        <td class="right">
          <?php if (!empty($t['primary_host'])): ?>
            <a href="https://<?= e($t['primary_host']) ?>" target="_blank" rel="noopener" class="muted" style="margin-right:14px">访问 ↗</a>
          <?php endif; ?>
          <a href="/console/tenant/<?= (int) $t['id'] ?>">管理 →</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
