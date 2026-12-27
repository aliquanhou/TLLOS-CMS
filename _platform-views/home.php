<section class="hero">
  <div class="wrap">
    <h1>一句话建站，<em>剩下的交给它</em></h1>
    <p class="lead">
      内容、页面、文章、商品——每一个站点都是独立的一套系统，独立数据库、独立空间、独立域名。
      开通只要一分钟，之后你自己的内容自己管。
    </p>
    <div class="cta">
      <a class="btn" href="/register">免费开一个站点</a>
      <a class="btn ghost" href="/login">已有账号，登录</a>
    </div>
  </div>
</section>

<section class="wrap points">
  <div class="point">
    <h3>独立，不是合租</h3>
    <p>每个站点一个数据库、一份存储。别人的站点出问题，不会牵连到你；你的数据也只有你自己能碰。</p>
  </div>
  <div class="point">
    <h3>一分钟开通</h3>
    <p>填个名字，系统自动建库、建目录、装好后台、签好证书。开完直接能登录写文章。</p>
  </div>
  <div class="point">
    <h3>想搬走随时搬</h3>
    <p>底层是开源的 TLLOS CMS。哪天不想用了，整站可以迁到你自己的服务器，代码一样跑。</p>
  </div>
</section>

<section class="wrap pricing">
  <h2>选一个起步</h2>
  <div class="plans">
    <?php foreach ($plans as $p): ?>
    <div class="plan">
      <div class="plan-name"><?= e($p['name']) ?></div>
      <div class="plan-price">
        <?= (float) $p['price_month'] > 0 ? '¥' . (int) $p['price_month'] : '免费' ?>
        <?php if ((float) $p['price_month'] > 0): ?><small>/月</small><?php endif; ?>
      </div>
      <ul>
        <?php foreach (json_decode($p['features'] ?? '[]', true) ?: [] as $f): ?>
          <li><?= e($f) ?></li>
        <?php endforeach; ?>
      </ul>
      <a class="btn <?= $p['code'] === 'free' ? '' : 'ghost' ?>" href="/register">开始</a>
    </div>
    <?php endforeach; ?>
  </div>
</section>
