<?php

declare(strict_types=1);

use Tllos\App;
use Tllos\Auth;
use Tllos\Db;
use Tllos\Files;
use Tllos\Provisioner;

$basePath = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($basePath) {
    $prefix = 'Tllos\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = $basePath . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require $basePath . '/src/helpers.php';

App::boot($basePath);

$path   = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---------------- JSON API v1 ----------------
if (str_starts_with($path, '/api/')) {
    \Tllos\Api::handle($path, $method);
    return;
}


// ---------------- 公开页 ----------------

if ($path === '/' && $method === 'GET') {
    App::view('home', ['plans' => Db::all('SELECT * FROM plans WHERE is_active = 1 ORDER BY sort')]);
    return;
}

if ($path === '/register') {
    if ($method === 'POST') {
        App::checkCsrf();
        [$ok, $err] = Auth::register(App::post('name'), App::post('email'), App::post('password'));
        if (!$ok) {
            App::flash('error', $err);
            App::redirect('/register');
        }
        App::redirect('/console');
    }
    App::view('register');
    return;
}

if ($path === '/login') {
    if ($method === 'POST') {
        App::checkCsrf();
        [$ok, $err] = Auth::attempt(App::post('account'), App::post('password'));
        if (!$ok) {
            App::flash('error', $err);
            App::redirect('/login');
        }
        $next = App::query('next');
        App::redirect($next !== '' && str_starts_with($next, '/') ? $next : '/console');
    }
    App::view('login', ['next' => App::query('next')]);
    return;
}

if ($path === '/logout' && $method === 'POST') {
    App::checkCsrf();
    Auth::logout();
    App::redirect('/');
}

if ($path === '/health') {
    header('Content-Type: text/plain');
    echo "ok\n";
    return;
}

// ---------------- 控制台 ----------------

if ($path === '/console' && $method === 'GET') {
    $u = App::requireLogin();
    $tenants = Db::all(
        'SELECT t.*, d.host AS primary_host FROM tenants t
         LEFT JOIN tenant_domains d ON d.tenant_id = t.id AND d.is_primary = 1
         WHERE t.owner_id = ? AND t.status <> "deleted"
         ORDER BY t.id DESC',
        [$u['id']]
    );

    // 实时校正存储占用：开通时算过一次，之后随使用增长，列表页按需刷新
    foreach ($tenants as &$t) {
        $rp = (string) ($t['runtime_path'] ?? '');
        if ($rp === '' || !is_dir($rp . '/storage')) {
            continue;
        }
        $bytes = Files::dirSize($rp . '/storage');
        if ($bytes !== (int) $t['storage_used_bytes']) {
            Db::run('UPDATE tenants SET storage_used_bytes = ? WHERE id = ?', [$bytes, $t['id']]);
            $t['storage_used_bytes'] = $bytes;
        }
    }
    unset($t);

    App::view('console', ['user' => $u, 'tenants' => $tenants]);
    return;
}

if ($path === '/console/new') {
    $u = App::requireLogin();

    if ($method === 'POST') {
        App::checkCsrf();
        $slug = strtolower(App::post('slug'));
        $name = App::post('name');

        if ($err = Provisioner::validateSlug($slug)) {
            App::flash('error', $err);
            App::redirect('/console/new');
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
            App::flash('error', '站点名称需要 2–30 个字');
            App::redirect('/console/new');
        }
        if (Db::value('SELECT id FROM tenants WHERE slug = ? AND status <> "deleted"', [$slug])) {
            App::flash('error', '「' . $slug . '」已经被占用了，换一个');
            App::redirect('/console/new');
        }

        $host = $slug . '.' . App::cfg('saas.base_domain');
        // 已删除租户的域名不算占用，否则删掉的站永远不能用同名重建
        if (Db::value(
            'SELECT d.id FROM tenant_domains d JOIN tenants t ON t.id = d.tenant_id
             WHERE d.host = ? AND t.status <> "deleted"',
            [$host]
        )) {
            App::flash('error', '域名 ' . $host . ' 已被占用');
            App::redirect('/console/new');
        }

        $plan = Db::one('SELECT * FROM plans WHERE code = ?', [App::cfg('saas.default_plan')]);

        $id = Db::insert(
            'INSERT INTO tenants (slug, name, owner_id, db_name, status, plan_id, admin_email, admin_password_enc)
             VALUES (?,?,?,?,?,?,?,?)',
            [
                $slug, $name, $u['id'],
                App::cfg('saas.db_prefix') . $slug,
                'provisioning',
                $plan['id'] ?? null,
                $u['email'],
                App::enc(Provisioner::randomPassword()),
            ]
        );
        Db::insert('INSERT INTO tenant_domains (tenant_id, host, is_primary) VALUES (?,?,1)', [$id, $host]);
        App::audit('tenant.create', (int) $id, ['slug' => $slug, 'host' => $host]);

        App::redirect('/console/tenant/' . $id);
    }

    App::view('tenant-new', ['user' => $u]);
    return;
}

// /console/tenant/{id}
if (preg_match('#^/console/tenant/(\d+)$#', $path, $m) && $method === 'GET') {
    $u = App::requireLogin();
    $t = Db::one('SELECT * FROM tenants WHERE id = ? AND owner_id = ?', [(int) $m[1], $u['id']]);
    if (!$t) {
        http_response_code(404);
        App::view('error', ['message' => '站点不存在']);
        return;
    }
    $domain = Db::one('SELECT * FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, id ASC LIMIT 1', [$t['id']]);
    $password = $t['admin_password_enc'] ? App::dec($t['admin_password_enc']) : '';
    App::view('tenant-show', ['user' => $u, 'tenant' => $t, 'domain' => $domain, 'adminPassword' => $password]);
    return;
}

// /console/tenant/{id}/status  —— 开通进度轮询
if (preg_match('#^/console/tenant/(\d+)/status$#', $path, $m) && $method === 'GET') {
    $u = App::requireLogin();
    $t = Db::one('SELECT id, status, last_error FROM tenants WHERE id = ? AND owner_id = ?', [(int) $m[1], $u['id']]);
    if (!$t) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'not found']);
        return;
    }
    header('Content-Type: application/json');
    echo json_encode(['status' => $t['status'], 'error' => $t['last_error']], JSON_UNESCAPED_UNICODE);
    return;
}

// /console/tenant/{id}/health —— 站点实时健康检查
if (preg_match('#^/console/tenant/(\d+)/health$#', $path, $m) && $method === 'GET') {
    $u = App::requireLogin();
    $t = Db::one('SELECT * FROM tenants WHERE id = ? AND owner_id = ?', [(int) $m[1], $u['id']]);
    header('Content-Type: application/json; charset=utf-8');
    if (!$t) {
        http_response_code(404);
        echo json_encode(['error' => 'not found']);
        return;
    }
    $domain = Db::one('SELECT host FROM tenant_domains WHERE tenant_id = ? AND is_primary = 1', [$t['id']]);
    $t['host'] = $domain['host'] ?? ($t['slug'] . '.' . App::cfg('saas.base_domain'));
    echo json_encode((new Provisioner($t))->health(), JSON_UNESCAPED_UNICODE);
    return;
}

// /console/tenant/{id}/credentials —— 登记该站的后台账号（接管站常用）
if (preg_match('#^/console/tenant/(\d+)/credentials$#', $path, $m) && $method === 'POST') {
    $u = App::requireLogin();
    App::checkCsrf();
    $t = Db::one('SELECT * FROM tenants WHERE id = ? AND owner_id = ?', [(int) $m[1], $u['id']]);
    if (!$t) {
        http_response_code(404);
        App::view('error', ['message' => '站点不存在']);
        return;
    }
    $email = trim((string) App::post('admin_email'));
    $pass  = (string) App::post('admin_password');

    if ($email === '' && $pass === '') {
        App::flash('error', '账号和密码至少填一项');
        App::redirect('/console/tenant/' . $t['id']);
    }

    Db::run(
        'UPDATE tenants SET admin_email = ?, admin_password_enc = ? WHERE id = ?',
        [
            $email !== '' ? $email : $t['admin_email'],
            $pass !== '' ? App::enc($pass) : $t['admin_password_enc'],
            $t['id'],
        ]
    );
    App::audit('tenant.credentials', (int) $t['id'], ['email' => $email !== '' ? $email : $t['admin_email']]);
    App::flash('ok', '后台账号已登记，详情页可以直接查看密码');
    App::redirect('/console/tenant/' . $t['id']);
}

// /console/tenant/{id}/{action}
if (preg_match('#^/console/tenant/(\d+)/(suspend|resume|delete|backup)$#', $path, $m) && $method === 'POST') {
    $u = App::requireLogin();
    App::checkCsrf();
    $t = Db::one('SELECT * FROM tenants WHERE id = ? AND owner_id = ?', [(int) $m[1], $u['id']]);
    if (!$t) {
        http_response_code(404);
        App::view('error', ['message' => '站点不存在']);
        return;
    }

    $domain = Db::one('SELECT * FROM tenant_domains WHERE tenant_id = ? AND is_primary = 1', [$t['id']]);
    $t['host'] = $domain['host'] ?? ($t['slug'] . '.' . App::cfg('saas.base_domain'));

    $p = new Provisioner($t);
    try {
        switch ($m[2]) {
            case 'suspend':
                $p->suspend();
                App::audit('tenant.suspend', (int) $t['id']);
                App::flash('ok', '已暂停，站点现在返回 503');
                break;
            case 'resume':
                $p->resume();
                App::audit('tenant.resume', (int) $t['id']);
                App::flash('ok', '已恢复');
                break;
            case 'delete':
                // 删除不可恢复，必须原样输入站点标识才能执行
                if (trim((string) App::post('confirm_slug')) !== $t['slug']) {
                    App::flash('error', '要删除请原样输入站点标识「' . $t['slug'] . '」确认');
                    App::redirect('/console/tenant/' . $t['id']);
                }
                $p->destroy();
                App::audit('tenant.delete', (int) $t['id']);
                App::flash('ok', '已删除，数据库已备份到服务器 /var/www/backups/tenants');
                App::redirect('/console');
                break;
            case 'backup':
                $r = $p->backup();
                App::audit('tenant.backup', (int) $t['id'], ['path' => $r['path'], 'bytes' => $r['bytes']]);
                App::flash('ok', '已备份到 ' . $r['path'] . '（' . human_size($r['bytes']) . '）');
                break;
        }
    } catch (\Throwable $e) {
        App::flash('error', $e->getMessage());
    }
    App::redirect('/console/tenant/' . $t['id']);
}

http_response_code(404);
App::view('error', ['message' => '页面不存在']);
