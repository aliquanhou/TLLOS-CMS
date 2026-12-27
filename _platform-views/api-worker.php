<?php

/**
 * 平台 API 异步处理器（root cron，每分钟一次）。
 *
 *   1. 处理 platform_jobs：域名绑定/解绑等需要写 /etc/nginx 与跑 certbot 的活
 *   2. 投递到期的 webhook 事件
 *
 * 手动跑一次：php8.2 bin/api-worker.php
 * 只看不写：  php8.2 bin/api-worker.php --dry
 */

declare(strict_types=1);

use Tllos\App;
use Tllos\Db;
use Tllos\DomainManager;
use Tllos\Webhook;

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

$dry = in_array('--dry', $argv, true);

if (!$dry) {
    $lockFile = $basePath . '/logs/api-worker.lock';
    $lock = fopen($lockFile, 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        fwrite(STDERR, '[' . date('c') . "] 已有 api-worker 在跑，跳过\n");
        exit(0);
    }
}

$tag = '[' . date('c') . '] ';

// ---------- 1. 平台任务 ----------
$jobs = Db::all('SELECT * FROM platform_jobs WHERE status = "pending" ORDER BY id ASC LIMIT 10');
foreach ($jobs as $job) {
    echo $tag . "任务 #{$job['id']} {$job['type']}\n";
    if ($dry) {
        continue;
    }
    Db::run('UPDATE platform_jobs SET status = "running", attempts = attempts + 1, updated_at = NOW() WHERE id = ?', [(int) $job['id']]);
    $payload = json_decode((string) $job['payload'], true) ?: [];
    try {
        $tenant = $job['tenant_id'] ? Db::one('SELECT * FROM tenants WHERE id = ?', [(int) $job['tenant_id']]) : null;
        switch ($job['type']) {
            case 'domain.add':
                if (!$tenant) {
                    throw new RuntimeException('租户不存在');
                }
                $r = DomainManager::add($tenant, (string) ($payload['host'] ?? ''), (bool) ($payload['skip_cert'] ?? false));
                Webhook::emit('tenant.domain_added', ['tenant_id' => (int) $tenant['id'], 'slug' => $tenant['slug'], 'domain' => $r], (int) $tenant['id']);
                echo $tag . "  已绑定 {$r['host']}（ssl=" . ($r['ssl'] ? 'yes' : 'no') . "）\n";
                break;

            case 'domain.remove':
                if (!$tenant) {
                    throw new RuntimeException('租户不存在');
                }
                $r = DomainManager::remove($tenant, (int) ($payload['domain_id'] ?? 0));
                Webhook::emit('tenant.domain_removed', ['tenant_id' => (int) $tenant['id'], 'slug' => $tenant['slug'], 'domain' => $r], (int) $tenant['id']);
                echo $tag . "  已解绑 {$r['host']}\n";
                break;

            default:
                throw new RuntimeException('未知任务类型：' . $job['type']);
        }
        Db::run('UPDATE platform_jobs SET status = "done", error = NULL, updated_at = NOW() WHERE id = ?', [(int) $job['id']]);
    } catch (Throwable $e) {
        echo $tag . '  失败：' . $e->getMessage() . "\n";
        Db::run('UPDATE platform_jobs SET status = "failed", error = ?, updated_at = NOW() WHERE id = ?', [mb_substr($e->getMessage(), 0, 2000), (int) $job['id']]);
    }
}

// ---------- 2. webhook 投递 ----------
if (!$dry) {
    [$ok, $fail] = Webhook::deliverDue(30);
    if ($ok + $fail > 0) {
        echo $tag . "webhook 投递：成功 {$ok}，失败 {$fail}\n";
    }
    @file_put_contents($basePath . '/logs/api-worker.heartbeat', date('c'));
}

echo $tag . "完成\n";
