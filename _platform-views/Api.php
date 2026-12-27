<?php

declare(strict_types=1);

namespace Tllos;

/**
 * 平台层 JSON API v1。
 *
 * 定位：把 app.tllos.com 原本只有服务端表单的控制台能力，暴露成机器可调用的 JSON 接口。
 * 鉴权：Authorization: Bearer <token>（platform_api_tokens 表），或已登录的控制台 session。
 * 契约：GET /api/v1/meta 返回自描述端点清单，可直接据此生成 OpenAPI。
 */
class Api
{
    private const VERSION = '1.0.0';

    /** @var array{user:array,token_id:?int,scopes:string}|null */
    private static ?array $auth = null;

    private const TENANT_FIELDS = [
        'id', 'slug', 'name', 'status', 'origin', 'plan_id', 'admin_email',
        'provisioned_at', 'created_at', 'updated_at', 'last_error',
        'storage_used_bytes', 'last_backup_at', 'last_backup_bytes',
    ];

    public static function handle(string $path, string $method): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Api-Version: ' . self::VERSION);

        if ($method === 'OPTIONS') {
            http_response_code(204);
            return;
        }

        try {
            self::route(rtrim($path, '/') ?: '/', strtoupper($method));
        } catch (\Throwable $e) {
            self::fail('服务器内部错误：' . $e->getMessage(), 'internal_error', 500);
        }
    }

    // ---------------- 路由 ----------------

    private static function route(string $path, string $method): void
    {
        // 公开
        if ($path === '/api/v1/meta' && $method === 'GET') {
            self::ok([
                'name' => 'TLLOS 平台 API',
                'version' => self::VERSION,
                'base_url' => 'https://app.tllos.com/api/v1',
                'auth' => [
                    'type' => 'bearer',
                    'header' => 'Authorization: Bearer <token>',
                    'token_create' => 'POST /api/v1/tokens 或在服务器执行 php8.2 bin/api-token.php --user=<账号> --name=<用途>',
                ],
                'endpoints' => self::endpoints(),
            ]);
            return;
        }

        if ($path === '/api/v1/health' && $method === 'GET') {
            self::handleHealth();
            return;
        }

        if ($path === '/api/v1/auth/login' && $method === 'POST') {
            self::handleLogin();
            return;
        }

        // 以下全部需要鉴权
        $auth = self::requireAuth();

        if ($path === '/api/v1/auth/me' && $method === 'GET') {
            self::ok(self::userPayload($auth['user']) + ['token_id' => $auth['token_id'], 'scopes' => $auth['scopes']]);
            return;
        }

        if ($path === '/api/v1/auth/logout' && $method === 'POST') {
            if ($auth['token_id']) {
                Db::run('DELETE FROM platform_api_tokens WHERE id = ?', [$auth['token_id']]);
            }
            self::ok(['revoked' => $auth['token_id'] !== null]);
            return;
        }

        // ---- token 管理 ----
        if ($path === '/api/v1/tokens' && $method === 'GET') {
            $rows = Db::all(
                'SELECT id, name, scopes, last_used_at, expires_at, created_at FROM platform_api_tokens WHERE user_id = ? ORDER BY id DESC',
                [$auth['user']['id']]
            );
            self::ok($rows);
            return;
        }

        if ($path === '/api/v1/tokens' && $method === 'POST') {
            $in = self::input();
            $name = trim((string) ($in['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 60) {
                self::fail('name 必填且不超过 60 字', 'invalid_arg', 422);
            }
            $days = (int) ($in['expires_days'] ?? 365);
            if ($days < 1 || $days > 3650) {
                self::fail('expires_days 需在 1–3650 之间', 'invalid_arg', 422);
            }
            $plain = 'tllos_pat_' . bin2hex(random_bytes(24));
            $id = Db::insert(
                'INSERT INTO platform_api_tokens (user_id, name, token_hash, scopes, expires_at, created_at) VALUES (?,?,?,?,?,NOW())',
                [$auth['user']['id'], $name, hash('sha256', $plain), '*', date('Y-m-d H:i:s', time() + $days * 86400)]
            );
            self::audit((int) $auth['user']['id'], 'api.token.create', null, ['id' => $id, 'name' => $name]);
            self::ok(['id' => $id, 'name' => $name, 'token' => $plain, 'expires_in_days' => $days], null, 201);
            return;
        }

        if (preg_match('#^/api/v1/tokens/(\d+)$#', $path, $m) && $method === 'DELETE') {
            $n = Db::run('DELETE FROM platform_api_tokens WHERE id = ? AND user_id = ?', [(int) $m[1], $auth['user']['id']]);
            if (!$n) {
                self::fail('令牌不存在', 'not_found', 404);
            }
            self::audit((int) $auth['user']['id'], 'api.token.revoke', null, ['id' => (int) $m[1]]);
            self::ok(['revoked' => (int) $m[1]]);
            return;
        }

        // ---- 套餐 ----
        if ($path === '/api/v1/plans' && $method === 'GET') {
            $rows = Db::all('SELECT id, code, name, price_month, max_domains, max_storage_mb, features, is_active, sort FROM plans ORDER BY sort, id');
            foreach ($rows as &$r) {
                $r['features'] = $r['features'] ? json_decode((string) $r['features'], true) : [];
            }
            unset($r);
            self::ok($rows);
            return;
        }

        if (preg_match('#^/api/v1/plans/(\d+)$#', $path, $m) && $method === 'GET') {
            $p = Db::one('SELECT * FROM plans WHERE id = ?', [(int) $m[1]]);
            if (!$p) {
                self::fail('套餐不存在', 'not_found', 404);
            }
            $p['features'] = $p['features'] ? json_decode((string) $p['features'], true) : [];
            self::ok($p);
            return;
        }

        // ---- 审计日志 ----
        if ($path === '/api/v1/audit-logs' && $method === 'GET') {
            $limit = min(200, max(1, (int) ($_GET['limit'] ?? 50)));
            $tid = (int) ($_GET['tenant_id'] ?? 0);
            $sql = 'SELECT id, tenant_id, actor_id, action, payload, ip, created_at FROM audit_logs';
            $args = [];
            if ($tid > 0) {
                $sql .= ' WHERE tenant_id = ?';
                $args[] = $tid;
            }
            $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
            self::ok(Db::all($sql, $args));
            return;
        }

        // ---- 租户 ----
        if ($path === '/api/v1/tenants' && $method === 'GET') {
            self::handleTenantList($auth);
            return;
        }

        if ($path === '/api/v1/tenants' && $method === 'POST') {
            self::handleTenantCreate($auth);
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)$#', $path, $m)) {
            $id = (int) $m[1];
            if ($method === 'GET') {
                self::ok(self::tenantPayload(self::findTenant($id, $auth)));
                return;
            }
            if ($method === 'PATCH' || $method === 'PUT') {
                self::handleTenantUpdate($auth, $id);
                return;
            }
            if ($method === 'DELETE') {
                self::handleTenantDelete($auth, $id);
                return;
            }
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/(status|health)$#', $path, $m) && $method === 'GET') {
            $t = self::findTenant((int) $m[1], $auth);
            if ($m[2] === 'status') {
                self::ok(['id' => (int) $t['id'], 'status' => $t['status'], 'error' => $t['last_error'], 'provisioned_at' => $t['provisioned_at']]);
                return;
            }
            $t['host'] = self::primaryHost((int) $t['id']) ?? ($t['slug'] . '.' . App::cfg('saas.base_domain'));
            self::ok((new Provisioner($t))->health());
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/(suspend|resume|backup|reprovision)$#', $path, $m) && $method === 'POST') {
            self::handleTenantAction($auth, (int) $m[1], $m[2]);
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/credentials$#', $path, $m) && $method === 'POST') {
            self::handleCredentials($auth, (int) $m[1]);
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/domains$#', $path, $m) && $method === 'GET') {
            self::findTenant((int) $m[1], $auth);
            self::ok(Db::all('SELECT id, host, is_primary, verified_at, ssl_issued_at, created_at FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, id', [(int) $m[1]]));
            return;
        }

        self::fail('接口不存在：' . $path, 'not_found', 404);
    }

    // ---------------- 业务处理 ----------------

    private static function handleHealth(): void
    {
        $counts = [];
        $rows = Db::all('SELECT status, COUNT(*) AS n FROM tenants WHERE status <> "deleted" GROUP BY status');
        foreach ($rows as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        $workerLog = dirname(__DIR__) . '/logs/worker.log';
        $lastWorker = is_file($workerLog) ? date('c', (int) filemtime($workerLog)) : null;
        $diskFree = @disk_free_space('/var/www/backups/tenants') ?: @disk_free_space('/');
        self::ok([
            'platform' => 'up',
            'version' => self::VERSION,
            'db' => 'up',
            'tenants' => $counts,
            'worker_last_log_at' => $lastWorker,
            'disk_free_bytes' => $diskFree === false ? null : (int) $diskFree,
            'time' => date('c'),
        ]);
    }

    private static function handleLogin(): void
    {
        self::throttle('login:' . ($_SERVER['REMOTE_ADDR'] ?? 'na'), 20, 300);
        $in = self::input();
        $account = strtolower(trim((string) ($in['account'] ?? $in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');
        if ($account === '' || $password === '') {
            self::fail('account 与 password 必填', 'invalid_arg', 422);
        }
        $u = Db::one('SELECT * FROM platform_users WHERE email = ? OR username = ? LIMIT 1', [$account, $account]);
        if (!$u || !password_verify($password, $u['password'])) {
            usleep(300000);
            self::fail('账号或密码不对', 'invalid_credentials', 401);
        }
        if ($u['status'] !== 'active') {
            self::fail('账号已被停用', 'account_disabled', 403);
        }
        $days = (int) ($in['expires_days'] ?? 30);
        $days = max(1, min(365, $days));
        $plain = 'tllos_pat_' . bin2hex(random_bytes(24));
        $id = Db::insert(
            'INSERT INTO platform_api_tokens (user_id, name, token_hash, scopes, expires_at, created_at) VALUES (?,?,?,?,?,NOW())',
            [(int) $u['id'], 'login:' . ($_SERVER['REMOTE_ADDR'] ?? ''), hash('sha256', $plain), '*', date('Y-m-d H:i:s', time() + $days * 86400)]
        );
        Db::run('UPDATE platform_users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
        self::audit((int) $u['id'], 'api.login', null, ['token_id' => $id]);
        self::ok([
            'token' => $plain,
            'token_id' => $id,
            'expires_in_days' => $days,
            'user' => self::userPayload($u),
        ]);
    }

    private static function handleTenantList(array $auth): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = min(100, max(1, (int) ($_GET['per_page'] ?? 20)));
        $where = ['t.status <> "deleted"'];
        $args = [];

        if (!empty($_GET['status'])) {
            $st = (string) $_GET['status'];
            if (!in_array($st, ['provisioning', 'active', 'suspended', 'failed', 'deleted'], true)) {
                self::fail('status 取值不合法', 'invalid_arg', 422);
            }
            $where[0] = 't.status = ?';
            $args[] = $st;
        }
        if (!empty($_GET['q'])) {
            $q = '%' . trim((string) $_GET['q']) . '%';
            $where[] = '(t.slug LIKE ? OR t.name LIKE ?)';
            $args[] = $q;
            $args[] = $q;
        }
        // 非超级管理员只看自己的站
        if (empty($auth['user']['is_super'])) {
            $where[] = 't.owner_id = ?';
            $args[] = (int) $auth['user']['id'];
        }
        $w = 'WHERE ' . implode(' AND ', $where);

        $total = (int) Db::value('SELECT COUNT(*) FROM tenants t ' . $w, $args);
        $rows = Db::all(
            'SELECT t.*, p.code AS plan_code, p.name AS plan_name,
                    (SELECT d.host FROM tenant_domains d WHERE d.tenant_id = t.id ORDER BY d.is_primary DESC, d.id LIMIT 1) AS primary_host
             FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id ' . $w . '
             ORDER BY t.id DESC LIMIT ' . (($page - 1) * $per) . ',' . $per,
            $args
        );
        $data = array_map([self::class, 'tenantRow'], $rows);
        self::ok($data, ['page' => $page, 'per_page' => $per, 'total' => $total, 'pages' => (int) ceil($total / max(1, $per))]);
    }

    private static function handleTenantCreate(array $auth): void
    {
        $in = self::input();
        $slug = strtolower(trim((string) ($in['slug'] ?? '')));
        $name = trim((string) ($in['name'] ?? ''));

        if ($err = Provisioner::validateSlug($slug)) {
            self::fail($err, 'invalid_slug', 422);
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
            self::fail('name 需要 2–30 个字', 'invalid_arg', 422);
        }
        if (Db::value('SELECT id FROM tenants WHERE slug = ? AND status <> "deleted"', [$slug])) {
            self::fail('站点标识已被占用', 'slug_taken', 409);
        }
        $host = $slug . '.' . App::cfg('saas.base_domain');
        if (Db::value(
            'SELECT d.id FROM tenant_domains d JOIN tenants t ON t.id = d.tenant_id WHERE d.host = ? AND t.status <> "deleted"',
            [$host]
        )) {
            self::fail('域名已被占用', 'host_taken', 409);
        }

        $planCode = (string) ($in['plan_code'] ?? App::cfg('saas.default_plan'));
        $plan = Db::one('SELECT * FROM plans WHERE code = ?', [$planCode]);
        if (!$plan) {
            self::fail('套餐不存在：' . $planCode, 'invalid_arg', 422);
        }

        $ownerId = (int) ($in['owner_id'] ?? $auth['user']['id']);
        $email = trim((string) ($in['admin_email'] ?? ''));
        if ($email === '') {
            $email = (string) $auth['user']['email'];
        }

        $id = Db::insert(
            'INSERT INTO tenants (slug, name, owner_id, db_name, status, plan_id, admin_email, admin_password_enc)
             VALUES (?,?,?,?,?,?,?,?)',
            [$slug, $name, $ownerId, App::cfg('saas.db_prefix') . $slug, 'provisioning', $plan['id'] ?? null, $email, App::enc(Provisioner::randomPassword())]
        );
        Db::insert('INSERT INTO tenant_domains (tenant_id, host, is_primary) VALUES (?,?,1)', [$id, $host]);
        self::audit((int) $auth['user']['id'], 'tenant.create', $id, ['slug' => $slug, 'host' => $host, 'via' => 'api']);

        self::ok([
            'id' => $id,
            'slug' => $slug,
            'name' => $name,
            'host' => $host,
            'status' => 'provisioning',
            'note' => '开通由服务器 cron 的 worker 执行，通常 1–3 分钟内完成，用 GET /api/v1/tenants/' . $id . '/status 轮询',
        ], null, 201);
    }

    private static function handleTenantUpdate(array $auth, int $id): void
    {
        $t = self::findTenant($id, $auth);
        $in = self::input();
        $set = [];
        $args = [];

        if (isset($in['name'])) {
            $name = trim((string) $in['name']);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
                self::fail('name 需要 2–30 个字', 'invalid_arg', 422);
            }
            $set[] = 'name = ?';
            $args[] = $name;
        }
        if (isset($in['plan_code'])) {
            $plan = Db::one('SELECT * FROM plans WHERE code = ?', [(string) $in['plan_code']]);
            if (!$plan) {
                self::fail('套餐不存在', 'invalid_arg', 422);
            }
            $set[] = 'plan_id = ?';
            $args[] = $plan['id'];
        }
        if (isset($in['admin_email'])) {
            $set[] = 'admin_email = ?';
            $args[] = trim((string) $in['admin_email']);
        }
        if (isset($in['admin_password']) && (string) $in['admin_password'] !== '') {
            $set[] = 'admin_password_enc = ?';
            $args[] = App::enc((string) $in['admin_password']);
        }
        if (!$set) {
            self::fail('没有可更新字段（支持 name / plan_code / admin_email / admin_password）', 'invalid_arg', 422);
        }

        $set[] = 'updated_at = NOW()';
        $args[] = $id;
        Db::run('UPDATE tenants SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
        self::audit((int) $auth['user']['id'], 'tenant.update', $id, ['fields' => array_keys($in)]);
        self::ok(self::tenantPayload(Db::one('SELECT * FROM tenants WHERE id = ?', [$id])));
    }

    private static function handleTenantDelete(array $auth, int $id): void
    {
        $t = self::findTenant($id, $auth);
        $in = self::input();
        $confirm = (string) ($in['confirm_slug'] ?? ($_GET['confirm_slug'] ?? ''));
        if ($confirm !== $t['slug']) {
            self::fail('删除不可恢复，需要在请求体传 confirm_slug="' . $t['slug'] . '" 确认', 'confirm_required', 428);
        }
        $t['host'] = self::primaryHost($id) ?? ($t['slug'] . '.' . App::cfg('saas.base_domain'));
        (new Provisioner($t))->destroy();
        self::audit((int) $auth['user']['id'], 'tenant.delete', $id, ['via' => 'api']);
        self::ok(['deleted' => $id, 'note' => '数据库备份在服务器 /var/www/backups/tenants']);
    }

    private static function handleTenantAction(array $auth, int $id, string $action): void
    {
        $t = self::findTenant($id, $auth);

        if ($action === 'reprovision') {
            if ($t['status'] === 'active') {
                self::fail('站点已是 active，无需重新开通', 'conflict', 409);
            }
            Db::run('UPDATE tenants SET status = "provisioning", last_error = NULL WHERE id = ?', [$id]);
            self::audit((int) $auth['user']['id'], 'tenant.reprovision', $id, ['via' => 'api']);
            self::ok(['id' => $id, 'status' => 'provisioning']);
            return;
        }

        $t['host'] = self::primaryHost($id) ?? ($t['slug'] . '.' . App::cfg('saas.base_domain'));
        $p = new Provisioner($t);

        switch ($action) {
            case 'suspend':
                $p->suspend();
                self::audit((int) $auth['user']['id'], 'tenant.suspend', $id, ['via' => 'api']);
                self::ok(['id' => $id, 'status' => 'suspended']);
                return;
            case 'resume':
                $p->resume();
                self::audit((int) $auth['user']['id'], 'tenant.resume', $id, ['via' => 'api']);
                self::ok(['id' => $id, 'status' => 'active']);
                return;
            case 'backup':
                $r = $p->backup();
                self::audit((int) $auth['user']['id'], 'tenant.backup', $id, ['path' => $r['path'], 'bytes' => $r['bytes']]);
                self::ok(['id' => $id, 'path' => $r['path'], 'bytes' => $r['bytes']]);
                return;
        }
        self::fail('未知操作', 'invalid_arg', 422);
    }

    private static function handleCredentials(array $auth, int $id): void
    {
        $t = self::findTenant($id, $auth);
        $in = self::input();
        $email = trim((string) ($in['admin_email'] ?? ''));
        $pass = (string) ($in['admin_password'] ?? '');
        if ($email === '' && $pass === '') {
            self::fail('admin_email 与 admin_password 至少填一项', 'invalid_arg', 422);
        }
        Db::run(
            'UPDATE tenants SET admin_email = ?, admin_password_enc = ?, updated_at = NOW() WHERE id = ?',
            [
                $email !== '' ? $email : $t['admin_email'],
                $pass !== '' ? App::enc($pass) : $t['admin_password_enc'],
                $id,
            ]
        );
        self::audit((int) $auth['user']['id'], 'tenant.credentials', $id, ['email' => $email !== '' ? $email : $t['admin_email']]);
        self::ok(['id' => $id, 'admin_email' => $email !== '' ? $email : $t['admin_email'], 'password_changed' => $pass !== '']);
    }

    // ---------------- 数据整形 ----------------

    private static function tenantPayload(array $t): array
    {
        $out = self::tenantRow($t);
        $out['domains'] = Db::all(
            'SELECT host, is_primary, ssl_issued_at FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, id',
            [(int) $t['id']]
        );
        return $out;
    }

    private static function tenantRow(array $t): array
    {
        $out = [];
        foreach (self::TENANT_FIELDS as $f) {
            if (array_key_exists($f, $t)) {
                $out[$f] = $t[$f];
            }
        }
        if (isset($t['plan_code'])) {
            $out['plan'] = ['code' => $t['plan_code'], 'name' => $t['plan_name'] ?? null];
        }
        if (array_key_exists('primary_host', $t)) {
            $out['host'] = $t['primary_host'];
        }
        return $out;
    }

    private static function userPayload(array $u): array
    {
        return [
            'id' => (int) $u['id'],
            'name' => $u['name'] ?? null,
            'username' => $u['username'] ?? null,
            'email' => $u['email'] ?? null,
            'is_super' => !empty($u['is_super']),
            'last_login_at' => $u['last_login_at'] ?? null,
        ];
    }

    private static function findTenant(int $id, array $auth): array
    {
        $sql = 'SELECT * FROM tenants WHERE id = ? AND status <> "deleted"';
        $args = [$id];
        if (empty($auth['user']['is_super'])) {
            $sql .= ' AND owner_id = ?';
            $args[] = (int) $auth['user']['id'];
        }
        $t = Db::one($sql, $args);
        if (!$t) {
            self::fail('站点不存在', 'not_found', 404);
        }
        return $t;
    }

    private static function primaryHost(int $tenantId): ?string
    {
        $v = Db::value('SELECT host FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, id LIMIT 1', [$tenantId]);
        return $v ? (string) $v : null;
    }

    // ---------------- 鉴权 ----------------

    private static function requireAuth(): array
    {
        if (self::$auth !== null) {
            return self::$auth;
        }

        $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($hdr === '' && function_exists('apache_request_headers')) {
            $h = apache_request_headers();
            $hdr = $h['Authorization'] ?? $h['authorization'] ?? '';
        }

        if (stripos($hdr, 'bearer ') === 0) {
            $plain = trim(substr($hdr, 7));
            $row = Db::one(
                'SELECT t.*, u.name, u.username, u.email, u.status AS user_status, u.is_super, u.last_login_at
                 FROM platform_api_tokens t JOIN platform_users u ON u.id = t.user_id
                 WHERE t.token_hash = ? LIMIT 1',
                [hash('sha256', $plain)]
            );
            if (!$row || $row['user_status'] !== 'active') {
                self::fail('令牌无效', 'invalid_token', 401);
            }
            if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
                self::fail('令牌已过期', 'token_expired', 401);
            }
            Db::run('UPDATE platform_api_tokens SET last_used_at = NOW() WHERE id = ?', [(int) $row['id']]);
            self::$auth = [
                'user' => [
                    'id' => (int) $row['user_id'],
                    'name' => $row['name'],
                    'username' => $row['username'],
                    'email' => $row['email'],
                    'is_super' => (int) ($row['is_super'] ?? 0),
                    'last_login_at' => $row['last_login_at'],
                ],
                'token_id' => (int) $row['id'],
                'scopes' => (string) $row['scopes'],
            ];
            return self::$auth;
        }

        $u = App::user();
        if ($u) {
            self::$auth = ['user' => $u + ['is_super' => (int) ($u['is_super'] ?? 0)], 'token_id' => null, 'scopes' => 'session'];
            return self::$auth;
        }

        self::fail('需要登录：请带 Authorization: Bearer <token>', 'unauthorized', 401);
    }

    // ---------------- 工具 ----------------

    private static function input(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $raw = file_get_contents('php://input') ?: '';
        $ct = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($ct, 'json') && $raw !== '') {
            $j = json_decode($raw, true);
            $cache = is_array($j) ? $j : [];
            return $cache;
        }
        $cache = $_POST ?: [];
        return $cache;
    }

    private static function ok($data, ?array $meta = null, int $code = 200): void
    {
        http_response_code($code);
        $body = ['ok' => true, 'data' => $data];
        if ($meta !== null) {
            $body['meta'] = $meta;
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function fail(string $message, string $code = 'error', int $status = 400): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function audit(int $actorId, string $action, ?int $tenantId = null, ?array $payload = null): void
    {
        try {
            Db::run(
                'INSERT INTO audit_logs (tenant_id, actor_id, action, payload, ip, created_at) VALUES (?,?,?,?,?,NOW())',
                [$tenantId, $actorId, $action, $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null, $_SERVER['REMOTE_ADDR'] ?? null]
            );
        } catch (\Throwable $e) {
            // 审计失败不影响主流程
        }
    }

    /** 极简滑动窗口限流（文件计数，够用且不依赖 Redis） */
    private static function throttle(string $key, int $max, int $windowSec): void
    {
        $dir = dirname(__DIR__) . '/runtime/api-throttle';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . preg_replace('/[^a-z0-9]/i', '_', $key);
        $now = time();
        $hits = [];
        if (is_file($file)) {
            $hits = json_decode((string) @file_get_contents($file), true) ?: [];
        }
        $hits = array_values(array_filter($hits, static fn ($t) => (int) $t > $now - $windowSec));
        if (count($hits) >= $max) {
            self::fail('请求过于频繁，请稍后再试', 'rate_limited', 429);
        }
        $hits[] = $now;
        @file_put_contents($file, json_encode($hits));
    }

    private static function endpoints(): array
    {
        return [
            ['method' => 'GET', 'path' => '/api/v1/meta', 'auth' => false, 'desc' => '本接口自描述'],
            ['method' => 'GET', 'path' => '/api/v1/health', 'auth' => false, 'desc' => '平台健康与租户统计'],
            ['method' => 'POST', 'path' => '/api/v1/auth/login', 'auth' => false, 'desc' => '账号密码换令牌'],
            ['method' => 'GET', 'path' => '/api/v1/auth/me', 'auth' => true, 'desc' => '当前身份'],
            ['method' => 'POST', 'path' => '/api/v1/auth/logout', 'auth' => true, 'desc' => '吊销当前令牌'],
            ['method' => 'GET', 'path' => '/api/v1/tokens', 'auth' => true, 'desc' => '令牌列表'],
            ['method' => 'POST', 'path' => '/api/v1/tokens', 'auth' => true, 'desc' => '新建令牌（明文只返回一次）'],
            ['method' => 'DELETE', 'path' => '/api/v1/tokens/{id}', 'auth' => true, 'desc' => '吊销令牌'],
            ['method' => 'GET', 'path' => '/api/v1/plans', 'auth' => true, 'desc' => '套餐列表'],
            ['method' => 'GET', 'path' => '/api/v1/plans/{id}', 'auth' => true, 'desc' => '套餐详情'],
            ['method' => 'GET', 'path' => '/api/v1/tenants', 'auth' => true, 'desc' => '站点列表（page/per_page/status/q）'],
            ['method' => 'POST', 'path' => '/api/v1/tenants', 'auth' => true, 'desc' => '开站（进入 provisioning，由 worker 开通）'],
            ['method' => 'GET', 'path' => '/api/v1/tenants/{id}', 'auth' => true, 'desc' => '站点详情'],
            ['method' => 'PATCH', 'path' => '/api/v1/tenants/{id}', 'auth' => true, 'desc' => '改名称/套餐/后台账号'],
            ['method' => 'DELETE', 'path' => '/api/v1/tenants/{id}', 'auth' => true, 'desc' => '删除站点（需 confirm_slug）'],
            ['method' => 'GET', 'path' => '/api/v1/tenants/{id}/status', 'auth' => true, 'desc' => '开通进度'],
            ['method' => 'GET', 'path' => '/api/v1/tenants/{id}/health', 'auth' => true, 'desc' => '站点实时健康'],
            ['method' => 'GET', 'path' => '/api/v1/tenants/{id}/domains', 'auth' => true, 'desc' => '域名列表'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/suspend', 'auth' => true, 'desc' => '暂停'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/resume', 'auth' => true, 'desc' => '恢复'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/backup', 'auth' => true, 'desc' => '备份'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/reprovision', 'auth' => true, 'desc' => '失败重开'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/credentials', 'auth' => true, 'desc' => '登记后台账号'],
            ['method' => 'GET', 'path' => '/api/v1/audit-logs', 'auth' => true, 'desc' => '审计日志（tenant_id/limit）'],
        ];
    }
}
