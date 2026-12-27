<section class="wrap narrow">
  <h2>登录</h2>
  <form method="post" action="/login<?= isset($next) && $next !== '' ? '?next=' . urlencode($next) : '' ?>" class="card form">
    <?= \Tllos\App::csrfField() ?>
    <label>账号<input type="text" name="account" required autocomplete="username" placeholder="邮箱或用户名"></label>
    <label>密码<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn block">登录</button>
  </form>
  <p class="muted center">还没有账号？<a href="/register">免费注册</a></p>
</section>
