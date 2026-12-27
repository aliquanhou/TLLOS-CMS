<section class="wrap narrow">
  <h2>注册账号</h2>
  <p class="muted">注册后可开通站点。一个账号可以管多个站点。</p>
  <form method="post" action="/register" class="card form">
    <?= \Tllos\App::csrfField() ?>
    <label>称呼<input type="text" name="name" required maxlength="40" autocomplete="nickname"></label>
    <label>邮箱<input type="email" name="email" required autocomplete="email"></label>
    <label>密码<input type="password" name="password" required minlength="8" autocomplete="new-password">
      <small class="muted">至少 8 位</small></label>
    <button class="btn block">注册并继续</button>
  </form>
  <p class="muted center">已有账号？<a href="/login">直接登录</a></p>
</section>
