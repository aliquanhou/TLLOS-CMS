<?php
$u = \Tllos\App::user();
$flashes = \Tllos\App::takeFlash();
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title ?? 'TLLOS 建站平台') ?></title>
<link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<header class="top">
  <div class="wrap">
    <a class="brand" href="/">
      <span class="mark">T</span> TLLOS<span class="thin">建站平台</span>
    </a>
    <nav>
      <?php
      $__uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
      $__sep = str_contains($__uri, '?') ? '&' : '?';
      $__cur = \Tllos\I18n::locale();
      ?>
      <a class="lang<?= $__cur === 'zh' ? ' on' : '' ?>" href="<?= e($__uri . $__sep . 'lang=zh') ?>">中文</a>
      <a class="lang<?= $__cur === 'en' ? ' on' : '' ?>" href="<?= e($__uri . $__sep . 'lang=en') ?>">EN</a>
      <?php if ($u): ?>
        <a href="/console">我的站点</a>
        <span class="who"><?= e($u['name']) ?></span>
        <form method="post" action="/logout" class="inline">
          <?= \Tllos\App::csrfField() ?>
          <button class="link">退出</button>
        </form>
      <?php else: ?>
        <a href="/login">登录</a>
        <a class="btn small" href="/register">免费开站</a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<?php if ($flashes): ?>
<div class="wrap flashes">
  <?php foreach ($flashes as $f): ?>
    <div class="flash <?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<main>
<?= $content ?>
</main>

<footer class="foot">
  <div class="wrap">
    <span>TLLOS · <a href="https://tllos.com">tllos.com</a></span>
    <span>站点由 TLLOS CMS 驱动</span>
  </div>
</footer>
</body>
</html>
