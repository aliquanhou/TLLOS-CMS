<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · TLL 值守台</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0f1419;color:#e8ecf1;font:14px/1.6 -apple-system,"Segoe UI","Microsoft YaHei",sans-serif}
.box{width:340px;background:#fff;color:#101418;border-radius:10px;padding:26px 24px;box-shadow:0 20px 60px rgba(0,0,0,.35)}
h1{margin:0 0 4px;font-size:18px}
p.sub{margin:0 0 18px;color:#5b6673;font-size:13px}
label{display:block;font-size:12px;color:#5b6673;margin:12px 0 4px}
input{width:100%;box-sizing:border-box;font:inherit;padding:9px 11px;border:1px solid #e2e6eb;border-radius:7px}
button{width:100%;margin-top:18px;font:inherit;padding:10px;border:0;border-radius:7px;background:#0b5fff;color:#fff;cursor:pointer}
.err{color:#b42318;font-size:13px;margin-top:10px}
</style>
</head>
<body>
<form class="box" method="post" action="/hmi/login">
  @csrf
  <input type="hidden" name="next" value="{{ $next }}">
  <h1>TLL 值守台</h1>
  <p class="sub">用后台管理员账号登录</p>
  @error('username')<div class="err">{{ $message }}</div>@enderror
  <label>账号</label>
  <input name="username" value="{{ old('username') }}" autocomplete="username" autofocus>
  <label>密码</label>
  <input type="password" name="password" autocomplete="current-password">
  <button type="submit">登录</button>
</form>
</body>
</html>
