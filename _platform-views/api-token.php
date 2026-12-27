<?php

/**
 * 平台 API 令牌签发/吊销 CLI（只能在服务器上以 root 运行）。
 *
 * 签发：php8.2 bin/api-token.php --user=账号 --name=用途 [--days=365]
 * 列表：php8.2 bin/api-token.php --list
 * 吊销：php8.2 bin/api-token.php --revoke=令牌ID
 */

declare(strict_types=1);

use Tllos\App;
use Tllos\Db;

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

$opt = [];
foreach ($argv as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) {
        $opt[$m[1]] = $m[2] ?? '1';
    }
}

if (isset($opt['list'])) {
    $rows = Db::all('SELECT t.id, t.user_id, u.username, t.name, t.last_used_at, t.expires_at, t.created_at
                     FROM platform_api_tokens t LEFT JOIN platform_users u ON u.id = t.user_id
                     ORDER BY t.id DESC');
    if (!$rows) {
        echo "（暂无令牌）\n";
        exit(0);
    }
    printf("%-4s %-6s %-12s %-20s %-20s %-20s\n", 'ID', '用户', '用途', '最后使用', '过期', '创建');
    foreach ($rows as $r) {
        printf("%-4s %-6s %-12s %-20s %-20s %-20s\n", $r['id'], $r['username'], $r['name'], $r['last_used_at'] ?: '-', $r['expires_at'] ?: '-', $r['created_at']);
    }
    exit(0);
}

if (isset($opt['revoke'])) {
    $n = Db::run('DELETE FROM platform_api_tokens WHERE id = ?', [(int) $opt['revoke']]);
    echo $n ? "已吊销 #{$opt['revoke']}\n" : "没找到 #{$opt['revoke']}\n";
    exit(0);
}

$account = $opt['user'] ?? '';
if ($account === '') {
    fwrite(STDERR, "用法：php8.2 bin/api-token.php --user=账号 [--name=用途] [--days=365]\n");
    exit(1);
}

$u = Db::one('SELECT * FROM platform_users WHERE email = ? OR username = ? LIMIT 1', [$account, $account]);
if (!$u) {
    fwrite(STDERR, "账号不存在：$account\n");
    exit(1);
}
if ($u['status'] !== 'active') {
    fwrite(STDERR, "账号已停用\n");
    exit(1);
}

$name = $opt['name'] ?? 'cli';
$days = max(1, min(3650, (int) ($opt['days'] ?? 365)));
$plain = 'tllos_pat_' . bin2hex(random_bytes(24));

$id = Db::insert(
    'INSERT INTO platform_api_tokens (user_id, name, token_hash, scopes, expires_at, created_at) VALUES (?,?,?,?,?,NOW())',
    [(int) $u['id'], $name, hash('sha256', $plain), '*', date('Y-m-d H:i:s', time() + $days * 86400)]
);

echo "已签发令牌 #{$id}（用户 {$u['username']}，{$days} 天有效）\n";
echo "TOKEN={$plain}\n";
echo "用法：curl -H \"Authorization: Bearer {$plain}\" https://app.tllos.com/api/v1/tenants\n";
