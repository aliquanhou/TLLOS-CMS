<?php

declare(strict_types=1);

namespace Tllos;

/**
 * 附加域名编排：一个附加域名 = 一个独立 server 块 + 一张独立证书。
 *
 * 为什么不用多域名共用一个 server 块：那样只能用主域证书，附加域名会报证书不匹配；
 * 而且一个域名出问题不该影响整站。独立块 + 独立证书，单个失败只回滚自己。
 *
 * 只能由 root 的 worker 调用（写 /etc/nginx、跑 certbot），web 进程不直接调。
 */
class DomainManager
{
    /** 归一化 + 校验，返回 null 表示不合法 */
    public static function normalize(string $host): ?string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('#^https?://#', '', $host);
        $host = rtrim((string) $host, '/');
        if ($host === '' || strlen($host) > 190) {
            return null;
        }
        if (!preg_match('/^(?=.{3,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host)) {
            return null;
        }
        return $host;
    }

    public static function confKey(string $host): string
    {
        return preg_replace('/[^a-z0-9]+/', '-', $host) ?: 'alias';
    }

    /** 平台自身与保留域名，不允许被租户占用 */
    private static function reservedHosts(): array
    {
        return array_filter([
            (string) App::cfg('app.url') ? (string) parse_url((string) App::cfg('app.url'), PHP_URL_HOST) : null,
            'app.' . App::cfg('saas.base_domain'),
            'www.' . App::cfg('saas.base_domain'),
            (string) App::cfg('saas.base_domain'),
        ]);
    }

    /**
     * 绑定附加域名：写 80-only → certbot 签发 → 写 443 → reload。
     * 任何一步失败都回滚（删配置 + 删记录），不留半成品。
     */
    public static function add(array $tenant, string $rawHost, bool $skipCert = false): array
    {
        $host = self::normalize($rawHost);
        if ($host === null) {
            throw new \RuntimeException('域名格式不合法：' . $rawHost);
        }
        if (in_array($host, self::reservedHosts(), true)) {
            throw new \RuntimeException('这是平台保留域名，不能绑定到租户：' . $host);
        }
        if (Db::value('SELECT id FROM tenant_domains WHERE host = ?', [$host])) {
            throw new \RuntimeException('域名已被占用：' . $host);
        }

        $root = (string) $tenant['runtime_path'];
        if ($root === '' || !is_dir($root . '/public')) {
            throw new \RuntimeException('租户运行目录不存在：' . $root);
        }

        $key = self::confKey($host);
        Nginx::writeAliasHttpOnly($key, $host);
        Nginx::reload();

        $id = Db::insert(
            'INSERT INTO tenant_domains (tenant_id, host, is_primary, created_at, updated_at) VALUES (?,?,0,NOW(),NOW())',
            [(int) $tenant['id'], $host]
        );

        if ($skipCert) {
            return ['id' => $id, 'host' => $host, 'ssl' => false, 'conf_key' => $key];
        }

        try {
            self::issueCert($host);
            Nginx::writeAliasFull($key, $host, $root . '/public', 'alias-' . $key);
            Nginx::reload();
        } catch (\Throwable $e) {
            Nginx::removeAlias($key);
            try {
                Nginx::reload();
            } catch (\Throwable $e2) {
                // reload 失败也继续回滚记录
            }
            Db::run('DELETE FROM tenant_domains WHERE id = ?', [$id]);
            throw new \RuntimeException('证书或配置失败，已回滚：' . $e->getMessage());
        }

        Db::run('UPDATE tenant_domains SET verified_at = NOW(), ssl_issued_at = NOW(), updated_at = NOW() WHERE id = ?', [$id]);
        return ['id' => $id, 'host' => $host, 'ssl' => true, 'conf_key' => $key];
    }

    /** 解绑附加域名：删配置 → reload → 删记录。主域不允许解绑。 */
    public static function remove(array $tenant, int $domainId): array
    {
        $row = Db::one('SELECT * FROM tenant_domains WHERE id = ? AND tenant_id = ?', [$domainId, (int) $tenant['id']]);
        if (!$row) {
            throw new \RuntimeException('域名记录不存在');
        }
        if ((int) $row['is_primary'] === 1) {
            throw new \RuntimeException('主域名不能解绑，要换主域请先绑定新域名再改主域标记');
        }
        $key = self::confKey((string) $row['host']);
        Nginx::removeAlias($key);
        Nginx::reload();
        Db::run('DELETE FROM tenant_domains WHERE id = ?', [$domainId]);
        return ['id' => $domainId, 'host' => $row['host'], 'removed' => true];
    }

    private static function issueCert(string $host): void
    {
        $acme = App::cfg('nginx.acme_root');
        Files::mkdir($acme . '/.well-known/acme-challenge');
        Shell::run('chown -R www-data:www-data ' . escapeshellarg($acme));

        $cmd = sprintf(
            '%s certonly --webroot -w %s -d %s --non-interactive --agree-tos -m %s --no-eff-email',
            escapeshellarg(App::cfg('saas.certbot_bin')),
            escapeshellarg($acme),
            escapeshellarg($host),
            escapeshellarg(App::cfg('saas.certbot_email'))
        );
        [$code, $out] = Shell::run($cmd);
        if ($code !== 0) {
            throw new \RuntimeException("certbot 签发失败：\n" . $out);
        }
    }
}
