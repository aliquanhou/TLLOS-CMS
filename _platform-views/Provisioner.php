<?php

namespace Tllos;

/**
 * 租户开通编排。
 *
 * 一次调用把「一条 tenants 记录」变成「一个能打开、能登后台的站点」。
 * 每个租户 = 独立库 + 独立 storage + 独立 .env + 独立 vhost，共享一份 CMS 代码。
 */
class Provisioner
{
    private array $t;
    private string $slug;
    private string $cms;
    private string $root;
    private array $log = [];

    public function __construct(array $tenantRow)
    {
        $this->t    = $tenantRow;
        $this->slug = $tenantRow['slug'];
        $this->cms  = rtrim(App::cfg('saas.cms_path'), '/');
        $default    = rtrim(App::cfg('saas.tenant_root'), '/') . '/' . $this->slug;
        // 接管的历史站点自带站点根，不再落到 tenants/{slug}
        $this->root = !empty($tenantRow['runtime_path'])
            ? rtrim($tenantRow['runtime_path'], '/')
            : $default;
    }

    /** 接管来的历史站点：目录、库、vhost 都是既有的，平台只做登记与查看 */
    public function isAdopted(): bool
    {
        return ($this->t['origin'] ?? 'provisioned') === 'adopted';
    }

    public function dir(): string
    {
        return $this->root;
    }

    /**
     * 租户库名。
     * 平台开通的站是 tenant_{slug}，但接管来的站沿用既有库（shop 用的是 tllos_mall），
     * 不能一律按前缀拼，否则备份/删除会指向一个不存在的库——备份变空、删除删错。
     */
    public function dbName(): string
    {
        $stored = trim((string) ($this->t['db_name'] ?? ''));
        if ($stored !== '') {
            return $stored;
        }
        return App::cfg('saas.db_prefix') . $this->slug;
    }

    public function adminPassword(): string
    {
        if (!empty($this->t['admin_password_enc'])) {
            return App::dec($this->t['admin_password_enc']);
        }
        return self::randomPassword();
    }

    public static function randomPassword(int $len = 14): string
    {
        $alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $out;
    }

    /**
     * slug 规则：小写字母开头，只含小写字母/数字/连字符，3–24 位，不用保留字
     */
    public static function validateSlug(string $slug): ?string
    {
        if (!preg_match('/^[a-z][a-z0-9-]{2,23}$/', $slug)) {
            return '标识只能是 3–24 位小写字母、数字或连字符，且以字母开头';
        }
        if (str_contains($slug, '--') || str_ends_with($slug, '-')) {
            return '标识不能有连续连字符，也不能以连字符结尾';
        }
        $reserved = ['www','app','api','admin','console','mail','smtp','imap','ftp','ns1','ns2','dns','cdn','static','assets','media','img','file','files','download','upload','test','demo','dev','staging','beta','shop','mall','blog','news','help','support','billing','pay','status','monitor','git','mysql','db','redis','cache','queue','cron','job','internal','private','secure','vpn','gateway','proxy','root','system','sys','tllos','cms','saas','my','account','auth'];
        if (in_array($slug, $reserved, true)) {
            return '「' . $slug . '」是系统保留标识，换一个';
        }
        return null;
    }

    // ================= 主流程 =================

    public function provision(string $adminPassword, bool $skipCert = false): void
    {
        $steps = [
            '建数据库'     => fn() => $this->createDatabase(),
            '建目录'       => fn() => $this->createDirectories(),
            '链接静态资源' => fn() => $this->linkAssets(),
            '写环境配置'   => fn() => $this->writeEnv(),
            '写入口脚本'   => fn() => $this->writeEntryScripts(),
            '安装站点'     => fn() => $this->installCms($adminPassword),
            '设置权限'     => fn() => $this->fixPermissions(),
        ];

        foreach ($steps as $name => $fn) {
            $this->say("▶ {$name}");
            $fn();
            $this->say("  ✓ {$name}");
        }

        // 证书这一段失败不算开通失败：站点在 HTTP 下依然可用，把原因留在 last_error 等补签
        $certError = null;
        try {
            $this->say('▶ 写 nginx（HTTP）');
            $this->stageHttpOnly();
            $this->say('  ✓ 写 nginx（HTTP）');

            if ($skipCert) {
                $certError = '未申请证书（跳过签发，站点暂时只能走 HTTP）';
                $this->say('  ! 跳过证书签发');
            } else {
                $this->say('▶ 签发证书');
                $this->issueCert();
                $this->say('  ✓ 签发证书');

                $this->say('▶ 启用 HTTPS');
                $this->stageFull();
                $this->say('  ✓ 启用 HTTPS');
            }
        } catch (\Throwable $e) {
            $certError = $e->getMessage();
            $this->say('  ! HTTPS 未完成：' . $certError);
        }

        Db::run(
            'UPDATE tenants SET status = "active", provisioned_at = NOW(), last_error = ?,
                    admin_password_enc = ?, db_name = ?, runtime_path = ?, vhost_name = ? WHERE id = ?',
            [
                $certError,
                App::enc($adminPassword),
                $this->dbName(),
                $this->root,
                'tenant-' . $this->slug . '.conf',
                $this->t['id'],
            ]
        );
        $this->refreshStorage();

        // 开通自检：配置写完不等于站能打开。这里真发一次带 SNI 的请求，
        // 失败只记录不中断（证书没签成时 HTTP 仍可用，不该判开通失败）。
        $h = $this->health();
        if ($h['ok']) {
            $this->say("  ✓ 自检通过：HTTP {$h['code']} / {$h['ms']}ms");
        } else {
            $this->say("  ! 自检未通过：HTTP {$h['code']}（站点可能需要在 HTTP 下访问或稍候重试）");
        }

        $this->say($certError ? '  ✓ 开通完成（HTTPS 待补签）' : '  ✓ 开通完成');
    }

    // ================= 各步骤 =================

    private function createDatabase(): void
    {
        $db = $this->dbName();
        if (!preg_match('/^[a-z0-9_]+$/', $db)) {
            throw new \RuntimeException('库名不合法：' . $db);
        }
        $host = App::cfg('saas.db.host');
        $port = App::cfg('saas.db.port');
        $pdo = new \PDO(
            "mysql:host={$host};port={$port};charset=utf8mb4",
            App::cfg('saas.db.user'),
            App::cfg('saas.db.pass'),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    private function createDirectories(): void
    {
        foreach ([
            '',
            '/public',
            // 用户上传的图片必须落在租户自己的目录里。历史上 images 被软链到共享母本，
            // 结果 A 租户能直接读到 B 租户的图，而且图片全压在代码目录里删站带不走。
            '/public/images',
            '/storage/app/public',
            '/storage/app/private',
            '/storage/framework/cache/data',
            '/storage/framework/sessions',
            '/storage/framework/views',
            '/storage/logs',
        ] as $sub) {
            Files::mkdir($this->root . $sub);
        }
    }

    private function linkAssets(): void
    {
        $shared = $this->cms . '/public';
        // images 是用户上传区，必须每租户独立，不能共享
        $skip = ['index.php', 'index.html', 'storage', 'images', 'sitemap.xml', 'robots.txt', '.htaccess'];
        $target = $this->root . '/public';

        foreach (scandir($shared) as $item) {
            if ($item === '.' || $item === '..' || in_array($item, $skip, true)) {
                continue;
            }
            $link = $target . '/' . $item;
            if (is_link($link) || file_exists($link)) {
                continue;
            }
            symlink($shared . '/' . $item, $link);
        }

        $storageLink = $target . '/storage';
        if (!is_link($storageLink) && !file_exists($storageLink)) {
            symlink('../storage/app/public', $storageLink);
        }
    }

    private function writeEnv(): void
    {
        $tplFile = $this->cms . '/.env.example';
        $tpl = is_file($tplFile) ? file_get_contents($tplFile) : "APP_NAME=Laravel\nAPP_ENV=production\n";

        $host = $this->host();
        $db = $this->dbName();

        $over = [
            'APP_NAME'          => '"' . str_replace('"', '', $this->t['name']) . '"',
            'APP_ENV'           => 'production',
            'APP_KEY'           => 'base64:' . base64_encode(random_bytes(32)),
            'APP_DEBUG'         => 'false',
            'APP_TIMEZONE'      => 'Asia/Shanghai',
            'APP_URL'           => 'https://' . $host,
            'APP_LOCALE'        => 'zh_CN',
            'APP_FALLBACK_LOCALE' => 'zh_CN',
            'LOG_LEVEL'         => 'warning',
            'DB_CONNECTION'     => 'mysql',
            'DB_HOST'           => App::cfg('saas.db.host'),
            'DB_PORT'           => App::cfg('saas.db.port'),
            'DB_DATABASE'       => $db,
            'DB_USERNAME'       => App::cfg('saas.db.user'),
            'DB_PASSWORD'       => '"' . App::cfg('saas.db.pass') . '"',
            // 会话与缓存全部落在本租户自己的 storage，零共享、零串号
            'SESSION_DRIVER'    => 'file',
            'SESSION_LIFETIME'  => '4320',
            'SESSION_ENCRYPT'   => 'false',
            'FILESYSTEM_DISK'   => 'local',
            'QUEUE_CONNECTION'  => 'sync',
            'CACHE_STORE'       => 'file',
            'CACHE_PREFIX'      => $this->slug . '_',
            'TLLOS_TENANT'      => $this->slug,
        ];

        $lines = preg_split("/\r\n|\n|\r/", $tpl);
        $done = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^([A-Z][A-Z0-9_]*)=/', $line, $m) && array_key_exists($m[1], $over)) {
                $lines[$i] = $m[1] . '=' . $over[$m[1]];
                $done[$m[1]] = true;
            }
        }
        $extra = '';
        foreach ($over as $k => $v) {
            if (!isset($done[$k])) {
                $extra .= $k . '=' . $v . "\n";
            }
        }

        $body = implode("\n", $lines) . "\n" . $extra;
        Files::put($this->root . '/.env', $body, 0640);
    }

    private function writeEntryScripts(): void
    {
        $cms = $this->cms;

        $index = <<<PHP
<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

\$appBase = '{$cms}';

if (file_exists(\$m = dirname(__DIR__).'/storage/framework/maintenance.php')) {
    require \$m;
}

require \$appBase.'/vendor/autoload.php';

\$app = require_once \$appBase.'/bootstrap/app.php';

// 本租户的 .env 与 storage —— 不碰共享 CMS 代码，只改运行时路径
\$app->useEnvironmentPath(dirname(__DIR__));
\$app->useStoragePath(dirname(__DIR__).'/storage');

\$app->handleRequest(Request::capture());
PHP;

        $artisan = <<<PHP
#!/usr/bin/env php
<?php

define('LARAVEL_START', microtime(true));

\$appBase = '{$cms}';

require \$appBase.'/vendor/autoload.php';

\$app = require_once \$appBase.'/bootstrap/app.php';

\$app->useEnvironmentPath(__DIR__);
\$app->useStoragePath(__DIR__.'/storage');

\$status = \$app->handleCommand(new Symfony\Component\Console\Input\ArgvInput);

exit(\$status);
PHP;

        Files::put($this->root . '/public/index.php', $index, 0644);
        Files::put($this->root . '/artisan', $artisan, 0755);
    }

    private function installCms(string $adminPassword): void
    {
        $cmd = sprintf(
            '%s %s tllos:install --admin=admin --password=%s --site-name=%s --force',
            escapeshellarg(App::cfg('saas.php_bin')),
            escapeshellarg($this->root . '/artisan'),
            escapeshellarg($adminPassword),
            escapeshellarg($this->t['name'])
        );
        [$code, $out] = Shell::run($cmd, $this->root);
        if ($code !== 0) {
            throw new \RuntimeException("安装失败（退出码 {$code}）：\n" . $out);
        }
    }

    private function fixPermissions(): void
    {
        Shell::run('chown -R www-data:www-data ' . escapeshellarg($this->root . '/storage'));
        Shell::run('chmod -R 775 ' . escapeshellarg($this->root . '/storage'));
        Shell::run('chown root:www-data ' . escapeshellarg($this->root . '/.env'));
        Shell::run('chmod 640 ' . escapeshellarg($this->root . '/.env'));
        Shell::run('chown -R www-data:www-data ' . escapeshellarg($this->root . '/public'));
    }

    private function stageHttpOnly(): void
    {
        Nginx::writeHttpOnly($this->slug, $this->host());
        Nginx::reload();
    }

    private function issueCert(): void
    {
        $acme = App::cfg('nginx.acme_root');
        Files::mkdir($acme . '/.well-known/acme-challenge');
        Shell::run('chown -R www-data:www-data ' . escapeshellarg($acme));

        $cmd = sprintf(
            '%s certonly --webroot -w %s -d %s --non-interactive --agree-tos -m %s --no-eff-email',
            escapeshellarg(App::cfg('saas.certbot_bin')),
            escapeshellarg($acme),
            escapeshellarg($this->host()),
            escapeshellarg(App::cfg('saas.certbot_email'))
        );
        [$code, $out] = Shell::run($cmd);
        if ($code !== 0) {
            throw new \RuntimeException("证书签发失败：\n" . $out);
        }
    }

    private function stageFull(): void
    {
        Nginx::writeFull($this->slug, $this->host(), $this->root . '/public');
        Nginx::reload();
    }

    public function host(): string
    {
        return $this->t['host'] ?? ($this->slug . '.' . App::cfg('saas.base_domain'));
    }

    // ================= 生命周期 =================

    /**
     * 暂停：只放一个标记文件，由 nginx 直接返回 503。
     * 不动入口脚本、不改代码、不 reload，可逆，对托管进来的生产站也安全。
     */
    public function suspend(): void
    {
        Files::put($this->root . '/.suspended', 'suspended at ' . date('c') . PHP_EOL, 0644);
        Db::run('UPDATE tenants SET status = "suspended" WHERE id = ?', [$this->t['id']]);
    }

    public function resume(): void
    {
        @unlink($this->root . '/.suspended');
        Db::run('UPDATE tenants SET status = "active" WHERE id = ?', [$this->t['id']]);
    }

    public function destroy(): void
    {
        $db = $this->dbName();

        // 先备份再删库，避免误操作丢数据
        $backupDir = '/var/www/backups/tenants';
        Files::mkdir($backupDir);
        $dump = sprintf('%s/%s-%s.sql.gz', $backupDir, $this->slug, date('Ymd-His'));
        Shell::run(sprintf(
            'mysqldump %s--single-transaction --default-character-set=utf8mb4 %s 2>/dev/null | gzip > %s',
            $this->dumpAuth(),
            escapeshellarg($db),
            escapeshellarg($dump)
        ));
        $dumpOk = is_file($dump) && filesize($dump) > 0;
        if (!$dumpOk) {
            throw new \RuntimeException('备份失败，已中止删除以免数据丢失');
        }

        // 先停服再删目录：删目录的那一瞬间若还有请求在跑，php-fpm 会把 session
        // 重新写回 storage，导致 rm -rf 删完又被建回来（实测残留过一个 storage 目录）。
        $susp = $this->root . '/.suspended';
        if (is_dir($this->root)) {
            @file_put_contents($susp, 'destroying ' . date('c') . PHP_EOL);
        }

        Nginx::remove($this->slug);
        Nginx::reload();

        // 注意：is_dir 会命中 PHP 的 stat 缓存，刚被 rm 掉的目录在本进程里仍报「存在」，
        // 不 clearstatcache 就会误判成删除失败（实测把状态卡在 active、库也没删）。
        clearstatcache(true, $this->root);
        $removed = !is_dir($this->root);
        for ($i = 0; $i < 3 && !$removed; $i++) {
            Shell::run(sprintf('rm -rf %s', escapeshellarg($this->root)));
            clearstatcache(true, $this->root);
            $removed = !is_dir($this->root);
            if (!$removed) {
                usleep(300000);
            }
        }
        // 删不干净就不动数据库：库还在，随时可以重试或人工收拾
        if (!$removed) {
            throw new \RuntimeException('站点目录删除失败：' . $this->root . '（数据库尚未删除，可重试）');
        }

        $host = App::cfg('saas.db.host');
        $port = App::cfg('saas.db.port');
        $pdo = new \PDO("mysql:host={$host};port={$port};charset=utf8mb4", App::cfg('saas.db.user'), App::cfg('saas.db.pass'));
        $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");

        // 释放域名占用，否则这个域名永远被已删租户占着，同名站再也建不起来
        Db::run('DELETE FROM tenant_domains WHERE tenant_id = ?', [$this->t['id']]);
        // slug 上有唯一索引，不把名字改掉就永远占着，删掉的站无法同名重建。
        // 加 #id 后缀既释放原名，又保留历史记录可追溯。
        Db::run(
            'UPDATE tenants SET slug = CONCAT(slug, "#", id), status = "deleted" WHERE id = ?',
            [$this->t['id']]
        );
    }

    /**
     * mysqldump 的凭据参数。
     * php-fpm 以 www-data 运行，连不上 root 的 socket 认证，必须显式给账号。
     * 凭据文件 root:www-data 640，只有平台进程能读。
     */
    private function dumpAuth(): string
    {
        $f = '/var/www/tllos/_saas/platform/.my.cnf';
        return is_file($f) ? '--defaults-extra-file=' . escapeshellarg($f) . ' ' : '';
    }

    /**
     * 立即打包备份：数据库 dump + storage 目录，只写备份区，绝不触碰线上站点。
     * 这是「改坏了能退回去」的落地手段，对自建租户和接管租户一视同仁。
     */
    public function backup(): array
    {
        $db  = $this->dbName();
        $dir = '/var/www/backups/tenants/' . $this->slug . '-' . date('Ymd-His');
        Files::mkdir($dir);

        $sql  = $dir . '/db.sql.gz';
        $errF = $dir . '/dump.err';
        Shell::run(sprintf(
            'mysqldump %s--single-transaction --default-character-set=utf8mb4 --routines --triggers %s 2>%s | gzip > %s',
            $this->dumpAuth(),
            escapeshellarg($db),
            escapeshellarg($errF),
            escapeshellarg($sql)
        ), null, null, true);
        if (!is_file($sql) || filesize($sql) < 1024) {
            $msg = is_file($errF) ? trim((string) file_get_contents($errF)) : '';
            @unlink($errF);
            throw new \RuntimeException('数据库备份失败：' . ($msg !== '' ? $msg : 'dump 文件为空（mysqldump 无输出）'));
        }
        @unlink($errF);

        $tar     = $dir . '/storage.tar.gz';
        $storage = $this->root . '/storage';
        $tarOk   = false;
        if (is_dir($storage)) {
            Shell::run(sprintf(
                'tar -czf %s -C %s storage 2>/dev/null',
                escapeshellarg($tar),
                escapeshellarg($this->root)
            ));
            $tarOk = is_file($tar) && filesize($tar) > 0;
        }

        // 站点壳的关键文件一起留下，恢复时不必再去别处找
        foreach (['.env', 'artisan', 'public/index.php'] as $rel) {
            $src = $this->root . '/' . $rel;
            if (is_file($src)) {
                $dst = $dir . '/files/' . str_replace('/', '_', $rel);
                Files::mkdir(dirname($dst));
                @copy($src, $dst);
            }
        }

        $bytes = Files::dirSize($dir);
        Db::run(
            'UPDATE tenants SET last_backup_at = NOW(), last_backup_path = ?, last_backup_bytes = ? WHERE id = ?',
            [$dir, $bytes, $this->t['id']]
        );

        return [
            'path'    => $dir,
            'bytes'   => $bytes,
            'db'      => filesize($sql),
            'storage' => $tarOk ? filesize($tar) : 0,
        ];
    }

    /** 站点健康检查：本机带 SNI 请求首页，回状态码、耗时、标题 */
    public function health(): array
    {
        $host = $this->host();
        $tmp  = '/tmp/tllos_health_' . $this->slug . '.html';
        @unlink($tmp);

        $t0  = microtime(true);
        $cmd = sprintf(
            'curl -sS -o %s -w "%%{http_code}" --max-time 12 --resolve %s:443:127.0.0.1 https://%s/ 2>/dev/null',
            escapeshellarg($tmp),
            $host,
            $host
        );
        [, $out] = Shell::run($cmd);
        $ms   = (int) round((microtime(true) - $t0) * 1000);
        $code = (int) trim((string) $out);

        $title = '';
        if (is_file($tmp)) {
            $html = (string) @file_get_contents($tmp);
            if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
                $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
            }
            @unlink($tmp);
        }

        return [
            'host'  => $host,
            'code'  => $code,
            'ms'    => $ms,
            'title' => mb_substr($title, 0, 80),
            'ok'    => $code >= 200 && $code < 400,
        ];
    }

    public function refreshStorage(): int    {
        $bytes = Files::dirSize($this->root . '/storage');
        Db::run('UPDATE tenants SET storage_used_bytes = ? WHERE id = ?', [$bytes, $this->t['id']]);
        return $bytes;
    }

    private function say(string $msg): void
    {
        $this->log[] = $msg;
        echo '[' . date('H:i:s') . '] ' . $msg . PHP_EOL;
    }

    public function log(): array
    {
        return $this->log;
    }
}
