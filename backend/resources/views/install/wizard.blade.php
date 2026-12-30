<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>TLLOS 安装向导</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            background: #f4f6f8; color: #16202b;
            font: 15px/1.7 -apple-system, "Segoe UI", "Microsoft YaHei", sans-serif;
        }
        .card { width: 100%; max-width: 560px; margin: 40px 20px; background: #fff; border-radius: 14px;
                box-shadow: 0 12px 40px rgba(20, 30, 50, .08); padding: 32px 34px 30px; }
        h1 { margin: 0 0 6px; font-size: 22px; }
        .sub { color: #667085; margin: 0 0 22px; font-size: 14px; }
        label { display: block; margin: 14px 0 6px; font-size: 13px; color: #475467; }
        input { width: 100%; padding: 10px 12px; border: 1px solid #d0d7de; border-radius: 8px; font-size: 14px; }
        input:focus { outline: 2px solid rgba(31, 111, 235, .25); border-color: #1f6feb; }
        .row { display: flex; gap: 12px; }
        .row > div { flex: 1; }
        .btn { margin-top: 24px; width: 100%; padding: 12px; border: 0; border-radius: 8px;
               background: #1f6feb; color: #fff; font-size: 15px; cursor: pointer; }
        .btn:hover { background: #1a5fd0; }
        .err { background: #fdecea; color: #b3261e; padding: 10px 12px; border-radius: 8px; margin-bottom: 6px; font-size: 14px; }
        .ok { background: #e7f6ec; color: #1a7f37; padding: 12px 14px; border-radius: 8px; font-size: 14px; }
        .hint { color: #8a94a6; font-size: 12.5px; margin-top: 10px; }
        .steps { margin: 16px 0 0; padding-left: 20px; color: #475467; font-size: 13.5px; }
        h2 { font-size: 16px; margin: 22px 0 8px; }
    </style>
</head>
<body>
<div class="card">
    @if($done)
        <h1>安装完成</h1>
        <p class="sub">{{ $message ?? '' }}</p>
        <div class="ok">
            管理员账号：<b>{{ $adminUser ?? '' }}</b><br>
            后台地址：<a href="/admin/">/admin/</a>
        </div>
        <ol class="steps">
            <li>确认 <code>storage/app/install.lock</code> 已生成（防止重装）。</li>
            <li>把 <code>TLLOS_ALLOW_INSTALL</code> 从 .env 删掉或改成 0。</li>
            <li>检查 storage 与 bootstrap/cache 权限属于运行 PHP 的用户。</li>
        </ol>
    @else
        <h1>TLLOS 安装向导</h1>
        <p class="sub">填写数据库与管理员信息。数据库需要先建好（字符集 utf8mb4）。</p>

        @if(!empty($error))
            <div class="err">{{ $error }}</div>
        @endif

        <form method="post" action="/install">
            @csrf

            <h2>数据库</h2>
            <div class="row">
                <div>
                    <label>主机</label>
                    <input name="db_host" value="{{ old('db_host', '127.0.0.1') }}">
                </div>
                <div>
                    <label>端口</label>
                    <input name="db_port" value="{{ old('db_port', '3306') }}">
                </div>
            </div>
            <label>数据库名</label>
            <input name="db_database" value="{{ old('db_database') }}" placeholder="例如 tllos_cms">
            <label>用户名</label>
            <input name="db_username" value="{{ old('db_username') }}">
            <label>密码</label>
            <input name="db_password" type="password" value="">

            <h2>站点</h2>
            <label>站点名称</label>
            <input name="site_name" value="{{ old('site_name', 'TLLOS') }}">
            <label>站点地址（含协议，用于生成链接）</label>
            <input name="app_url" value="{{ old('app_url', request()->getSchemeAndHttpHost()) }}">

            <h2>管理员</h2>
            <label>登录账号</label>
            <input name="admin_user" value="{{ old('admin_user', 'admin') }}">
            <label>登录密码（至少 6 位）</label>
            <input name="admin_pass" type="password" value="">

            <button class="btn" type="submit">开始安装</button>
        </form>

        <p class="hint">
            安装会：写入 .env → 执行数据库迁移 → 创建管理员 → 生成 install.lock。
            完成后本页面自动失效。
        </p>
    @endif
</div>
</body>
</html>
