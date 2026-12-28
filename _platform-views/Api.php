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

    /** 请求级访问日志（含鉴权失败），shutdown 时落一行 JSON */
    private static array $access = [];

    private const TENANT_FIELDS = [
        'id', 'slug', 'name', 'status', 'origin', 'plan_id', 'admin_email',
        'provisioned_at', 'expires_at', 'created_at', 'updated_at', 'last_error',
        'storage_used_bytes', 'last_backup_at', 'last_backup_bytes',
    ];

    public static function handle(string $path, string $method): void
    {
        $t0 = microtime(true);
        self::$access = [
            'ts' => date('c'),
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
            'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120),
            'method' => strtoupper($method),
            'path' => $path,
            'token' => null,
            'uid' => null,
            'status' => 200,
            'ms' => 0,
            'note' => null,
        ];
        register_shutdown_function(static function () use ($t0): void {
            self::$access['ms'] = (int) round((microtime(true) - $t0) * 1000);
            self::$access['status'] = http_response_code() ?: 200;
            @file_put_contents(
                dirname(__DIR__) . '/logs/access.log',
                json_encode(self::$access, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
                FILE_APPEND | LOCK_EX
            );
        });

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
        // 统一网关：平台令牌 + 一个域名即可驱动租户站，不必再单独领一套令牌
        if (str_starts_with($path, '/api/v1/gateway/')) {
            $auth = self::requireAuth();
            self::enforceScope($auth, $method, $path);
            Gateway::dispatch(substr($path, strlen('/api/v1/gateway')), $method);
            return;
        }

        // 公开
        if ($path === '/api/v1/openapi.json' && $method === 'GET') {
            self::spec();
            return;
        }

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

        if ($path === '/api/v1/oauth/token' && $method === 'POST') {
            self::handleOAuthToken();
            return;
        }

        // 以下全部需要鉴权
        $auth = self::requireAuth();
        self::enforceScope($auth, $method, $path);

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

        if ($path === '/api/v1/plans' && $method === 'POST') {
            self::requireSuper($auth);
            $in = self::input();
            $code = strtolower(trim((string) ($in['code'] ?? '')));
            $name = trim((string) ($in['name'] ?? ''));
            if (!preg_match('/^[a-z0-9_-]{2,32}$/', $code)) {
                self::fail('code 需为 2–32 位小写字母数字下划线', 'invalid_arg', 422);
            }
            if ($name === '') {
                self::fail('name 必填', 'invalid_arg', 422);
            }
            if (Db::value('SELECT id FROM plans WHERE code = ?', [$code])) {
                self::fail('套餐 code 已存在', 'conflict', 409);
            }
            $features = $in['features'] ?? [];
            $id = Db::insert(
                'INSERT INTO plans (code, name, price_month, max_domains, max_storage_mb, features, is_active, sort, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,NOW(),NOW())',
                [
                    $code, $name,
                    number_format((float) ($in['price_month'] ?? 0), 2, '.', ''),
                    (int) ($in['max_domains'] ?? 1),
                    (int) ($in['max_storage_mb'] ?? 1024),
                    json_encode(is_array($features) ? $features : [], JSON_UNESCAPED_UNICODE),
                    (int) ($in['is_active'] ?? 1),
                    (int) ($in['sort'] ?? 10),
                ]
            );
            self::audit((int) $auth['user']['id'], 'plan.create', null, ['id' => $id, 'code' => $code]);
            self::ok(['id' => $id, 'code' => $code, 'name' => $name], null, 201);
            return;
        }

        if (preg_match('#^/api/v1/plans/(\d+)$#', $path, $m) && ($method === 'PATCH' || $method === 'PUT')) {
            self::requireSuper($auth);
            $id = (int) $m[1];
            $p = Db::one('SELECT * FROM plans WHERE id = ?', [$id]);
            if (!$p) {
                self::fail('套餐不存在', 'not_found', 404);
            }
            $in = self::input();
            $set = [];
            $args = [];
            foreach (['name' => 'string', 'price_month' => 'float', 'max_domains' => 'int', 'max_storage_mb' => 'int', 'sort' => 'int', 'is_active' => 'int'] as $f => $t) {
                if (isset($in[$f])) {
                    $set[] = $f . ' = ?';
                    $args[] = $t === 'int' ? (int) $in[$f] : ($t === 'float' ? number_format((float) $in[$f], 2, '.', '') : (string) $in[$f]);
                }
            }
            if (isset($in['features'])) {
                $set[] = 'features = ?';
                $args[] = json_encode(is_array($in['features']) ? $in['features'] : [], JSON_UNESCAPED_UNICODE);
            }
            if (!$set) {
                self::fail('没有可更新字段', 'invalid_arg', 422);
            }
            $set[] = 'updated_at = NOW()';
            $args[] = $id;
            Db::run('UPDATE plans SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
            self::audit((int) $auth['user']['id'], 'plan.update', null, ['id' => $id]);
            self::ok(['id' => $id, 'updated' => true]);
            return;
        }

        if (preg_match('#^/api/v1/plans/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::requireSuper($auth);
            $id = (int) $m[1];
            $used = (int) Db::value('SELECT COUNT(*) FROM tenants WHERE plan_id = ? AND status <> "deleted"', [$id]);
            if ($used > 0) {
                self::fail('还有 ' . $used . ' 个站点在用这个套餐，先改套餐再删', 'conflict', 409);
            }
            Db::run('DELETE FROM plans WHERE id = ?', [$id]);
            self::audit((int) $auth['user']['id'], 'plan.delete', null, ['id' => $id]);
            self::ok(['id' => $id, 'deleted' => true]);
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

        if (preg_match('#^/api/v1/tenants/(\d+)/domains$#', $path, $m) && $method === 'POST') {
            self::handleDomainAdd($auth, (int) $m[1]);
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/domains/(\d+)$#', $path, $m) && $method === 'DELETE') {
            self::handleDomainRemove($auth, (int) $m[1], (int) $m[2]);
            return;
        }

        // ---- 订阅与账单 ----
        if (preg_match('#^/api/v1/tenants/(\d+)/subscription$#', $path, $m) && $method === 'GET') {
            self::handleSubscriptionGet($auth, (int) $m[1]);
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/subscription/renew$#', $path, $m) && $method === 'POST') {
            self::handleSubscriptionRenew($auth, (int) $m[1]);
            return;
        }

        if (preg_match('#^/api/v1/tenants/(\d+)/invoices$#', $path, $m) && $method === 'GET') {
            self::findTenant((int) $m[1], $auth);
            self::ok(Db::all('SELECT * FROM tenant_invoices WHERE tenant_id = ? ORDER BY id DESC LIMIT 100', [(int) $m[1]]));
            return;
        }

        if (preg_match('#^/api/v1/invoices/(\d+)/pay$#', $path, $m) && $method === 'POST') {
            self::handleInvoicePay($auth, (int) $m[1]);
            return;
        }

        // ---- 开放平台应用 ----
        if ($path === '/api/v1/apps' && $method === 'GET') {
            self::requireSuper($auth);
            self::ok(Db::all('SELECT id, app_id, name, owner_id, scopes, quota_per_day, status, last_used_at, created_at FROM api_apps ORDER BY id DESC'));
            return;
        }

        if ($path === '/api/v1/apps' && $method === 'POST') {
            self::handleAppCreate($auth);
            return;
        }

        if (preg_match('#^/api/v1/apps/([A-Za-z0-9_]+)$#', $path, $m)) {
            if ($method === 'GET') {
                $app = self::findApp($m[1], $auth);
                self::ok($app);
                return;
            }
            if ($method === 'PATCH' || $method === 'PUT') {
                self::handleAppUpdate($auth, $m[1]);
                return;
            }
            if ($method === 'DELETE') {
                self::requireSuper($auth);
                Db::run('UPDATE api_apps SET status = "disabled", updated_at = NOW() WHERE app_id = ?', [$m[1]]);
                Db::run('DELETE FROM platform_api_tokens WHERE app_id = ?', [$m[1]]);
                self::audit((int) $auth['user']['id'], 'api.app.disable', null, ['app_id' => $m[1]]);
                self::ok(['app_id' => $m[1], 'status' => 'disabled']);
                return;
            }
        }

        if (preg_match('#^/api/v1/apps/([A-Za-z0-9_]+)/usage$#', $path, $m) && $method === 'GET') {
            self::findApp($m[1], $auth);
            $days = min(90, max(1, (int) ($_GET['days'] ?? 30)));
            self::ok(Db::all('SELECT day, calls FROM api_app_usage WHERE app_id = ? ORDER BY day DESC LIMIT ' . $days, [$m[1]]));
            return;
        }

        // ---- 事件回调 ----
        if ($path === '/api/v1/webhook-events' && $method === 'GET') {
            $out = [];
            foreach (Webhook::EVENTS as $k => $v) {
                $out[] = ['event' => $k, 'description' => $v];
            }
            self::ok($out);
            return;
        }

        if ($path === '/api/v1/webhooks' && $method === 'GET') {
            $sql = 'SELECT id, app_id, url, events, status, failure_count, last_delivery_at, created_at FROM webhook_subscriptions';
            $args = [];
            if (empty($auth['user']['is_super'])) {
                $sql .= ' WHERE owner_id = ?';
                $args[] = (int) $auth['user']['id'];
            }
            self::ok(Db::all($sql . ' ORDER BY id DESC', $args));
            return;
        }

        if ($path === '/api/v1/webhooks' && $method === 'POST') {
            self::handleWebhookCreate($auth);
            return;
        }

        if (preg_match('#^/api/v1/webhooks/(\d+)$#', $path, $m)) {
            $sub = self::findWebhook((int) $m[1], $auth);
            if ($method === 'GET') {
                self::ok($sub);
                return;
            }
            if ($method === 'PATCH' || $method === 'PUT') {
                $in = self::input();
                $set = [];
                $args = [];
                if (isset($in['url'])) {
                    $u = filter_var((string) $in['url'], FILTER_VALIDATE_URL);
                    if (!$u || stripos((string) $u, 'http') !== 0) {
                        self::fail('url 必须是 http(s) 地址', 'invalid_arg', 422);
                    }
                    $set[] = 'url = ?';
                    $args[] = (string) $u;
                }
                if (isset($in['events'])) {
                    $set[] = 'events = ?';
                    $args[] = self::normalizeEvents($in['events']);
                }
                if (isset($in['status'])) {
                    $st = (string) $in['status'];
                    if (!in_array($st, ['active', 'paused'], true)) {
                        self::fail('status 只能是 active / paused', 'invalid_arg', 422);
                    }
                    $set[] = 'status = ?';
                    $args[] = $st;
                }
                if (!$set) {
                    self::fail('没有可更新字段（url / events / status）', 'invalid_arg', 422);
                }
                $set[] = 'updated_at = NOW()';
                $args[] = (int) $sub['id'];
                Db::run('UPDATE webhook_subscriptions SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
                self::ok(['id' => (int) $sub['id'], 'updated' => true]);
                return;
            }
            if ($method === 'DELETE') {
                Db::run('DELETE FROM webhook_subscriptions WHERE id = ?', [(int) $sub['id']]);
                self::audit((int) $auth['user']['id'], 'webhook.delete', null, ['id' => (int) $sub['id']]);
                self::ok(['id' => (int) $sub['id'], 'deleted' => true]);
                return;
            }
        }

        if (preg_match('#^/api/v1/webhooks/(\d+)/test$#', $path, $m) && $method === 'POST') {
            $sub = self::findWebhook((int) $m[1], $auth);
            $in = self::input();
            $event = (string) ($in['event'] ?? 'tenant.created');
            if (!isset(Webhook::EVENTS[$event])) {
                self::fail('未知事件：' . $event, 'invalid_arg', 422);
            }
            $r = Webhook::sendNow($sub, $event, ['test' => true, 'message' => '这是一条测试事件']);
            self::ok($r, null, $r['ok'] ? 200 : 502);
            return;
        }

        if (preg_match('#^/api/v1/webhooks/(\d+)/deliveries$#', $path, $m) && $method === 'GET') {
            $sub = self::findWebhook((int) $m[1], $auth);
            $limit = min(200, max(1, (int) ($_GET['limit'] ?? 50)));
            self::ok(Db::all('SELECT id, event, status, attempts, response_code, response_body, next_retry_at, delivered_at, created_at FROM webhook_deliveries WHERE subscription_id = ? ORDER BY id DESC LIMIT ' . $limit, [(int) $sub['id']]));
            return;
        }

        // ---- 异步任务 ----
        if ($path === '/api/v1/jobs' && $method === 'GET') {
            $limit = min(200, max(1, (int) ($_GET['limit'] ?? 50)));
            $tid = (int) ($_GET['tenant_id'] ?? 0);
            $sql = 'SELECT id, tenant_id, type, status, attempts, error, created_at, updated_at FROM platform_jobs';
            $args = [];
            if ($tid > 0) {
                $sql .= ' WHERE tenant_id = ?';
                $args[] = $tid;
            }
            self::ok(Db::all($sql . ' ORDER BY id DESC LIMIT ' . $limit, $args));
            return;
        }

        if (preg_match('#^/api/v1/jobs/(\d+)$#', $path, $m) && $method === 'GET') {
            $j = Db::one('SELECT * FROM platform_jobs WHERE id = ?', [(int) $m[1]]);
            if (!$j) {
                self::fail('任务不存在', 'not_found', 404);
            }
            self::ok($j);
            return;
        }

        // ---- 平台用户 ----
        if ($path === '/api/v1/users' && $method === 'GET') {
            self::requireSuper($auth);
            self::ok(Db::all('SELECT id, name, username, email, status, is_super, last_login_at, created_at FROM platform_users ORDER BY id'));
            return;
        }

        if ($path === '/api/v1/users' && $method === 'POST') {
            self::handleUserCreate($auth);
            return;
        }

        if (preg_match('#^/api/v1/users/(\d+)$#', $path, $m) && ($method === 'PATCH' || $method === 'PUT')) {
            self::handleUserUpdate($auth, (int) $m[1]);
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
        Webhook::emit('tenant.created', ['tenant_id' => $id, 'slug' => $slug, 'name' => $name, 'host' => $host], $id);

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
        $planChanged = null;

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
            if ((int) $plan['id'] !== (int) $t['plan_id']) {
                $planChanged = ['code' => $plan['code'], 'name' => $plan['name'], 'price_month' => $plan['price_month']];
            }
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
        if ($planChanged !== null) {
            Webhook::emit('tenant.plan_changed', ['tenant_id' => $id, 'slug' => $t['slug'], 'plan' => $planChanged], $id);
        }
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
        Webhook::emit('tenant.deleted', ['tenant_id' => $id, 'slug' => $t['slug']], $id);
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
                Webhook::emit('tenant.suspended', ['tenant_id' => $id, 'slug' => $t['slug']], $id);
                self::ok(['id' => $id, 'status' => 'suspended']);
                return;
            case 'resume':
                $p->resume();
                self::audit((int) $auth['user']['id'], 'tenant.resume', $id, ['via' => 'api']);
                Webhook::emit('tenant.resumed', ['tenant_id' => $id, 'slug' => $t['slug']], $id);
                self::ok(['id' => $id, 'status' => 'active']);
                return;
            case 'backup':
                $r = $p->backup();
                self::audit((int) $auth['user']['id'], 'tenant.backup', $id, ['path' => $r['path'], 'bytes' => $r['bytes']]);
                Webhook::emit('tenant.backup_done', ['tenant_id' => $id, 'slug' => $t['slug'], 'path' => $r['path'], 'bytes' => $r['bytes']], $id);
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

    // ---------------- 开放平台：应用与令牌 ----------------

    private static function handleOAuthToken(): void
    {
        self::throttle('oauth:' . ($_SERVER['REMOTE_ADDR'] ?? 'na'), 30, 60);
        $in = self::input();
        $grant = (string) ($in['grant_type'] ?? 'client_credentials');
        if ($grant !== 'client_credentials') {
            self::fail('仅支持 client_credentials', 'unsupported_grant_type', 422);
        }
        $appId = trim((string) ($in['app_id'] ?? ''));
        $secret = (string) ($in['app_secret'] ?? '');
        if ($appId === '' || $secret === '') {
            self::fail('app_id 与 app_secret 必填', 'invalid_arg', 422);
        }
        $app = Db::one('SELECT * FROM api_apps WHERE app_id = ? LIMIT 1', [$appId]);
        if (!$app || !hash_equals((string) $app['app_secret_hash'], hash('sha256', $secret))) {
            usleep(200000);
            self::fail('app_id 或 app_secret 不正确', 'invalid_client', 401);
        }
        if ($app['status'] !== 'active') {
            self::fail('应用已停用', 'app_disabled', 403);
        }

        $ttl = 3600;
        $plain = 'tllos_aat_' . bin2hex(random_bytes(24));
        Db::insert(
            'INSERT INTO platform_api_tokens (user_id, app_id, name, token_hash, scopes, kind, expires_at, created_at)
             VALUES (?,?,?,?,?,?,?,NOW())',
            [(int) $app['owner_id'], $appId, 'oauth:' . $appId, hash('sha256', $plain), (string) $app['scopes'], 'app', date('Y-m-d H:i:s', time() + $ttl)]
        );
        Db::run('UPDATE api_apps SET last_used_at = NOW() WHERE id = ?', [(int) $app['id']]);
        self::ok([
            'access_token' => $plain,
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
            'scope' => $app['scopes'],
        ]);
    }

    private static function findApp(string $appId, array $auth): array
    {
        $app = Db::one('SELECT id, app_id, name, owner_id, scopes, quota_per_day, status, last_used_at, created_at FROM api_apps WHERE app_id = ?', [$appId]);
        if (!$app) {
            self::fail('应用不存在', 'not_found', 404);
        }
        if (empty($auth['user']['is_super']) && (int) $app['owner_id'] !== (int) $auth['user']['id']) {
            self::fail('应用不存在', 'not_found', 404);
        }
        return $app;
    }

    private static function handleAppCreate(array $auth): void
    {
        self::requireSuper($auth);
        $in = self::input();
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            self::fail('name 必填且不超过 80 字', 'invalid_arg', 422);
        }
        $scopes = self::normalizeScopes($in['scopes'] ?? 'read');
        $quota = max(0, (int) ($in['quota_per_day'] ?? 1000));

        $appId = 'app_' . bin2hex(random_bytes(8));
        $secret = 'sec_' . bin2hex(random_bytes(24));
        Db::insert(
            'INSERT INTO api_apps (app_id, app_secret_hash, name, owner_id, scopes, quota_per_day, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,NOW(),NOW())',
            [$appId, hash('sha256', $secret), $name, (int) $auth['user']['id'], $scopes, $quota, 'active']
        );
        self::audit((int) $auth['user']['id'], 'api.app.create', null, ['app_id' => $appId, 'scopes' => $scopes]);
        self::ok([
            'app_id' => $appId,
            'app_secret' => $secret,
            'scopes' => $scopes,
            'quota_per_day' => $quota,
            'note' => 'app_secret 只在这里返回一次，请立即保存；换令牌用 POST /api/v1/oauth/token',
        ], null, 201);
    }

    private static function handleAppUpdate(array $auth, string $appId): void
    {
        $app = self::findApp($appId, $auth);
        if (empty($auth['user']['is_super'])) {
            self::fail('需要超级管理员权限', 'forbidden', 403);
        }
        $in = self::input();
        $set = [];
        $args = [];
        if (isset($in['name'])) {
            $set[] = 'name = ?';
            $args[] = trim((string) $in['name']);
        }
        if (isset($in['scopes'])) {
            $set[] = 'scopes = ?';
            $args[] = self::normalizeScopes($in['scopes']);
        }
        if (isset($in['quota_per_day'])) {
            $set[] = 'quota_per_day = ?';
            $args[] = max(0, (int) $in['quota_per_day']);
        }
        if (isset($in['status'])) {
            if (!in_array((string) $in['status'], ['active', 'disabled'], true)) {
                self::fail('status 只能是 active / disabled', 'invalid_arg', 422);
            }
            $set[] = 'status = ?';
            $args[] = (string) $in['status'];
        }
        if (!$set && empty($in['rotate_secret'])) {
            self::fail('没有可更新字段（name / scopes / quota_per_day / status / rotate_secret）', 'invalid_arg', 422);
        }
        if ($set) {
            $set[] = 'updated_at = NOW()';
            $args[] = (int) $app['id'];
            Db::run('UPDATE api_apps SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
        }

        $out = ['app_id' => $appId, 'updated' => true];
        if (!empty($in['rotate_secret'])) {
            $secret = 'sec_' . bin2hex(random_bytes(24));
            Db::run('UPDATE api_apps SET app_secret_hash = ?, updated_at = NOW() WHERE id = ?', [hash('sha256', $secret), (int) $app['id']]);
            Db::run('DELETE FROM platform_api_tokens WHERE app_id = ?', [$appId]);
            $out['app_secret'] = $secret;
            $out['note'] = '旧密钥与全部应用令牌已失效';
        }
        self::audit((int) $auth['user']['id'], 'api.app.update', null, ['app_id' => $appId]);
        self::ok($out);
    }

    private static function normalizeScopes($raw): string
    {
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ok = ['read', 'write', 'finance'];
        $out = [];
        foreach ($list as $s) {
            $s = trim((string) $s);
            if ($s === '*') {
                return 'read,write,finance';
            }
            if (in_array($s, $ok, true)) {
                $out[] = $s;
            }
        }
        if (!$out) {
            self::fail('scopes 只能是 read / write / finance 的组合', 'invalid_arg', 422);
        }
        return implode(',', array_values(array_unique($out)));
    }

    // ---------------- 事件回调 ----------------

    private static function normalizeEvents($raw): string
    {
        $list = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($list as $e) {
            $e = trim((string) $e);
            if ($e === '*') {
                return '*';
            }
            if (!isset(Webhook::EVENTS[$e])) {
                self::fail('未知事件：' . $e . '（可用 GET /api/v1/webhook-events 查）', 'invalid_arg', 422);
            }
            $out[] = $e;
        }
        if (!$out) {
            self::fail('events 不能为空', 'invalid_arg', 422);
        }
        return implode(',', array_values(array_unique($out)));
    }

    private static function findWebhook(int $id, array $auth): array
    {
        $sub = Db::one('SELECT * FROM webhook_subscriptions WHERE id = ?', [$id]);
        if (!$sub) {
            self::fail('回调订阅不存在', 'not_found', 404);
        }
        if (empty($auth['user']['is_super']) && (int) $sub['owner_id'] !== (int) $auth['user']['id']) {
            self::fail('回调订阅不存在', 'not_found', 404);
        }
        return $sub;
    }

    private static function handleWebhookCreate(array $auth): void
    {
        $in = self::input();
        $url = (string) ($in['url'] ?? '');
        if (!filter_var($url, FILTER_VALIDATE_URL) || stripos($url, 'http') !== 0) {
            self::fail('url 必须是 http(s) 完整地址', 'invalid_arg', 422);
        }
        $events = self::normalizeEvents($in['events'] ?? '*');
        $secret = 'whsec_' . bin2hex(random_bytes(24));
        $id = Db::insert(
            'INSERT INTO webhook_subscriptions (owner_id, app_id, url, secret, events, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,NOW(),NOW())',
            [(int) $auth['user']['id'], $in['app_id'] ?? null, $url, $secret, $events, 'active']
        );
        self::audit((int) $auth['user']['id'], 'webhook.create', null, ['id' => $id, 'url' => $url, 'events' => $events]);
        self::ok([
            'id' => $id,
            'url' => $url,
            'events' => $events,
            'secret' => $secret,
            'note' => 'secret 只在这里返回一次，用它校验 X-TLLOS-Signature: t=<ts>,v1=HMAC_SHA256(secret, ts.body)',
        ], null, 201);
    }

    // ---------------- 域名编排（入队，由 root worker 执行） ----------------

    private static function handleDomainAdd(array $auth, int $tenantId): void
    {
        $t = self::findTenant($tenantId, $auth);
        $in = self::input();
        $host = DomainManager::normalize((string) ($in['host'] ?? ''));
        if ($host === null) {
            self::fail('域名格式不合法', 'invalid_arg', 422);
        }
        if (Db::value('SELECT id FROM tenant_domains WHERE host = ?', [$host])) {
            self::fail('域名已被占用：' . $host, 'host_taken', 409);
        }
        $jobId = Db::insert(
            'INSERT INTO platform_jobs (tenant_id, type, payload, status, attempts, created_at, updated_at)
             VALUES (?,?,?,?,0,NOW(),NOW())',
            [$tenantId, 'domain.add', json_encode(['host' => $host, 'skip_cert' => (bool) ($in['skip_cert'] ?? false)], JSON_UNESCAPED_UNICODE), 'pending']
        );
        self::audit((int) $auth['user']['id'], 'tenant.domain.add', $tenantId, ['host' => $host, 'job' => $jobId]);
        self::ok([
            'job_id' => $jobId,
            'tenant_id' => $tenantId,
            'host' => $host,
            'status' => 'pending',
            'note' => '域名绑定由服务器 worker 执行（写 vhost + certbot 签证书），用 GET /api/v1/jobs/' . $jobId . ' 查结果；DNS 需先解析到本机',
        ], null, 202);
    }

    private static function handleDomainRemove(array $auth, int $tenantId, int $domainId): void
    {
        self::findTenant($tenantId, $auth);
        $row = Db::one('SELECT * FROM tenant_domains WHERE id = ? AND tenant_id = ?', [$domainId, $tenantId]);
        if (!$row) {
            self::fail('域名记录不存在', 'not_found', 404);
        }
        if ((int) $row['is_primary'] === 1) {
            self::fail('主域名不能解绑', 'conflict', 409);
        }
        $jobId = Db::insert(
            'INSERT INTO platform_jobs (tenant_id, type, payload, status, attempts, created_at, updated_at)
             VALUES (?,?,?,?,0,NOW(),NOW())',
            [$tenantId, 'domain.remove', json_encode(['domain_id' => $domainId], JSON_UNESCAPED_UNICODE), 'pending']
        );
        self::audit((int) $auth['user']['id'], 'tenant.domain.remove', $tenantId, ['domain_id' => $domainId, 'job' => $jobId]);
        self::ok(['job_id' => $jobId, 'tenant_id' => $tenantId, 'domain_id' => $domainId, 'status' => 'pending'], null, 202);
    }

    // ---------------- 订阅与账单 ----------------

    private static function handleSubscriptionGet(array $auth, int $tenantId): void
    {
        $t = self::findTenant($tenantId, $auth);
        $sub = Db::one('SELECT * FROM tenant_subscriptions WHERE tenant_id = ?', [$tenantId]);
        $plan = $t['plan_id'] ? Db::one('SELECT id, code, name, price_month FROM plans WHERE id = ?', [(int) $t['plan_id']]) : null;
        self::ok([
            'tenant_id' => $tenantId,
            'plan' => $plan,
            'subscription' => $sub,
            'expires_at' => $t['expires_at'] ?? null,
            'days_left' => !empty($t['expires_at']) ? (int) ceil((strtotime((string) $t['expires_at']) - time()) / 86400) : null,
        ]);
    }

    private static function handleSubscriptionRenew(array $auth, int $tenantId): void
    {
        $t = self::findTenant($tenantId, $auth);
        $in = self::input();
        $months = (int) ($in['months'] ?? 1);
        if ($months < 1 || $months > 36) {
            self::fail('months 需在 1–36 之间', 'invalid_arg', 422);
        }
        $plan = $t['plan_id'] ? Db::one('SELECT * FROM plans WHERE id = ?', [(int) $t['plan_id']]) : null;
        if (!$plan) {
            self::fail('该站点没有绑定套餐，先 PATCH /tenants/' . $tenantId . ' 设置 plan_code', 'invalid_arg', 422);
        }

        $sub = Db::one('SELECT * FROM tenant_subscriptions WHERE tenant_id = ?', [$tenantId]);
        $today = date('Y-m-d');
        $start = ($sub && (string) $sub['period_end'] >= $today) ? (string) $sub['period_end'] : $today;
        $end = date('Y-m-d', strtotime($start . ' +' . $months . ' months'));

        if ($sub) {
            Db::run('UPDATE tenant_subscriptions SET plan_id = ?, period_start = ?, period_end = ?, status = "active", updated_at = NOW() WHERE id = ?', [
                (int) $plan['id'], $sub['period_start'], $end, (int) $sub['id'],
            ]);
        } else {
            Db::insert(
                'INSERT INTO tenant_subscriptions (tenant_id, plan_id, period_start, period_end, status, created_at, updated_at) VALUES (?,?,?,?,?,NOW(),NOW())',
                [$tenantId, (int) $plan['id'], $start, $end, 'active']
            );
        }
        Db::run('UPDATE tenants SET expires_at = ?, updated_at = NOW() WHERE id = ?', [$end, $tenantId]);

        $amount = number_format((float) $plan['price_month'] * $months, 2, '.', '');
        $paid = !empty($in['mark_paid']);
        $invId = Db::insert(
            'INSERT INTO tenant_invoices (tenant_id, plan_id, months, amount, status, period_start, period_end, note, created_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())',
            [$tenantId, (int) $plan['id'], $months, $amount, $paid ? 'paid' : 'issued', $start, $end, (string) ($in['note'] ?? '')]
        );
        self::audit((int) $auth['user']['id'], 'tenant.renew', $tenantId, ['months' => $months, 'amount' => $amount, 'invoice' => $invId, 'paid' => $paid]);
        if ($paid) {
            Webhook::emit('invoice.paid', ['tenant_id' => $tenantId, 'invoice_id' => $invId, 'amount' => $amount, 'months' => $months], $tenantId);
        }
        self::ok([
            'tenant_id' => $tenantId,
            'period_end' => $end,
            'months' => $months,
            'amount' => $amount,
            'invoice_id' => $invId,
            'invoice_status' => $paid ? 'paid' : 'issued',
        ], null, 201);
    }

    private static function handleInvoicePay(array $auth, int $invoiceId): void
    {
        $inv = Db::one('SELECT * FROM tenant_invoices WHERE id = ?', [$invoiceId]);
        if (!$inv) {
            self::fail('账单不存在', 'not_found', 404);
        }
        self::findTenant((int) $inv['tenant_id'], $auth);
        if ($inv['status'] === 'paid') {
            self::ok(['invoice_id' => $invoiceId, 'status' => 'paid', 'note' => '已是已付状态']);
            return;
        }
        Db::run('UPDATE tenant_invoices SET status = "paid" WHERE id = ?', [$invoiceId]);
        Webhook::emit('invoice.paid', ['tenant_id' => (int) $inv['tenant_id'], 'invoice_id' => $invoiceId, 'amount' => $inv['amount']], (int) $inv['tenant_id']);
        self::audit((int) $auth['user']['id'], 'invoice.pay', (int) $inv['tenant_id'], ['invoice_id' => $invoiceId, 'amount' => $inv['amount']]);
        self::ok(['invoice_id' => $invoiceId, 'status' => 'paid']);
    }

    // ---------------- 平台用户 ----------------

    private static function handleUserCreate(array $auth): void
    {
        self::requireSuper($auth);
        $in = self::input();
        $name = trim((string) ($in['name'] ?? ''));
        $username = strtolower(trim((string) ($in['username'] ?? '')));
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');

        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
            self::fail('name 需要 2–40 个字', 'invalid_arg', 422);
        }
        if (!preg_match('/^[a-z0-9._-]{2,30}$/', $username)) {
            self::fail('username 需为 2–30 位小写字母数字点划', 'invalid_arg', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::fail('email 格式不对', 'invalid_arg', 422);
        }
        if (strlen($password) < 8) {
            self::fail('password 至少 8 位', 'invalid_arg', 422);
        }
        if (Db::value('SELECT id FROM platform_users WHERE username = ? OR email = ?', [$username, $email])) {
            self::fail('用户名或邮箱已存在', 'conflict', 409);
        }
        $id = Db::insert(
            'INSERT INTO platform_users (name, username, email, password, status, is_super, created_at) VALUES (?,?,?,?,?,?,NOW())',
            [$name, $username, $email, password_hash($password, PASSWORD_DEFAULT), (string) ($in['status'] ?? 'active'), (int) ($in['is_super'] ?? 0)]
        );
        self::audit((int) $auth['user']['id'], 'user.create', null, ['id' => $id, 'username' => $username]);
        self::ok(['id' => $id, 'username' => $username, 'email' => $email], null, 201);
    }

    private static function handleUserUpdate(array $auth, int $id): void
    {
        $isSuper = !empty($auth['user']['is_super']);
        if (!$isSuper && (int) $auth['user']['id'] !== $id) {
            self::fail('只能改自己的资料', 'forbidden', 403);
        }
        $u = Db::one('SELECT * FROM platform_users WHERE id = ?', [$id]);
        if (!$u) {
            self::fail('用户不存在', 'not_found', 404);
        }
        $in = self::input();
        $set = [];
        $args = [];
        if (isset($in['name'])) {
            $set[] = 'name = ?';
            $args[] = trim((string) $in['name']);
        }
        if (isset($in['password']) && (string) $in['password'] !== '') {
            if (strlen((string) $in['password']) < 8) {
                self::fail('password 至少 8 位', 'invalid_arg', 422);
            }
            $set[] = 'password = ?';
            $args[] = password_hash((string) $in['password'], PASSWORD_DEFAULT);
        }
        if ($isSuper) {
            if (isset($in['status'])) {
                if (!in_array((string) $in['status'], ['active', 'disabled'], true)) {
                    self::fail('status 只能是 active / disabled', 'invalid_arg', 422);
                }
                $set[] = 'status = ?';
                $args[] = (string) $in['status'];
            }
            if (isset($in['is_super'])) {
                $set[] = 'is_super = ?';
                $args[] = (int) $in['is_super'];
            }
            if (isset($in['email'])) {
                $email = strtolower(trim((string) $in['email']));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    self::fail('email 格式不对', 'invalid_arg', 422);
                }
                if (Db::value('SELECT id FROM platform_users WHERE email = ? AND id <> ?', [$email, $id])) {
                    self::fail('邮箱已被占用', 'conflict', 409);
                }
                $set[] = 'email = ?';
                $args[] = $email;
            }
        }
        if (!$set) {
            self::fail('没有可更新字段', 'invalid_arg', 422);
        }
        $set[] = 'updated_at = NOW()';
        $args[] = $id;
        Db::run('UPDATE platform_users SET ' . implode(', ', $set) . ' WHERE id = ?', $args);
        if (isset($in['status']) && (string) $in['status'] === 'disabled') {
            Db::run('DELETE FROM platform_api_tokens WHERE user_id = ?', [$id]);
        }
        self::audit((int) $auth['user']['id'], 'user.update', null, ['id' => $id]);
        self::ok(['id' => $id, 'updated' => true]);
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
                'SELECT t.*, u.name AS uname, u.username, u.email, u.status AS user_status, u.is_super, u.last_login_at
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

            $kind = (string) ($row['kind'] ?? 'user');
            $appId = (string) ($row['app_id'] ?? '');
            $quota = 0;
            if ($kind === 'app') {
                $app = Db::one('SELECT id, app_id, status, quota_per_day FROM api_apps WHERE app_id = ?', [$appId]);
                if (!$app || $app['status'] !== 'active') {
                    self::fail('应用不存在或已停用', 'app_disabled', 403);
                }
                $quota = (int) $app['quota_per_day'];
            }

            self::$access['token'] = (int) $row['id'];
            self::$access['uid'] = (int) $row['user_id'];
            Db::run('UPDATE platform_api_tokens SET last_used_at = NOW() WHERE id = ?', [(int) $row['id']]);
            self::$auth = [
                'user' => [
                    'id' => (int) $row['user_id'],
                    'name' => $row['uname'],
                    'username' => $row['username'],
                    'email' => $row['email'],
                    'is_super' => (int) ($row['is_super'] ?? 0),
                    'last_login_at' => $row['last_login_at'],
                ],
                'token_id' => (int) $row['id'],
                'scopes' => (string) $row['scopes'],
                'kind' => $kind,
                'app_id' => $appId !== '' ? $appId : null,
                'quota_per_day' => $quota,
            ];
            return self::$auth;
        }

        $u = App::user();
        if ($u) {
            self::$auth = [
                'user' => $u + ['is_super' => (int) ($u['is_super'] ?? 0)],
                'token_id' => null,
                'scopes' => 'session',
                'kind' => 'session',
                'app_id' => null,
                'quota_per_day' => 0,
            ];
            return self::$auth;
        }

        self::fail('需要登录：请带 Authorization: Bearer <token>', 'unauthorized', 401);
    }

    /** 应用令牌的作用域与配额校验；用户令牌与会话令牌不限制 */
    private static function enforceScope(array $auth, string $method, string $path): void
    {
        if (($auth['kind'] ?? '') !== 'app') {
            return;
        }
        $need = self::scopeOf($method, $path);
        $scopes = array_filter(array_map('trim', explode(',', (string) $auth['scopes'])));
        if (!in_array('*', $scopes, true) && !in_array($need, $scopes, true)) {
            self::fail('应用缺少 ' . $need . ' 作用域', 'insufficient_scope', 403);
        }
        self::countAppCall((string) $auth['app_id'], (int) ($auth['quota_per_day'] ?? 0));
    }

    private static function scopeOf(string $method, string $path): string
    {
        if (str_contains($path, '/invoices') || str_contains($path, '/subscription')) {
            return 'finance';
        }
        return in_array($method, ['GET', 'HEAD'], true) ? 'read' : 'write';
    }

    private static function countAppCall(string $appId, int $quota): void
    {
        if ($appId === '') {
            return;
        }
        $day = date('Y-m-d');
        Db::run('INSERT INTO api_app_usage (app_id, day, calls) VALUES (?,?,1) ON DUPLICATE KEY UPDATE calls = calls + 1', [$appId, $day]);
        if ($quota > 0) {
            $calls = (int) Db::value('SELECT calls FROM api_app_usage WHERE app_id = ? AND day = ?', [$appId, $day]);
            if ($calls > $quota) {
                self::fail('应用今日调用配额已用完（' . $quota . ' 次/天）', 'quota_exceeded', 429);
            }
        }
    }

    private static function requireSuper(array $auth): void
    {
        if (($auth['kind'] ?? '') === 'app') {
            self::fail('应用令牌不允许访问平台管理接口', 'forbidden', 403);
        }
        if (empty($auth['user']['is_super'])) {
            self::fail('需要超级管理员权限', 'forbidden', 403);
        }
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
        if (self::$access) {
            self::$access['note'] = $code;
        }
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
            ['method' => 'ANY', 'path' => '/api/v1/gateway/shop/{path}', 'auth' => true, 'desc' => '统一网关：用平台令牌转发到租户站 /api/v1/*（原始响应透传，含文件下载）'],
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
            ['method' => 'POST', 'path' => '/api/v1/oauth/token', 'auth' => false, 'desc' => '应用凭证换访问令牌（client_credentials）'],
            ['method' => 'GET', 'path' => '/api/v1/apps', 'auth' => true, 'desc' => '开放应用列表'],
            ['method' => 'POST', 'path' => '/api/v1/apps', 'auth' => true, 'desc' => '创建应用（返回 app_secret 一次）'],
            ['method' => 'GET', 'path' => '/api/v1/apps/{app_id}', 'auth' => true, 'desc' => '应用详情'],
            ['method' => 'PATCH', 'path' => '/api/v1/apps/{app_id}', 'auth' => true, 'desc' => '改应用（可 rotate_secret 换密钥）'],
            ['method' => 'DELETE', 'path' => '/api/v1/apps/{app_id}', 'auth' => true, 'desc' => '停用应用并吊销其令牌'],
            ['method' => 'GET', 'path' => '/api/v1/apps/{app_id}/usage', 'auth' => true, 'desc' => '应用每日调用量'],
            ['method' => 'GET', 'path' => '/api/v1/webhook-events', 'auth' => true, 'desc' => '可用事件清单'],
            ['method' => 'GET', 'path' => '/api/v1/webhooks', 'auth' => true, 'desc' => '回调订阅列表'],
            ['method' => 'POST', 'path' => '/api/v1/webhooks', 'auth' => true, 'desc' => '新建回调（返回 secret 一次）'],
            ['method' => 'GET', 'path' => '/api/v1/webhooks/{id}', 'auth' => true, 'desc' => '回调详情'],
            ['method' => 'PATCH', 'path' => '/api/v1/webhooks/{id}', 'auth' => true, 'desc' => '改 url/events/status'],
            ['method' => 'DELETE', 'path' => '/api/v1/webhooks/{id}', 'auth' => true, 'desc' => '删除回调'],
            ['method' => 'POST', 'path' => '/api/v1/webhooks/{id}/test', 'auth' => true, 'desc' => '立即发一条测试事件'],
            ['method' => 'GET', 'path' => '/api/v1/webhooks/{id}/deliveries', 'auth' => true, 'desc' => '投递流水'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/domains', 'auth' => true, 'desc' => '绑定附加域名（入队，worker 执行）'],
            ['method' => 'DELETE', 'path' => '/api/v1/tenants/{id}/domains/{did}', 'auth' => true, 'desc' => '解绑附加域名（入队）'],
            ['method' => 'GET', 'path' => '/api/v1/tenants/{id}/subscription', 'auth' => true, 'desc' => '订阅周期与剩余天数'],
            ['method' => 'POST', 'path' => '/api/v1/tenants/{id}/subscription/renew', 'auth' => true, 'desc' => '续费 N 个月并出账单'],
            ['method' => 'GET', 'path' => '/api/v1/tenants/{id}/invoices', 'auth' => true, 'desc' => '账单列表'],
            ['method' => 'POST', 'path' => '/api/v1/invoices/{id}/pay', 'auth' => true, 'desc' => '标记账单已付并触发 invoice.paid'],
            ['method' => 'GET', 'path' => '/api/v1/jobs', 'auth' => true, 'desc' => '异步任务列表'],
            ['method' => 'GET', 'path' => '/api/v1/jobs/{id}', 'auth' => true, 'desc' => '异步任务详情'],
            ['method' => 'GET', 'path' => '/api/v1/users', 'auth' => true, 'desc' => '平台用户列表'],
            ['method' => 'POST', 'path' => '/api/v1/users', 'auth' => true, 'desc' => '新建平台用户'],
            ['method' => 'PATCH', 'path' => '/api/v1/users/{id}', 'auth' => true, 'desc' => '改平台用户（停用会吊销其令牌）'],
            ['method' => 'POST', 'path' => '/api/v1/plans', 'auth' => true, 'desc' => '新建套餐'],
            ['method' => 'PATCH', 'path' => '/api/v1/plans/{id}', 'auth' => true, 'desc' => '改套餐'],
            ['method' => 'DELETE', 'path' => '/api/v1/plans/{id}', 'auth' => true, 'desc' => '删套餐（有站点在用则拒绝）'],
        ];
    }

    /** 平台层自身的 OpenAPI 3 契约：直接由 endpoints() 生成，与实现同源 */
    private static function spec(): void
    {
        $paths = [];
        $tags = [];
        foreach (self::endpoints() as $e) {
            $p = $e['path'];
            $m = strtolower($e['method']);
            $tag = self::tagOf($p);
            $tags[$tag] = ['name' => $tag];

            $op = [
                'operationId' => $m . '_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($p)), '_'),
                'summary' => $e['desc'],
                'tags' => [$tag],
                'security' => $e['auth'] ? [['bearerAuth' => []]] : [],
                'responses' => [
                    '200' => [
                        'description' => '成功',
                        'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Envelope']]],
                    ],
                    '401' => ['description' => '未鉴权或令牌无效'],
                    '404' => ['description' => '资源不存在'],
                    '422' => ['description' => '参数不合法'],
                ],
                'x-schema-status' => 'pending',
            ];

            if (preg_match_all('/\{(\w+)\}/', $p, $mm)) {
                $op['parameters'] = [];
                foreach ($mm[1] as $name) {
                    $op['parameters'][] = [
                        'name' => $name,
                        'in' => 'path',
                        'required' => true,
                        'schema' => ['type' => ctype_digit($name) || $name === 'id' ? 'integer' : 'string'],
                    ];
                }
            }

            if (in_array($m, ['post', 'patch', 'put'], true)) {
                $op['requestBody'] = [
                    'required' => false,
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/GenericPayload']]],
                ];
            }

            // ANY 是内部记账用的通配方法，OpenAPI 不认，展开成五个真实方法
            $methods = $m === 'any' ? ['get', 'post', 'put', 'patch', 'delete'] : [$m];
            foreach ($methods as $mm) {
                $op2 = $op;
                $op2['operationId'] = $mm . '_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($p)), '_');
                if (in_array($mm, ['post', 'put', 'patch'], true) && !isset($op2['requestBody'])) {
                    $op2['requestBody'] = [
                        'required' => false,
                        'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/GenericPayload']]],
                    ];
                }
                $paths[$p][$mm] = $op2;
            }
        }
        ksort($paths);

        $spec = [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'TLLOS 平台 API',
                'version' => self::VERSION,
                'description' => '平台控制台（app.tllos.com）的 JSON 接口。本契约由 endpoints() 直接生成，与实现同源；请求/响应字段标注进行中（x-schema-status=pending）。',
            ],
            'servers' => [['url' => 'https://app.tllos.com', 'description' => '线上']],
            'tags' => array_values($tags),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                ],
                'schemas' => [
                    'Envelope' => [
                        'type' => 'object',
                        'properties' => [
                            'ok' => ['type' => 'boolean'],
                            'data' => ['nullable' => true, 'description' => '成功时的业务数据'],
                            'meta' => ['type' => 'object', 'description' => '分页等元信息'],
                            'error' => [
                                'type' => 'object',
                                'properties' => [
                                    'code' => ['type' => 'string'],
                                    'message' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                    'GenericPayload' => ['type' => 'object', 'additionalProperties' => true, 'description' => '字段以各接口说明为准'],
                ],
            ],
        ];

        echo json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    private static function tagOf(string $path): string
    {
        if (str_contains($path, '/webhook')) {
            return '事件回调';
        }
        if (str_contains($path, '/apps') || str_contains($path, '/oauth')) {
            return '开放应用';
        }
        if (str_contains($path, '/tenants')) {
            return '站点';
        }
        if (str_contains($path, '/tokens') || str_contains($path, '/auth')) {
            return '身份与令牌';
        }
        if (str_contains($path, '/plans')) {
            return '套餐';
        }
        if (str_contains($path, '/invoices') || str_contains($path, '/subscription')) {
            return '订阅与账单';
        }
        if (str_contains($path, '/jobs')) {
            return '任务';
        }
        if (str_contains($path, '/users')) {
            return '平台用户';
        }
        if (str_contains($path, '/audit-logs')) {
            return '审计';
        }
        return '系统';
    }
}
