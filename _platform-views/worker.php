<?php

/**
 * 开通队列处理器。
 *
 * 由 root 的 cron 每分钟跑一次：
 *   * * * * * php /var/www/saas/bin/worker.php >> /var/www/saas/logs/worker.log 2>&1
 *
 * 手动跑单个租户：
 *   php /var/www/saas/bin/worker.php --id=12
 */

declare(strict_types=1);

use Tllos\App;
use Tllos\Db;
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

// 单实例锁，避免两次 cron 撞车
$lockFile = $basePath . '/logs/worker.lock';
$lock = fopen($lockFile, 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, '[' . date('c') . "] 已有 worker 在运行，跳过\n");
    exit(0);
}

$onlyId = null;
$skipCert = false;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--id=')) {
        $onlyId = (int) substr($arg, 5);
    }
    if ($arg === '--skip-cert') {
        $skipCert = true;
    }
}

$sql = 'SELECT * FROM tenants WHERE status = "provisioning"';
$args = [];
if ($onlyId) {
    $sql = 'SELECT * FROM tenants WHERE id = ?';
    $args = [$onlyId];
}
$rows = Db::all($sql . ' ORDER BY id ASC LIMIT 5', $args);

if (!$rows) {
    flock($lock, LOCK_UN);
    exit(0);
}

foreach ($rows as $t) {
    $domain = Db::one(
        'SELECT * FROM tenant_domains WHERE tenant_id = ? ORDER BY is_primary DESC, id ASC LIMIT 1',
        [$t['id']]
    );
    $t['host'] = $domain['host'] ?? ($t['slug'] . '.' . App::cfg('saas.base_domain'));

    echo '[' . date('c') . "] 开始开通 #{$t['id']} {$t['slug']} ({$t['host']})\n";

    $password = $t['admin_password_enc'] ? App::dec($t['admin_password_enc']) : Provisioner::randomPassword();
    if (!$password) {
        $password = Provisioner::randomPassword();
    }

    try {
        $p = new Provisioner($t);
        $p->provision($password, $skipCert);

        Db::run('UPDATE tenant_domains SET verified_at = NOW(), ssl_issued_at = NOW() WHERE tenant_id = ?', [$t['id']]);
        Db::run('UPDATE tenants SET admin_password_enc = ? WHERE id = ?', [App::enc($password), $t['id']]);

        echo '[' . date('c') . "] ✓ 完成 #{$t['id']}\n";
        \Tllos\Webhook::emit('tenant.provisioned', [
            'tenant_id' => (int) $t['id'],
            'slug' => $t['slug'],
            'name' => $t['name'],
            'host' => $t['host'],
        ], (int) $t['id']);
    } catch (\Throwable $e) {
        $msg = $e->getMessage();
        Db::run('UPDATE tenants SET status = "failed", last_error = ? WHERE id = ?', [$msg, $t['id']]);
        echo '[' . date('c') . "] ✗ 失败 #{$t['id']}: {$msg}\n";
        \Tllos\Webhook::emit('tenant.failed', [
            'tenant_id' => (int) $t['id'],
            'slug' => $t['slug'],
            'error' => mb_substr($msg, 0, 500),
        ], (int) $t['id']);
    }
}

flock($lock, LOCK_UN);
fclose($lock);
